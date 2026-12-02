<?php
/**
 * Builds the search document for one post.
 *
 * @package SearchJet
 * @since 2.0.9
 */

namespace SearchJet\Services;

/**
 * The one place that turns a WP_Post into the document sent to SearchJet.
 *
 * Every indexing path uses it (save_post, "Index Your Content", Bulk Re-Index, batch re-index),
 * so a product edited in the admin gets the same fields as a full reindex: thumbnail, stock_status,
 * currency, regular_price and sale_price. Before 2.0.9 the save path sent `image`/`stock` and no
 * currency, so an edited product lost its photo, stock chip and currency symbol in the results.
 */
class DocumentBuilder {

	/**
	 * Build the document for a post.
	 *
	 * Scope rules (post type, status, password, exclusions) are not checked here; callers do that.
	 *
	 * @param \WP_Post $post Post object.
	 * @return array|null Document, or null when the post has no title (nothing to show in results).
	 */
	public static function build( $post ) {
		if ( ! ( $post instanceof \WP_Post ) ) {
			return null;
		}

		$title   = self::clean_text( $post->post_title );
		$content = self::clean_text( $post->post_content );

		if ( '' === $title ) {
			return null;
		}

		$type      = $post->post_type ? $post->post_type : 'page';
		$language  = self::detect_language( $post );
		$permalink = self::permalink( $post );
		$author    = get_the_author_meta( 'display_name', (int) $post->post_author );
		$date_iso  = get_post_time( 'c', true, $post );

		$image     = get_the_post_thumbnail_url( $post, 'full' );
		$thumbnail = get_the_post_thumbnail_url( $post, 'thumbnail' );

		$raw_excerpt = get_the_excerpt( $post );
		$excerpt     = $raw_excerpt ? wp_strip_all_tags( $raw_excerpt ) : wp_trim_words( $content, 30 );

		$doc = array(
			'id'        => 'post-' . $post->ID,
			'type'      => $type,
			'title'     => $title,
			'content'   => $content,
			'url'       => $permalink ? $permalink : '',
			'excerpt'   => $excerpt ? $excerpt : '',
			'author'    => $author ? $author : '',
			'date'      => $date_iso ? $date_iso : '',
			'image'     => $image ? $image : '',
			'thumbnail' => $thumbnail ? $thumbnail : '',
			'language'  => $language,
		);

		if ( 'product' === $type ) {
			$cat_tax = 'product_cat';
			$tag_tax = 'product_tag';
		} else {
			$cat_tax = 'category';
			$tag_tax = 'post_tag';
		}

		$cats = wp_get_post_terms( $post->ID, $cat_tax, array( 'fields' => 'names' ) );
		$tags = wp_get_post_terms( $post->ID, $tag_tax, array( 'fields' => 'names' ) );

		if ( ! is_wp_error( $cats ) && ! empty( $cats ) ) {
			$doc['categories'] = array_values( array_unique( array_filter( $cats ) ) );
		}
		if ( ! is_wp_error( $tags ) && ! empty( $tags ) ) {
			$doc['tags'] = array_values( array_unique( array_filter( $tags ) ) );
		}

		if ( 'product' === $type && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $post->ID );
			if ( $product ) {
				$doc = self::add_product_fields( $doc, $product );
			}
		}

