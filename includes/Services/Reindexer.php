<?php
/**
 * Reindexer class for SearchJet plugin.
 *
 * @package SearchJet
 * @since 1.3.3
 */

namespace SearchJet\Services;

use SearchJet\Services\MeilisearchClient;

/**
 * Handles reindexing of WordPress content for SearchJet.
 */
class Reindexer {

	/**
	 * MeilisearchClient instance.
	 *
	 * @var MeilisearchClient
	 */
	protected $client;

	/**
	 * Constructs a Reindexer object with a MeilisearchClient instance.
	 */
	public function __construct() {
		$this->client = new MeilisearchClient();
	}

	/**
	 * Reindex a batch of posts.
	 *
	 * @param int  $offset       Starting offset for the query.
	 * @param int  $limit        Number of posts to process.
	 * @param bool $full_reindex Whether this is a full reindex operation.
	 * @param string $reindex_id  Id shared by every batch of one full reindex (since 2.9.1).
	 * @return array|false Result array or false if no posts found.
	 */
	public function reindex_batch( $offset = 0, $limit = 100, $full_reindex = false, $reindex_id = '' ) {
		$exclude_sticky      = get_option( 'searchjet_exclude_sticky' );
		$include_attachments = (bool) get_option( 'searchjet_index_attachments', false );
		$post_types          = \SearchJet\Helpers\IndexScope::post_types();
		$post_statuses  = array_filter( array_map( 'trim', explode( ',', (string) get_option( 'searchjet_include_status', 'publish' ) ) ) );

		if ( empty( $post_statuses ) ) {
			$post_statuses = array( 'publish' );
		}

		$args = array(
			'post_type'      => $post_types,
			'post_status'    => apply_filters(
				'searchjet_indexable_post_statuses',
				array_values( $post_statuses )
			),
			'posts_per_page' => $limit,
			'offset'         => $offset,
			'fields'         => 'ids',
			'wpml_language'  => 'all',
			'lang'           => '', // Polylang: every language, not just the admin's current one.
			'suppress_filters' => true,
		);

		if ( $exclude_sticky ) {
			$args['post__not_in'] = get_option( 'sticky_posts' );
		}

		if ( empty( $post_types ) ) {
			return false;
		}

		$query = new \WP_Query( $args );

		$post_ids = $query->have_posts() ? $query->posts : array();

		if ( ! $query->have_posts() ) {
			wp_reset_postdata();
			return false;
		}

		wp_reset_postdata();

		$posts = array_map( 'get_post', $post_ids );

		// Password-protected posts never go to the index.
		$posts = array_filter(
			$posts,
			function( $post ) {
				return $post && ! \SearchJet\Helpers\IndexScope::is_protected( $post );
			}
		);

		$exclude_mimes = array_filter(
			array_map( 'trim', explode( ',', get_option( 'searchjet_exclude_mime_types', '' ) ) )
		);

		if ( ! empty( $exclude_mimes ) ) {
			$posts = array_filter(
				$posts,
				function( $post ) use ( $exclude_mimes ) {
					$mime_type = get_post_mime_type( $post );
					return ! $mime_type || ! in_array( $mime_type, $exclude_mimes, true );
				}
			);
		}

		if ( ! $include_attachments ) {
			$posts = array_filter(
				$posts,
				function( $post ) {
					return 'attachment' !== $post->post_type;
				}
			);
		}

		$skipped_post_ids = array();
		$documents        = array();
		foreach ( $posts as $post ) {
			$doc = DocumentBuilder::build( $post );
			if ( null === $doc ) {
				$skipped_post_ids[] = $post->ID;
				continue;
			}
			$documents[] = $doc;
		}

		$documents = array_values( array_filter( $documents ) );

		$result = $this->client->bulk_index_posts( $documents, $full_reindex, $reindex_id );

		$return = array(
			'count'   => isset( $result['count'] ) ? $result['count'] : count( $documents ),
			'message' => isset( $result['message'] ) ? $result['message'] : null,
		);

		if ( isset( $result['error'] ) ) {
			$return['error'] = $result['error'];
		}
		foreach ( array( 'http_code', 'retry_after' ) as $key ) {
			if ( isset( $result[ $key ] ) ) {
				$return[ $key ] = $result[ $key ];
			}
		}
		if ( isset( $result['quota'] ) ) {
			$return['quota'] = $result['quota'];
		}
		if ( isset( $result['upgrade_url'] ) ) {
			$return['upgrade_url'] = $result['upgrade_url'];
		}

		$return['scanned'] = count( $post_ids );

		return $return;
	}

