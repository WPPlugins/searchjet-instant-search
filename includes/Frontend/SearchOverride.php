<?php
namespace SearchJet\Frontend;

class SearchOverride {
    public static function init() {
        $disabled = get_option('searchjet_disable_search_mode', 0);
        if ($disabled) return;
        
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueueSearchAssets']);
        add_action('wp_head', [__CLASS__, 'hideDefaultSearch']);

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
        /* WordPress Core & Generic */
        .search .site-main > *:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        .search .content-area .site-main > *:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        .search main > *:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        .search .wp-block-query:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        .search .wp-block-post-template:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        .search .search-results:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        .search .search-no-results:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        
        /* Elementor */
        .search .elementor-widget-posts:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        .search .elementor-posts:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        .search .elementor-loop-container:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        
        /* Astra */
        .search .ast-search-result:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        .search .ast-archive-description:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        .search .ast-row:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        
        /* OceanWP */
        .search .oceanwp-row:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        .search .blog-entry:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        .search .search-entry:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        .search .ast-pagination,
        
        /* GeneratePress */
        .search .inside-article:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        .search .generate-columns-container:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        
        /* Kadence */
        .search .content-bg:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        .search .loop-entry:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        
        /* Neve */
        .search .nv-index-posts:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        .search .posts-wrapper:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        
        /* Storefront */
        .search .storefront-sorting:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        .search .site-content article:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        
        /* Divi */
        .search .et_pb_posts:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        .search .et_pb_blog_grid:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        .search #main-content .container:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        
        /* Avada */
        .search .fusion-blog-layout:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        .search .fusion-posts-container:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        
        /* Twenty Twenty-Three & Block Themes */
        .search .wp-block-query-loop:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        .search .wp-block-post-excerpt:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        
        /* WooCommerce */
        .search .woocommerce-result-count:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        .search .woocommerce-ordering:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results),
        .search .products:not(#searchjet-page-results):not(#searchjet-wrapper):not(#searchjet-search-results) {
            display: none !important;
        }
        
        /* Ensure SearchJet containers are visible */
        #searchjet-page-results,
        #searchjet-wrapper,
        #searchjet-search-results {
            display: block !important;
        }
        </style>
        <?php
    }
}