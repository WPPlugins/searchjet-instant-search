<?php
/**
 * The one search box every placement uses: shortcode, block, widget, menu item and the theme replacement.
 *
 * @package SearchJet
 * @since 2.7.0
 */

namespace SearchJet\Embed;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders a plain GET search form (name="s", type="search", class "search-field"). SearchJet's dropdown script binds to
 * any such input, so the box gets instant results with no extra setup, and without JavaScript it is an ordinary
 * WordPress search that still works.
 */
class SearchBox {

	/** The value a nav menu item carries so the menu knows to print the box instead of a link. */
	const MENU_MARKER = '#searchjet-search';

	/** @return array<string,mixed> The accepted settings and their defaults. */
	public static function defaults(): array {
		return array(
			'placeholder'   => '',
			'show_button'   => true,
			'products_only' => false,
			'class'         => '',
		);
	}

	/**
	 * Shortcode, block and widget values arrive as strings ("false", "0", "no"); turn them into real booleans.
	 *
	 * @param mixed $v Value.
	 */
	public static function to_bool( $v, bool $default = false ): bool {
		if ( is_bool( $v ) ) {
			return $v;
		}
		if ( null === $v || '' === $v ) {
			return $default;
		}
		$b = filter_var( $v, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
		return null === $b ? $default : $b;
	}

	/**
	 * Clean whatever a placement passed in.
	 *
	 * @param array $in Raw values.
	 */
	public static function normalize( $in ): array {
		$in  = is_array( $in ) ? $in : array();
		$out = self::defaults();

		$out['placeholder']   = isset( $in['placeholder'] ) ? trim( wp_strip_all_tags( (string) $in['placeholder'] ) ) : '';
		$out['show_button']   = self::to_bool( $in['show_button'] ?? true, true );
		$out['products_only'] = self::to_bool( $in['products_only'] ?? false, false );

		// Only class names: letters, digits, dash, underscore, spaces.
		$class        = isset( $in['class'] ) ? (string) $in['class'] : '';
		$out['class'] = trim( preg_replace( '/[^A-Za-z0-9_\- ]+/', '', $class ) );

		return $out;
	}

	/**
	 * The form's HTML.
	 *
	 * @param array $args Settings (see defaults()).
	 */
	public static function render( $args = array() ): string {
		$a = self::normalize( $args );

		$placeholder = '' !== $a['placeholder'] ? $a['placeholder'] : __( 'Search...', 'searchjet-instant-search' );
		$classes     = 'searchjet-form-wrapper' . ( '' !== $a['class'] ? ' ' . $a['class'] : '' );
		$form_class  = 'searchjet-search-form' . ( $a['products_only'] ? ' woocommerce-product-search' : '' );
		$label       = __( 'Search', 'searchjet-instant-search' );

		ob_start();
		?>
		<div class="<?php echo esc_attr( $classes ); ?>">
			<form method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>" class="<?php echo esc_attr( $form_class ); ?>" role="search">
				<div class="searchjet-input-wrapper">
					<input
						type="search"
						class="search-field"
						name="s"
						placeholder="<?php echo esc_attr( $placeholder ); ?>"
						value="<?php echo esc_attr( get_search_query( false ) ); ?>"
						aria-label="<?php echo esc_attr( $label ); ?>"
						autocomplete="off"
					/>
					<?php if ( $a['products_only'] ) : ?>
						<input type="hidden" name="post_type" value="product" />
					<?php endif; ?>
					<?php if ( $a['show_button'] ) : ?>
						<button type="submit" class="search-submit" aria-label="<?php echo esc_attr__( 'Submit search', 'searchjet-instant-search' ); ?>">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false">
								<path d="M15.5 14h-.79l-.28-.27C15.41 12.59 16 11.11 16 9.5 16 5.91 13.09 3 9.5 3S3 5.91 3 9.5 5.91 16 9.5 16c1.61 0 3.09-.59 4.23-1.57l.27.28v.79l5 4.99L20.49 19l-4.99-5zm-6 0C7.01 14 5 11.99 5 9.5S7.01 5 9.5 5 14 7.01 14 9.5 11.99 14 9.5 14z"/>
							</svg>
						</button>
					<?php endif; ?>
				</div>
			</form>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
