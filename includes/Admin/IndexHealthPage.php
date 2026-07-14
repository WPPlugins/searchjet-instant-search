<?php
/**
 * Index Health Page
 *
 * Admin interface for checking SearchJet index health and diagnostics
 *
 * @package SearchJet
 */

namespace SearchJet\Admin;

use SearchJet\API\SearchJetRemoteClient;
use SearchJet\Services\TaskStatusTracker;

class IndexHealthPage {

    const MENU_SLUG = 'searchjet-index-health';
    const NONCE_KEY = 'searchjet_index_health_nonce';

    public static function init() {
        add_action('admin_menu', [self::class, 'register_menu']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_scripts']);
        add_action('wp_ajax_searchjet_run_index_health', [self::class, 'ajax_run_health']);
    }

    public static function register_menu() {
        add_submenu_page(
            'searchjet-instant-search',
            __('Index Health', 'searchjet-instant-search'),
            __('Index Health', 'searchjet-instant-search'),
            'manage_options',
            self::MENU_SLUG,
            [self::class, 'render_page']
        );
    }

    public static function enqueue_scripts($hook) {
        if ($hook !== 'searchjet_page_' . self::MENU_SLUG) {
            return;
        }

        wp_enqueue_style(
            'searchjet-admin-tailwind',
            SEARCHJET_PLUGIN_URL . 'assets/css/admin-tailwind.css',
            [],
            '1.0.0'
        );

        wp_enqueue_style(
            'searchjet-index-health',
            SEARCHJET_PLUGIN_URL . 'assets/css/index-health.css',
            [],
            SEARCHJET_VERSION
        );

        wp_enqueue_script(
            'searchjet-index-health',
            SEARCHJET_PLUGIN_URL . 'assets/js/admin-index-health.js',
            ['jquery'],
            SEARCHJET_VERSION,
            true
        );

        wp_localize_script('searchjet-index-health', 'searchjetIndexHealth', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce(self::NONCE_KEY),
            'strings' => [
                'running' => __('Running diagnostics...', 'searchjet-instant-search'),
                'success' => __('All checks passed!', 'searchjet-instant-search'),
                'error' => __('Failed to run diagnostics', 'searchjet-instant-search'),
            ],
        ]);
    }

