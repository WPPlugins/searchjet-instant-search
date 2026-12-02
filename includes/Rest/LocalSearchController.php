<?php
/**
 * REST route for WordPress Mode search.
 *
 * @package SearchJet
 * @since 2.4.0
 */

namespace SearchJet\Rest;

use SearchJet\Helpers\Mode;
use SearchJet\Helpers\NetworkHelper;
use SearchJet\Local\LocalSearch;

/**
 * GET /wp-json/searchjet/v1/local/api/v1/search?q=...&limit=...&offset=...
 *
 * The path ends in /api/v1/search on purpose: the bundled search client builds its address from a base URL and adds
 * "/v1/search", and the storefront scripts replace "/api/v1/search" with "/api" in the address they are given.
 * Answering at this path lets the same dropdown and results page work in both modes with no change to the scripts.
 */
class LocalSearchController {

	const PER_MINUTE = 60;
	const CACHE_TTL  = 60;

	public static function init() {
		add_action( 'rest_api_init', array( self::class, 'register' ) );
		add_action( 'init', array( self::class, 'repair_plain_permalink_query' ), 0 );
	}

	/**
	 * Sites with plain permalinks reach the REST API as `index.php?rest_route=/searchjet/...`. The bundled client then adds
	 * its own `?q=...`, which lands inside the rest_route value. Move that tail back into the query string.
	 */
	public static function repair_plain_permalink_query() {
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		if ( empty( $_GET['rest_route'] ) || ! is_string( $_GET['rest_route'] ) || false === strpos( $_GET['rest_route'], '?' ) ) {
			return;
		}
		list( $route, $tail ) = explode( '?', wp_unslash( $_GET['rest_route'] ), 2 );
		if ( 0 !== strpos( $route, '/searchjet/v1/local/' ) ) {
			return;
		}
		parse_str( $tail, $extra );
		$_GET['rest_route'] = $route;
		foreach ( $extra as $k => $v ) {
			$_GET[ $k ]     = $v;
			$_REQUEST[ $k ] = $v;
		}
		// phpcs:enable
	}

	public static function register() {
		register_rest_route(
			'searchjet/v1',
			'/local/api/v1/search',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'handle' ),
				'permission_callback' => '__return_true', // Public, like the site's own search: it returns only what any visitor can see.
				'args'                => array(
					'q'      => array( 'type' => 'string', 'required' => false ),
					'limit'  => array( 'type' => 'integer', 'required' => false ),
					'offset' => array( 'type' => 'integer', 'required' => false ),
					'page'   => array( 'type' => 'integer', 'required' => false ),
					'filters' => array( 'type' => 'string', 'required' => false ),
				),
			)
		);
	}

	public static function handle( \WP_REST_Request $request ) {
		// WordPress Mode, or Cloud Mode as the fallback when the service cannot answer (only with the search table built).
		if ( ! Mode::is_local() && ! ( Mode::is_cloud() && \SearchJet\Local\LocalIndex::ready() ) ) {
			return new \WP_REST_Response( array( 'error' => 'local_search_off' ), 404 );
		}

		// Protect the site: at most PER_MINUTE searches a minute from one address.
		$key  = 'sj_local_rl_' . md5( NetworkHelper::clientIp() );
		$hits = (int) get_transient( $key );
		// Sites behind one shared address (an office, a CDN without forwarded IPs) can raise this with the filter.
		$max = max( 1, (int) apply_filters( 'searchjet_local_searches_per_minute', self::PER_MINUTE ) );
		if ( $hits >= $max ) {
			$res = new \WP_REST_Response( array( 'error' => 'rate_limited' ), 429 );
			$res->header( 'Retry-After', '30' );
			return $res;
		}
		set_transient( $key, $hits + 1, MINUTE_IN_SECONDS );

		$limit  = max( 1, min( 20, (int) ( $request->get_param( 'limit' ) ?: 10 ) ) );
		$offset = (int) $request->get_param( 'offset' );
		if ( $offset <= 0 && (int) $request->get_param( 'page' ) > 1 ) {
			$offset = ( (int) $request->get_param( 'page' ) - 1 ) * $limit;
		}
		$q = LocalSearch::normalize_query( (string) $request->get_param( 'q' ) );

		$lang  = LocalSearch::language_from_filters( (string) $request->get_param( 'filters' ) );
		$cache = 'sj_local_' . md5( implode( '|', array( $q, $limit, $offset, get_locale(), $lang ) ) ) . '_' . (int) get_option( 'searchjet_local_cache_gen', 1 );
		$reply = get_transient( $cache );
		if ( false === $reply ) {
			$reply = LocalSearch::search( $q, $limit, $offset, $lang );
			set_transient( $cache, $reply, self::CACHE_TTL );
		}

		// First search that found something: the Overview checklist ticks "try a search".
		if ( ! get_option( 'searchjet_first_search', 0 ) && ! empty( $reply['results'] ) ) {
			update_option( 'searchjet_first_search', time(), false );
		}
		// Basic statistics, only when the owner switched them on and only for the first page of an answer.
		if ( $offset <= 0 && \SearchJet\Local\Stats::enabled() && Mode::is_local() ) {
			$day = gmdate( 'Ymd' );
			\SearchJet\Local\Stats::record(
				$q,
				(int) ( $reply['total'] ?? count( (array) ( $reply['results'] ?? array() ) ) ),
				\SearchJet\Local\Stats::visitor( NetworkHelper::clientIp(), isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 200 ) : '', $day ),
				$day
			);
		}

		$res = new \WP_REST_Response( $reply, 200 );
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}
}
