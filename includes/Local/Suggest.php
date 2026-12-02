<?php
/**
 * Matching categories, brands and tags for what a visitor typed, shown above the results ("Hoodies" while typing "hood").
 *
 * @package SearchJet
 * @since 2.9.0
 */

namespace SearchJet\Local;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Suggest {

	const OPTION = 'searchjet_suggest_terms';
	const LIMIT  = 4;

	public static function enabled(): bool {
		return (bool) get_option( self::OPTION, 1 );
	}

	/**
	 * Taxonomy => label kind. Product categories, tags and the known brand taxonomies when WooCommerce is active, else
	 * the posts' categories. Filter: searchjet_local_suggest_taxonomies.
	 *
	 * @return array<string,string> taxonomy => 'category'|'tag'|'brand'
	 */
	public static function taxonomies(): array {
		$map = array();
		if ( taxonomy_exists( 'product_cat' ) ) {
			$map['product_cat'] = 'category';
			$map['product_tag'] = 'tag';
			foreach ( array( 'product_brand', 'pwb-brand', 'yith_product_brand', 'brand' ) as $brand ) {
				if ( taxonomy_exists( $brand ) ) {
					$map[ $brand ] = 'brand';
				}
			}
		} elseif ( taxonomy_exists( 'category' ) ) {
			$map['category'] = 'category';
		}
		$filtered = apply_filters( 'searchjet_local_suggest_taxonomies', $map );
		return is_array( $filtered ) ? $filtered : $map;
	}

	/**
	 * Choose and order the terms that match what was typed. Pure: no WordPress calls.
	 *
	 * Matching is on the folded name: the whole name starts with the words typed, or a word of the name starts with a
	 * single typed word, or (several words typed) the name contains them. Order: the name is the same, then starts with
	 * it, then a word starts with it; busier terms first within each.
	 *
	 * @param string $q     The folded phrase.
	 * @param array  $terms Each: name (folded), count, plus anything to carry along.
	 * @return array The matching terms, best first, at most $limit.
	 */
	public static function pick( string $q, array $terms, int $limit = self::LIMIT ): array {
		$q = trim( $q );
		if ( '' === $q ) {
			return array();
		}
		$multi  = false !== strpos( $q, ' ' );
		$scored = array();
		foreach ( $terms as $t ) {
			$name = (string) ( $t['name'] ?? '' );
			if ( '' === $name || (int) ( $t['count'] ?? 0 ) < 1 ) {
				continue;
			}
			$rank = 0;
			if ( $name === $q ) {
				$rank = 3;
			} elseif ( 0 === strpos( $name, $q ) ) {
				$rank = 2;
			} elseif ( ! $multi && preg_match( '/(^|[^\p{L}\p{N}])' . preg_quote( $q, '/' ) . '/u', $name ) ) {
				$rank = 1;
			} elseif ( $multi && false !== strpos( $name, $q ) ) {
				$rank = 1;
			}
			if ( $rank > 0 ) {
				$scored[] = array( $rank, (int) $t['count'], $t );
			}
		}
		usort(
			$scored,
			static function ( $a, $b ) {
				return array( $b[0], $b[1] ) <=> array( $a[0], $a[1] );
			}
		);
		return array_map(
			static function ( $row ) {
				return $row[2];
			},
			array_slice( $scored, 0, max( 1, $limit ) )
		);
	}

	/**
	 * Suggestions for a phrase, ready for the reply.
	 *
	 * @return array<int,array{type:string,name:string,url:string,count:int}>
	 */
	public static function for_query( string $phrase, int $limit = self::LIMIT ): array {
		if ( ! self::enabled() ) {
			return array();
		}
		$q = LocalSearch::fold( $phrase );
		if ( ( function_exists( 'mb_strlen' ) ? mb_strlen( $q, 'UTF-8' ) : strlen( $q ) ) < 2 ) {
			return array();
		}
		$skip_cat = (int) get_option( 'default_product_cat', 0 );
		$skip_post = (int) get_option( 'default_category', 0 );
		$candidates = array();
		foreach ( self::taxonomies() as $taxonomy => $kind ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'name__like' => $q,
					'hide_empty' => true,
					'number'     => 20,
				)
			);
			if ( ! is_array( $terms ) ) {
				continue;
			}
			foreach ( $terms as $t ) {
				if ( ! ( $t instanceof \WP_Term ) ) {
					continue;
				}
				if ( ( 'product_cat' === $taxonomy && $t->term_id === $skip_cat ) || ( 'category' === $taxonomy && $t->term_id === $skip_post ) ) {
					continue; // "Uncategorized" is not something to browse
				}
				$candidates[] = array( 'name' => LocalSearch::fold( $t->name ), 'count' => (int) $t->count, 'term' => $t, 'kind' => $kind );
			}
		}
		// name__like is a plain substring match in the database; pick() keeps word-start matches and orders them.
		$out = array();
		foreach ( self::pick( $q, $candidates, $limit ) as $c ) {
			$url = get_term_link( $c['term'] );
			if ( ! is_string( $url ) ) {
				continue;
			}
			$out[] = array(
				'type'  => $c['kind'],
				'name'  => wp_specialchars_decode( $c['term']->name ),
				'url'   => $url,
				'count' => (int) $c['count'],
			);
		}
		return $out;
	}
}
