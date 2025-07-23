<?php
namespace SearchJet\Helpers;

class IndexHelper {
    /**
     * Generate a sanitized Meilisearch index name based on the WordPress site domain.
     *
     * @return string
     */
    public static function getIndexName() {
        if (!get_option('searchjet_use_hosted')) {
            $index = get_option('searchjet_index');
            if (!empty($index)) {
                return $index;
            }
        }

        $client_info = get_option('searchjet_client_info', []);
        if (!empty($client_info['index'])) {
            return $client_info['index'];
        }

        // Fallback: Generate index from site URL
        return 'site_' . md5(get_site_url());
    }
}
