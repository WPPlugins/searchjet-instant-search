<?php
namespace SearchJet\Frontend;

class SearchOverride {
    public static function init() {
        add_action('init', function() {
            add_rewrite_tag('%searchjet_override%', '1');
        });
        add_action('pre_get_posts', [__CLASS__, 'interceptMainSearch']);
        add_filter('template_include', [__CLASS__, 'useCustomSearchTemplate']);
    }

    protected static function getApiBaseUrl() {
       return rtrim(SEARCHJET_API_BASE_URL, '/') . '/api';
    }

    public static function interceptMainSearch($query) {
        if ($query->is_main_query() && !is_admin() && $query->is_search()) {
            $query->set('searchjet_override', true);
            $query->set('posts_per_page', 0);
        }
    }

    public static function useCustomSearchTemplate($template) {
        if (get_query_var('searchjet_override')) {
            return SEARCHJET_PLUGIN_PATH . 'includes/Frontend/searchjet-results-template.php';
        }
        return $template;
    }

    public static function querySearchJetAPI($term) {

        $clientInfo = get_option('searchjet_client_info', []);

        $url = self::getApiBaseUrl() . '/v1/search';

        $response = wp_remote_post($url, [
            'headers' => [
                'Authorization' => 'Bearer ' . isset($clientInfo['public_key']) ? $clientInfo['public_key'] : '',
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
            'body' => json_encode([
                'q' => $term,
            ])
        ]);

        if (is_wp_error($response)) return [];

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        return $data['results'] ?? [];
    }

    protected static function getApiKey() {
        return get_option('searchjet_api_key');
    }
}
