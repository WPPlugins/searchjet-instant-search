<?php
/**
 * WordPress Mode search: runs on this site's own database, sends nothing anywhere.
 *
 * @package SearchJet
 * @since 2.4.0
 */

namespace SearchJet\Local;

use SearchJet\Helpers\IndexHelper;
use SearchJet\Helpers\IndexScope;
use SearchJet\Services\DocumentBuilder;

/**
 * Finds products and content with WordPress's and WooCommerce's own lookups, then ranks them. No typo tolerance:
 * that is what Cloud Mode adds. Only published, public, non-password-protected items can be returned.
 */
class LocalSearch {

	const MIN_CHARS  = 2;
	const MAX_CHARS  = 100;
	const MAX_TERMS  = 6;
	const CANDIDATES = 60;

	/** A search phrase as typed, made safe to use: no tags, one space between words, at most MAX_CHARS characters. */
	public static function normalize_query( $q ): string {
		$q = wp_strip_all_tags( (string) $q );
		$q = preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $q );
		$q = preg_replace( '/\s+/u', ' ', (string) $q );
		$q = trim( (string) $q );
		if ( function_exists( 'mb_substr' ) ) {
			$q = mb_substr( $q, 0, self::MAX_CHARS, 'UTF-8' );
		} else {
			$q = substr( $q, 0, self::MAX_CHARS );
		}
		return trim( $q );
	}

	/**
	 * The language asked for in a `filters` value like `language = "fr"`. '' when there is none or it is not a plain code.
	 * Nothing else in the expression is ever used.
	 */
	public static function language_from_filters( $filters ): string {
		if ( is_string( $filters ) && preg_match( '/^\s*language\s*=\s*"([A-Za-z]{2,3}(?:[-_][A-Za-z0-9]{2,8})?)"\s*$/', $filters, $m ) ) {
			return strtolower( $m[1] );
		}
		return '';
	}

	/** Lower-case, accent-free text, for comparing. */
	public static function fold( $s ): string {
		$s = html_entity_decode( wp_strip_all_tags( (string) $s ), ENT_QUOTES, 'UTF-8' );
		$s = function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
		return trim( (string) remove_accents( $s ) );
	}

	/** The words of a phrase (folded), at most MAX_TERMS. */
	public static function terms( $q ): array {
		$q = self::fold( $q );
		if ( '' === $q ) {
			return array();
		}
		$words = preg_split( '/\s+/u', $q ) ?: array();
		return array_slice( array_values( array_filter( $words, 'strlen' ) ), 0, self::MAX_TERMS );
	}

	/**
	 * How well one item matches. Higher is better.
	 * exact SKU 90, exact title 100, title starts with the phrase 80, every word starts a word of the title 70,
	 * SKU starts with the phrase 65, title contains every word 60, category/tag name matched 40, anything else 20.
	 *
	 * @param string $title   Item title.
	 * @param string $sku     Item SKU (may be empty).
	 * @param string $phrase  What the visitor typed.
	 * @param bool   $by_term Found through a category or tag name.
	 */
	public static function score( $title, $sku, $phrase, $by_term = false, $weights = null ): int {
		return self::combine( self::score_parts( $title, $sku, $phrase, $by_term ), $weights );
	}

	/**
	 * The rung each part of an item reaches before any weight: array( title, sku, categories/tags, content ).
	 * Same rungs as the list above, but kept apart so the owner's weights can scale them (2.6.0).
	 */
	public static function score_parts( $title, $sku, $phrase, $by_term = false ): array {
		$t     = self::fold( $title );
		$q     = self::fold( $phrase );
		$s     = self::fold( $sku );
		$terms = self::terms( $phrase );

		$by_title = 0;
		if ( '' !== $q && $t === $q ) {
			$by_title = 100;
		} elseif ( '' !== $q && 0 === strpos( $t, $q ) ) {
			$by_title = 80;
		} elseif ( $terms ) {
			$words = preg_split( '/[^\p{L}\p{N}]+/u', $t, -1, PREG_SPLIT_NO_EMPTY ) ?: array();
			$all   = true;
			foreach ( $terms as $term ) {
				$hit = false;
				foreach ( $words as $w ) {
					if ( 0 === strpos( $w, $term ) ) {
						$hit = true;
						break;
					}
				}
				if ( ! $hit ) {
					$all = false;
					break;
				}
			}
			if ( $all ) {
				$by_title = 70;
			} else {
				$all = true;
				foreach ( $terms as $term ) {
					if ( false === strpos( $t, $term ) ) {
						$all = false;
						break;
					}
				}
				$by_title = $all ? 60 : 0;
			}
		}

		$by_sku = 0;
		if ( '' !== $s && $s === $q ) {
			$by_sku = 90;
		} elseif ( '' !== $s && '' !== $q && 0 === strpos( $s, $q ) ) {
			$by_sku = 65;
		}

		return array( $by_title, $by_sku, $by_term ? 40 : 0, 20 );
	}

	/** Scale the four parts by the owner's weights (percent) and take the best. */
	public static function combine( array $parts, $weights = null ): int {
		$w    = is_array( $weights ) ? $weights : Weights::get();
		$best = 0.0;
		foreach ( array_values( $parts ) as $i => $value ) {
			$key  = array( 'title', 'sku', 'terms', 'content' )[ $i ];
			$best = max( $best, $value * ( $w[ $key ] ?? 100 ) / 100 );
		}
		return (int) round( $best );
	}

	/**
	 * Search.
	 *
	 * @return array Same shape as the SearchJetEngine search reply (results, total, limit, offset, ...).
	 */
	public static function search( $q, $limit = 10, $offset = 0, $language = '' ): array {
		$started = microtime( true );
		$phrase  = self::normalize_query( $q );
		$limit   = max( 1, min( 20, (int) $limit ) );
		$offset  = max( 0, (int) $offset );
		$reply   = array(
			'results'          => array(),
			'total'            => 0,
			'limit'            => $limit,
			'offset'           => $offset,
			'query'            => $phrase,
			'mode'             => 'wordpress',
			'search_id'        => null,
			'processingTimeMS' => 0,
		);

		$min = (int) apply_filters( 'searchjet_local_min_chars', max( 1, min( 5, (int) get_option( 'searchjet_min_chars', self::MIN_CHARS ) ) ) );
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $phrase, 'UTF-8' ) : strlen( $phrase );
		if ( $len < $min ) {
			return $reply;
		}

		// The phrase as typed, then versions with the owner's synonyms put in (2.6.0). Each is looked up; an item found
		// by any of them is kept, and ranked by its best match.
		$variants = Synonyms::variants( $phrase );
		$weights  = Weights::get();
		$indexed  = false;
		$found    = array();
		foreach ( $variants as $n => $variant ) {
			$one = LocalIndex::candidates( $variant, $language ); // the index table when it is ready and can answer
			if ( null !== $one ) {
				$indexed = true;
			} elseif ( $indexed ) {
				continue; // the index answered the first lookup but not this one: keep what we have
			} else {
				$one = self::candidates( $variant ); // id => by_term (bool): WordPress's own lookups
			}
			foreach ( $one as $id => $info ) {
				if ( ! isset( $found[ $id ] ) ) {
					$found[ $id ] = array( 'info' => $info, 'by_term' => is_array( $info ) ? $info['by_term'] : (bool) $info );
				} elseif ( is_array( $info ) ? $info['by_term'] : (bool) $info ) {
					$found[ $id ]['by_term'] = true;
				}
			}
		}

		$rows = array();
		foreach ( $found as $id => $entry ) {
			$info = $entry['info'];
			if ( $indexed ) {
				// The index row already holds the title and SKU: score without loading the post.
				$title = $info['title'];
				$sku   = $info['sku'];
				$post  = null;
			} else {
				$post = get_post( $id );
				if ( ! self::visible( $post ) ) {
					continue;
				}
				if ( '' !== $language && IndexHelper::post_language( $post ) !== $language ) {
					continue; // multilingual site: only the visitor's language
				}
				$title = html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$sku   = (string) get_post_meta( $post->ID, '_sku', true );
			}

			// Best match over the phrase and its synonym versions; a synonym match counts a little less.
			$parts = array( 0, 0, 0, 0 );
			foreach ( $variants as $n => $variant ) {
				$vp = self::score_parts( $title, $sku, $variant, $entry['by_term'] );
				foreach ( $vp as $k => $value ) {
					$parts[ $k ] = max( $parts[ $k ], $n ? $value * 0.95 : $value );
				}
			}
			$score = self::combine( $parts, $weights );

			// Two letters match the middle of many words in descriptions ("ab" in "fabric"): for very short
			// phrases only keep items whose title, SKU or category matched.
			if ( $len < 3 && $parts[0] <= 0 && $parts[1] <= 0 && $parts[2] <= 0 ) {
				continue;
			}
			$row = array( 'id' => $id, 'score' => $score, 'len' => strlen( $title ), 'date' => $indexed ? $id : strtotime( (string) $post->post_date_gmt ) );
			if ( ! $indexed ) {
				$row['post'] = $post;
			}
			$rows[] = $row;
		}

		usort(
			$rows,
			static function ( $a, $b ) {
				return array( $b['score'], $a['len'], $b['date'] ) <=> array( $a['score'], $b['len'], $a['date'] );
			}
		);

		$page    = array();
		$dropped = 0;
		if ( $indexed ) {
			// Check the security line only for what is shown (a few items), not for every candidate.
			_prime_post_caches( array_slice( wp_list_pluck( $rows, 'id' ), 0, $offset + $limit + 10 ), true, true );
			$seen = 0;
			foreach ( $rows as $row ) {
				if ( count( $page ) >= $limit ) {
					break;
				}
				$post = get_post( $row['id'] );
				if ( ! self::visible( $post ) ) {
					++$dropped; // hidden since the index row was written (catalog visibility, stock, status)
					continue;
				}
				if ( $seen++ < $offset ) {
					continue;
				}
				$page[] = $post;
			}
		} else {
			foreach ( array_slice( $rows, $offset, $limit ) as $row ) {
				$page[] = $row['post'];
			}
		}

		$reply['total'] = count( $rows ) - $dropped;
		foreach ( $page as $post ) {
			$doc = DocumentBuilder::build( $post );
			if ( ! $doc ) {
				continue;
			}
			unset( $doc['content'] ); // not needed to show a result; keeps the reply small
			$reply['results'][] = $doc;
		}
		if ( 0 === $offset ) {
			$reply['suggestions'] = Suggest::for_query( $phrase );
		}
		$reply['processingTimeMS'] = (int) round( ( microtime( true ) - $started ) * 1000 );
		return $reply;
	}

	/** Item IDs that may match, by the cheapest lookups WordPress offers. id => found through a category/tag name only. */
	private static function candidates( $phrase ): array {
		$types = IndexScope::post_types();
		$ids   = array();

		if ( in_array( 'product', $types, true ) && class_exists( 'WC_Data_Store' ) ) {
			try {
				$store = \WC_Data_Store::load( 'product' );
				$found = $store->search_products( $phrase, '', true, false, self::CANDIDATES );
				foreach ( (array) $found as $pid ) {
					$pid = (int) $pid;
					if ( 'product_variation' === get_post_type( $pid ) ) {
						$pid = (int) wp_get_post_parent_id( $pid ); // a variation SKU finds its product
					}
					if ( $pid ) {
						$ids[ $pid ] = false;
					}
				}
			} catch ( \Throwable $e ) {
				// A WooCommerce lookup that fails must not break search for posts and pages.
				unset( $e );
			}
		}

		$others = array_values( array_diff( $types, array( 'product', 'product_variation' ) ) );
		if ( $others ) {
			$q = new \WP_Query(
				array(
					'post_type'           => $others,
					'post_status'         => 'publish',
					's'                   => $phrase,
					'has_password'        => false,
					'posts_per_page'      => self::CANDIDATES,
					'fields'              => 'ids',
					'no_found_rows'       => true,
					'ignore_sticky_posts' => true,
				)
			);
			foreach ( (array) $q->posts as $pid ) {
				$ids[ (int) $pid ] = false;
			}
		}

		// Extra fields the owner chose (2.11.0): items whose chosen custom fields contain the phrase. Counts like a category match.
		$extra_keys = ExtraFields::keys();
		if ( $extra_keys && $types && strlen( $phrase ) >= 2 ) {
			$meta = array( 'relation' => 'OR' );
			foreach ( $extra_keys as $key ) {
				$meta[] = array( 'key' => $key, 'value' => $phrase, 'compare' => 'LIKE' );
			}
			$q = new \WP_Query(
				array(
					'post_type'           => array_values( array_diff( $types, array( 'product_variation' ) ) ),
					'post_status'         => 'publish',
					'has_password'        => false,
					'posts_per_page'      => self::CANDIDATES,
					'fields'              => 'ids',
					'no_found_rows'       => true,
					'ignore_sticky_posts' => true,
					'meta_query'          => $meta, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				)
			);
			foreach ( (array) $q->posts as $pid ) {
				if ( ! isset( $ids[ (int) $pid ] ) ) {
					$ids[ (int) $pid ] = true;
				}
			}
		}

		// A category or tag named like the phrase brings in its items (searching "shoes" finds the Shoes category).
		if ( strlen( $phrase ) >= 3 && $types ) {
			// Every public taxonomy of the searched types, so a custom one ("Brand", "Collection") finds its items too.
				$taxes = array();
				foreach ( $types as $type ) {
					foreach ( get_object_taxonomies( $type, 'objects' ) as $tax ) {
						if ( ! empty( $tax->public ) || 0 === strpos( $tax->name, 'pa_' ) ) {
							$taxes[ $tax->name ] = $tax->name;
						}
					}
				}
				$taxes = array_values( $taxes );
			if ( $taxes ) {
				$terms = get_terms(
					array(
						'taxonomy'   => $taxes,
						'name__like' => $phrase,
						'number'     => 3,
						'hide_empty' => true,
						'fields'     => 'all',
					)
				);
				if ( is_array( $terms ) ) {
					foreach ( $terms as $term ) {
						$q = new \WP_Query(
							array(
								'post_type'           => $types,
								'post_status'         => 'publish',
								'has_password'        => false,
								'posts_per_page'      => 20,
								'fields'              => 'ids',
								'no_found_rows'       => true,
								'ignore_sticky_posts' => true,
								'tax_query'           => array( array( 'taxonomy' => $term->taxonomy, 'field' => 'term_id', 'terms' => (int) $term->term_id ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
							)
						);
						foreach ( (array) $q->posts as $pid ) {
							if ( ! isset( $ids[ (int) $pid ] ) ) {
								$ids[ (int) $pid ] = true;
							}
						}
					}
				}
			}
		}

		return array_slice( $ids, 0, self::CANDIDATES * 2, true );
	}

	/** The security line: only what any visitor may already see on the site. */
	public static function visible( $post ): bool {
		if ( ! ( $post instanceof \WP_Post ) || 'publish' !== $post->post_status ) {
			return false;
		}
		if ( '' !== (string) $post->post_password || ! IndexScope::allows( $post ) ) {
			return false;
		}
		if ( 'product' === $post->post_type && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $post->ID );
			if ( ! $product ) {
				return false;
			}
			if ( ! in_array( $product->get_catalog_visibility(), array( 'visible', 'search' ), true ) ) {
				return false;
			}
			if ( 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) && ! $product->is_in_stock() ) {
				return false;
			}
		}
		return true;
	}
}
