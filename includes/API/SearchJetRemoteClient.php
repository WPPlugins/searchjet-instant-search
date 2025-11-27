<?php
namespace SearchJet\API;

use const SEARCHJET_API_BASE_URL;

class SearchJetRemoteClient {

    protected static function getApiBaseUrl() {
       return rtrim(SEARCHJET_API_BASE_URL, '/') . '/api';
    }

    /**
     * Returns the API key used to authenticate requests to the SearchJet API.
     *
     * If the `searchjet_hosted_api_key` option is not set, an empty string is returned.
     *
     * @return string The API key.
     */

    protected static function getApiKey() {
        // Use the API key from the settings page.
        return get_option('searchjet_hosted_api_key', '');
    }

    /**
     * Fetches client information from the SearchJet API.
     *
     * @return array|null The client information or null if the request fails.
     */

    public static function fetchClientInfo($apiKey = null, $forceRefresh = false) {
        $apiKey = $apiKey ?? self::getApiKey();
        
        if (empty($apiKey)) {
            return null;
        }
        
        // Check cache first unless force refresh
        $cache_key = 'searchjet_client_info_' . md5($apiKey);
        if (!$forceRefresh) {
            $cached = get_transient($cache_key);
            if ($cached !== false) {
                return $cached;
            }
        }

        $url = self::getApiBaseUrl() . '/v1/client-info';
        
        $response = wp_remote_get($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
                'Cache-Control' => 'no-cache',
            ],
            'timeout' => 20,
        ]);

        if (is_wp_error($response)) {
            // Clear cache on error
            delete_transient($cache_key);
            delete_option('searchjet_client_info');
            return null;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($code !== 200) {
            // Clear cache on API error
            delete_transient($cache_key);
            delete_option('searchjet_client_info');
            return null;
        }

        $data = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
            // Clear cache on invalid data
            delete_transient($cache_key);
            delete_option('searchjet_client_info');
            return null;
        }

        // Cache for 1 minute
        set_transient($cache_key, $data, 60);
        return $data;
    }

    public static function deleteDocument($payload = []) {
        $url = self::getApiBaseUrl() . '/v1/index/delete';

        if (empty($url) || empty(self::getApiKey())) {
            //error_log('[SearchJet] Missing API base URL or API key for document deletion.');
            return null;
        }

        $response = wp_remote_request($url, [
            'method'  => 'DELETE',
            'headers' => [
                'Authorization' => 'Bearer ' . self::getApiKey(),
                'Content-Type'  => 'application/json',
                 'Accept'        => 'application/json',
            ],
            'body'    => json_encode($payload),
            'timeout' => 10,
        ]);

        if (is_wp_error($response)) {
            //error_log('[SearchJet] WP Error during document delete: ' . $response->get_error_message());
            return null;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($code !== 200) {
           // error_log("[SearchJet] Delete failed with status: $code, body: $body");
            return null;
        }

        return json_decode($body, true);
    }
    public static function indexDocument($payload = []) {
        $url = self::getApiBaseUrl() . '/v1/index/bulk';

        if (empty($url) || empty(self::getApiKey())) {
            return null;
        }

        // Ensure payload matches API spec
        $formatted_payload = [
            'documents' => isset($payload['documents']) ? $payload['documents'] : [$payload],
            'full_reindex' => $payload['full_reindex'] ?? false
        ];

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . self::getApiKey(),
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
            'body'    => json_encode($formatted_payload),
            'timeout' => 30,
        ]);

        if (is_wp_error($response)) {
            return null;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($code !== 200) {
            return null;
        }

        return json_decode($body, true);
    }
    /**
     * Fetches the count of indexed documents from the SearchJet API.
     *
     * @return int|null Number of documents or null on failure.
     */
    public static function fetchDocumentCount() {
        $cached = get_transient('searchjet_document_count');
        if ($cached !== false) {
            return $cached;
        }

        $url = self::getApiBaseUrl() . '/v1/index/count';

        if (empty($url) || empty(self::getApiKey())) {
            //error_log('[SearchJet] Missing API base URL or API key for document count.');
            return null;
        }

        $response = wp_remote_get($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . self::getApiKey(),
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
            'timeout' => 10,
        ]);

        if (is_wp_error($response)) {
            //error_log('[SearchJet] WP Error during document count fetch: ' . $response->get_error_message());
            return null;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($code !== 200) {
            //error_log("[SearchJet] Document count fetch failed with status: $code, body: $body");
            return null;
        }

        $data = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE || !isset($data['total_indexed_documents'])) {
            //error_log('[SearchJet] Invalid JSON or missing count in document count response.');
            return null;
        }

        set_transient('searchjet_document_count', (int) $data['total_indexed_documents'], 24 * HOUR_IN_SECONDS);
        return (int) $data['total_indexed_documents'];
    }
    /**
     * Fetches search analytics data from the SearchJet API.
     *
     * @return array|null
     */
    public static function fetchSearchAnalytics() {
        $url = self::getApiBaseUrl() . '/v1/search-analytics';

        if (empty($url) || empty(self::getApiKey())) {
            return null;
        }

        $response = wp_remote_get($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . self::getApiKey(),
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
            'timeout' => 15,
        ]);

        if (is_wp_error($response)) {
            return null;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($code !== 200) {
            return null;
        }

        $data = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
            return null;
        }

        return $data;
    }

    public static function recordSearchAnalytics($logs) {
        $url = self::getApiBaseUrl() . '/v1/search-analytics';

        if (empty($url) || empty(self::getApiKey())) {
            return null;
        }

        $payload = is_array($logs) && isset($logs[0]) ? ['logs' => $logs] : $logs;

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . self::getApiKey(),
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
            'body'    => json_encode($payload),
            'timeout' => 15,
        ]);

        if (is_wp_error($response)) {
            return null;
        }

        $code = wp_remote_retrieve_response_code($response);
        return $code === 200;
    }

    /**
     * Records click analytics to the SearchJet API.
     *
     * @param array $click_data Click event data
     * @return bool True on success, false on failure
     */
    public static function recordClickAnalytics($click_data) {
        $url = self::getApiBaseUrl() . '/v1/analytics/click';

        if (empty($url) || empty(self::getApiKey())) {
            return false;
        }

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . self::getApiKey(),
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
            'body'    => json_encode($click_data),
            'timeout' => 10,
        ]);

        if (is_wp_error($response)) {
            return false;
        }

        $code = wp_remote_retrieve_response_code($response);
        return $code === 200;
    }

    /**
     * Performs a search with optional AI answer generation.
     *
     * @param string $query Search query
     * @param array $params Additional parameters (limit, page, ai_answer, etc.)
     * @return array|null Search results or null on failure
     */
    public static function search($query, $params = []) {
        $url = self::getApiBaseUrl() . '/v1/search';

        if (empty($url) || empty(self::getApiKey())) {
            return null;
        }

        // Build query parameters
        $query_params = [
            'q' => $query,
            'limit' => $params['limit'] ?? 20,
            'page' => $params['page'] ?? 1,
        ];

        // Add AI answer parameter if requested
        if (isset($params['ai_answer']) && $params['ai_answer']) {
            $query_params['ai_answer'] = 'true';
        }

        // Add attributes if specified
        if (isset($params['attributes']) && is_array($params['attributes'])) {
            foreach ($params['attributes'] as $attr) {
                $query_params['attributes'][] = $attr;
            }
        }

        $url_with_params = add_query_arg($query_params, $url);

        $response = wp_remote_get($url_with_params, [
            'headers' => [
                'Authorization' => 'Bearer ' . self::getApiKey(),
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
            'timeout' => 30, // Longer timeout for AI processing
        ]);

        if (is_wp_error($response)) {
            return null;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($code !== 200) {
            return null;
        }

        $data = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
            return null;
        }

        return $data;
    }

    /**
     * Get available subscription plans from the backend.
     * Used to dynamically display pricing in the plugin UI.
     *
     * @return array|null Array of plans or null on failure
     */
    public static function getPlans() {
        $url = self::getApiBaseUrl() . '/v1/plans';

        if (empty($url) || empty(self::getApiKey())) {
            return null;
        }

        $response = wp_remote_get($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . self::getApiKey(),
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
            'timeout' => 15,
        ]);

        if (is_wp_error($response)) {
            return null;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($code !== 200) {
            return null;
        }

        $data = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
            return null;
        }

        return $data;
    }

    /**
     * Get subscription status for the current site.
     *
     * @return array|null Subscription status or null on failure
     */
    public static function getSubscriptionStatus() {
        $url = self::getApiBaseUrl() . '/v1/subscription/status';

        if (empty($url) || empty(self::getApiKey())) {
            return null;
        }

        $response = wp_remote_get($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . self::getApiKey(),
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
            'timeout' => 15,
        ]);

        if (is_wp_error($response)) {
            return null;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($code !== 200) {
            return null;
        }

        $data = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
            return null;
        }

        return $data;
    }

    /**
     * Get system status.
     *
     * @return array|null System status or null on failure
     */
    public static function getSystemStatus() {
        $url = self::getApiBaseUrl() . '/v1/status';

        $response = wp_remote_get($url, [
            'headers' => [
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
            'timeout' => 10,
        ]);

        if (is_wp_error($response)) {
            return null;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($code !== 200) {
            return null;
        }

        $data = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
            return null;
        }

        return $data;
    }

    /**
     * Get API key information (debug endpoint).
     *
     * @return array|null Key info or null on failure
     */
    public static function getKeyInfo() {
        $url = self::getApiBaseUrl() . '/v1/site/key-info';

        if (empty($url) || empty(self::getApiKey())) {
            return null;
        }

        $response = wp_remote_get($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . self::getApiKey(),
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
            'timeout' => 10,
        ]);

        if (is_wp_error($response)) {
            return null;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($code !== 200) {
            return null;
        }

        $data = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
            return null;
        }

        return $data;
    }

    /**
     * Generate AI answer or summary.
     *
     * @param string $prompt The prompt/question for AI
     * @param array $context Optional context documents
     * @return array|null Response with answer or generation ID
     */
    public static function generateAI($prompt, $context = []) {
        $url = self::getApiBaseUrl() . '/v1/ai/generate';

        if (empty($url) || empty(self::getApiKey())) {
            return null;
        }

        $payload = ['prompt' => $prompt];
        if (!empty($context)) {
            $payload['context'] = $context;
        }

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . self::getApiKey(),
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
            'body'    => json_encode($payload),
            'timeout' => 30,
        ]);

        if (is_wp_error($response)) {
            return null;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($code !== 200 && $code !== 202) {
            return [
                'success' => false,
                'message' => 'AI generation failed',
                'code' => $code,
            ];
        }

        $data = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return null;
        }

        return $data;
    }

    /**
     * Get AI generation status.
     *
     * @param string $generation_id The generation ID
     * @return array|null Status information or null on failure
     */
    public static function getAIStatus($generation_id) {
        $url = self::getApiBaseUrl() . '/v1/ai/status/' . $generation_id;

        if (empty($url) || empty(self::getApiKey())) {
            return null;
        }

        $response = wp_remote_get($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . self::getApiKey(),
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
            'timeout' => 10,
        ]);

        if (is_wp_error($response)) {
            return null;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($code !== 200) {
            return null;
        }

        $data = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return null;
        }

        return $data;
    }

    /**
     * Trigger web scraping for a URL.
     *
     * @param string $url URL to scrape
     * @param array $options Scraping options
     * @return array|null Response or null on failure
     */
    public static function triggerScrape($url, $options = []) {
        $endpoint = self::getApiBaseUrl() . '/v1/scrape/trigger';

        if (empty($endpoint) || empty(self::getApiKey())) {
            return null;
        }

        $payload = array_merge(['url' => $url], $options);

        $response = wp_remote_post($endpoint, [
            'headers' => [
                'Authorization' => 'Bearer ' . self::getApiKey(),
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
            'body'    => json_encode($payload),
            'timeout' => 30,
        ]);

        if (is_wp_error($response)) {
            return null;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($code !== 200 && $code !== 202) {
            return [
                'success' => false,
                'message' => 'Scraping trigger failed',
                'code' => $code,
            ];
        }

        $data = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return null;
        }

        return $data;
    }

    /**
     * Get web scraping status.
     *
     * @return array|null Scraping status or null on failure
     */
    public static function getScrapeStatus() {
        $url = self::getApiBaseUrl() . '/v1/scrape/status';

        if (empty($url) || empty(self::getApiKey())) {
            return null;
        }

        $response = wp_remote_get($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . self::getApiKey(),
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
            'timeout' => 10,
        ]);

        if (is_wp_error($response)) {
            return null;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($code !== 200) {
            return null;
        }

        $data = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return null;
        }

        return $data;
    }

    /**
     * Get scraped pages.
     *
     * @param array $params Query parameters (limit, offset, etc.)
     * @return array|null Pages data or null on failure
     */
    public static function getScrapePages($params = []) {
        $url = self::getApiBaseUrl() . '/v1/scrape/pages';

        if (empty($url) || empty(self::getApiKey())) {
            return null;
        }

        if (!empty($params)) {
            $url = add_query_arg($params, $url);
        }

        $response = wp_remote_get($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . self::getApiKey(),
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
            'timeout' => 15,
        ]);

        if (is_wp_error($response)) {
            return null;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($code !== 200) {
            return null;
        }

        $data = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return null;
        }

        return $data;
    }

    /**
     * Update scraper settings.
     *
     * @param array $settings Scraper settings
     * @return array|null Response or null on failure
     */
    public static function updateScrapeSettings($settings) {
        $url = self::getApiBaseUrl() . '/v1/scrape/settings';

        if (empty($url) || empty(self::getApiKey())) {
            return null;
        }

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . self::getApiKey(),
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
            'body'    => json_encode($settings),
            'timeout' => 15,
        ]);

        if (is_wp_error($response)) {
            return null;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($code !== 200) {
            return [
                'success' => false,
                'message' => 'Settings update failed',
                'code' => $code,
            ];
        }

        $data = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return null;
        }

        return $data;
    }
}