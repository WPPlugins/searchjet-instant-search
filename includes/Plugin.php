<?php
namespace SearchJet;

use SearchJet\Shortcodes\FederatedSearch;
use SearchJet\Shortcodes\SearchForm;
use SearchJet\Helpers\Defaults;


use SearchJet\API\IndexSync;
use SearchJet\API\AnalyticsEndpoint;
use SearchJet\API\ClickAnalyticsEndpoint;
use SearchJet\Admin\AutomationPage;
use SearchJet\Admin\DocumentationPage;
use SearchJet\Admin\DashboardWidget;
use SearchJet\Admin\IndexSettingsPage;
use SearchJet\Admin\TaskHistoryPage;
use SearchJet\Admin\IndexHealthPage;
use SearchJet\Admin\BulkReindexPage;
use SearchJet\Automations\Manager as AutomationsManager;
use SearchJet\Automations\Events as AutomationsEvents;
use SearchJet\Integrations\SeoPluginSupport;
use SearchJet\Integrations\WPMLSupport;
use SearchJet\Integrations\AstraSupport;
use SearchJet\Integrations\JetEngineSupport;
use SearchJet\Integrations\ElementorSupport;
use SearchJet\Integrations\GutenbergSupport;
use SearchJet\Integrations\AcfSupport;

class Plugin {
    public static function init() {

        add_action('init', [AutomationPage::class, 'init']);
        add_action('init', [DocumentationPage::class, 'init']);
        add_action('init', [DashboardWidget::class, 'init']);
        add_action('init', [IndexSettingsPage::class, 'init']);
        add_action('init', [TaskHistoryPage::class, 'init']);
        add_action('init', [IndexHealthPage::class, 'init']);
        add_action('init', [BulkReindexPage::class, 'init']);
        add_action('init', [IndexSync::class, 'init']);
        add_action('init', [\SearchJet\Services\TaskStatusTracker::class, 'init']);
        FederatedSearch::init();
        SearchForm::init();
        // 2.10.0: the full reindex runs in small steps in the background and carries on where it stopped.
        \SearchJet\Services\ReindexJob::init();
        // 2.7.0: the same box as a block, a widget, a menu item, and (optionally) in place of the theme's own.
        \SearchJet\Embed\SearchBlock::init();
        // The widget class extends WP_Widget, so it is loaded only when WordPress builds its widgets.
        add_action('widgets_init', static function () {
            register_widget(\SearchJet\Embed\SearchWidget::class);
        });
        \SearchJet\Embed\NavMenuItem::init();
        \SearchJet\Embed\ThemeSearchForm::init();
        if (!get_option('searchjet_disable_search_mode')) {
            add_action('template_redirect', [\SearchJet\Frontend\SearchOverride::class, 'init']);
        }
        add_action('wp_enqueue_scripts', [self::class, 'enqueueFrontendAssets']);
        foreach (['created_term', 'edited_term', 'delete_term'] as $hook) {
            add_action($hook, static function () { delete_transient('searchjet_empty_cats'); });
        }
        add_action('rest_api_init', [AnalyticsEndpoint::class, 'registerRoutes']);
        add_action('rest_api_init', [ClickAnalyticsEndpoint::class, 'registerRoutes']);
        // Admin pages: Automations & Agents
        \SearchJet\Rest\EventsController::init();
        // WordPress Mode (2.4.0): search that runs on this site, no account needed.
        \SearchJet\Rest\LocalSearchController::init();
        \SearchJet\Local\LocalIndex::init();
        \SearchJet\Local\ExtraFields::init();
        add_filter('pre_http_request', [\SearchJet\Helpers\Mode::class, 'block_background_requests'], 5, 3);
        // Boot automations core (registry, schedules, event helpers)
        if (!defined('SEARCHJET_DISABLE_AUTOMATIONS') || !SEARCHJET_DISABLE_AUTOMATIONS) {
            if (class_exists(AutomationsManager::class)) {
                AutomationsManager::init();
            }
            if (class_exists(AutomationsEvents::class)) {
                AutomationsEvents::init();
            }
        }
       if (class_exists(SeoPluginSupport::class)) {
             SeoPluginSupport::init();
         }
        if (class_exists(WPMLSupport::class)) {
            WPMLSupport::init();
        }
         if (class_exists(AstraSupport::class)) {
            AstraSupport::init();
        }
        if (class_exists(JetEngineSupport::class)) {
            JetEngineSupport::init();
        }
        if (class_exists(ElementorSupport::class)) {
            ElementorSupport::init();
        }
        if (class_exists(GutenbergSupport::class)) {
            GutenbergSupport::init();
        }
        if (class_exists(AcfSupport::class)) {
            AcfSupport::init();
        }
        // Schedule daily log batch event if not already scheduled
        if (!wp_next_scheduled('searchjet_send_log_batch')) {
            wp_schedule_event(time(), 'daily', 'searchjet_send_log_batch');
        }

        // Schedule daily click analytics batch event if not already scheduled
        if (!wp_next_scheduled('searchjet_send_click_batch')) {
            wp_schedule_event(time(), 'daily', 'searchjet_send_click_batch');
        }

        add_action('searchjet_send_log_batch', [self::class, 'sendLogBatch']);
        add_action('searchjet_send_click_batch', [self::class, 'sendClickBatch']);

        // Semantic search (2.2.3): find out in the background whether SearchJet accepts it for this site.
        add_action('admin_init', [\SearchJet\Services\PlanManager::class, 'maybe_schedule_semantic_check']);
        add_action(\SearchJet\Services\PlanManager::SEMANTIC_CHECK_HOOK, [\SearchJet\Services\PlanManager::class, 'run_semantic_check']);
        add_action('update_option_searchjet_semantic_enabled', [\SearchJet\Services\PlanManager::class, 'reset_semantic_check']);
        add_action('update_option_searchjet_semantic_ratio', [\SearchJet\Services\PlanManager::class, 'reset_semantic_check']);
    }