	/**
	 * How many items a full reindex would send (same scope as reindex_batch), for progress ("1,200 of 1,968").
	 *
	 * @return int
	 */
	public function count_indexable() {
		$post_types    = \SearchJet\Helpers\IndexScope::post_types();
		$post_statuses = array_filter( array_map( 'trim', explode( ',', (string) get_option( 'searchjet_include_status', 'publish' ) ) ) );
		if ( empty( $post_types ) ) {
			return 0;
		}
		if ( empty( $post_statuses ) ) {
			$post_statuses = array( 'publish' );
		}
		$args = array(
			'post_type'        => $post_types,
			'post_status'      => apply_filters( 'searchjet_indexable_post_statuses', array_values( $post_statuses ) ),
			'posts_per_page'   => 1,
			'fields'           => 'ids',
			'wpml_language'    => 'all',
			'lang'             => '',
			'suppress_filters' => true,
		);
		if ( get_option( 'searchjet_exclude_sticky' ) ) {
			$args['post__not_in'] = get_option( 'sticky_posts' );
		}
		$query = new \WP_Query( $args );
		return (int) $query->found_posts;
	}

	/** Tell the service a run reached its end (see MeilisearchClient::complete_reindex). */
	public function complete_run( $reindex_id ) {
		return $this->client->complete_reindex( $reindex_id );
	}

	/**
	 * Reindex all posts in batches.
	 *
	 * @return array Result array with total indexed count and message.
	 */
	public function reindex_all() {
		$max_execution_time = @ini_get( 'max_execution_time' );

		$offset = 0;
		$limit  = 100;
		$total  = 0;
		$start_time = time();
		// One id for the whole run (since 2.9.1): sent with every batch and, once the last batch is in, told to the service.
		$reindex_id = wp_generate_uuid4();

		do {
			if ( $max_execution_time > 0 && ( time() - $start_time ) > ( $max_execution_time * 0.8 ) ) {
				return array(
					'total_indexed' => $total,
					'message'       => sprintf( 'Partial reindex: %d documents indexed so far. Some content may not have been processed due to time limits.', $total ),
					'partial'       => true,
				);
			}

			$full_reindex = ( 0 === $offset );
			$result       = $this->reindex_batch( $offset, $limit, $full_reindex, $reindex_id );
			$count        = is_array( $result ) ? ( isset( $result['count'] ) ? $result['count'] : 0 ) : 0;
			$scanned      = is_array( $result ) ? ( isset( $result['scanned'] ) ? $result['scanned'] : 0 ) : 0;

			if ( is_array( $result ) && isset( $result['error'] ) ) {
				return array_merge(
					$result,
					array(
						'total_indexed' => $total,
					)
				);
			}

			$offset      += $limit;
			$total       += $count;
		} while ( $scanned > 0 );

		if ( 0 === $total ) {
			return array(
				'total_indexed' => 0,
				'message'       => 'No indexable content was found. Check the Exclusions tab post type and status settings.',
				'error'         => 'no_indexable_content',
			);
		}

		// Every page was sent: tell the service so it can tidy up. A run that stopped early (time limit, error) returned
		// above without this, so the service leaves the index as it was.
		$this->client->complete_reindex( $reindex_id );

		return array(
			'total_indexed' => $total,
			'message'       => sprintf( 'Reindexing completed. %d documents were sent to SearchJet.', $total ),
		);
	}

	/**
	 * Clean text by removing HTML tags and trimming whitespace.
	 *
	 * @param string $text Text to clean.
	 * @return string Cleaned text.
	 */
	protected function clean_text( $text ) {
		return trim( strip_tags( $text ) );
	}
}