    public static function render_page() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'searchjet-instant-search'));
        }

        $nonce = wp_create_nonce(self::NONCE_KEY);
        ?>
        <div class="sj-health-wrapper">
            <div class="sj-header-wrapper">
                <div class="sj-header-bg"></div>
                <div class="sj-header-glow"></div>
                <div class="sj-header-content">
                    <div class="sj-badge-wrapper">
                        <span class="sj-badge-icon">
                            <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                        </span>
                        <span class="sj-badge-text"><?php _e('Diagnostics', 'searchjet-instant-search'); ?></span>
                    </div>
                    <h1 class="sj-header-title"><?php _e('Index Health', 'searchjet-instant-search'); ?></h1>
                    <p class="sj-header-description"><?php _e('Monitor index status, check API connectivity, and diagnose synchronization issues.', 'searchjet-instant-search'); ?></p>
                </div>
                <div class="sj-header-status">
                    <div class="sj-status-indicator">
                        <span class="sj-status-dot"></span>
                        <span class="sj-status-text"><?php _e('Ready', 'searchjet-instant-search'); ?></span>
                    </div>
                </div>
            </div>

            <div class="sj-main-container">
                <div class="sj-content-grid">
                    <div class="sj-main-column">
                        <div class="sj-card">
                            <div class="sj-card-header">
                                <div class="sj-card-icon sj-icon-indigo">
                                    <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
                                </div>
                                <div class="sj-card-title-group">
                                    <h3><?php _e('Health Checks', 'searchjet-instant-search'); ?></h3>
                                    <p><?php _e('Run diagnostics to verify index status', 'searchjet-instant-search'); ?></p>
                                </div>
                            </div>
                            <div class="sj-card-body">
                                <button id="run-diagnostics-btn" class="sj-btn-primary sj-btn-lg">
                                    <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                    <?php _e('Run Diagnostics', 'searchjet-instant-search'); ?>
                                </button>
                            </div>
                        </div>

                        <div id="health-loading" class="sj-card sj-loading-card hidden">
                            <div class="sj-loading-content">
                                <div class="sj-spinner">
                                    <svg viewBox="0 0 50 50">
                                        <circle cx="25" cy="25" r="20" fill="none" stroke-width="4"></circle>
                                    </svg>
                                </div>
                                <h3><?php _e('Running Diagnostics...', 'searchjet-instant-search'); ?></h3>
                                <p><?php _e('Checking API connectivity, document counts, and indexing status.', 'searchjet-instant-search'); ?></p>
                                <div class="sj-progress-bar">
                                    <div class="sj-progress-fill"></div>
                                </div>
                            </div>
                        </div>

                        <div id="health-results" class="sj-results-grid hidden">
                        </div>

                        <div id="health-empty" class="sj-card sj-empty-card">
                            <div class="sj-empty-icon">
                                <svg width="48" height="48" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                            </div>
                            <h4><?php _e('Ready to Scan', 'searchjet-instant-search'); ?></h4>
                            <p><?php _e('Click "Run Diagnostics" to check your index health and identify any issues.', 'searchjet-instant-search'); ?></p>
                        </div>
                    </div>

                    <div class="sj-sidebar">
                        <div class="sj-card">
                            <div class="sj-card-header sj-header-compact">
                                <div class="sj-card-icon sj-icon-green">
                                    <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                                </div>
                                <div class="sj-card-title-group">
                                    <h3><?php _e('Quick Status', 'searchjet-instant-search'); ?></h3>
                                </div>
                            </div>
                            <div class="sj-card-body">
                                <div class="sj-quick-stats">
                                    <div class="sj-quick-stat">
                                        <span class="sj-quick-stat-label"><?php _e('API Status', 'searchjet-instant-search'); ?></span>
                                        <span class="sj-quick-stat-value sj-status-ok"><?php _e('Connected', 'searchjet-instant-search'); ?></span>
                                    </div>
                                    <div class="sj-quick-stat">
                                        <span class="sj-quick-stat-label"><?php _e('Last Scan', 'searchjet-instant-search'); ?></span>
                                        <span class="sj-quick-stat-value"><?php _e('Never', 'searchjet-instant-search'); ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="sj-card sj-card-tip">
                            <div class="sj-card-body sj-body-dark">
                                <div class="sj-tip-icon">
                                    <svg width="24" height="24" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z"/></svg>
                                </div>
                                <h4><?php _e('Optimization Tip', 'searchjet-instant-search'); ?></h4>
                                <p><?php _e('Run diagnostics regularly to ensure your search index stays in sync with your content.', 'searchjet-instant-search'); ?></p>
                                <a href="<?php echo admin_url('admin.php?page=searchjet-bulk-reindex'); ?>" class="sj-docs-link">
                                    <?php _e('Sync Settings', 'searchjet-instant-search'); ?>
                                    <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    public static function ajax_run_health() {
        check_ajax_referer(self::NONCE_KEY, 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'searchjet-instant-search'));
        }

        $checks = [];

        // 1. API Connectivity — use fetchDocumentCount which is known to work
        $api_key = get_option('searchjet_hosted_api_key', '');
        $indexed_docs = SearchJetRemoteClient::fetchDocumentCount();
        $api_connected = $indexed_docs !== null;
        $checks[] = [
            'title' => __('API Connectivity', 'searchjet-instant-search'),
            'status' => $api_connected ? 'success' : 'error',
            'message' => $api_connected ? __('Connected to SearchJet API', 'searchjet-instant-search') : __('Unable to connect to SearchJet API', 'searchjet-instant-search'),
        ];

        if (!$api_connected) {
            wp_send_json_success(['checks' => $checks]);
        }

        // 2. Document Count
        $wp_posts = wp_count_posts();
        $wp_total = $wp_posts->publish ?? 0;
        $diff = abs($wp_total - $indexed_docs);
        $doc_status = $diff <= 5 ? 'success' : ($diff <= 20 ? 'warning' : 'error');
        $checks[] = [
            'title' => __('Document Count', 'searchjet-instant-search'),
            'status' => $doc_status,
            'message' => sprintf(
                __('Indexed: %d, Published: %d (diff: %d)', 'searchjet-instant-search'),
                $indexed_docs,
                $wp_total,
                $diff
            ),
        ];

        // 3. Index Settings
        $settings = SearchJetRemoteClient::getIndexSettings();
        $settings_loaded = is_array($settings);
        $searchable = $settings['searchableAttributes'] ?? [];
        $filterable = $settings['filterableAttributes'] ?? [];
        $sortable = $settings['sortableAttributes'] ?? [];
        $checks[] = [
            'title' => __('Index Settings', 'searchjet-instant-search'),
            'status' => $settings_loaded ? 'success' : 'warning',
            'message' => $settings_loaded
                ? sprintf(
                    __('Searchable: %d, Filterable: %d, Sortable: %d', 'searchjet-instant-search'),
                    count($searchable),
                    count($filterable),
                    count($sortable)
                )
                : __('Could not load index settings', 'searchjet-instant-search'),
        ];

        // 4. Pending Tasks
        $task_stats = TaskStatusTracker::getStatistics();
        $pending = $task_stats['total_active'] ?? 0;
        $checks[] = [
            'title' => __('Pending Tasks', 'searchjet-instant-search'),
            'status' => $pending === 0 ? 'success' : 'warning',
            'message' => sprintf(
                __('%d task(s) in progress', 'searchjet-instant-search'),
                $pending
            ),
        ];

        // 5. Recent Failures
        $history = TaskStatusTracker::getTaskHistory(20);
        $failures = array_filter($history, function($t) {
            return $t['status'] === 'failed';
        });
        $checks[] = [
            'title' => __('Recent Task Failures', 'searchjet-instant-search'),
            'status' => count($failures) === 0 ? 'success' : 'error',
            'message' => count($failures) === 0 ?
                __('No failed tasks', 'searchjet-instant-search') :
                sprintf(__('%d failed task(s) in last 20', 'searchjet-instant-search'), count($failures)),
        ];

        // 6. Index Sync
        $last_reindex = get_option('searchjet_last_reindex_time', 0);
        $hours_ago = $last_reindex ? round((time() - (int) $last_reindex) / 3600, 1) : null;
        $sync_status = $hours_ago === null ? 'warning' : ($hours_ago <= 24 ? 'success' : 'warning');
        $checks[] = [
            'title' => __('Index Freshness', 'searchjet-instant-search'),
            'status' => $sync_status,
            'message' => $hours_ago !== null
                ? sprintf(__('Last reindex: %s hour(s) ago', 'searchjet-instant-search'), $hours_ago)
                : __('No reindex recorded yet', 'searchjet-instant-search'),
        ];

        wp_send_json_success(['checks' => $checks]);
    }
}
