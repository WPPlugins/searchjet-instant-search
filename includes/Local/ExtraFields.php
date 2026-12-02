<?php
/**
 * Extra fields: custom fields (post meta) the owner chooses to make searchable.
 *
 * Works for any plugin that saves ordinary custom fields: Team Manager (job title, location), ACF, Meta Box, Pods,
 * JetEngine, or hand-made ones. The values are only searched, never shown. Without a choice nothing changes.
 * WordPress Mode reads them into the local index (and, without the index, into its meta lookup); Cloud Mode gets them
 * added to the text of each document on the next reindex.
 *
 * @package SearchJet
 * @since 2.11.0
 */

namespace SearchJet\Local;

use SearchJet\Helpers\IndexScope;

class ExtraFields {

	const OPTION      = 'searchjet_extra_fields';
	const MAX_KEYS    = 20;
	const FIELD_CHARS = 500;
	const TOTAL_CHARS = 2000;
	const DEPTH       = 3;

	/** @var int[] Posts whose index row must be rebuilt at the end of this request. */
	private static $queue = array();

	public static function init() {
		add_filter( 'searchjet_index_document', array( self::class, 'document' ), 20, 2 );
		add_action( 'added_post_meta', array( self::class, 'on_meta' ), 20, 4 );
		add_action( 'updated_post_meta', array( self::class, 'on_meta' ), 20, 4 );
		add_action( 'deleted_post_meta', array( self::class, 'on_meta' ), 20, 4 );
	}

	/**
	 * Clean a typed or posted list of field names: commas, spaces or new lines between them; letters, digits and
	 * _ - . : only; no duplicates; never one that looks like a secret; at most MAX_KEYS.
	 *
	 * @param mixed $raw String or array.
	 * @return string[]
	 */
	public static function normalize( $raw ): array {
		if ( is_array( $raw ) ) {
			$raw = implode( ',', array_map( 'strval', $raw ) );
		}
		$out = array();
		foreach ( preg_split( '/[\s,;]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY ) ?: array() as $key ) {
			$key = preg_replace( '/[^A-Za-z0-9_\-.:]/', '', $key );
			if ( '' === $key || self::blocked( $key ) || in_array( $key, $out, true ) ) {
				continue;
			}
			$out[] = $key;
			if ( count( $out ) >= self::MAX_KEYS ) {
				break;
			}
		}
		return $out;
	}

	/** Names that hold secrets or WordPress internals: never searchable, whatever the owner types. */
	public static function blocked( string $key ): bool {
		return (bool) preg_match( '/pass|secret|token|nonce|api[_\-.]?key|private|auth|credit|card|iban|ssn|^_(wp|edit|thumbnail)/i', $key );
	}

	/** The chosen field names. */
	public static function keys(): array {
		return self::normalize( get_option( self::OPTION, '' ) );
	}

	/**
	 * Plain text of a meta value: strings, numbers, and the text inside lists. Tags are removed.
	 *
	 * @param mixed $value Meta value.
	 * @param int   $depth Nesting level (lists inside lists stop at DEPTH).
	 * @return string[]
	 */
	public static function flatten( $value, int $depth = 0 ): array {
		if ( is_string( $value ) || is_int( $value ) || is_float( $value ) ) {
			$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $value ) ) ?? '' );
			return '' === $text ? array() : array( $text );
		}
		$out = array();
		if ( ( is_array( $value ) || is_object( $value ) ) && $depth < self::DEPTH ) {
			foreach ( (array) $value as $one ) {
				$out = array_merge( $out, self::flatten( $one, $depth + 1 ) );
			}
		}
		return $out;
	}

	/** The searchable text of one item's chosen fields (not folded). */
	public static function text( int $post_id, ?array $keys = null ): string {
		$keys  = null === $keys ? self::keys() : $keys;
		$parts = array();
		foreach ( $keys as $key ) {
			$pieces = array();
			foreach ( (array) get_post_meta( $post_id, $key, false ) as $value ) {
				$pieces = array_merge( $pieces, self::flatten( maybe_unserialize( $value ) ) );
			}
			$one = implode( ' ', $pieces );
			if ( '' !== $one ) {
				$parts[] = function_exists( 'mb_substr' ) ? mb_substr( $one, 0, self::FIELD_CHARS, 'UTF-8' ) : substr( $one, 0, self::FIELD_CHARS );
			}
		}
		$text = implode( ' ', $parts );
		$text = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, self::TOTAL_CHARS, 'UTF-8' ) : substr( $text, 0, self::TOTAL_CHARS );

		/**
		 * Filter the extra-field text of an item before it is indexed.
		 *
		 * @param string   $text    Text.
		 * @param int      $post_id Item.
		 * @param string[] $keys    Chosen field names.
		 */
		return (string) apply_filters( 'searchjet_extra_field_text', $text, $post_id, $keys );
	}

	/** Cloud Mode: add the text to the document's content (takes effect on the next reindex). */
	public static function document( $doc, $post ) {
		if ( ! is_array( $doc ) || ! ( $post instanceof \WP_Post ) ) {
			return $doc;
		}
		$keys = self::keys();
		if ( $keys ) {
			$extra = self::text( (int) $post->ID, $keys );
			if ( '' !== $extra ) {
				$doc['content'] = trim( ( isset( $doc['content'] ) ? (string) $doc['content'] : '' ) . ' ' . $extra );
			}
		}
		return $doc;
	}

	/** A chosen field changed: refresh that item's index row once, at the end of the request. */
	public static function on_meta( $meta_id, $post_id, $meta_key = '' ) {
		unset( $meta_id );
		if ( '' === (string) $meta_key || ! in_array( (string) $meta_key, self::keys(), true ) ) {
			return;
		}
		$post_id = (int) $post_id;
		if ( $post_id < 1 || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! self::$queue ) {
			add_action( 'shutdown', array( self::class, 'flush' ) );
		}
		self::$queue[ $post_id ] = $post_id;
	}

	public static function flush(): void {
		$ids         = self::$queue;
		self::$queue = array();
		if ( ! $ids || '' === LocalIndex::state() || ! LocalIndex::supported() ) {
			return;
		}
		foreach ( $ids as $id ) {
			LocalIndex::upsert( (int) $id );
		}
	}

	/**
	 * Field names on this site's published items of the searched types, most used first (names starting with _ are
	 * WordPress and plugin internals and are left out; type them by hand if you need one). Cached for an hour.
	 *
	 * @return array<string,int> name => number of items
	 */
	public static function detect(): array {
		$cached = get_transient( 'searchjet_extra_detect' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$types = IndexScope::post_types();
		$out   = array();
		if ( $types ) {
			$in   = implode( ',', array_fill( 0, count( $types ), '%s' ) );
			$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->prepare(
					"SELECT pm.meta_key AS k, COUNT(DISTINCT pm.post_id) AS c FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_status = 'publish' AND p.post_type IN ($in) AND pm.meta_key NOT LIKE %s AND pm.meta_value <> '' GROUP BY pm.meta_key ORDER BY c DESC LIMIT 80", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
					array_merge( $types, array( $wpdb->esc_like( '_' ) . '%' ) )
				),
				ARRAY_A
			);
			foreach ( (array) $rows as $row ) {
				$key = (string) $row['k'];
				if ( ! self::blocked( $key ) && self::normalize( $key ) === array( $key ) ) {
					$out[ $key ] = (int) $row['c'];
				}
			}
		}
		set_transient( 'searchjet_extra_detect', $out, HOUR_IN_SECONDS );
		return $out;
	}
}
