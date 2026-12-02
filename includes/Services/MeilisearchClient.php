<?php
/**
 * MeilisearchClient class for SearchJet plugin.
 *
 * @package SearchJet
 * @since 1.3.3
 */

namespace SearchJet\Services;

/**
 * NOTE: This class now supports user-defined Meilisearch host URLs.
 * Users can configure their own Meilisearch host and API key from the plugin settings page.
 * Later phases will add an option for users to choose between their own host or a SearchJet-hosted API.
 *
 * This client assumes the index already exists on the Meilisearch server.
 * Index creation is managed exclusively by the SearchJet SaaS backend.
 */
class MeilisearchClient {
	/**
	 * API key for authentication.
	 *
	 * @var string
	 */
	private $api_key;

	/**
	 * Host URL for API requests.
	 *
	 * @var string
	 */
	private $host_url;

	/**
	 * Initialize the SaaSClient with API credentials from WordPress options.
	 */
	public function __construct() {
		$this->api_key  = get_option( 'searchjet_hosted_api_key' );
		$this->host_url = rtrim( SEARCHJET_API_BASE_URL, '/' ) . '/api';

		// Validate API key on construction.
		if ( empty( $this->api_key ) ) {
			error_log( '[SearchJet] Warning: API key is not configured. All API operations will fail.' );
		}
	}

	/**
	 * Check if the client is properly configured.
	 *
	 * @return bool True if configured, false otherwise.
	 */
	private function is_configured() {
		return ! empty( $this->api_key );
	}

	/**
	 * Send a single post to the SearchJet indexing API.
	 *
	 * @param \WP_Post $post The WordPress post object to index.
	 * @return array Response array with success status and message.
	 */
	public function index_post( $post ) {
		if ( ! $this->is_configured() ) {
			return array(
				'success' => false,
				'message' => 'API key not configured',
			);
		}

		// Same document as a full reindex (thumbnail, stock_status, currency, prices).
		$payload = DocumentBuilder::build( $post );
		if ( empty( $payload ) ) {
			return array(
				'success' => false,
				'message' => 'Post title is empty',
			);
		}

		$url = $this->host_url . '/v1/index/bulk';

		$response = wp_remote_post(
			$url,
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $this->api_key,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( array( 'documents' => array( $payload ) ) ),
				'timeout' => 15,
			)
		);

		if ( is_wp_error( $response ) ) {
			$error_msg = sanitize_text_field( $response->get_error_message() );
			error_log( '[SearchJet] wp_remote_post error during indexPost: ' . $error_msg );
			return array(
				'success' => false,
				'message' => 'Request failed: ' . $error_msg,
				'code'    => 0,
			);
		} else {
			$http_code = wp_remote_retrieve_response_code( $response );
			if ( $http_code < 200 || $http_code >= 300 ) {
				$response_body = sanitize_text_field( wp_remote_retrieve_body( $response ) );
				error_log( '[SearchJet] Unexpected HTTP code ' . $http_code . ' during indexPost: ' . $response_body );
				return self::failure( $response, $http_code );
			}
		}

