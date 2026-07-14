<?php
/**
 * Bulk Reindex Page
 *
 * Admin interface for bulk re-indexing SearchJet content
 *
 * @package SearchJet
 */

namespace SearchJet\Admin;

use SearchJet\Services\MeilisearchClient;
use SearchJet\Services\TaskStatusTracker;
use SearchJet\Helpers\BatchDeleteHelper;

class BulkReindexPage {

    const MENU_SLUG = 'searchjet-bulk-reindex';
    const NONCE_KEY = 'searchjet_bulk_reindex_nonce';

    public static function init() {
        add_action('admin_menu', [self::class, 'register_menu']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_scripts']);
        add_action('wp_ajax_searchjet_start_bulk_reindex', [self::class, 'ajax_start_reindex']);
        add_action('wp_ajax_searchjet_bulk_reindex_progress', [self::class, 'ajax_get_progress']);
    }

    public static function register_menu() {
        add_submenu_page(
            'searchjet-instant-search',
            __('Bulk Re-Index', 'searchjet-instant-search'),
            __('Bulk Re-Index', 'searchjet-instant-search'),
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
            'searchjet-bulk-reindex',
            SEARCHJET_PLUGIN_URL . 'assets/css/bulk-reindex.css',
            [],
            SEARCHJET_VERSION
        );

        wp_enqueue_script(
            'searchjet-bulk-reindex',
            SEARCHJET_PLUGIN_URL . 'assets/js/admin-bulk-reindex.js',
            ['jquery'],
            SEARCHJET_VERSION,
            true
        );

        wp_localize_script('searchjet-bulk-reindex', 'searchjetBulkReindex', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce(self::NONCE_KEY),
            'strings' => [
                'starting' => __('Starting reindex...', 'searchjet-instant-search'),
                'processing' => __('Reindexing in progress...', 'searchjet-instant-search'),
                'success' => __('Reindex completed successfully!', 'searchjet-instant-search'),
                'error' => __('Reindex failed. Check your API key and logs.', 'searchjet-instant-search'),
                'confirm' => __('This will reindex your content. Proceed?', 'searchjet-instant-search'),
            ],
        ]);
    }

