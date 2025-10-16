<?php
namespace SearchJet\Frontend;

class SearchOverride {
    public static function init() {
        $disabled = get_option('searchjet_disable_search_mode', 0);
        if ($disabled) return;
        
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueueSearchAssets']);
        add_action('wp_head', [__CLASS__, 'hideDefaultSearch']);
        add_filter('body_class', [__CLASS__, 'addBodyClass']);
    }

    public static function enqueueSearchAssets() {
        $api_key = get_option('searchjet_hosted_api_key', '');
        if (empty($api_key)) return;

        // Enqueue page search script for search results pages
        if (is_search()) {
            wp_enqueue_script(
                'searchjet-fullsearch',
                SEARCHJET_PLUGIN_URL . 'assets/js/searchjet-fullsearch.js',
                ['searchjet-connect','searchjet-helpers'], // Depend on the script that has SearchJetSettings
                SEARCHJET_VERSION,
                true
            );
        }
        
        // Settings are handled by Plugin.php to avoid conflicts
    }

    public static function hideDefaultSearch() {
        if (!is_search()) return;
        ?>
        <style>
        .searchjet-search-page .site-main > *:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        .searchjet-search-page .content-area > *:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        .searchjet-search-page main > *:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        .searchjet-search-page .wp-block-query,
        .searchjet-search-page .wp-block-post-template,
        .searchjet-search-page .search-results,
        .searchjet-search-page .search-no-results {
            display: none !important;
        }
        /* Ensure SearchJet containers are visible */
        #searchjet-page-results,
        #searchjet-wrapper,
        #searchjet-search-results {
            display: block !important;
        }
        </style>
        <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Remove specific WordPress search elements
            const elementsToRemove = document.querySelectorAll('.hfeed:not(#searchjet-page-results), .posts:not(#searchjet-page-results), article.search-result');
            elementsToRemove.forEach(el => {
                // Only remove if it's not a SearchJet container
                if (!el.id.includes('searchjet')) {
                    el.remove();
                }
            });
        });
        </script>
        <?php
    }

    public static function addBodyClass($classes) {
        if (is_search()) {
            $classes[] = 'searchjet-search-page';
        }
        return $classes;
    }
}