		/**
		 * Filter the document sent to SearchJet for one post.
		 *
		 * @param array    $doc  Document.
		 * @param \WP_Post $post Post.
		 */
		return apply_filters( 'searchjet_index_document', $doc, $post );
	}

	/**
	 * WooCommerce fields: SKU, prices, currency, stock status, product image fallback.
	 *
	 * @param array       $doc     Document so far.
	 * @param \WC_Product $product Product.
	 * @return array
	 */
	private static function add_product_fields( array $doc, $product ) {
		$sku = (string) $product->get_sku();
		if ( '' !== $sku ) {
			$doc['sku'] = $sku;
		}

		$regular = $product->get_regular_price();
		$sale    = $product->get_sale_price();
		$active  = $product->get_price();

		if ( is_numeric( $active ) ) {
			$doc['price'] = (float) $active;
		}
		if ( is_numeric( $regular ) ) {
			$doc['regular_price'] = (float) $regular;
		}
		if ( is_numeric( $sale ) ) {
			$doc['sale_price'] = (float) $sale;
		}

		if ( method_exists( $product, 'get_review_count' ) && (int) $product->get_review_count() > 0 ) {
			$doc['rating']       = number_format( (float) $product->get_average_rating(), 1, '.', '' );
			$doc['rating_count'] = (int) $product->get_review_count();
		}

		if ( function_exists( 'get_woocommerce_currency' ) ) {
			$doc['currency'] = (string) get_woocommerce_currency();
		}
		if ( method_exists( $product, 'get_stock_status' ) ) {
			$doc['stock_status'] = (string) $product->get_stock_status();
		}

		$doc = self::add_attribute_fields( $doc, $product );
		$doc = self::add_variation_skus( $doc, $product );

		if ( empty( $doc['image'] ) ) {
			$prod_img_id = $product->get_image_id();
			if ( $prod_img_id ) {
				$full  = wp_get_attachment_image_url( $prod_img_id, 'full' );
				$thumb = wp_get_attachment_image_url( $prod_img_id, 'thumbnail' );

				$doc['image']     = $full ? $full : '';
				$doc['thumbnail'] = $thumb ? $thumb : $doc['thumbnail'];
			}
		}

		return $doc;
	}

	/**
	 * WooCommerce attributes (since 2.2.3): global ones (pa_color, pa_size, ...) and custom ones set on the product.
	 *
	 * Two fields, both left out when the product has no attributes:
	 * - `attribute_terms`: one "Label Value" string per value ("Size 10", "Color Red"), so a search for
	 *   "nike size 10" or "red t-shirt" matches the label and the value next to each other.
	 * - `product_attributes`: { "size": ["10", "11"], "color": ["Red"] }, keyed by the attribute slug
	 *   (global attributes without the "pa_" prefix), for filters and facets on indexes that allow them.
	 *
	 * Attributes that are neither visible on the product page nor used for variations are left out: they are
	 * often internal (supplier codes and the like). A variable product's attribute values cover all its
	 * variations; the variations themselves are not indexed.
	 *
	 * @param array       $doc     Document so far.
	 * @param \WC_Product $product Product.
	 * @return array
	 */
	private static function add_attribute_fields( array $doc, $product ) {
		if ( ! method_exists( $product, 'get_attributes' ) ) {
			return $doc;
		}
		$attributes = $product->get_attributes();
		if ( empty( $attributes ) || ! is_array( $attributes ) ) {
			return $doc;
		}

		$by_slug = array();
		$terms   = array();

		foreach ( $attributes as $attribute ) {
			if ( ! is_object( $attribute ) || ! method_exists( $attribute, 'get_name' ) ) {
				continue;
			}
			if ( ! $attribute->get_visible() && ! $attribute->get_variation() ) {
				continue;
			}

			$name = (string) $attribute->get_name();
			if ( $attribute->is_taxonomy() ) {
				$values = function_exists( 'wc_get_product_terms' )
					? wc_get_product_terms( $product->get_id(), $name, array( 'fields' => 'names' ) )
					: array();
				$slug   = 0 === strpos( $name, 'pa_' ) ? substr( $name, 3 ) : $name;
			} else {
				$values = $attribute->get_options();
				$slug   = sanitize_title( $name );
			}
			if ( is_wp_error( $values ) || ! is_array( $values ) || '' === $slug ) {
				continue;
			}

			$label = function_exists( 'wc_attribute_label' ) ? wc_attribute_label( $name, $product ) : $name;
			$label = self::clean_value( $label );

			foreach ( array_slice( $values, 0, 100 ) as $value ) {
				$value = self::clean_value( $value );
				if ( '' === $value ) {
					continue;
				}
				$by_slug[ $slug ][] = $value;
				$terms[]            = '' !== $label ? $label . ' ' . $value : $value;
			}

			if ( count( $by_slug ) >= 50 ) {
				break;
			}
		}

		if ( $by_slug ) {
			foreach ( $by_slug as $slug => $values ) {
				$by_slug[ $slug ] = array_values( array_unique( $values ) );
			}
			$doc['product_attributes'] = $by_slug;
			$doc['attribute_terms']    = array_values( array_unique( $terms ) );
		}

		return $doc;
	}

	/**
	 * Variation SKUs of a variable product (since 2.2.4), as `variation_skus`: a search for "SHIRT-RED-M" then
	 * finds the parent product. Variations are not indexed as documents of their own (that would show duplicates
	 * and count against the plan's document limit). Only enabled variations with their own SKU (one that differs
	 * from the parent's) are listed, at most 100, so the document stays small.
	 *
	 * @param array       $doc     Document so far.
	 * @param \WC_Product $product Product.
	 * @return array
	 */
	private static function add_variation_skus( array $doc, $product ) {
		if ( ! method_exists( $product, 'is_type' ) || ! $product->is_type( 'variable' ) ) {
			return $doc;
		}
		$parent_sku = isset( $doc['sku'] ) ? (string) $doc['sku'] : '';
		$skus       = array();
		foreach ( (array) $product->get_children() as $variation_id ) {
			if ( 'publish' !== get_post_status( $variation_id ) ) {
				continue;
			}
			$sku = self::clean_value( get_post_meta( $variation_id, '_sku', true ) );
			if ( '' === $sku || $sku === $parent_sku ) {
				continue;
			}
			$skus[ $sku ] = true;
			if ( count( $skus ) >= 100 ) {
				break;
			}
		}
		if ( $skus ) {
			$doc['variation_skus'] = array_keys( $skus );
		}
		return $doc;
	}

	/**
	 * A term name or attribute value as plain text (no tags, entities decoded, at most 200 characters).
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function clean_value( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = trim( wp_strip_all_tags( html_entity_decode( (string) $value, ENT_QUOTES, 'UTF-8' ) ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 200 ) : substr( $value, 0, 200 );
	}

	/**
	 * Permalink in the post's own language when WPML is active.
	 *
	 * @param \WP_Post $post Post.
	 * @return string|false
	 */
	private static function permalink( $post ) {
		if ( function_exists( 'wpml_get_language_information' ) ) {
			$lang_info = wpml_get_language_information( null, $post->ID );
			if ( is_array( $lang_info ) && isset( $lang_info['language_code'] ) ) {
				$old_lang = apply_filters( 'wpml_current_language', null );
				do_action( 'wpml_switch_language', $lang_info['language_code'] );
				$permalink = get_permalink( $post );
				do_action( 'wpml_switch_language', $old_lang );
				return $permalink;
			}
		}
		return get_permalink( $post );
	}

	/**
	 * Language code of a post, in the same form the search box filters on.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	private static function detect_language( $post ) {
		return \SearchJet\Helpers\IndexHelper::post_language( $post );
	}

	/**
	 * Remove HTML tags and trim.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function clean_text( $text ) {
		// Titles saved with HTML entities ("EverCool&trade; Tee", "Tom &amp; Jerry") must read as the characters they stand for: the dropdown escapes everything it shows.
		return trim( html_entity_decode( strip_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}
}
