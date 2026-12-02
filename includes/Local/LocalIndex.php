<?php
/**
 * WordPress Mode search index: one row per item in a table of this plugin, with a FULLTEXT index.
 *
 * It makes "which items contain these words" a lookup instead of a scan of the posts table. It stores only searchable
 * text (title, SKUs, category/tag/attribute names, a short body), never prices or stock, and it is used only when the
 * database can run it and the build has finished. Otherwise LocalSearch falls back to WordPress's own lookups, so a
 * missing or half-built index can never break search.
 *
 * @package SearchJet
 * @since 2.5.0
 */

namespace SearchJet\Local;

use SearchJet\Helpers\IndexHelper;
use SearchJet\Helpers\IndexScope;
use SearchJet\Helpers\Mode;

class LocalIndex {

	const DB_VERSION   = '2'; // 2 (2.11.0): extra column for chosen custom fields.
	const OPT_DB       = 'searchjet_local_index_db';     // schema version installed.
	const OPT_STATE    = 'searchjet_local_index_state';  // '' (none) | building | ready.
	const OPT_CURSOR   = 'searchjet_local_index_cursor'; // last post ID built.
	const CRON         = 'searchjet_local_index_build';
	const BATCH        = 200;
	const BODY_CHARS   = 2000;
	const MAX_RESULTS  = 120;

