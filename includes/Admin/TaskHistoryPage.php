<?php
/**
 * Task History Page
 *
 * Admin interface for viewing and managing SearchJet task history
 *
 * @package SearchJet
 */

namespace SearchJet\Admin;

use SearchJet\Services\TaskStatusTracker;

class TaskHistoryPage {

    const MENU_SLUG = 'searchjet-task-history';
    const NONCE_KEY = 'searchjet_task_history_nonce';

    public static function init() {
        add_action('admin_menu', [self::class, 'register_menu']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_scripts']);
        add_action('wp_ajax_searchjet_get_task_history', [self::class, 'ajax_get_history']);
        add_action('wp_ajax_searchjet_cleanup_task_history', [self::class, 'ajax_cleanup']);
    }

    public static function register_menu() {
        add_submenu_page(
            'searchjet-instant-search',
            __('Task History', 'searchjet-instant-search'),
            __('Task History', 'searchjet-instant-search'),
            'manage_options',
            self::MENU_SLUG,
            [self::class, 'render_page']
        );
    }

    public static function enqueue_scripts($hook) {
        if ($hook !== 'searchjet_page_' . self::MENU_SLUG) {
            return;
        }

        wp_enqueue_script(
            'searchjet-task-history',
            SEARCHJET_PLUGIN_URL . 'assets/js/admin-task-history.js',
            ['jquery'],
            SEARCHJET_VERSION,
            true
        );

        wp_localize_script('searchjet-task-history', 'searchjetTaskHistory', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce(self::NONCE_KEY),
            'strings' => [
                'loading' => __('Loading tasks...', 'searchjet-instant-search'),
                'noTasks' => __('No tasks found', 'searchjet-instant-search'),
                'error' => __('Failed to load task history', 'searchjet-instant-search'),
                'cleanupConfirm' => __('This will delete all tasks older than 30 days. Continue?', 'searchjet-instant-search'),
                'cleanupSuccess' => __('Old tasks cleaned up successfully', 'searchjet-instant-search'),
            ],
        ]);

        wp_enqueue_style(
            'searchjet-admin-tailwind',
            SEARCHJET_PLUGIN_URL . 'assets/css/admin-tailwind.css',
            [],
            '1.0.0'
        );

        wp_enqueue_style(
            'searchjet-medium-features',
            SEARCHJET_PLUGIN_URL . 'assets/css/admin-medium-features.css',
            [],
            SEARCHJET_VERSION
        );

        wp_enqueue_style(
            'searchjet-task-history',
            SEARCHJET_PLUGIN_URL . 'assets/css/task-history.css',
            [],
            '1.0.0'
        );
    }