		return array(
			'success' => true,
			'message' => 'Post indexed successfully',
		);
	}

	/**
	 * Result for a request the API turned away: status code, Retry-After, and whether it was the plan's document
	 * limit (also a 429, with a "quota" body) rather than a rate limit, which is not worth retrying.
	 *
	 * @since 2.2.1
	 * @param array|\WP_Error $response  Response.
	 * @param int             $http_code Status code.
	 * @return array
	 */
	private static function failure( $response, $http_code ) {
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		return array(
			'success'        => false,
			'message'        => 'HTTP error ' . $http_code,
			'code'           => (int) $http_code,
			'retry_after'    => (int) wp_remote_retrieve_header( $response, 'retry-after' ),
			'quota_exceeded' => is_array( $data ) && isset( $data['quota'] ),
		);
	}

	/**
	 * Index several posts in one request (POST /v1/index/bulk), with the same documents as index_post().
	 * Used when one request changes many posts (bulk edit, import). Unlike bulk_index_posts() it reports the
	 * status code, so failures can be retried.
	 *
	 * @since 2.2.1
	 * @param \WP_Post[] $posts Posts.
	 * @return array Response array: success, message, and on failure code (0 = no answer), retry_after, quota_exceeded.
	 */
	public function index_posts( array $posts ) {
		if ( ! $this->is_configured() ) {
			return array(
				'success' => false,
				'message' => 'API key not configured',
			);
		}

		$documents = array_values( array_filter( array_map( array( DocumentBuilder::class, 'build' ), $posts ) ) );
		if ( empty( $documents ) ) {
			return array(
				'success' => true,
				'message' => 'Nothing to index',
			);
		}

		$response = wp_remote_post(
			$this->host_url . '/v1/index/bulk',
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $this->api_key,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( array( 'documents' => $documents ) ),
				'timeout' => 30,
			)
		);

		if ( is_wp_error( $response ) ) {
			error_log( '[SearchJet] wp_remote_post error during indexPosts: ' . sanitize_text_field( $response->get_error_message() ) );
			return array(
				'success' => false,
				'message' => 'Request failed',
				'code'    => 0,
			);
		}

		$http_code = wp_remote_retrieve_response_code( $response );
		if ( $http_code < 200 || $http_code >= 300 ) {
			error_log( '[SearchJet] Unexpected HTTP code ' . $http_code . ' during indexPosts' );
			return self::failure( $response, $http_code );
		}

		return array(
			'success' => true,
			'message' => 'Posts indexed successfully',
		);
	}

	/**
	 * Remove several posts from the SearchJet index in one request (POST /v1/index/delete-batch).
	 * Used when one admin action trashes or deletes many posts, so a bulk action makes one call, not hundreds.
	 *
	 * @since 2.2.1
	 * @param int[] $post_ids Post IDs.
	 * @return array Response array: success, message, and on failure code (0 = no answer) and retry_after.
	 */
	public function delete_posts( array $post_ids ) {
		if ( ! $this->is_configured() ) {
			return array(
				'success' => false,
				'message' => 'API key not configured',
			);
		}

		$ids = array_values(
			array_map(
				function ( $id ) {
					return 'post-' . (int) $id;
				},
				$post_ids
			)
		);

		$response = wp_remote_post(
			$this->host_url . '/v1/index/delete-batch',
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $this->api_key,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( array( 'ids' => $ids ) ),
				'timeout' => 15,
			)
		);

		if ( is_wp_error( $response ) ) {
			error_log( '[SearchJet] wp_remote_post error during deletePosts: ' . sanitize_text_field( $response->get_error_message() ) );
			return array(
				'success' => false,
				'message' => 'Request failed',
				'code'    => 0,
			);
		}

		$http_code = wp_remote_retrieve_response_code( $response );
		if ( $http_code < 200 || $http_code >= 300 ) {
			error_log( '[SearchJet] Unexpected HTTP code ' . $http_code . ' during deletePosts' );
			return self::failure( $response, $http_code );
		}

		return array(
			'success' => true,
			'message' => 'Posts deleted successfully',
		);
	}

	/**
	 * Request deletion of a post from the SearchJet index.
	 *
	 * @param int $post_id The ID of the post to delete.
	 * @return array Response array with success status and message.
	 */
	public function delete_post( $post_id ) {
		if ( ! $this->is_configured() ) {
			return array(
				'success' => false,
				'message' => 'API key not configured',
			);
		}

		$url = $this->host_url . '/v1/index/delete';

		$response = wp_remote_request(
			$url,
			array(
				'method'  => 'DELETE',
				'headers' => array(
					'Authorization' => 'Bearer ' . $this->api_key,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'id' => 'post-' . $post_id,
					)
				),
				'timeout' => 10,
			)
		);

		if ( is_wp_error( $response ) ) {
			$error_msg = sanitize_text_field( $response->get_error_message() );
			error_log( '[SearchJet] wp_remote_request error during deletePost: ' . $error_msg );
			return array(
				'success' => false,
				'message' => 'Request failed: ' . $error_msg,
				'code'    => 0,
			);
		} else {
			$http_code = wp_remote_retrieve_response_code( $response );
			if ( $http_code < 200 || $http_code >= 300 ) {
				$response_body = sanitize_text_field( wp_remote_retrieve_body( $response ) );
				error_log( '[SearchJet] Unexpected HTTP code ' . $http_code . ' during deletePost: ' . $response_body );
				return array(
					'success'     => false,
					'message'     => 'HTTP error ' . $http_code,
					'code'        => (int) $http_code,
					'retry_after' => (int) wp_remote_retrieve_header( $response, 'retry-after' ),
				);
			}
		}

		return array(
			'success' => true,
			'message' => 'Post deleted successfully',
		);
	}

	/**
	 * Send multiple posts in bulk to the SearchJet indexing API.
	 *
	 * @param array $posts        An array of WordPress post objects.
	 * @param bool  $full_reindex Whether this is a full reindex operation.
	 * @return array Response array with count, message and optional error info.
	 */
	/**
	 * Tell the service a full reindex reached the end, so it can remove pages that were not sent again.
	 *
	 * Call it only after every batch was sent. Never call it for a run that stopped early (time limit, error): the service
	 * then leaves the index as it was and lets the run expire. Failure here is harmless (an older service has no such
	 * route), so it never throws and never changes the result of the reindex.
	 *
	 * @param string $reindex_id The id sent with every batch of the run.
	 * @return bool True when the service accepted it.
	 */
	public function complete_reindex( $reindex_id ) {
		if ( ! $this->is_configured() || ! is_string( $reindex_id ) || '' === $reindex_id ) {
			return false;
		}
		$response = wp_remote_post(
			$this->host_url . '/v1/index/reindex/complete',
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $this->api_key,
					'Content-Type'  => 'application/json',
					'Accept'        => 'application/json',
				),
				'body'    => wp_json_encode( array( 'reindex_id' => $reindex_id ) ),
				'timeout' => 15,
			)
		);
		if ( is_wp_error( $response ) ) {
			error_log( '[SearchJet] reindex complete not sent: ' . $response->get_error_message() );
			return false;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			error_log( '[SearchJet] reindex complete answered HTTP ' . $code . '; the service will finish the run by itself.' );
			return false;
		}
		return true;
	}

	public function bulk_index_posts( array $posts, $full_reindex = false, $reindex_id = '' ) {
		if ( ! $this->is_configured() ) {
			return array(
				'count'   => 0,
				'message' => 'API key not configured',
				'error'   => 'configuration_error',
			);
		}

		// Build payload. Supports two input shapes:
		// 1) Array of prebuilt associative arrays (from reindexBatch) → pass through.
		// 2) Array of WP_Post objects → DocumentBuilder::build() (same fields as a full reindex).
		$payload = array_map(
			function( $post ) {
				// Case 1: prebuilt doc (already contains Woo fields, images, etc.).
				if ( is_array( $post ) ) {
					// Ensure mandatory keys exist.
					if ( ! isset( $post['id'] ) || ! isset( $post['title'] ) ) {
						return null;
					}
					return $post;
				}

				// Case 2: WP_Post: build the same document as every other index path.
				if ( ! ( $post instanceof \WP_Post ) ) {
					return null;
				}
				return DocumentBuilder::build( $post );
			},
			$posts
		);

		$payload = array_filter( $payload );

		$url = $this->host_url . '/v1/index/bulk';

		$body = array(
			'documents' => array_values( $payload ),
		);

		if ( $full_reindex ) {
			$body['full_reindex'] = true;
		}
		// Since 2.9.1: one id for EVERY batch of one full reindex (the first batch also has full_reindex), so the service
		// knows which pages belong to the run and tidies up only when told the run finished. A batch that is not part of a
		// run passes no id and sends none. (2.9.1 sent it on the first batch only; fixed in 2.9.2.)
		if ( is_string( $reindex_id ) && '' !== $reindex_id ) {
			$body['reindex_id'] = $reindex_id;
		}

		$request_header = array(
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->api_key,
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
			),
			'body'    => wp_json_encode( $body ),
			'timeout' => 60,
		);

		$response = wp_remote_post(
			$url,
			array_merge(
				$request_header,
				array(
					'redirection'  => 5,
					'httpversion'  => '1.1',
				)
			)
		);

		$response_body = wp_remote_retrieve_body( $response );
		$data          = json_decode( $response_body, true );

		if ( is_wp_error( $response ) ) {
			return array(
				'count'   => 0,
				'message' => 'Indexing failed: ' . $response->get_error_message(),
				'error'   => 'request_error',
			);
		}

		$http_code = wp_remote_retrieve_response_code( $response );

		// A 429 without a quota block (and not the daily reindex limit) is "slow down", not "you are over your plan":
		// say so and pass on how long to wait, so a reindex can pause and carry on (since 2.10.0).
		if ( 429 === $http_code && ! isset( $data['quota'] ) && ( ! is_array( $data ) || ! isset( $data['error'] ) || 'reindex_limit' !== $data['error'] ) ) {
			$wait = (int) wp_remote_retrieve_header( $response, 'retry-after' );
			return array(
				'count'       => 0,
				'message'     => 'SearchJet is busy. Waiting a moment before sending more.',
				'error'       => 'rate_limited',
				'http_code'   => 429,
				'retry_after' => max( 0, min( 900, $wait ) ),
			);
		}

		// Handle quota exceeded error (429).
		if ( 429 === $http_code ) {
			$error_message = isset( $data['message'] ) ? $data['message'] : 'Document limit exceeded.';
			$quota_info    = '';

			if ( isset( $data['quota'] ) ) {
				$quota      = $data['quota'];
				$quota_info = sprintf(
					' Your plan allows %d documents. Current: %d, Requested: %d, Available: %d.',
					isset( $quota['limit'] ) ? $quota['limit'] : 0,
					isset( $quota['current'] ) ? $quota['current'] : 0,
					isset( $quota['requested'] ) ? $quota['requested'] : 0,
					isset( $quota['available'] ) ? $quota['available'] : 0
				);
			}

			return array(
				'count'       => 0,
				'message'     => $error_message . $quota_info,
				'error'       => 'quota_exceeded',
				'quota'       => isset( $data['quota'] ) ? $data['quota'] : null,
				'upgrade_url' => isset( $data['upgrade_url'] ) ? $data['upgrade_url'] : null,
			);
		}

		if ( $http_code < 200 || $http_code >= 300 ) {
			$error_body = isset( $data['message'] ) ? $data['message'] : wp_remote_retrieve_body( $response );
			error_log( '[SearchJet] bulk_index_posts HTTP ' . $http_code . ' response: ' . substr( $error_body, 0, 500 ) );

			if ( 500 === $http_code ) {
				// Show SearchJet's own reason when it sends one (for example "Reindex failed, so the live index
				// was left as it was: ..."), otherwise the generic text.
				$reason     = ( is_array( $data ) && isset( $data['message'] ) && is_string( $data['message'] ) ) ? sanitize_text_field( $data['message'] ) : '';
				$error_body = '' !== $reason
					? 'SearchJet could not finish indexing: ' . $reason . ' Please try again in a few minutes. If the problem persists, contact SearchJet support.'
					: 'The SearchJet server returned a 500 error. This is a temporary server issue. Please try again in a few minutes. If the problem persists, contact SearchJet support.';
			} elseif ( 401 === $http_code || 403 === $http_code ) {
				$error_body = 'Authentication failed. Your API key may be invalid or expired. Please check your API key in the Connection tab.';
			} elseif ( 404 === $http_code ) {
				$error_body = 'API endpoint not found. The SearchJet service may be undergoing maintenance.';
			}

			return array(
				'count'     => 0,
				'message'   => $error_body,
				'error'     => 'http_error',
				'http_code' => (int) $http_code,
			);
		}

		return array(
			'count'       => count( $payload ),
			'message'     => isset( $data['message'] ) ? $data['message'] : 'Indexed ' . count( $payload ) . ' documents.',
			'was_cleared' => isset( $data['was_cleared'] ) ? $data['was_cleared'] : false,
		);
	}

	/**
	 * Get the count of documents in the index.
	 *
	 * @return array Response with document count or error message.
	 */
	public function count_documents() {
		if ( ! $this->is_configured() ) {
			return array(
				'success' => false,
				'message' => 'API key not configured',
			);
		}

		$url = $this->host_url . '/v1/index/count';

		$response = wp_remote_get(
			$url,
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $this->api_key,
					'Content-Type'  => 'application/json',
				),
				'timeout' => 10,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'message' => 'Request failed: ' . $response->get_error_message(),
			);
		}

		$http_code     = wp_remote_retrieve_response_code( $response );
		$response_body = wp_remote_retrieve_body( $response );
		$data          = json_decode( $response_body, true );

		if ( $http_code < 200 || $http_code >= 300 ) {
			return array(
				'success' => false,
				'message' => 'Error: ' . ( isset( $data['message'] ) ? $data['message'] : $response_body ),
			);
		}

		return array(
			'success' => true,
			'count'   => isset( $data['count'] ) ? $data['count'] : 0,
			'message' => isset( $data['message'] ) ? $data['message'] : 'Document count retrieved successfully.',
		);
	}
}