	public static function init() {
		add_action( 'save_post', array( self::class, 'on_save' ), 20, 2 );
		add_action( 'save_post_product_variation', array( self::class, 'on_variation_save' ), 20, 2 );
		add_action( 'deleted_post', array( self::class, 'remove' ) );
		add_action( 'trashed_post', array( self::class, 'remove' ) );
		add_action( 'set_object_terms', array( self::class, 'on_terms' ), 20, 1 );
		add_action( self::CRON, array( self::class, 'build_batch' ) );
		add_action( 'admin_init', array( self::class, 'maybe_start' ) );
	}

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'searchjet_index';
	}

	/** MySQL or MariaDB (InnoDB FULLTEXT). The SQLite drop-in and other engines use the fallback. */
	public static function supported(): bool {
		global $wpdb;
		if ( defined( 'SQLITE_DB_DROPIN_VERSION' ) || class_exists( 'WP_SQLite_DB' ) || ! empty( $wpdb->is_sqlite ) ) {
			return false;
		}
		return ! empty( $wpdb->is_mysql ) && (bool) apply_filters( 'searchjet_local_index_enabled', true ); // is_mysql: MySQL and MariaDB
	}

	public static function state(): string {
		return (string) get_option( self::OPT_STATE, '' );
	}

	/** True when queries may use the table. */
	public static function ready(): bool {
		return 'ready' === self::state() && self::DB_VERSION === get_option( self::OPT_DB ) && self::supported();
	}

	/** { state, indexed, total } for the admin. */
	public static function status(): array {
		global $wpdb;
		$indexed = 0;
		if ( self::supported() && self::DB_VERSION === get_option( self::OPT_DB ) ) {
			$indexed = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return array(
			'supported' => self::supported(),
			'state'     => self::state(),
			'indexed'   => $indexed,
		);
	}

	public static function install(): bool {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$collate = $wpdb->get_charset_collate();
		if ( '' !== (string) get_option( self::OPT_DB, '' ) && self::DB_VERSION !== get_option( self::OPT_DB ) ) {
			// An older layout: dbDelta would not change its FULLTEXT keys, and the table is only a cache that is rebuilt below.
			$wpdb->query( 'DROP TABLE IF EXISTS ' . $table ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
		}
		dbDelta(
			"CREATE TABLE {$table} (
				post_id bigint(20) unsigned NOT NULL,
				post_type varchar(40) NOT NULL DEFAULT '',
				lang varchar(12) NOT NULL DEFAULT '',
				title text NOT NULL,
				sku text NOT NULL,
				terms text NOT NULL,
				extra text NOT NULL,
				body text NOT NULL,
				PRIMARY KEY  (post_id),
				KEY lang (lang),
				FULLTEXT KEY ft_head (title,sku,terms,extra),
				FULLTEXT KEY ft_all (title,sku,terms,extra,body)
			) ENGINE=InnoDB {$collate};"
		);
		$exists = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $exists ) {
			update_option( self::OPT_DB, self::DB_VERSION, false );
		}
		return $exists;
	}

	/** Empty the table and build it again in the background (200 items per run). */
	public static function start_build(): void {
		global $wpdb;
		if ( ! self::supported() || ! self::install() ) {
			return;
		}
		$wpdb->query( 'TRUNCATE TABLE ' . self::table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		update_option( self::OPT_CURSOR, 0, false );
		update_option( self::OPT_STATE, 'building', false );
		self::schedule( 3 );
	}

	/** First time on a site in WordPress Mode (or after a schema change): build once, in the admin. */
	public static function maybe_start(): void {
		// Cloud Mode builds it too: it is what search falls back to when the service's monthly limit is reached.
		if ( 'off' === Mode::current() || ! self::supported() ) {
			return;
		}
		if ( '' === self::state() || self::DB_VERSION !== get_option( self::OPT_DB ) ) {
			self::start_build();
		} elseif ( 'building' === self::state() ) {
			// Sites that switch WP-Cron off still finish: every admin page load builds for up to 2 seconds.
			if ( ! wp_doing_ajax() && ! wp_doing_cron() ) {
				self::build_batch( 2 );
			}
		}
	}

	private static function schedule( int $delay ): void {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time() + $delay, self::CRON );
		}
	}

	/**
	 * Build for up to $seconds (batches of 200 items), then reschedule if items remain.
	 *
	 * @param int $seconds Time budget; WP-Cron runs pass nothing and get 8.
	 */
	public static function build_batch( $seconds = 8 ): void {
		$until = microtime( true ) + max( 1, (int) $seconds );
		do {
			$more = self::build_one_batch();
		} while ( $more && microtime( true ) < $until );
		if ( $more ) {
			self::schedule( 2 );
		}
	}

	/** One batch. @return bool True when items may remain. */
	private static function build_one_batch(): bool {
		global $wpdb;
		if ( 'building' !== self::state() || ! self::supported() ) {
			return false;
		}
		$types = IndexScope::post_types();
		if ( ! $types ) {
			update_option( self::OPT_STATE, 'ready', false );
			return false;
		}
		$cursor = (int) get_option( self::OPT_CURSOR, 0 );
		$in     = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$ids    = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_password = '' AND ID > %d AND post_type IN ($in) ORDER BY ID ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				array_merge( array( $cursor ), $types, array( self::BATCH ) )
			)
		);
		if ( ! $ids ) {
			update_option( self::OPT_STATE, 'ready', false );
			update_option( 'searchjet_local_cache_gen', (int) get_option( 'searchjet_local_cache_gen', 1 ) + 1, false );
			return false;
		}
		foreach ( $ids as $id ) {
			self::upsert( (int) $id );
			$cursor = (int) $id;
		}
		update_option( self::OPT_CURSOR, $cursor, false );
		return true;
	}

	/** Text of an item, folded for matching (lower case, no accents). */
	public static function fields( \WP_Post $post ): array {
		$sku = array();
		$own = (string) get_post_meta( $post->ID, '_sku', true );
		if ( '' !== $own ) {
			$sku[] = $own;
		}
		if ( 'product' === $post->post_type ) {
			$kids = get_posts(
				array(
					'post_type'      => 'product_variation',
					'post_parent'    => $post->ID,
					'post_status'    => 'publish',
					'fields'         => 'ids',
					'posts_per_page' => 200,
					'no_found_rows'  => true,
				)
			);
			foreach ( (array) $kids as $kid ) {
				$s = (string) get_post_meta( (int) $kid, '_sku', true );
				if ( '' !== $s ) {
					$sku[] = $s;
				}
			}
		}

		$names = array();
		foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $tax ) {
			if ( empty( $tax->public ) && 0 !== strpos( $tax->name, 'pa_' ) ) {
				continue;
			}
			$list = wp_get_object_terms( $post->ID, $tax->name, array( 'fields' => 'names' ) );
			if ( is_array( $list ) ) {
				$names = array_merge( $names, $list );
			}
		}

		$body = LocalSearch::fold( $post->post_excerpt . ' ' . $post->post_content );
		$body = function_exists( 'mb_substr' ) ? mb_substr( $body, 0, self::BODY_CHARS, 'UTF-8' ) : substr( $body, 0, self::BODY_CHARS );

		return array(
			'post_id'   => (int) $post->ID,
			'post_type' => (string) $post->post_type,
			'lang'      => IndexHelper::post_language( $post ),
			'title'     => LocalSearch::fold( $post->post_title ),
			'sku'       => LocalSearch::fold( implode( ' ', $sku ) ),
			'terms'     => LocalSearch::fold( implode( ' ', $names ) ),
			'extra'     => LocalSearch::fold( ExtraFields::text( (int) $post->ID ) ),
			'body'      => $body,
		);
	}

	public static function upsert( int $post_id ): void {
		global $wpdb;
		if ( self::DB_VERSION !== get_option( self::OPT_DB ) ) {
			return; // An older table layout (just after an update) has no room for the new columns; the rebuild fills it.
		}
		$post = get_post( $post_id );
		if ( ! ( $post instanceof \WP_Post ) ) {
			return;
		}
		if ( 'publish' !== $post->post_status || '' !== (string) $post->post_password || ! IndexScope::allows( $post ) ) {
			self::remove( $post_id );
			return;
		}
		$wpdb->replace( self::table(), self::fields( $post ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function remove( $post_id ): void {
		global $wpdb;
		if ( '' === self::state() || ! self::supported() ) {
			return;
		}
		$wpdb->delete( self::table(), array( 'post_id' => (int) $post_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function on_save( $post_id, $post ): void {
		if ( '' === self::state() || ! self::supported() || ! ( $post instanceof \WP_Post ) ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || 'product_variation' === $post->post_type ) {
			return;
		}
		self::upsert( (int) $post_id );
	}

	public static function on_variation_save( $post_id, $post ): void {
		if ( '' !== self::state() && self::supported() && $post instanceof \WP_Post && $post->post_parent ) {
			self::upsert( (int) $post->post_parent );
		}
	}

	public static function on_terms( $post_id ): void {
		if ( '' !== self::state() && self::supported() && ! wp_is_post_revision( $post_id ) ) {
			self::upsert( (int) $post_id );
		}
	}

	/**
	 * Items whose title, SKU, category/tag/attribute names or body contain every word of the phrase (each word as a prefix).
	 *
	 * @return array|null post_id => [by_term (found only through a category/tag/attribute name), title, sku]; null when the index cannot answer
	 *                    (the caller then uses the fallback).
	 */
	public static function candidates( string $phrase, string $language = '' ) {
		global $wpdb;
		if ( ! self::ready() ) {
			return null;
		}
		$table  = self::table();
		$tokens = preg_split( '/[^\p{L}\p{N}]+/u', LocalSearch::fold( $phrase ), -1, PREG_SPLIT_NO_EMPTY ) ?: array();
		$tokens = array_slice( $tokens, 0, LocalSearch::MAX_TERMS * 2 );
		if ( ! $tokens ) {
			return array();
		}

		$boolean = array();
		$like    = array();
		foreach ( $tokens as $t ) {
			$len = function_exists( 'mb_strlen' ) ? mb_strlen( $t, 'UTF-8' ) : strlen( $t );
			if ( $len >= 3 ) {
				$boolean[] = '+' . $t . '*';
			} else {
				$like[] = $t; // below the FULLTEXT minimum word length: match the start of a word instead
			}
		}

		$where = array();
		$args  = array();
		if ( $boolean ) {
			$where[] = 'MATCH(title,sku,terms,extra,body) AGAINST(%s IN BOOLEAN MODE)';
			$args[]  = implode( ' ', $boolean );
		}
		foreach ( $like as $t ) {
			$where[] = "CONCAT(' ',title,' ',sku,' ',terms,' ',extra) LIKE %s";
			$args[]  = '% ' . $wpdb->esc_like( $t ) . '%';
		}
		$clause = '(' . implode( ' AND ', $where ) . ')';

		$sql = "SELECT post_id, title, sku, terms, extra FROM {$table} WHERE $clause";
		if ( '' !== $language ) {
			$sql   .= ' AND lang = %s';
			$args[] = $language;
		}
		$order = $boolean ? 'MATCH(title,sku,terms,extra) AGAINST(%s IN BOOLEAN MODE) DESC, ' : '';
		if ( $boolean ) {
			$args[] = implode( ' ', $boolean );
		}
		$sql   .= " ORDER BY {$order}post_id DESC LIMIT %d";
		$args[] = self::MAX_RESULTS;

		$wpdb->suppress_errors( true );
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$err  = $wpdb->last_error;
		$wpdb->suppress_errors( false );
		if ( '' !== $err || ! is_array( $rows ) ) {
			return null; // never break search because of the index
		}

		$out = array();
		foreach ( $rows as $row ) {
			$by_term = true;
			foreach ( $tokens as $t ) {
				if ( false === strpos( (string) $row['terms'], $t ) && false === strpos( (string) $row['extra'], $t ) ) {
					$by_term = false;
					break;
				}
			}
			$out[ (int) $row['post_id'] ] = array(
				'by_term' => $by_term,
				'title'   => (string) $row['title'],
				'sku'     => (string) $row['sku'],
			);
		}
		return $out;
	}

	/** Drop the table (uninstall with "delete data", or when the owner turns the index off). */
	public static function drop(): void {
		global $wpdb;
		wp_clear_scheduled_hook( self::CRON );
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::table() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
		delete_option( self::OPT_DB );
		delete_option( self::OPT_STATE );
		delete_option( self::OPT_CURSOR );
	}
}
