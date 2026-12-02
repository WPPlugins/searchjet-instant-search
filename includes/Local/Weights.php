<?php
/**
 * How much each part of an item counts when WordPress Mode ranks results.
 *
 * @package SearchJet
 * @since 2.6.0
 */

namespace SearchJet\Local;

/**
 * Four importance values in percent: title, SKU, categories and tags, content. 100 is the built-in ranking; 200 counts
 * twice as much, 50 half, 0 puts matches found only there last. Only used by WordPress Mode (and by Cloud Mode
 * while it falls back to this site's own search).
 */
class Weights {

	const OPTION = 'searchjet_local_weights';
	const MIN    = 0;
	const MAX    = 300;

	/** @return array<string,int> key => default percent */
	public static function defaults(): array {
		return array(
			'title'   => 100,
			'sku'     => 100,
			'terms'   => 100,
			'content' => 100,
		);
	}

	/**
	 * Clean whatever was saved or posted into the four values, each an integer from MIN to MAX.
	 *
	 * @param mixed $in Array of key => value.
	 */
	public static function normalize( $in ): array {
		$out = self::defaults();
		if ( is_array( $in ) ) {
			foreach ( $out as $key => $default ) {
				if ( isset( $in[ $key ] ) && is_numeric( $in[ $key ] ) ) {
					$out[ $key ] = max( self::MIN, min( self::MAX, (int) round( (float) $in[ $key ] ) ) );
				}
			}
		}
		return $out;
	}

	/** The saved values (defaults for anything missing). */
	public static function get(): array {
		return self::normalize( get_option( self::OPTION, array() ) );
	}

	/** True when the owner has not changed anything. */
	public static function is_default( array $w ): bool {
		return $w === self::defaults();
	}
}