    public static function activate() {
        $defaults = Defaults::options();
        foreach ($defaults as $option => $default_value) {
            if (get_option($option, null) === null) {
                update_option($option, $default_value);
            }
        }
    }

    public static function deactivate() {
        // Unschedule daily batch if present
        $timestamp = wp_next_scheduled('searchjet_send_log_batch');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'searchjet_send_log_batch');
        }

        // Unschedule click analytics batch if present
        $timestamp = wp_next_scheduled('searchjet_send_click_batch');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'searchjet_send_click_batch');
        }
    }

    public static function sendLogBatch() {
        $logs = get_option('searchjet_log_backlog', []);
        if (empty($logs)) return;

        $clientInfo = get_option('searchjet_client_info', []);
        $formatted_logs = array_map(function ($log) {
            return [
                'query' => $log['query'] ?? '',
                'results_count' => $log['results'] ?? 0,
                'filters' => $log['filters'] ?? null,
                'referer' => $log['referer'] ?? null,
                'user_agent' => $log['user_agent'] ?? null,
                'session_id' => $log['session_id'] ?? null,
                'ip' => $log['ip'] ?? null,
                'timestamp' => isset($log['ts']) ? date('c', $log['ts']) : date('c'),
            ];
        }, $logs);

        $response = wp_remote_post(SEARCHJET_API_BASE_URL . '/api/v1/search-analytics', [
            'headers' => [
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
                'Authorization' => 'Bearer ' . (get_option('searchjet_hosted_api_key', '')),
            ],
            'body' => wp_json_encode(['logs' => $formatted_logs]),
            'timeout' => 30,
        ]);

        if (\SearchJet\API\SearchJetRemoteClient::analyticsDone($response)) {
            delete_option('searchjet_log_backlog');
        } else {
            error_log('[SearchJet] Log batch not delivered, will retry: ' . (is_wp_error($response) ? $response->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code($response)));
        }
    }

    public static function sendClickBatch() {
        $clicks = get_option('searchjet_click_backlog', []);
        if (empty($clicks)) return;

        // Send clicks in batches of 50
        $batch_size = 50;
        $batches = array_chunk($clicks, $batch_size);
        $failed_clicks = [];

        foreach ($batches as $batch) {
            foreach ($batch as $click_data) {
                // Clicks queued by older versions still hold the visitor's IP address and page: drop them.
                $click_data = is_array($click_data) ? ClickAnalyticsEndpoint::minimize($click_data) : $click_data;
                $sent = \SearchJet\API\SearchJetRemoteClient::recordClickAnalytics($click_data);
                if (!$sent) {
                    $failed_clicks[] = $click_data;
                }
            }
        }

        // Keep only failed clicks in backlog
        if (empty($failed_clicks)) {
            delete_option('searchjet_click_backlog');
        } else {
            update_option('searchjet_click_backlog', $failed_clicks, false);
            error_log('[SearchJet] Failed to send ' . count($failed_clicks) . ' click analytics entries');
        }
    }

    /**
     * Up to five of the shop's busiest categories (product categories when WooCommerce is active, else post categories),
     * shown when a search finds nothing. Kept for 12 hours; any category change clears it.
     *
     * @return array<int,array{name:string,url:string}>
     */
    public static function empty_state_categories(): array {
        $cached = get_transient('searchjet_empty_cats');
        if (is_array($cached)) {
            return $cached;
        }
        $taxonomy = taxonomy_exists('product_cat') ? 'product_cat' : 'category';
        $skip     = (int) get_option('product_cat' === $taxonomy ? 'default_product_cat' : 'default_category', 0);
        $terms    = get_terms([
            'taxonomy'   => $taxonomy,
            'orderby'    => 'count',
            'order'      => 'DESC',
            'number'     => 8,
            'hide_empty' => true,
            'exclude'    => $skip ? [$skip] : [],
        ]);
        $out = [];
        if (is_array($terms)) {
            foreach ($terms as $t) {
                $url = get_term_link($t);
                if (is_string($url) && count($out) < 5) {
                    $out[] = ['name' => wp_specialchars_decode($t->name), 'url' => $url];
                }
            }
        }
        set_transient('searchjet_empty_cats', $out, 12 * HOUR_IN_SECONDS);
        return $out;
    }

    public static function enqueueFrontendAssets() {
        // Not connected and the built-in (WordPress Mode) search is switched off: SearchJet stays out of the page.
        if ('off' === \SearchJet\Helpers\Mode::current()) {
            return;
        }

        $assetVersion = (defined('SCRIPT_DEBUG') && SCRIPT_DEBUG)
            ? time()
            : (defined('SEARCHJET_VERSION') ? SEARCHJET_VERSION : '1.0.0');

        // Always use SearchJet Connect with fallback to original implementation
        wp_enqueue_script(
            'searchjet-connect',
             plugin_dir_url(dirname(__FILE__)) . 'assets/js/searchjet-connect.min.js',
            [],
            null,
            true
        );

        wp_enqueue_script(
            'searchjet-helpers',
            plugin_dir_url(dirname(__FILE__)) . 'assets/js/searchjet-helpers.js',
            [],
            $assetVersion,
            true
        );

        wp_enqueue_script(
            'searchjet-autocomplete',
            plugin_dir_url(dirname(__FILE__)) . 'assets/js/searchjet-autocomplete.js',
            ['searchjet-connect', 'searchjet-helpers'],
            $assetVersion,
            true
        );

        wp_enqueue_style(
            'searchjet-style',
            plugin_dir_url(dirname(__FILE__)) . 'assets/css/searchjet.css',
            [],
            $assetVersion
        );

        $clientInfo = get_option('searchjet_client_info', []);

        // Optional attributes to retrieve (comma or newline separated in settings)
        $attrs_raw  = get_option('searchjet_attributes', '');
        $attrs_list = array_values(array_filter(array_map('trim', preg_split('/[\n,]+/', (string) $attrs_raw)), function($v){ return $v !== ''; }));

        $opts = array_merge([
            'show_thumbnail' => 1,
            'show_price' => 1,
            'show_rating' => 1,
            'show_stock' => 1,
            'show_category' => 1,
            'highlight_term' => 1,
            'view_all_link' => 1,
        ], get_option('searchjet_ui_options', []));
        $settings = [
            // Search and click statistics go to the SearchJetEngine service, so they are off in WordPress Mode.
            'logApiUrl'           => \SearchJet\Helpers\Mode::is_cloud() ? rest_url('searchjet/v1/log') : '',
            'eventsEndpoint'      => rest_url('searchjet/v1/event'),
            'clickAnalyticsEndpoint' => \SearchJet\Helpers\Mode::is_cloud() ? rest_url('searchjet/v1/analytics/click') : '',
            'restNonce'           => wp_create_nonce('wp_rest'),
            'requireEventNonce'   => (int) get_option('searchjet_require_event_nonce', 0),
            // Cloud Mode: the service, with the site's public key. WordPress Mode: this site's own route and a placeholder key
            // (the bundled client always sends one; the local route ignores it).
            'mode'                => \SearchJet\Helpers\Mode::current(),
            'searchApiBaseUrl'    => \SearchJet\Helpers\Mode::is_cloud() ? SEARCHJET_API_BASE_URL . '/api/v1/search' : \SearchJet\Helpers\Mode::local_search_url(),
            // Cloud Mode only, and only when this site's search table is built: where the scripts go when the service cannot answer.
            'localFallbackUrl'    => (\SearchJet\Helpers\Mode::is_cloud() && \SearchJet\Local\LocalIndex::ready()) ? \SearchJet\Helpers\Mode::local_search_url() : '',
            'key'                 => \SearchJet\Helpers\Mode::is_cloud() ? (isset($clientInfo['public_key']) ? $clientInfo['public_key'] : '') : 'local',
            'attributes'          => $attrs_list,
            'session_id'          => session_id() ?: wp_generate_uuid4(),
            // Pro and higher: hybrid (keyword + meaning) search. The scripts retry as keyword search on a 403.
            'semantic'            => \SearchJet\Helpers\Mode::is_cloud() ? \SearchJet\Services\PlanManager::semantic_search_settings() : ['enabled' => false, 'ratio' => 0.5],
            // '' on single-language sites: the search box then sends no language filter.
            'language'            => \SearchJet\Helpers\IndexHelper::current_language(),
            'ui' => [
                'showThumbnail'   => (bool) get_option('searchjet_show_thumbnails', 1),
                'showPrice'       => (bool) get_option('searchjet_show_prices', 1),
                'showRating'      => (bool) get_option('searchjet_show_rating', 1),
                'showStock'       => (bool) get_option('searchjet_show_stock', 1),
                'showCategory'    => (bool) get_option('searchjet_show_categories', 1),
                'showExcerpts'    => (bool) get_option('searchjet_show_excerpts', 1),
                'highlightTerms'  => (bool) get_option('searchjet_highlight_terms', $opts['highlight_term'] ?? 1),
                'highlightStyle'  => \SearchJet\Admin\SearchUIPage::clean_highlight_style(get_option('searchjet_highlight_style', 'background')),
                'minChars'        => \SearchJet\Admin\SearchUIPage::min_chars(),
                'mobileOverlay'   => (bool) get_option('searchjet_mobile_overlay', 1),
                'recentSearches'  => (bool) get_option('searchjet_recent_searches', 1),
                'overlayBreakpoint' => \SearchJet\Admin\SearchUIPage::overlay_breakpoint(),
                'viewAllLink'     => (bool) ($opts['view_all_link'] ?? true),
                'theme'           => get_option('searchjet_theme', 'default'),
                'primaryColor'    => get_option('searchjet_primary_color', '#000000'),
                'maxResults'      => (int) get_option('searchjet_max_results', 10),
            ],
            'integrations' => [
                'ga4' => function_exists('lean_ga4_tracker')
            ],
            // Store currency, for documents indexed without one (save hook before 2.0.9).
            'currency' => function_exists('get_woocommerce_currency') ? (string) get_woocommerce_currency() : '',
            'homeUrl' => home_url('/'),
            'emptyCategories' => self::empty_state_categories(),
            'i18n' => [
                'suggestBrowse'   => __('Browse', 'searchjet-instant-search'),
                'suggestCategory' => __('Category', 'searchjet-instant-search'),
                'suggestBrand'    => __('Brand', 'searchjet-instant-search'),
                'suggestTag'      => __('Tag', 'searchjet-instant-search'),
                'recentTitle'     => __('Recent searches', 'searchjet-instant-search'),
                'recentClear'     => __('Clear', 'searchjet-instant-search'),
                'resultsLabel' => __('Search results', 'searchjet-instant-search'),
                /* translators: %d: number of results */
                'liveCount'    => __('%d results. Use the up and down arrow keys, then Enter.', 'searchjet-instant-search'),
                'liveNone'     => __('No results.', 'searchjet-instant-search'),
                'closeSearch'  => __('Close search', 'searchjet-instant-search'),
                /* translators: %s: what the visitor typed */
                'emptyTitle'  => __('No results for "%s"', 'searchjet-instant-search'),
                'emptyNone'   => __('No results found.', 'searchjet-instant-search'),
                'emptyTip'    => __('Check the spelling, or try a shorter or different word.', 'searchjet-instant-search'),
                'emptyBrowse' => __('Or browse:', 'searchjet-instant-search'),
                /* translators: %s: what the visitor typed */
                'emptyAll'    => __('Search the whole site for "%s"', 'searchjet-instant-search'),
                'inStock'     => __('In stock', 'searchjet-instant-search'),
                'outOfStock'  => __('Out of stock', 'searchjet-instant-search'),
                'onBackorder' => __('On backorder', 'searchjet-instant-search'),
                /* translators: 1: what the visitor typed, 2: the spelling that was searched instead */
                'recoveryDidYouMean' => __('No results for "%1$s". Showing results for "%2$s".', 'searchjet-instant-search'),
                /* translators: 1: what the visitor typed, 2: the words that were searched instead */
                'recoveryRelaxed'    => __('No exact match for "%1$s". Showing results for "%2$s".', 'searchjet-instant-search'),
                /* translators: %1$s: what the visitor typed */
                'recoveryClosest'    => __('No exact match for "%1$s". Closest matches:', 'searchjet-instant-search'),
            ],
        ];

        // Localize onto the scripts we actually enqueue on the frontend
        wp_localize_script('searchjet-autocomplete', 'SearchJetSettings', $settings);

        // SearchOverride.php will handle search page scripts and use same settings

        add_action('wp_head', [__CLASS__, 'outputInlineStyles']);
    }

    public static function outputInlineStyles() {
        $opts = get_option('searchjet_ui_options', []);
        $theme = get_option('searchjet_theme', 'default');
        $primaryColor = get_option('searchjet_primary_color', '#000000');
        ?>
        <style id="searchjet-inline-style">
            :root {
                --searchjet-primary-color: <?= esc_attr($primaryColor) ?>;
                --searchjet-text-color: <?= esc_attr($primaryColor) ?>;
            }
            <?php if ($theme && $theme !== 'default'): ?>
            #searchjet-results {
                <?php if ($theme === 'dark'): ?>
                --searchjet-background: #1c1c1e;
                --searchjet-text-color: #ffffff;
                --searchjet-text-secondary: #8e8e93;
                --searchjet-border-color: #38383a;
                --searchjet-hover-bg: #2c2c2e;
                <?php elseif ($theme === 'minimal'): ?>
                --searchjet-border-radius: 0;
                --searchjet-shadow: 0 1px 3px rgba(0,0,0,0.1);
                --searchjet-spacing: 12px;
                <?php elseif ($theme === 'rounded'): ?>
                --searchjet-border-radius: 16px;
                <?php endif; ?>
            }
            <?php endif; ?>
            <?php if (!empty($opts['font_size'])): ?>
            #searchjet-results {
                font-size: <?= esc_attr($opts['font_size']) ?>px;
            }
            <?php endif; ?>
            <?php if (!empty($opts['title_color'])): ?>
            .searchjet-hit .hit-title {
                color: <?= esc_attr($opts['title_color']) ?>;
            }
            <?php endif; ?>
            <?php if (!empty($opts['highlight_color'])): ?>
            mark.searchjet-highlight, .searchjet-highlight {
                color: <?= esc_attr($opts['highlight_color']) ?>;
            }
            <?php endif; ?>
            <?php if (!empty($opts['background_color'])): ?>
            #searchjet-results {
                background-color: <?= esc_attr($opts['background_color']) ?>;
            }
            <?php endif; ?>
            <?php if (!empty($opts['border_radius'])): ?>
            #searchjet-results {
                border-radius: <?= esc_attr($opts['border_radius']) ?>px;
            }
            <?php endif; ?>
            <?php if (!empty($opts['image_size'])): ?>
            .searchjet-hit .product-image {
                width: <?= esc_attr($opts['image_size']) ?>px;
                height: <?= esc_attr($opts['image_size']) ?>px;
            }
            <?php endif; ?>
        </style>
        <?php
    }

}
