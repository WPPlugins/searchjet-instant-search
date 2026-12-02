<?php
/**
 * The "SearchJet search" block (Gutenberg, including block themes and the Site Editor).
 *
 * @package SearchJet
 * @since 2.7.0
 */

namespace SearchJet\Embed;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SearchBlock {

	public static function init() {
		add_action( 'init', array( self::class, 'register' ) );
	}

	public static function register() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		register_block_type(
			dirname( __DIR__, 2 ) . '/assets/blocks/search',
			array( 'render_callback' => array( self::class, 'render' ) )
		);
	}

	/**
	 * @param array $attributes Block attributes.
	 */
	public static function render( $attributes = array() ): string {
		$attributes = is_array( $attributes ) ? $attributes : array();
		return SearchBox::render(
			array(
				'placeholder'   => $attributes['placeholder'] ?? '',
				'show_button'   => $attributes['showButton'] ?? true,
				'products_only' => $attributes['productsOnly'] ?? false,
				'class'         => '',
			)
		);
	}
}