    public static function render_page() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'searchjet-instant-search'));
        }

        $nonce = wp_create_nonce(self::NONCE_KEY);
        $post_types = get_post_types(['show_ui' => true]);
        $count = wp_count_posts();
        ?>
        <div class="sj-reindex-wrapper">
            <div class="sj-header-wrapper">
                <div class="sj-header-bg"></div>
                <div class="sj-header-glow"></div>
                <div class="sj-header-content">
                    <div class="sj-badge-wrapper">
                        <span class="sj-badge-icon">
                            <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        </span>
                        <span class="sj-badge-text"><?php _e('Data Sync', 'searchjet-instant-search'); ?></span>
                    </div>
                    <h1 class="sj-header-title"><?php _e('Bulk Re-Index', 'searchjet-instant-search'); ?></h1>
                    <p class="sj-header-description"><?php _e('Synchronize your WordPress content with the search index. Rebuild your search data to ensure accurate and relevant results.', 'searchjet-instant-search'); ?></p>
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
                        <div class="sj-card" id="reindex-form-card">
                            <div class="sj-card-header">
                                <div class="sj-card-icon sj-icon-blue">
                                    <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                </div>
                                <div class="sj-card-title-group">
                                    <h3><?php _e('Reindex Configuration', 'searchjet-instant-search'); ?></h3>
                                    <p><?php _e('Choose what content to reindex', 'searchjet-instant-search'); ?></p>
                                </div>
                            </div>
                            <div class="sj-card-body">
                                <div class="sj-scope-section">
                                    <label class="sj-section-label"><?php _e('Synchronization Scope', 'searchjet-instant-search'); ?></label>
                                    
                                    <div class="sj-scope-options">
                                        <label class="sj-scope-option" data-scope="all">
                                            <input type="radio" id="reindex-all" name="reindex_mode" value="all" checked>
                                            <div class="sj-scope-icon">🌎</div>
                                            <div class="sj-scope-content">
                                                <span class="sj-scope-title"><?php _e('Global Sync', 'searchjet-instant-search'); ?></span>
                                                <span class="sj-scope-desc"><?php _e('Index all public content types across the entire database.', 'searchjet-instant-search'); ?></span>
                                            </div>
                                            <div class="sj-scope-check">
                                                <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                            </div>
                                        </label>

                                        <label class="sj-scope-option" data-scope="type">
                                            <input type="radio" id="reindex-type" name="reindex_mode" value="type">
                                            <div class="sj-scope-icon">📄</div>
                                            <div class="sj-scope-content">
                                                <span class="sj-scope-title"><?php _e('Targeted Sync', 'searchjet-instant-search'); ?></span>
                                                <span class="sj-scope-desc"><?php _e('Select specific content types to update.', 'searchjet-instant-search'); ?></span>
                                                <select id="post-type-select" class="sj-select" disabled>
                                                    <?php foreach ($post_types as $type): ?>
                                                        <option value="<?php echo esc_attr($type); ?>"><?php echo esc_html(ucfirst($type)); ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="sj-scope-check">
                                                <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                            </div>
                                        </label>

                                        <label class="sj-scope-option" data-scope="date">
                                            <input type="radio" id="reindex-date" name="reindex_mode" value="date">
                                            <div class="sj-scope-icon">📅</div>
                                            <div class="sj-scope-content">
                                                <span class="sj-scope-title"><?php _e('Differential Sync', 'searchjet-instant-search'); ?></span>
                                                <span class="sj-scope-desc"><?php _e('Only process entries modified after a specific date.', 'searchjet-instant-search'); ?></span>
                                                <input type="date" id="date-from" class="sj-input" disabled>
                                            </div>
                                            <div class="sj-scope-check">
                                                <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                            </div>
                                        </label>
                                    </div>
                                </div>

                                <div class="sj-modifiers-section">
                                    <label class="sj-section-label"><?php _e('Task Modifiers', 'searchjet-instant-search'); ?></label>
                                    
                                    <div class="sj-modifier-card danger">
                                        <div class="sj-modifier-info">
                                            <span class="sj-modifier-title"><?php _e('Force Full Reindex', 'searchjet-instant-search'); ?></span>
                                            <span class="sj-modifier-desc"><?php _e('Purges the current index before rebuilding. Use only if severe data inconsistency is detected.', 'searchjet-instant-search'); ?></span>
                                        </div>
                                        <div class="sj-toggle-switch">
                                            <input type="checkbox" id="force-full" name="force_full">
                                            <label for="force-full"></label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="sj-card-footer">
                                <button id="start-reindex-btn" class="sj-btn-primary">
                                    <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                    <?php _e('Start Reindex', 'searchjet-instant-search'); ?>
                                </button>
                            </div>
                        </div>

                        <div class="sj-card" id="progress-card" style="display: none;">
                            <div class="sj-card-header">
                                <div class="sj-card-icon sj-icon-blue">
                                    <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                                </div>
                                <div class="sj-card-title-group">
                                    <h3><?php _e('Progress', 'searchjet-instant-search'); ?></h3>
                                    <p><?php _e('Reindex in progress', 'searchjet-instant-search'); ?></p>
                                </div>
                            </div>
                            <div class="sj-card-body">
                                <div class="sj-progress-section">
                                    <div class="sj-progress-header">
                                        <span class="sj-progress-status" id="progress-status-text"><?php _e('Starting...', 'searchjet-instant-search'); ?></span>
                                        <span class="sj-progress-percent" id="progress-percent">0%</span>
                                    </div>
                                    
                                    <div class="sj-progress-bar">
                                        <div class="sj-progress-fill" id="progress-bar"></div>
                                    </div>

                                    <div class="sj-progress-stats">
                                        <div class="sj-progress-stat">
                                            <span class="sj-stat-label"><?php _e('Records Processed', 'searchjet-instant-search'); ?></span>
                                            <span class="sj-stat-value" id="records-processed">0 / 0</span>
                                        </div>
                                        <div class="sj-progress-stat">
                                            <span class="sj-stat-label"><?php _e('Task ID', 'searchjet-instant-search'); ?></span>
                                            <span class="sj-stat-value" id="task-uid">--</span>
                                        </div>
                                    </div>
                                </div>

                                <div id="result-message" class="sj-result-message hidden"></div>
                            </div>
                        </div>
                    </div>

                    <div class="sj-sidebar">
                        <div class="sj-card">
                            <div class="sj-card-header sj-header-compact">
                                <div class="sj-card-icon sj-icon-green">
                                    <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                </div>
                                <div class="sj-card-title-group">
                                    <h3><?php _e('Sync Summary', 'searchjet-instant-search'); ?></h3>
                                </div>
                            </div>
                            <div class="sj-card-body">
                                <div class="sj-summary-stats">
                                    <div class="sj-summary-stat">
                                        <span class="sj-summary-label"><?php _e('Total Entries', 'searchjet-instant-search'); ?></span>
                                        <span class="sj-summary-value"><?php echo number_format($count->publish); ?></span>
                                    </div>
                                    <div class="sj-summary-stat">
                                        <span class="sj-summary-label"><?php _e('Last Sync', 'searchjet-instant-search'); ?></span>
                                        <span class="sj-summary-value"><?php echo get_option('searchjet_last_reindex', 'Never'); ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="sj-card sj-card-tip">
                            <div class="sj-card-body sj-body-dark">
                                <div class="sj-tip-icon">
                                    <svg width="24" height="24" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z"/></svg>
                                </div>
                                <h4><?php _e('Pro Tip', 'searchjet-instant-search'); ?></h4>
                                <p><?php _e('Large indexes are automatically processed in optimized asynchronous batches to maintain high system availability.', 'searchjet-instant-search'); ?></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    public static function ajax_start_reindex() {
        check_ajax_referer(self::NONCE_KEY, 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'searchjet-instant-search'));
        }

        $mode = sanitize_text_field($_POST['mode'] ?? 'all');
        $force_full = isset($_POST['force_full']) && $_POST['force_full'] === 'true';

        try {
            $args = [
                'post_status' => 'publish',
                'posts_per_page' => -1,
                'fields' => 'ids',
                'wpml_language' => 'all',
                'suppress_filters' => true,
            ];

            if ($mode === 'type') {
                $post_type = sanitize_text_field($_POST['post_type'] ?? 'post');
                $args['post_type'] = $post_type;
            } elseif ($mode === 'date') {
                $date_from = sanitize_text_field($_POST['date_from'] ?? '');
                if ($date_from) {
                    $args['date_query'] = [
                        [
                            'after' => $date_from,
                            'inclusive' => true,
                        ]
                    ];
                }
            }

            $post_ids = get_posts($args);

            if (empty($post_ids)) {
                wp_send_json_error(__('No posts found to reindex', 'searchjet-instant-search'));
            }

            $posts = array_map('get_post', $post_ids);
            $posts = array_filter($posts);

            $meilisearch = new MeilisearchClient();
            $result = $meilisearch->bulk_index_posts($posts, $force_full);

            if (!isset($result['count'])) {
                wp_send_json_error(__('Reindex failed', 'searchjet-instant-search'));
            }

            delete_transient('searchjet_document_count');
            \SearchJet\Services\PlanManager::clear_cache();

            $task_uid = 'reindex-' . time() . '-' . wp_generate_uuid4();

            TaskStatusTracker::recordCompletedTask($task_uid, 'reindex', [
                'mode' => $mode,
                'post_count' => count($posts),
                'force_full' => $force_full,
            ]);

            wp_send_json_success([
                'task_uid' => $task_uid,
                'total_posts' => count($posts),
                'message' => sprintf(__('Reindexed %d posts successfully', 'searchjet-instant-search'), count($posts)),
            ]);

        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }

    public static function ajax_get_progress() {
        check_ajax_referer(self::NONCE_KEY, 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'searchjet-instant-search'));
        }

        $task_uid = sanitize_text_field($_POST['task_uid'] ?? '');

        if (empty($task_uid)) {
            wp_send_json_error(__('Invalid task UID', 'searchjet-instant-search'));
        }

        $task = TaskStatusTracker::getTaskStatus($task_uid);

        if (!$task) {
            wp_send_json_error(__('Task not found', 'searchjet-instant-search'));
        }

        wp_send_json_success([
            'status' => $task['status'],
            'progress' => $task['progress'] ?? 0,
            'message' => self::get_status_message($task['status']),
            'finished' => in_array($task['status'], ['completed', 'failed']),
        ]);
    }

    private static function get_status_message($status) {
        $messages = [
            'pending' => __('Queued for reindexing', 'searchjet-instant-search'),
            'processing' => __('Reindex in progress', 'searchjet-instant-search'),
            'completed' => __('Reindex completed successfully', 'searchjet-instant-search'),
            'failed' => __('Reindex failed', 'searchjet-instant-search'),
            'canceled' => __('Reindex canceled', 'searchjet-instant-search'),
        ];

        return $messages[$status] ?? __('Unknown status', 'searchjet-instant-search');
    }
}
