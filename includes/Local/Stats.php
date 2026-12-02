<?php
/**
 * Basic search statistics for WordPress Mode: what visitors searched and what found nothing.
 *
 * @package SearchJet
 * @since 2.8.0
 */

namespace SearchJet\Local;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Off until the owner switches it on. Stores only the search words and how many times each was searched, one small
 * option per day (no table, so it works on every host), for 30 days. No address, no browser details and no visitor
 * identity is saved: while a visitor is typing, a three-minute marker made from a hash of their address, browser and the
 * date is kept so "ho", "hood" and "hoodie" count as one search; it holds only the last words typed and expires.
 * Connected (Cloud) search has the full analytics; this is the basic, private version.
 */
class Stats {

	const OPTION      = 'searchjet_local_stats';
	const DAY_PREFIX  = 'searchjet_stats_d_';
	const KEEP_DAYS   = 30;
	const MAX_PER_DAY = 300;
	const MAX_LEN     = 100;
	const MIN_LEN     = 2;

	public static function enabled(): bool {
		return (bool) get_option( self::OPTION, 0 );
	}

	/** Lower-case words separated by single spaces, no tags, at most MAX_LEN letters. */
	public static function clean( $q ): string {
		$q = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $q ) ) );
		$q = function_exists( 'mb_strtolower' ) ? mb_strtolower( $q, 'UTF-8' ) : strtolower( $q );
		return function_exists( 'mb_substr' ) ? mb_substr( $q, 0, self::MAX_LEN, 'UTF-8' ) : substr( $q, 0, self::MAX_LEN );
	}

	/** An opaque, daily-changing marker for "the same visitor, still typing". Not stored on its own. */
	public static function visitor( string $ip, string $agent, string $day ): string {
		return md5( $ip . '|' . $agent . '|' . $day . '|' . wp_salt( 'auth' ) );
	}

	/**
	 * Count one search.
	 *
	 * @param string      $q       What was typed.
	 * @param int         $total   How many results it found.
	 * @param string|null $visitor Marker from visitor(), or null to count without collapsing typing.
	 * @param string|null $day     YYYYMMDD (for tests).
	 */
	public static function record( $q, int $total, ?string $visitor = null, ?string $day = null ): void {
		if ( ! self::enabled() ) {
			return;
		}
		$q = self::clean( $q );
		if ( ( function_exists( 'mb_strlen' ) ? mb_strlen( $q, 'UTF-8' ) : strlen( $q ) ) < self::MIN_LEN ) {
			return;
		}
		$day = $day ?: gmdate( 'Ymd' );

		$prev = null;
		if ( $visitor ) {
			$prev = get_transient( 'sj_st_v_' . $visitor );
			if ( is_array( $prev ) && ( $prev['q'] ?? '' ) === $q && ( $prev['d'] ?? '' ) === $day ) {
				return; // the same words again a moment later (a repeat, or a cached reply): one search
			}
			if ( is_array( $prev ) && isset( $prev['q'], $prev['d'] ) && strlen( $q ) > strlen( $prev['q'] ) && 0 === strpos( $q, $prev['q'] ) ) {
				self::bump( (string) $prev['d'], (string) $prev['q'], -1, 0 ); // still typing: the shorter words were not a search of their own
			}
		}
		self::bump( $day, $q, 1, 0 === $total ? 1 : 0 );
		if ( $visitor ) {
			set_transient( 'sj_st_v_' . $visitor, array( 'q' => $q, 'd' => $day ), 3 * MINUTE_IN_SECONDS );
		}
		self::purge_old();
	}

	private static function bump( string $day, string $q, int $by, int $zero ): void {
		$name = self::DAY_PREFIX . $day;
		$rows = get_option( $name, array() );
		$rows = is_array( $rows ) ? $rows : array();
		$row  = isset( $rows[ $q ] ) && is_array( $rows[ $q ] ) ? $rows[ $q ] : array( 'n' => 0, 'z' => 0 );
		$row['n'] = (int) $row['n'] + $by;
		if ( $by > 0 ) {
			$row['z'] = $zero;
		}
		if ( $row['n'] <= 0 ) {
			unset( $rows[ $q ] );
		} else {
			$rows[ $q ] = $row;
		}
		if ( count( $rows ) > self::MAX_PER_DAY ) {
			uasort( $rows, static function ( $a, $b ) { return $b['n'] <=> $a['n']; } );
			$rows = array_slice( $rows, 0, self::MAX_PER_DAY, true );
		}
		update_option( $name, $rows, false );
	}

	/**
	 * Totals for the last $days days.
	 *
	 * @return array{searches:int,zero:int,top:array,lost:array}
	 */
	public static function summary( int $days = 7, int $limit = 10, ?string $today = null ): array {
		$merged = array();
		$base   = $today ? strtotime( $today . ' 00:00:00 UTC' ) : time();
		for ( $i = 0; $i < max( 1, $days ); $i++ ) {
			$rows = get_option( self::DAY_PREFIX . gmdate( 'Ymd', $base - $i * DAY_IN_SECONDS ), array() );
			if ( ! is_array( $rows ) ) {
				continue;
			}
			foreach ( $rows as $q => $row ) {
				$q = (string) $q;
				if ( ! isset( $merged[ $q ] ) ) {
					// Newest day first: the latest answer decides whether the words found anything.
					$merged[ $q ] = array( 'n' => 0, 'z' => empty( $row['z'] ) ? 0 : 1 );
				}
				$merged[ $q ]['n'] += (int) ( $row['n'] ?? 0 );
			}
		}
		$searches = 0;
		$zero     = 0;
		foreach ( $merged as $row ) {
			$searches += $row['n'];
			if ( $row['z'] ) {
				$zero += $row['n'];
			}
		}
		uasort( $merged, static function ( $a, $b ) { return $b['n'] <=> $a['n']; } );
		$top  = array();
		$lost = array();
		foreach ( $merged as $q => $row ) {
			if ( count( $top ) < $limit ) {
				$top[] = array( 'q' => (string) $q, 'n' => $row['n'], 'z' => (bool) $row['z'] );
			}
			if ( $row['z'] && count( $lost ) < $limit ) {
				$lost[] = array( 'q' => (string) $q, 'n' => $row['n'] );
			}
		}
		return array( 'searches' => $searches, 'zero' => $zero, 'top' => $top, 'lost' => $lost );
	}

	/** Delete the days older than KEEP_DAYS, at most once a day. */
	public static function purge_old(): void {
		if ( get_transient( 'sj_stats_purged' ) ) {
			return;
		}
		set_transient( 'sj_stats_purged', 1, DAY_IN_SECONDS );
		$cut = gmdate( 'Ymd', time() - self::KEEP_DAYS * DAY_IN_SECONDS );
		foreach ( self::day_options() as $name ) {
			if ( substr( $name, strlen( self::DAY_PREFIX ) ) < $cut ) {
				delete_option( $name );
			}
		}
	}

	/** Remove everything recorded. */
	public static function delete_all(): void {
		foreach ( self::day_options() as $name ) {
			delete_option( $name );
		}
	}

	/** @return string[] */
	private static function day_options(): array {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_col' ) ) {
			return array();
		}
		$like = $wpdb->esc_like( self::DAY_PREFIX ) . '%';
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Add "<what was searched>, <word>" as a synonym group, unless the group is already there.
	 *
	 * @return bool True when a line was added.
	 */
	public static function add_synonym( string $searched, string $word ): bool {
		$searched = self::clean( $searched );
		$word     = trim( (string) preg_replace( '/[\r\n,]+/', ' ', wp_strip_all_tags( $word ) ) );
		if ( '' === $searched || '' === $word || self::clean( $word ) === $searched ) {
			return false;
		}
		$text = (string) get_option( Synonyms::OPTION, '' );
		$line = $searched . ', ' . $word;
		foreach ( preg_split( '/\r\n|\r|\n/', $text ) ?: array() as $existing ) {
			if ( self::clean( $existing ) === self::clean( $line ) ) {
				return false;
			}
		}
		update_option( Synonyms::OPTION, ( '' === trim( $text ) ? '' : rtrim( $text ) . "\n" ) . $line, false );
		return true;
	}
}
