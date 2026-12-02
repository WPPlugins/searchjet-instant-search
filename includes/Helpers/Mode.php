<?php
/**
 * Which way search runs on this site.
 *
 * @package SearchJet
 * @since 2.4.0
 */

namespace SearchJet\Helpers;

/**
 * WordPress Mode: search runs on this site, no account, nothing is sent anywhere.
 * Cloud Mode: a SearchJetEngine key is saved and search runs on the service (typo tolerance, analytics, no load on the site).
 * The mode is not stored: it follows from whether a key is saved. Disconnecting returns to WordPress Mode.
 */
class Mode {

	const OPTION_LOCAL_ENABLED = 'searchjet_local_enabled';
	const OPTION_LOCAL_RESULTS = 'searchjet_local_results_page';

	/** True when a SearchJetEngine key is saved: search runs on the service. */
	public static function is_cloud(): bool {
		return '' !== trim( (string) get_option( 'searchjet_hosted_api_key', '' ) );
	}

	/** True when search runs on this site: no key, and the owner has not turned the built-in search off. */
	public static function is_local(): bool {
		return ! self::is_cloud() && (bool) get_option( self::OPTION_LOCAL_ENABLED, 1 );
	}

	/** 'cloud', 'wordpress' or 'off' (not connected and built-in search turned off). */
	public static function current(): string {
		if ( self::is_cloud() ) {
			return 'cloud';
		}
		return self::is_local() ? 'wordpress' : 'off';
	}

	/** Should the search results page be taken over in WordPress Mode? Off until the owner turns it on. */
	public static function local_results_page(): bool {
		return self::is_local() && (bool) get_option( self::OPTION_LOCAL_RESULTS, 0 );
	}

	/**
	 * Safety net for WordPress Mode: no background request reaches the SearchJetEngine service. Requests made while an
	 * administrator uses an admin screen (clicking Connect, pasting a key) are allowed: those are the owner's own actions.
	 * Hooked on pre_http_request; does nothing in Cloud Mode.
	 *
	 * @param false|array|\WP_Error $pre  Short-circuit value.
	 * @param array                  $args Request arguments (unused).
	 * @param string                 $url  Request URL.
	 * @return false|array|\WP_Error
	 */
	public static function block_background_requests( $pre, $args = array(), $url = '' ) {
		if ( false !== $pre || self::is_cloud() ) {
			return $pre;
		}
		if ( is_admin() && ! wp_doing_cron() ) {
			return $pre;
		}
		$host = (string) wp_parse_url( (string) $url, PHP_URL_HOST );
		if ( 'searchjetengine.com' === $host || '.searchjetengine.com' === substr( $host, -strlen( '.searchjetengine.com' ) ) ) {
			return new \WP_Error( 'searchjet_wordpress_mode', 'SearchJet WordPress Mode sends nothing to the SearchJetEngine service.' );
		}
		return $pre;
	}

	/** The address the storefront scripts search in WordPress Mode. The client adds /v1/search to the part before /api. */
	public static function local_search_url(): string {
		return rest_url( 'searchjet/v1/local/api/v1/search' );
	}
}
