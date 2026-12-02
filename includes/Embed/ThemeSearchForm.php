<?php
/**
 * Optional: print SearchJet's search box wherever the theme prints its own (get_search_form() and WooCommerce's
 * product search form). Off by default; the setting is SearchJet > Search UI > "Use SearchJet's box in my theme".
 *
 * @package SearchJet
 * @since 2.7.0
 */

namespace SearchJet\Embed;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ThemeSearchForm {

	const OPTION = 'searchjet_replace_theme_search';

	public static function init() {
		add_filter( 'get_search_form', array( self::class, 'replace_core' ), 20, 2 );
		add_filter( 'get_product_search_form', array( self::class, 'replace_product' ), 20 );
	}

	/** True only when the owner switched it on, SearchJet search is running, and this is a normal page view. */
	public static function active(): bool {
		if ( ! get_option( self::OPTION, 0 ) || is_admin() ) {
			return false;
		}
		if ( 'off' === \SearchJet\Helpers\Mode::current() ) {
			return false;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return false;
		}
		return true;
	}

	/**
	 * @param string $form HTML the theme or WordPress built.
	 * @param array  $args get_search_form() arguments.
	 */
	public static function replace_core( $form, $args = array() ) {
		if ( ! self::active() ) {
			return $form;
		}
		return SearchBox::render( array( 'class' => 'searchjet-replaced' ) );
	}

	/** @param string $form WooCommerce's product search form. */
	public static function replace_product( $form ) {
		if ( ! self::active() ) {
			return $form;
		}
		return SearchBox::render(
			array(
				'class'         => 'searchjet-replaced',
				'products_only' => true,
			)
		);
	}
}