    public static function render_page() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'searchjet-instant-search'));
        }
        ?>
        <div class="searchjet-task-history-wrapper">
            <!-- Header -->
            <div class="searchjet-task-header">
                <div class="sj-task-header-inner">
                    <div class="sj-badge-task"><?php _e('Activity Log', 'searchjet-instant-search'); ?></div>
                    <h1><?php _e('Task History', 'searchjet-instant-search'); ?></h1>
                    <p><?php _e('Monitor background operations and track the status of indexing tasks.', 'searchjet-instant-search'); ?></p>
                </div>
            </div>

            <div class="searchjet-task-main">
                <div class="searchjet-task-grid animate-fade-in">
                    <!-- Content Area -->
                    <div class="sj-task-content-area">
                        <!-- Stats Grid -->
                        <div id="searchjet-task-stats" class="sj-task-stats-grid mb-8">
                            <div class="sj-task-stat-card">
                                <span class="sj-w-stat-label"><?php _e('Total Tasks', 'searchjet-instant-search'); ?></span>
                                <div class="sj-w-stat-value">—</div>
                            </div>
                            <div class="sj-task-stat-card">
                                <span class="sj-w-stat-label"><?php _e('Success Rate', 'searchjet-instant-search'); ?></span>
                                <div class="sj-w-stat-value text-emerald-500">—</div>
                            </div>
                            <div class="sj-task-stat-card">
                                <span class="sj-w-stat-label"><?php _e('Active Tasks', 'searchjet-instant-search'); ?></span>
                                <div class="sj-w-stat-value text-blue-500">—</div>
                            </div>
                            <div class="sj-task-stat-card">
                                <span class="sj-w-stat-label"><?php _e('Failed Tasks', 'searchjet-instant-search'); ?></span>
                                <div class="sj-w-stat-value text-rose-500">—</div>
                            </div>
                        </div>

                        <!-- Filter Bar -->
                        <div class="sj-card-v3 mb-6">
                            <div class="p-6 flex flex-wrap gap-4 items-end justify-between">
                                <div class="flex flex-wrap gap-4">
                                    <div class="sj-input-group mb-0">
                                        <label class="sj-filter-label"><?php _e('Status', 'searchjet-instant-search'); ?></label>
                                        <select id="status-filter" class="sj-select-v3">
                                            <option value=""><?php _e('All Statuses', 'searchjet-instant-search'); ?></option>
                                            <option value="completed"><?php _e('Completed', 'searchjet-instant-search'); ?></option>
                                            <option value="pending"><?php _e('Pending', 'searchjet-instant-search'); ?></option>
                                            <option value="processing"><?php _e('Processing', 'searchjet-instant-search'); ?></option>
                                            <option value="failed"><?php _e('Failed', 'searchjet-instant-search'); ?></option>
                                            <option value="canceled"><?php _e('Canceled', 'searchjet-instant-search'); ?></option>
                                        </select>
                                    </div>
                                    <div class="sj-input-group mb-0">
                                        <label class="sj-filter-label"><?php _e('Task Type', 'searchjet-instant-search'); ?></label>
                                        <select id="type-filter" class="sj-select-v3">
                                            <option value=""><?php _e('All Types', 'searchjet-instant-search'); ?></option>
                                            <option value="reindex"><?php _e('Reindex', 'searchjet-instant-search'); ?></option>
                                            <option value="update"><?php _e('Update', 'searchjet-instant-search'); ?></option>
                                            <option value="delete"><?php _e('Delete', 'searchjet-instant-search'); ?></option>
                                            <option value="settings"><?php _e('Settings', 'searchjet-instant-search'); ?></option>
                                        </select>
                                    </div>
                                </div>
                                <div class="flex gap-2">
                                    <button id="refresh-btn" class="sj-btn-secondary-v3">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
                                        <span><?php _e('Refresh', 'searchjet-instant-search'); ?></span>
                                    </button>
                                    <button id="cleanup-btn" class="sj-btn-danger-v3">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                                        <span><?php _e('Clear Old Tasks', 'searchjet-instant-search'); ?></span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Task Table Card -->
                        <div class="sj-card-v3 overflow-hidden">
                            <div id="task-loading" class="p-20 text-center">
                                <div class="sj-w-spinner mb-4 mx-auto"></div>
                                <div class="sj-loading-text"><?php _e('Loading tasks...', 'searchjet-instant-search'); ?></div>
                            </div>
                            
                            <div id="task-content" class="hidden">
                                <table class="sj-task-table">
                                    <thead>
                                        <tr>
                                            <th><?php _e('Task ID', 'searchjet-instant-search'); ?></th>
                                            <th><?php _e('Type', 'searchjet-instant-search'); ?></th>
                                            <th><?php _e('Status', 'searchjet-instant-search'); ?></th>
                                            <th><?php _e('Created', 'searchjet-instant-search'); ?></th>
                                            <th><?php _e('Duration', 'searchjet-instant-search'); ?></th>
                                            <th><?php _e('Details', 'searchjet-instant-search'); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody id="task-tbody">
                                        <!-- Populated via JS -->
                                    </tbody>
                                </table>
                            </div>

                            <div id="no-tasks" class="hidden p-20 text-center">
                                <div class="sj-empty-icon">📋</div>
                                <h3 class="sj-empty-title"><?php _e('No Tasks Found', 'searchjet-instant-search'); ?></h3>
                                <p class="sj-empty-description"><?php _e('No tasks match the selected filters.', 'searchjet-instant-search'); ?></p>
                            </div>
                            
                            <!-- Inline notification container -->
                            <div id="task-notification" class="sj-task-notification hidden"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php
    }

    public static function ajax_get_history() {
        check_ajax_referer(self::NONCE_KEY, 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'searchjet-instant-search'));
        }

        $status_filter = sanitize_text_field($_POST['status_filter'] ?? '');
        $type_filter = sanitize_text_field($_POST['type_filter'] ?? '');

        // Get all tasks
        $history = TaskStatusTracker::getTaskHistory(50);
        $stats = TaskStatusTracker::getStatistics();

        // Filter tasks
        $filtered = array_filter($history, function($task) use ($status_filter, $type_filter) {
            if ($status_filter && $task['status'] !== $status_filter) {
                return false;
            }
            if ($type_filter && $task['type'] !== $type_filter) {
                return false;
            }
            return true;
        });

        wp_send_json_success([
            'tasks' => array_values($filtered),
            'statistics' => $stats,
            'total' => count($history),
        ]);
    }

    public static function ajax_cleanup() {
        check_ajax_referer(self::NONCE_KEY, 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'searchjet-instant-search'));
        }

        TaskStatusTracker::cleanupOldTasks(30);

        wp_send_json_success([
            'message' => __('Old tasks cleaned up successfully', 'searchjet-instant-search'),
        ]);
    }
}
