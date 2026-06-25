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
            'searchjet',
            __('Task History', 'searchjet'),
            __('Task History', 'searchjet'),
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
                'loading' => __('Loading task history...', 'searchjet'),
                'noTasks' => __('No tasks found', 'searchjet'),
                'error' => __('Failed to load task history', 'searchjet'),
                'cleanupConfirm' => __('This will delete all tasks older than 30 days. Continue?', 'searchjet'),
                'cleanupSuccess' => __('Old tasks cleaned up successfully', 'searchjet'),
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
            wp_die(__('Insufficient permissions', 'searchjet'));
        }
        ?>
        <div class="searchjet-task-history-wrapper">
            <!-- Premium Header -->
            <div class="searchjet-task-header">
                <div class="sj-task-header-inner">
                    <div class="sj-badge-task"><?php _e('Neural Event Log', 'searchjet'); ?></div>
                    <h1><?php _e('Task Registry', 'searchjet'); ?></h1>
                    <p><?php _e('Monitor background operations and synchronization events. Track the real-time health of your neural indexing engine.', 'searchjet'); ?></p>
                </div>
            </div>

            <div class="searchjet-task-main">
                <div class="searchjet-task-grid animate-fade-in">
                    <!-- Left Column: Tasks and Filters -->
                    <div class="sj-task-content-area">
                        <!-- Stats Grid -->
                        <div id="searchjet-task-stats" class="sj-task-stats-grid mb-8">
                            <div class="sj-task-stat-card">
                                <span class="sj-w-stat-label"><?php _e('Accumulated Events', 'searchjet'); ?></span>
                                <div class="sj-w-stat-value">—</div>
                            </div>
                            <div class="sj-task-stat-card">
                                <span class="sj-w-stat-label"><?php _e('Success Rate', 'searchjet'); ?></span>
                                <div class="sj-w-stat-value text-emerald-500">—</div>
                            </div>
                            <div class="sj-task-stat-card">
                                <span class="sj-w-stat-label"><?php _e('Active Pipelines', 'searchjet'); ?></span>
                                <div class="sj-w-stat-value text-blue-500">—</div>
                            </div>
                            <div class="sj-task-stat-card">
                                <span class="sj-w-stat-label"><?php _e('Optimization Errors', 'searchjet'); ?></span>
                                <div class="sj-w-stat-value text-rose-500">—</div>
                            </div>
                        </div>

                        <!-- Filter Bar -->
                        <div class="sj-card-v3 mb-6">
                            <div class="p-6 flex flex-wrap gap-4 items-end justify-between">
                                <div class="flex flex-wrap gap-4">
                                    <div class="sj-input-group mb-0">
                                        <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-2 block"><?php _e('Operational Status', 'searchjet'); ?></label>
                                        <select id="status-filter" class="sj-select-v3">
                                            <option value=""><?php _e('All Endpoints', 'searchjet'); ?></option>
                                            <option value="completed"><?php _e('Completed', 'searchjet'); ?></option>
                                            <option value="pending"><?php _e('Pending', 'searchjet'); ?></option>
                                            <option value="processing"><?php _e('Processing', 'searchjet'); ?></option>
                                            <option value="failed"><?php _e('Failed', 'searchjet'); ?></option>
                                            <option value="canceled"><?php _e('Canceled', 'searchjet'); ?></option>
                                        </select>
                                    </div>
                                    <div class="sj-input-group mb-0">
                                        <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-2 block"><?php _e('Event Logic', 'searchjet'); ?></label>
                                        <select id="type-filter" class="sj-select-v3">
                                            <option value=""><?php _e('All Operations', 'searchjet'); ?></option>
                                            <option value="reindex"><?php _e('Re-Index', 'searchjet'); ?></option>
                                            <option value="update"><?php _e('Update', 'searchjet'); ?></option>
                                            <option value="delete"><?php _e('Delete', 'searchjet'); ?></option>
                                            <option value="settings"><?php _e('Settings', 'searchjet'); ?></option>
                                        </select>
                                    </div>
                                </div>
                                <div class="flex gap-2">
                                    <button id="refresh-btn" class="sj-btn-secondary-v3">
                                        <span><?php _e('Sync Registry', 'searchjet'); ?></span>
                                    </button>
                                    <button id="cleanup-btn" class="sj-btn-danger-v3">
                                        <span><?php _e('Purge Legacy Logs', 'searchjet'); ?></span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Task Table Card -->
                        <div class="sj-card-v3 overflow-hidden">
                            <div id="task-loading" class="p-20 text-center">
                                <div class="sj-w-spinner mb-4 mx-auto"></div>
                                <div class="text-xs font-bold text-slate-400 uppercase tracking-widest"><?php _e('Decoding event buffer...', 'searchjet'); ?></div>
                            </div>
                            
                            <div id="task-content" class="hidden">
                                <table class="sj-task-table">
                                    <thead>
                                        <tr>
                                            <th><?php _e('Event Signature', 'searchjet'); ?></th>
                                            <th><?php _e('Logic', 'searchjet'); ?></th>
                                            <th><?php _e('State', 'searchjet'); ?></th>
                                            <th><?php _e('Timestamp', 'searchjet'); ?></th>
                                            <th><?php _e('Latency', 'searchjet'); ?></th>
                                            <th><?php _e('Payload', 'searchjet'); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody id="task-tbody">
                                        <!-- Populated via JS -->
                                    </tbody>
                                </table>
                            </div>

                            <div id="no-tasks" class="hidden p-20 text-center">
                                <div class="text-4xl mb-4">🌫️</div>
                                <h3 class="text-slate-700 font-bold mb-1"><?php _e('Registry Empty', 'searchjet'); ?></h3>
                                <p class="text-slate-400 text-sm"><?php _e('No neural events matching the selected logic were detected.', 'searchjet'); ?></p>
                            </div>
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
            wp_send_json_error(__('Insufficient permissions', 'searchjet'));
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
            wp_send_json_error(__('Insufficient permissions', 'searchjet'));
        }

        TaskStatusTracker::cleanupOldTasks(30);

        wp_send_json_success([
            'message' => __('Old tasks cleaned up successfully', 'searchjet'),
        ]);
    }
}
