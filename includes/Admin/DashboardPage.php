<?php
namespace SearchJet\Admin;

use SearchJet\API\SearchJetRemoteClient;
use SearchJet\Services\PlanManager;
use SearchJet\Services\TaskStatusTracker;
use SearchJet\Automations\Events;

class DashboardPage {

    public static function init(): void {
        add_action('admin_menu', [self::class, 'registerMenu']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueueAssets']);
        add_action('admin_head', [self::class, 'hideSecondaryMenuItems']);
        add_action('admin_footer', [self::class, 'maybeRenderChatbot']);
        add_action('wp_ajax_searchjet_save_api_key', [self::class, 'ajaxSaveApiKey']);
    }

    public static function hideSecondaryMenuItems(): void {
        ?>
        <style>
        #adminmenu a[href*="page=searchjet-bulk-reindex"],
        #adminmenu a[href*="page=searchjet-index-settings"],
        #adminmenu a[href*="page=searchjet-index-health"],
        #adminmenu a[href*="page=searchjet-automations"],
        #adminmenu a[href*="page=searchjet-agents"],
        #adminmenu a[href*="page=searchjet-task-history"],
        #adminmenu a[href*="page=searchjet-docs"] {
            display: none;
        }
        </style>
        <?php
    }

    public static function registerMenu(): void {
        add_menu_page(
            'SearchJet',
            'SearchJet',
            'manage_options',
            'searchjet',
            [self::class, 'render'],
            'dashicons-search',
            56
        );

        add_submenu_page(
            'searchjet',
            __('Dashboard', 'searchjet-instant-search'),
            __('Dashboard', 'searchjet-instant-search'),
            'manage_options',
            'searchjet',
            [self::class, 'render']
        );

        add_submenu_page(
            'searchjet',
            __('Settings', 'searchjet-instant-search'),
            __('Settings', 'searchjet-instant-search'),
            'manage_options',
            'searchjet-settings',
            ['\SearchJet\Admin\SettingsPage', 'render']
        );

        add_submenu_page(
            'searchjet',
            __('Search UI', 'searchjet-instant-search'),
            __('Search UI', 'searchjet-instant-search'),
            'manage_options',
            'searchjet-search-ui',
            ['\SearchJet\Admin\SearchUIPage', 'render']
        );

        add_submenu_page(
            'searchjet',
            __('Indexing', 'searchjet-instant-search'),
            __('Indexing', 'searchjet-instant-search'),
            'manage_options',
            'searchjet-indexing',
            ['\SearchJet\Admin\IndexingPage', 'render']
        );

        add_submenu_page(
            'searchjet',
            __('Bulk Re-Index', 'searchjet-instant-search'),
            __('Bulk Re-Index', 'searchjet-instant-search'),
            'manage_options',
            'searchjet-bulk-reindex',
            ['\SearchJet\Admin\BulkReindexPage', 'render_page']
        );

        add_submenu_page(
            'searchjet',
            __('Index Settings', 'searchjet-instant-search'),
            __('Index Settings', 'searchjet-instant-search'),
            'manage_options',
            'searchjet-index-settings',
            ['\SearchJet\Admin\IndexSettingsPage', 'render_page']
        );

        add_submenu_page(
            'searchjet',
            __('Index Health', 'searchjet-instant-search'),
            __('Index Health', 'searchjet-instant-search'),
            'manage_options',
            'searchjet-index-health',
            ['\SearchJet\Admin\IndexHealthPage', 'render_page']
        );

        add_submenu_page(
            'searchjet',
            __('Analytics', 'searchjet-instant-search'),
            __('Analytics', 'searchjet-instant-search'),
            'manage_options',
            'searchjet-analytics',
            ['\SearchJet\Admin\EnhancedSettingsPage', 'renderAnalytics']
        );

        add_submenu_page(
            'searchjet',
            __('Automations', 'searchjet-instant-search'),
            __('Automations', 'searchjet-instant-search'),
            'manage_options',
            'searchjet-automations',
            ['\SearchJet\Admin\AutomationPage', 'render']
        );

        add_submenu_page(
            'searchjet',
            __('AI Agents', 'searchjet-instant-search'),
            __('AI Agents', 'searchjet-instant-search'),
            'manage_options',
            'searchjet-agents',
            ['\SearchJet\Admin\AgentsPage', 'render']
        );

        add_submenu_page(
            'searchjet',
            __('Task History', 'searchjet-instant-search'),
            __('Task History', 'searchjet-instant-search'),
            'manage_options',
            'searchjet-task-history',
            ['\SearchJet\Admin\TaskHistoryPage', 'render_page']
        );

        add_submenu_page(
            'searchjet',
            __('Documentation', 'searchjet-instant-search'),
            __('Documentation', 'searchjet-instant-search'),
            'manage_options',
            'searchjet-docs',
            ['\SearchJet\Admin\DocumentationPage', 'render']
        );
    }

    public static function enqueueAssets($hook): void {
        if ($hook !== 'toplevel_page_searchjet') return;

        wp_enqueue_style(
            'searchjet-admin-tailwind',
            SEARCHJET_PLUGIN_URL . 'assets/css/admin-tailwind.css',
            [],
            SEARCHJET_VERSION
        );

        wp_enqueue_style(
            'searchjet-admin-enhanced',
            SEARCHJET_PLUGIN_URL . 'assets/css/admin-style-enhanced.css',
            [],
            SEARCHJET_VERSION
        );
    }

    public static function render(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'searchjet-instant-search'));
        }

        // Auto-validate if key exists but client_info is missing
        $api_key = get_option('searchjet_hosted_api_key', '');
        $client_info = get_option('searchjet_client_info', []);
        if (!empty($api_key) && empty($client_info)) {
            $info = \SearchJet\API\SearchJetRemoteClient::fetchClientInfo($api_key, false);
            if (is_array($info)) {
                update_option('searchjet_client_info', $info);
                $client_info = $info;
            }
        }
        $is_connected = !empty($client_info) && !empty($api_key);
        $limits = get_transient('searchjet_usage_limits') ?: [];
        // Keep limits in sync with client_info
        if (empty($limits) && !empty($client_info['usage_limits'])) {
            $limits = $client_info['usage_limits'];
        }

        delete_transient('searchjet_document_count');
        $indexed_count = SearchJetRemoteClient::fetchDocumentCount();
        if ($indexed_count === null) {
            usleep(500000);
            $indexed_count = SearchJetRemoteClient::fetchDocumentCount();
        }
        $indexed_count = $indexed_count ?? 0;
        $plan = strtolower($client_info['plan'] ?? 'free');
        $is_free_plan = $plan === 'free';

        $task_history = TaskStatusTracker::getTaskHistory(5);
        $task_stats = TaskStatusTracker::getStatistics();
        $last_reindex = get_option('searchjet_last_reindex_time', 0);
        $features = PlanManager::get_all_features();

        $searches_today = get_transient('searchjet_searches_today') ?: 0;

        $daily_health = null;
        if (class_exists(Events::class) && method_exists(Events::class, 'dailyHealthSnapshot')) {
            $daily_health = Events::dailyHealthSnapshot();
        }

        $has_woocommerce = class_exists('WooCommerce');
        $reindex_age = $last_reindex ? human_time_diff($last_reindex) : null;

        $search_used = $limits['used_search_queries'] ?? 0;
        $search_limit = \SearchJet\Services\PlanManager::get_limit('search_queries_per_month');
        $search_pct = $search_limit ? round(($search_used / $search_limit) * 100) : 0;

        ?>
        <div class="searchjet-admin-wrap min-h-screen bg-gradient-to-br from-slate-50 to-slate-100">
            <div class="bg-gradient-to-r from-[#152A53] to-[#2563eb] text-white px-8 py-6 shadow-lg">
                <div class="max-w-6xl mx-auto flex items-center justify-between">
                    <div>
                        <h1 class="text-3xl text-white mb-1"><?php esc_html_e('Dashboard', 'searchjet-instant-search'); ?></h1>
                        <p class="text-blue-100 text-xl"><?php esc_html_e('SearchJet AI-Powered Instant Search', 'searchjet-instant-search'); ?></p>
                    </div>
                    <div class="searchjet-connection-status flex items-center gap-2 bg-white px-4 py-2 rounded-lg shadow-lg border-2 border-yellow-400">
                        <div class="searchjet-connection-indicator w-2 h-2 bg-green-500 rounded-full animate-pulse <?php echo $is_connected ? 'connected' : ''; ?>"></div>
                        <div>
                            <strong class="text-sm text-[#152A53]"><?php echo $is_connected ? esc_html__('Connected', 'searchjet-instant-search') : esc_html__('Not Connected', 'searchjet-instant-search'); ?></strong>
                            <?php if ($is_connected): ?>
                                <div class="text-xs text-slate-500"><?php printf(esc_html__('Plan: %s', 'searchjet-instant-search'), esc_html(PlanManager::get_plan_display_name($plan))); ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="searchjet-content max-w-6xl mx-auto">

                <?php if (!$is_connected): ?>
                    <div class="searchjet-setup-banner">
                        <div class="searchjet-setup-content">
                            <h2><?php esc_html_e('Get Started with SearchJet', 'searchjet-instant-search'); ?></h2>
                            <p><?php esc_html_e('Enable AI-powered instant search in 2 minutes', 'searchjet-instant-search'); ?></p>
                            <button type="button" class="searchjet-btn searchjet-btn-primary searchjet-btn-lg" id="searchjet-start-setup">
                                <?php esc_html_e('Start Setup Wizard', 'searchjet-instant-search'); ?>
                            </button>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($is_connected): ?>

                    <!-- System Status Bar -->
                    <div class="searchjet-card" style="display:flex;flex-wrap:wrap;gap:16px;padding:16px 24px;align-items:center;">
                        <div style="display:flex;align-items:center;gap:8px;font-size:14px;">
                            <span style="width:10px;height:10px;border-radius:50%;display:inline-block;background:<?php echo $is_connected ? '#28a745' : '#dc3545'; ?>;"></span>
                            <strong><?php echo $is_connected ? esc_html__('API Connected', 'searchjet-instant-search') : esc_html__('API Disconnected', 'searchjet-instant-search'); ?></strong>
                        </div>
                        <div style="display:flex;align-items:center;gap:8px;font-size:14px;color:#6c757d;">
                            <img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-file-gray.svg'); ?>" alt="" width="16" height="16" style="display:block;">
                            <span><?php printf(esc_html__('%d Indexed', 'searchjet-instant-search'), (int) $indexed_count); ?></span>
                        </div>
                        <div style="display:flex;align-items:center;gap:8px;font-size:14px;color:#6c757d;">
                            <img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-refresh-gray.svg'); ?>" alt="" width="16" height="16" style="display:block;">
                            <span><?php echo $reindex_age ? esc_html(sprintf(__('Last reindex: %s ago', 'searchjet-instant-search'), $reindex_age)) : esc_html__('Not yet indexed', 'searchjet-instant-search'); ?></span>
                        </div>
                        <?php if ($has_woocommerce): ?>
                            <div style="display:flex;align-items:center;gap:8px;font-size:14px;background:#d4edda;color:#155724;padding:4px 10px;border-radius:12px;">
                                <img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-check-green-dark.svg'); ?>" alt="" width="14" height="14" style="display:block;">
                                <span><?php esc_html_e('WooCommerce', 'searchjet-instant-search'); ?></span>
                            </div>
                        <?php endif; ?>
                        <div style="flex:1;text-align:right;font-size:13px;color:#6c757d;">
                            <?php printf(esc_html(_n('%d active task', '%d active tasks', (int) ($task_stats['total_active'] ?? 0), 'searchjet-instant-search')), (int) ($task_stats['total_active'] ?? 0)); ?>
                        </div>
                    </div>

                    <?php if ($indexed_count === 0): ?>
                        <div class="bg-gradient-to-r from-blue-900 to-blue-600 rounded-xl p-6 mb-8 text-white">
                            <h3 class="text-xl text-white font-bold mb-4"><?php esc_html_e('Great! You\'re connected to SearchJet', 'searchjet-instant-search'); ?></h3>
                            <p class="text-blue-100 mb-6"><?php esc_html_e('Complete these steps to activate your search:', 'searchjet-instant-search'); ?></p>
                            <div class="space-y-4">
                                <div class="flex items-center space-x-4 bg-white/20 rounded-lg p-4">
                                    <span class="w-8 h-8 bg-green-500 rounded-full flex items-center justify-center"><img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-status-check-white.svg'); ?>" alt="" width="16" height="16" style="display:block;"></span>
                                    <span class="text-white/90"><?php esc_html_e('Connected to SearchJet', 'searchjet-instant-search'); ?></span>
                                </div>
                                <div class="flex items-center justify-between bg-white/10 rounded-lg p-4">
                                    <div class="flex items-center space-x-4">
                                        <span class="w-8 h-8 bg-yellow-500 rounded-full flex items-center justify-center"><img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-status-clock-white.svg'); ?>" alt="" width="16" height="16" style="display:block;"></span>
                                        <span class="text-white/90"><?php esc_html_e('Index your content', 'searchjet-instant-search'); ?></span>
                                    </div>
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=searchjet-indexing')); ?>" class="bg-white text-blue-600 px-4 py-2 rounded-lg text-sm font-medium hover:bg-blue-50 transition-colors">
                                        <?php esc_html_e('Index Now', 'searchjet-instant-search'); ?>
                                    </a>
                                </div>
                                <div class="flex items-center space-x-4 bg-white/10 rounded-lg p-4">
                                    <span class="w-8 h-8 bg-gray-400 rounded-full flex items-center justify-center"><img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-status-clock-white.svg'); ?>" alt="" width="16" height="16" style="display:block;"></span>
                                    <span class="text-white/90"><?php esc_html_e('Test search functionality', 'searchjet-instant-search'); ?></span>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php
                    if ($is_free_plan) {
                        echo '<div class="searchjet-alert searchjet-alert-info bg-gradient-to-r from-amber-100 via-yellow-100 to-orange-200 border border-amber-400 rounded-2xl p-5 mb-6 shadow-lg">';
                        echo '<div class="flex flex-col items-center gap-1"><strong class="text-amber-950 text-xl font-extrabold tracking-wide">' . esc_html__('Using Free Tier:', 'searchjet-instant-search') . '</strong><br>';
                        echo '<span class="text-amber-800">' . esc_html__('You are limited to 1,000 search queries and 200 indexed pages per month. For more features, upgrade at ', 'searchjet-instant-search');
                        echo '<a href="https://searchjetengine.com/pricing" target="_blank" class="font-semibold text-amber-700 hover:text-amber-900 underline decoration-amber-400 hover:decoration-amber-600">SearchJet Pricing</a>.</span></div>';
                        echo '</div>';
                    }
                    ?>

                    <?php self::renderOngoingGuidance($limits, $indexed_count, $client_info, $features); ?>

                    <!-- Feature Usage Grid -->
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
                        <div class="bg-white rounded-xl p-6 text-center border border-blue-200 shadow-lg hover:shadow-xl transition-shadow">
                            <div class="text-4xl font-bold mb-2 bg-gradient-to-r from-blue-900 to-blue-600 bg-clip-text text-transparent">
                                <?php echo number_format($search_used); ?>
                            </div>
                            <div class="text-gray-600 text-sm mb-3"><?php esc_html_e('Searches This Month', 'searchjet-instant-search'); ?></div>
                            <?php if ($search_limit): ?>
                                <div class="w-full bg-gray-200 rounded-full h-2 mb-1">
                                    <div class="bg-gradient-to-r from-blue-900 to-blue-600 h-2 rounded-full" style="width: <?php echo (int) min(100, $search_pct); ?>%"></div>
                                </div>
                                <div class="text-xs <?php echo $search_pct > 80 ? 'text-red-500 font-semibold' : 'text-gray-500'; ?>">
                                    <?php printf(esc_html__('%s of %s used', 'searchjet-instant-search'), number_format($search_used), number_format($search_limit)); ?>
                                </div>
                            <?php else: ?>
                                <div class="text-xs text-gray-500"><?php esc_html_e('Unlimited', 'searchjet-instant-search'); ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="bg-white rounded-xl p-6 text-center border border-blue-200 shadow-lg hover:shadow-xl transition-shadow">
                            <div class="text-4xl font-bold mb-2 bg-gradient-to-r from-blue-900 to-blue-600 bg-clip-text text-transparent">
                                <?php echo number_format($indexed_count); ?>
                            </div>
                            <div class="text-gray-600 text-sm mb-3"><?php esc_html_e('Indexed Documents', 'searchjet-instant-search'); ?></div>
                            <?php
                            $max_pages = \SearchJet\Services\PlanManager::get_limit('max_indexed_pages');
                            ?>
                            <?php if ($indexed_count === 0): ?>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=searchjet-indexing')); ?>" class="bg-blue-600 text-white px-3 py-1.5 rounded-lg text-xs font-medium hover:bg-blue-700 transition-colors inline-block">
                                    <?php esc_html_e('Start Indexing', 'searchjet-instant-search'); ?>
                                </a>
                            <?php elseif ($max_pages > 0): ?>
                                <div class="w-full bg-gray-200 rounded-full h-2 mb-1">
                                    <div class="bg-gradient-to-r from-blue-900 to-blue-600 h-2 rounded-full" style="width: <?php echo (int) min(100, ($indexed_count / $max_pages) * 100); ?>%"></div>
                                </div>
                                <div class="text-xs text-gray-500">
                                    <?php printf(esc_html__('%s of %s', 'searchjet-instant-search'), number_format($indexed_count), number_format($max_pages)); ?>
                                </div>
                            <?php else: ?>
                                <div class="text-xs text-gray-500"><?php esc_html_e('Unlimited', 'searchjet-instant-search'); ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="bg-white rounded-xl p-6 text-center border border-blue-200 shadow-lg hover:shadow-xl transition-shadow">
                            <div class="text-4xl font-bold mb-2 bg-gradient-to-r from-blue-900 to-blue-600 bg-clip-text text-transparent">
                                <?php echo (int) \SearchJet\Services\PlanManager::get_reindexes_today(); ?>
                            </div>
                            <div class="text-gray-600 text-sm mb-3"><?php esc_html_e('Reindexes Today', 'searchjet-instant-search'); ?></div>
                            <?php $reindex_limit = \SearchJet\Services\PlanManager::get_limit('reindexing_per_day'); ?>
                            <?php if ($reindex_limit > 0): ?>
                                <div class="text-xs text-gray-500">
                                    <?php printf(esc_html__('Limit: %s/day', 'searchjet-instant-search'), esc_html($reindex_limit)); ?>
                                </div>
                            <?php endif; ?>
                            <?php if ($reindex_age): ?>
                                <div class="text-xs text-gray-400 mt-1"><?php printf(esc_html__('Last: %s ago', 'searchjet-instant-search'), esc_html($reindex_age)); ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="bg-white rounded-xl p-6 text-center border border-blue-200 shadow-lg hover:shadow-xl transition-shadow">
                            <div class="text-4xl font-bold mb-2" style="color:#2563eb;">
                                <?php echo esc_html(ucfirst(PlanManager::get_plan_display_name($plan))); ?>
                            </div>
                            <div class="text-gray-600 text-sm mb-3"><?php esc_html_e('Current Plan', 'searchjet-instant-search'); ?></div>
                            <div class="text-xs text-gray-500">
                                <?php echo $is_free_plan
                                    ? '<a href="https://searchjetengine.com/pricing" target="_blank" class="text-blue-600 font-medium hover:underline">' . esc_html__('Upgrade for more', 'searchjet-instant-search') . '</a>'
                                    : esc_html__('All features active', 'searchjet-instant-search'); ?>
                            </div>
                        </div>
                    </div>

                    <!-- Recent Activity -->
                    <?php if (!empty($task_history)): ?>
                    <div class="searchjet-card mb-8">
                        <h2 style="display:flex;align-items:center;gap:8px;margin-bottom:16px;">
                            <img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-clock-indigo.svg'); ?>" alt="" width="18" height="18" style="display:block;">
                            <?php esc_html_e('Recent Activity', 'searchjet-instant-search'); ?>
                        </h2>
                        <div style="display:flex;flex-direction:column;gap:8px;">
                            <?php foreach ($task_history as $task):
                                $status_icon = '';
                                $status_color = '';
                                switch ($task['status']) {
                                    case 'completed': $status_icon = SEARCHJET_PLUGIN_URL . 'assets/img/dash-status-check-green.svg'; $status_color = '#28a745'; break;
                                    case 'failed': $status_icon = SEARCHJET_PLUGIN_URL . 'assets/img/dash-status-x-red.svg'; $status_color = '#dc3545'; break;
                                    case 'processing': $status_icon = SEARCHJET_PLUGIN_URL . 'assets/img/dash-status-clock-amber.svg'; $status_color = '#ffc107'; break;
                                    case 'pending': $status_icon = SEARCHJET_PLUGIN_URL . 'assets/img/dash-status-dot-gray.svg'; $status_color = '#6c757d'; break;
                                    default: $status_icon = SEARCHJET_PLUGIN_URL . 'assets/img/dash-status-dot-gray.svg'; $status_color = '#6c757d'; break;
                                }
                                $time_ago = isset($task['updated_at']) ? human_time_diff($task['updated_at']) : (isset($task['created_at']) ? human_time_diff($task['created_at']) : '');
                                $type_label = ucfirst($task['type'] ?? __('unknown', 'searchjet-instant-search'));
                            ?>
                                <div style="display:flex;align-items:center;gap:12px;padding:10px 14px;background:#f8f9fa;border-radius:8px;border-left:3px solid <?php echo esc_attr($status_color); ?>;">
                                    <span style="display:inline-flex;align-items:center;justify-content:center;"><img src="<?php echo esc_url($status_icon); ?>" alt="" width="16" height="16" style="display:block;"></span>
                                    <div style="flex:1;">
                                        <strong style="font-size:14px;color:#212529;"><?php echo esc_html($type_label); ?></strong>
                                        <span style="font-size:13px;color:#6c757d;margin-left:8px;"><?php echo $time_ago ? esc_html(sprintf(__('%s ago', 'searchjet-instant-search'), $time_ago)) : ''; ?></span>
                                    </div>
                                    <span style="font-size:12px;padding:2px 8px;border-radius:10px;background:<?php echo esc_attr($status_color); ?>20;color:<?php echo esc_attr($status_color); ?>;font-weight:500;">
                                        <?php echo esc_html(ucfirst($task['status'])); ?>
                                    </span>
                                    <?php if (!empty($task['metadata']['post_count'])): ?>
                                        <span style="font-size:12px;color:#6c757d;"><?php printf(esc_html__('%d posts', 'searchjet-instant-search'), (int) $task['metadata']['post_count']); ?></span>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div style="margin-top:12px;">
                            <a href="<?php echo esc_url(admin_url('admin.php?page=searchjet-task-history')); ?>" class="searchjet-btn searchjet-btn-sm searchjet-btn-secondary">
                                <?php esc_html_e('View All Tasks', 'searchjet-instant-search'); ?>
                            </a>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Search Health -->
                    <?php if ($daily_health && !empty($daily_health['payload'])): $health = $daily_health['payload']; ?>
                    <div class="searchjet-card mb-8">
                        <h2 style="display:flex;align-items:center;gap:8px;margin-bottom:16px;">
                            <img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-zap-indigo.svg'); ?>" alt="" width="18" height="18" style="display:block;">
                            <?php esc_html_e('Search Health', 'searchjet-instant-search'); ?>
                        </h2>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div class="bg-white rounded-lg p-4 border border-gray-100 text-center">
                                <div class="text-2xl font-bold text-blue-600"><?php echo esc_html($health['total_searches'] ?? 0); ?></div>
                                <div class="text-xs text-gray-500 mt-1"><?php esc_html_e('Total Searches', 'searchjet-instant-search'); ?></div>
                            </div>
                            <div class="bg-white rounded-lg p-4 border border-gray-100 text-center">
                                <div class="text-2xl font-bold text-amber-500"><?php echo esc_html($health['zero_results'] ?? 0); ?></div>
                                <div class="text-xs text-gray-500 mt-1"><?php esc_html_e('Zero-Result Queries', 'searchjet-instant-search'); ?></div>
                            </div>
                            <div class="bg-white rounded-lg p-4 border border-gray-100 text-center">
                                <div class="text-2xl font-bold text-green-600"><?php echo esc_html($searches_today); ?></div>
                                <div class="text-xs text-gray-500 mt-1"><?php esc_html_e('Searches Today', 'searchjet-instant-search'); ?></div>
                            </div>
                        </div>
                        <?php if (!empty($health['top_queries'])): ?>
                            <div style="margin-top:16px;">
                                <strong style="font-size:14px;color:#212529;"><?php esc_html_e('Top Queries', 'searchjet-instant-search'); ?></strong>
                                <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:8px;">
                                    <?php foreach (array_slice($health['top_queries'], 0, 5) as $q): ?>
                                        <span style="padding:4px 12px;background:#e9ecef;border-radius:12px;font-size:13px;color:#495057;"><?php echo esc_html(is_string($q) ? $q : ($q['query'] ?? '')); ?></span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                <?php endif; ?>

                <!-- Quick Access -->
                <div class="searchjet-card mb-8">
                    <h2 style="display:flex;align-items:center;gap:8px;margin-bottom:16px;">
                        <img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-chart-indigo.svg'); ?>" alt="" width="18" height="18" style="display:block;">
                        <?php esc_html_e('Quick Access', 'searchjet-instant-search'); ?>
                    </h2>
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=searchjet-bulk-reindex')); ?>" class="searchjet-quick-card">
                            <div class="searchjet-quick-icon" style="background:#e8f4fd;">
                                <img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-refresh-blue.svg'); ?>" alt="" width="22" height="22" style="display:block;">
                            </div>
                            <div>
                                <strong><?php esc_html_e('Bulk Re-Index', 'searchjet-instant-search'); ?></strong>
                                <span><?php esc_html_e('Full or targeted content reindexing', 'searchjet-instant-search'); ?></span>
                            </div>
                        </a>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=searchjet-index-settings')); ?>" class="searchjet-quick-card">
                            <div class="searchjet-quick-icon" style="background:#f0f0ff;">
                                <img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-sliders-indigo.svg'); ?>" alt="" width="22" height="22" style="display:block;">
                            </div>
                            <div>
                                <strong><?php esc_html_e('Index Settings', 'searchjet-instant-search'); ?></strong>
                                <span><?php esc_html_e('Configure post types, taxonomies & fields', 'searchjet-instant-search'); ?></span>
                            </div>
                        </a>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=searchjet-index-health')); ?>" class="searchjet-quick-card">
                            <div class="searchjet-quick-icon" style="background:#fff0f0;">
                                <img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-zap-red.svg'); ?>" alt="" width="22" height="22" style="display:block;">
                            </div>
                            <div>
                                <strong><?php esc_html_e('Index Health', 'searchjet-instant-search'); ?></strong>
                                <span><?php esc_html_e('Monitor index status & errors', 'searchjet-instant-search'); ?></span>
                            </div>
                        </a>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=searchjet-automations')); ?>" class="searchjet-quick-card">
                            <div class="searchjet-quick-icon" style="background:#fff8e8;">
                                <img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-chart-amber.svg'); ?>" alt="" width="22" height="22" style="display:block;">
                            </div>
                            <div>
                                <strong><?php esc_html_e('Automations', 'searchjet-instant-search'); ?></strong>
                                <span><?php esc_html_e('Workflows, n8n & Zapier integrations', 'searchjet-instant-search'); ?></span>
                            </div>
                        </a>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=searchjet-agents')); ?>" class="searchjet-quick-card">
                            <div class="searchjet-quick-icon" style="background:#f0fdf4;">
                                <img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-pin-green.svg'); ?>" alt="" width="22" height="22" style="display:block;">
                            </div>
                            <div>
                                <strong><?php esc_html_e('AI Agents', 'searchjet-instant-search'); ?></strong>
                                <span><?php esc_html_e('Manage AI search & content agents', 'searchjet-instant-search'); ?></span>
                            </div>
                        </a>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=searchjet-task-history')); ?>" class="searchjet-quick-card">
                            <div class="searchjet-quick-icon" style="background:#f5f0ff;">
                                <img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-clock-purple.svg'); ?>" alt="" width="22" height="22" style="display:block;">
                            </div>
                            <div>
                                <strong><?php esc_html_e('Task History', 'searchjet-instant-search'); ?></strong>
                                <span><?php esc_html_e('View past reindex & automation tasks', 'searchjet-instant-search'); ?></span>
                            </div>
                        </a>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=searchjet-docs')); ?>" class="searchjet-quick-card">
                            <div class="searchjet-quick-icon" style="background:#f8f9fa;">
                                <img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-chip-gray.svg'); ?>" alt="" width="22" height="22" style="display:block;">
                            </div>
                            <div>
                                <strong><?php esc_html_e('Documentation', 'searchjet-instant-search'); ?></strong>
                                <span><?php esc_html_e('Guides, API reference & changelog', 'searchjet-instant-search'); ?></span>
                            </div>
                        </a>
                    </div>
                </div>

                <!-- How It Works Button -->
                <div class="searchjet-card mb-8" style="display:flex;align-items:center;justify-content:space-between;padding:16px 24px;">
                    <div style="display:flex;align-items:center;gap:10px;">
                        <img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-search-navy.svg'); ?>" alt="" width="18" height="18" style="display:block;">
                        <span style="font-size:14px;font-weight:600;color:#152A53;"><?php esc_html_e('How It Works', 'searchjet-instant-search'); ?></span>
                        <span style="font-size:13px;color:#6c757d;"><?php esc_html_e('See how AI-powered search works on your site', 'searchjet-instant-search'); ?></span>
                    </div>
                    <button type="button" class="searchjet-btn searchjet-btn-secondary" id="searchjet-show-how-it-works" style="white-space:nowrap;">
                        <img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-help-gray.svg'); ?>" alt="" width="14" height="14" style="display:block;margin-right:6px;">
                        <?php esc_html_e('View Demo', 'searchjet-instant-search'); ?>
                    </button>
                </div>

                <!-- Environment Info -->
                <div class="searchjet-card mb-8">
                    <h2 style="display:flex;align-items:center;gap:8px;cursor:pointer;" onclick="var e=document.getElementById('env-details');e.style.display=e.style.display==='none'?'block':'none';">
                        <img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-help-indigo.svg'); ?>" alt="" width="18" height="18" style="display:block;">
                        <?php esc_html_e('System Information', 'searchjet-instant-search'); ?>
                        <span style="font-size:12px;color:#6c757d;font-weight:400;"><?php esc_html_e('(click to expand)', 'searchjet-instant-search'); ?></span>
                    </h2>
                    <div id="env-details" style="display:none;margin-top:12px;">
                        <table class="searchjet-table" style="width:100%;border-collapse:collapse;">
                            <tbody>
                                <tr><td style="padding:8px 12px;border-bottom:1px solid #f1f3f5;font-size:13px;color:#6c757d;width:200px;"><?php esc_html_e('Site URL', 'searchjet-instant-search'); ?></td><td style="padding:8px 12px;border-bottom:1px solid #f1f3f5;font-size:13px;color:#212529;"><?php echo esc_html(home_url('/')); ?></td></tr>
                                <tr><td style="padding:8px 12px;border-bottom:1px solid #f1f3f5;font-size:13px;color:#6c757d;"><?php esc_html_e('WordPress', 'searchjet-instant-search'); ?></td><td style="padding:8px 12px;border-bottom:1px solid #f1f3f5;font-size:13px;color:#212529;"><span class="searchjet-debug-badge"><?php echo esc_html(get_bloginfo('version')); ?></span></td></tr>
                                <tr><td style="padding:8px 12px;border-bottom:1px solid #f1f3f5;font-size:13px;color:#6c757d;"><?php esc_html_e('PHP', 'searchjet-instant-search'); ?></td><td style="padding:8px 12px;border-bottom:1px solid #f1f3f5;font-size:13px;color:#212529;"><span class="searchjet-debug-badge"><?php echo esc_html(PHP_VERSION); ?></span></td></tr>
                                <tr><td style="padding:8px 12px;border-bottom:1px solid #f1f3f5;font-size:13px;color:#6c757d;"><?php esc_html_e('Plugin Version', 'searchjet-instant-search'); ?></td><td style="padding:8px 12px;border-bottom:1px solid #f1f3f5;font-size:13px;color:#212529;"><span class="searchjet-debug-badge"><?php echo esc_html(SEARCHJET_VERSION); ?></span></td></tr>
                                <tr><td style="padding:8px 12px;border-bottom:1px solid #f1f3f5;font-size:13px;color:#6c757d;"><?php esc_html_e('WooCommerce', 'searchjet-instant-search'); ?></td><td style="padding:8px 12px;border-bottom:1px solid #f1f3f5;font-size:13px;color:#212529;"><?php echo $has_woocommerce ? '<span style="color:#28a745;"><img src="' . esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-status-check-green.svg') . '" alt="" width="14" height="14" style="display:inline-block;vertical-align:-2px;margin-right:4px;"> ' . esc_html__('Active', 'searchjet-instant-search') . '</span>' : '<span style="color:#6c757d;">' . esc_html__('Not detected', 'searchjet-instant-search') . '</span>'; ?></td></tr>
                                <?php if ($is_connected): ?>
                                <tr><td style="padding:8px 12px;border-bottom:1px solid #f1f3f5;font-size:13px;color:#6c757d;"><?php esc_html_e('Plan', 'searchjet-instant-search'); ?></td><td style="padding:8px 12px;border-bottom:1px solid #f1f3f5;font-size:13px;color:#212529;"><span class="searchjet-status <?php echo $is_free_plan ? 'searchjet-status-warning' : 'searchjet-status-connected'; ?>"><?php echo esc_html(PlanManager::get_plan_display_name($plan)); ?></span></td></tr>
                                <tr><td style="padding:8px 12px;border-bottom:1px solid #f1f3f5;font-size:13px;color:#6c757d;"><?php esc_html_e('Task Status', 'searchjet-instant-search'); ?></td><td style="padding:8px 12px;border-bottom:1px solid #f1f3f5;font-size:13px;color:#212529;"><?php printf(esc_html__('%d active, %d completed', 'searchjet-instant-search'), (int) ($task_stats['total_active'] ?? 0), (int) ($task_stats['total_completed'] ?? 0)); ?></td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Live Search Journey -->
        <script>
        var searchjetImgUrl = '<?php echo esc_js(SEARCHJET_PLUGIN_URL . 'assets/img/'); ?>';
        var sampleQueries = [
            { typed: 'wirelss headphnes', corrected: 'wireless headphones', results: [
                { icon: 'dash-product-headphones', title: 'Wireless Headphones Pro', rating: '★★★★☆', reviews: '128', price: '$79.99', stock: 'In Stock', category: 'Electronics > Audio > Headphones' },
                { icon: 'dash-product-music', title: 'Wireless Earbuds Mini', rating: '★★★★★', reviews: '89', price: '$49.99', stock: 'In Stock', category: 'Electronics > Audio > Earbuds' }
            ]},
            { typed: 'runing shoess', corrected: 'running shoes', results: [
                { icon: 'dash-product-shoe', title: 'Running Shoes Ultra', rating: '★★★★★', reviews: '256', price: '$129.99', stock: 'In Stock', category: 'Sports > Footwear > Running' },
                { icon: 'dash-product-runner', title: 'Marathon Pro Trainer', rating: '★★★★☆', reviews: '184', price: '$99.99', stock: 'Low Stock', category: 'Sports > Footwear > Running' }
            ]},
            { typed: 'offee mugs', corrected: 'coffee mugs', results: [
                { icon: 'dash-product-coffee', title: 'Ceramic Coffee Mug Set', rating: '★★★★★', reviews: '312', price: '$24.99', stock: 'In Stock', category: 'Kitchen > Drinkware > Mugs' },
                { icon: 'dash-product-teapot', title: 'Travel Coffee Tumbler', rating: '★★★★☆', reviews: '167', price: '$34.99', stock: 'In Stock', category: 'Kitchen > Drinkware > Travel' }
            ]}
        ];
        var currentQueryIndex = 0;
        var journeyRunning = false;
        var journeyAnimInterval = null;

        function startJourneyAnim() {
            if (journeyRunning) return;
            journeyRunning = true;
            step1();
        }

        function stopJourneyAnim() {
            journeyRunning = false;
            if (journeyAnimInterval) { clearInterval(journeyAnimInterval); journeyAnimInterval = null; }
        }

        function step1() {
            var q = sampleQueries[currentQueryIndex];
            var el = document.getElementById('searchjet-typed-text');
            var list = document.getElementById('searchjet-results-list');
            if (!el || !list) { journeyRunning = false; return; }

            list.innerHTML = '';
            document.querySelectorAll('.searchjet-journey-processing-item .check').forEach(function(c) {
                c.innerHTML = '<img src="' + searchjetImgUrl + 'dash-clock-gray.svg" alt="" width="16" height="16" style="display:block;">';
            });

            var i = 0;
            el.textContent = '';
            journeyAnimInterval = setInterval(function() {
                if (i < q.typed.length) { el.textContent += q.typed[i]; i++; }
                else { clearInterval(journeyAnimInterval); setTimeout(step2, 400); }
            }, 60);
        }

        function step2() {
            var items = ['searchjet-proc-typo', 'searchjet-proc-intent', 'searchjet-proc-rank'];
            var idx = 0;
            var pi = setInterval(function() {
                if (idx < items.length) {
                    var el = document.getElementById(items[idx]);
                    if (el) {
                        var c = el.querySelector('.check');
                        c.innerHTML = '<img src="' + searchjetImgUrl + 'dash-check-green.svg" alt="" width="16" height="16" style="display:block;">';
                    }
                    idx++;
                } else { clearInterval(pi); setTimeout(step3, 300); }
            }, 350);
        }

        function step3() {
            var q = sampleQueries[currentQueryIndex];
            var list = document.getElementById('searchjet-results-list');
            if (!list) { journeyRunning = false; return; }

            list.innerHTML = '';
            q.results.forEach(function(r, i) {
                setTimeout(function() {
                    var card = document.createElement('div');
                    card.className = 'searchjet-journey-result-card';
                    card.innerHTML = '<div class="searchjet-journey-result-img"><img src="' + searchjetImgUrl + r.icon + '.svg" alt="" width="24" height="24" style="display:block;"></div>' +
                        '<div class="searchjet-journey-result-info"><div class="searchjet-journey-result-title">' + r.title + '</div>' +
                        '<div class="searchjet-journey-result-meta"><span class="searchjet-journey-result-rating">' + r.rating + '</span>' +
                        '<span>(' + r.reviews + ')</span><span class="searchjet-journey-result-price">' + r.price + '</span>' +
                        '<span class="searchjet-journey-result-stock">' + r.stock + '</span></div>' +
                        '<div style="font-size:12px;color:#64748b;margin-top:4px;">' + r.category + '</div></div>';
                    list.appendChild(card);
                }, i * 200);
            });

            setTimeout(function() {
                currentQueryIndex = (currentQueryIndex + 1) % sampleQueries.length;
                journeyRunning = false;
                setTimeout(startJourneyAnim, 3500);
            }, q.results.length * 200 + 500);
        }

        function showHowItWorksModal() {
            var overlay = document.createElement('div');
            overlay.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(21,42,83,0.6);z-index:100000;display:flex;align-items:center;justify-content:center;animation:fadeIn 0.2s ease;';

            var modal = document.createElement('div');
            modal.style.cssText = 'background:#fff;border-radius:16px;max-width:800px;width:92%;max-height:88vh;box-shadow:0 25px 60px rgba(0,0,0,0.3);overflow:hidden;transform:translateY(0);animation:slideUp 0.3s ease;display:flex;flex-direction:column;';

            var header = document.createElement('div');
            header.style.cssText = 'background:linear-gradient(135deg,#152A53,#2563eb);padding:24px 28px;position:relative;flex-shrink:0;';
            header.innerHTML = '<div style="display:flex;align-items:center;gap:12px;">' +
                '<div style="width:40px;height:40px;background:rgba(255,255,255,0.15);border-radius:10px;display:flex;align-items:center;justify-content:center;">' +
                '<img src="' + searchjetImgUrl + 'dash-search-white.svg" alt="" width="22" height="22" style="display:block;"></div>' +
                '<div><h2 style="margin:0;font-size:20px;font-weight:700;color:white;"><?php echo esc_js(__('Welcome to SearchJet!', 'searchjet-instant-search')); ?></h2>' +
                '<p style="margin:4px 0 0;font-size:13px;color:rgba(255,255,255,0.75);"><?php echo esc_js(__('Watch what happens when a visitor searches on your site', 'searchjet-instant-search')); ?></p></div></div>' +
                '<button id="how-it-works-close" style="position:absolute;top:16px;right:16px;width:32px;height:32px;border-radius:50%;border:none;background:rgba(255,255,255,0.15);color:white;font-size:18px;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:background 0.2s;" onmouseover="this.style.background=\'rgba(255,255,255,0.25)\'" onmouseout="this.style.background=\'rgba(255,255,255,0.15)\'">&times;</button>';

            var body = document.createElement('div');
            body.style.cssText = 'padding:28px;overflow-y:auto;flex:1;';
            body.innerHTML =
                '<div class="searchjet-journey">' +
                '<div class="searchjet-journey-story">' +
                '<div class="searchjet-journey-step" id="modal-step-typing">' +
                '<div class="searchjet-journey-step-label"><span class="step-icon typing"><img src="' + searchjetImgUrl + 'dash-message-blue.svg" alt="" width="18" height="18" style="display:block;"></span><?php echo esc_js(__('Step 1: Visitor Types', 'searchjet-instant-search')); ?></div>' +
                '<div class="searchjet-journey-typing"><div class="searchjet-journey-searchbox"><span class="searchjet-journey-typed-text" id="modal-typed-text"></span><span class="cursor"></span></div></div>' +
                '</div>' +
                '<div class="searchjet-journey-arrow"><img src="' + searchjetImgUrl + 'dash-arrowdown-light.svg" alt="" width="24" height="24" style="display:block;"></div>' +
                '<div class="searchjet-journey-step" id="modal-step-processing">' +
                '<div class="searchjet-journey-step-label"><span class="step-icon processing"><img src="' + searchjetImgUrl + 'dash-clock-amber.svg" alt="" width="18" height="18" style="display:block;"></span><?php echo esc_js(__('Step 2: AI Processing (~30ms)', 'searchjet-instant-search')); ?></div>' +
                '<div class="searchjet-journey-processing-content">' +
                '<div class="searchjet-journey-processing-item" id="modal-proc-typo"><span class="check pending"><img src="' + searchjetImgUrl + 'dash-clock-gray.svg" alt="" width="16" height="16" style="display:block;"></span><span><?php echo esc_js(__('Typo detected: wirelss → wireless', 'searchjet-instant-search')); ?></span></div>' +
                '<div class="searchjet-journey-processing-item" id="modal-proc-intent"><span class="check pending"><img src="' + searchjetImgUrl + 'dash-clock-gray.svg" alt="" width="16" height="16" style="display:block;"></span><span><?php echo esc_js(__('Intent understood: headphones', 'searchjet-instant-search')); ?></span></div>' +
                '<div class="searchjet-journey-processing-item" id="modal-proc-rank"><span class="check pending"><img src="' + searchjetImgUrl + 'dash-clock-gray.svg" alt="" width="16" height="16" style="display:block;"></span><span><?php echo esc_js(__('AI ranking by relevance + popularity', 'searchjet-instant-search')); ?></span></div>' +
                '</div></div>' +
                '<div class="searchjet-journey-arrow"><img src="' + searchjetImgUrl + 'dash-arrowdown-light.svg" alt="" width="24" height="24" style="display:block;"></div>' +
                '<div class="searchjet-journey-step" id="modal-step-results">' +
                '<div class="searchjet-journey-step-label"><span class="step-icon results"><img src="' + searchjetImgUrl + 'dash-trending-green.svg" alt="" width="18" height="18" style="display:block;"></span><?php echo esc_js(__('Step 3: Results Appear (instantly)', 'searchjet-instant-search')); ?></div>' +
                '<div class="searchjet-journey-results-list" id="modal-results-list"></div>' +
                '</div></div>' +
                '<div class="searchjet-journey-demo">' +
                '<div class="searchjet-journey-demo-header"><h4><img src="' + searchjetImgUrl + 'dash-search-dark.svg" alt="" width="18" height="18" style="display:block;"><?php echo esc_js(__('Try It Yourself', 'searchjet-instant-search')); ?></h4><span class="try-badge"><?php echo esc_js(__('Interactive', 'searchjet-instant-search')); ?></span></div>' +
                '<div class="searchjet-journey-demo-input-wrapper"><img class="searchjet-journey-demo-search-icon" src="' + searchjetImgUrl + 'dash-search-light.svg" alt="" width="20" height="20" style="display:block;"><input type="text" class="searchjet-journey-demo-input" id="modal-demo-search" placeholder="<?php echo esc_attr__('Try searching: wireless headphones, running shoes, coffee...', 'searchjet-instant-search'); ?>" /></div>' +
                '<div class="searchjet-journey-demo-results" id="modal-demo-results"></div>' +
                '</div>' +
                '<div class="searchjet-journey-stats">' +
                '<div class="searchjet-journey-stat"><div class="searchjet-journey-stat-icon"><img src="' + searchjetImgUrl + 'dash-zap2-dark.svg" alt="" width="20" height="20" style="display:block;"></div><div class="searchjet-journey-stat-value">&lt;50ms</div><div class="searchjet-journey-stat-label"><?php echo esc_js(__('Search Speed', 'searchjet-instant-search')); ?></div></div>' +
                '<div class="searchjet-journey-stat"><div class="searchjet-journey-stat-icon"><img src="' + searchjetImgUrl + 'dash-activity-dark.svg" alt="" width="20" height="20" style="display:block;"></div><div class="searchjet-journey-stat-value">99.9%</div><div class="searchjet-journey-stat-label"><?php echo esc_js(__('Uptime', 'searchjet-instant-search')); ?></div></div>' +
                '<div class="searchjet-journey-stat"><div class="searchjet-journey-stat-icon"><img src="' + searchjetImgUrl + 'dash-clock-dark.svg" alt="" width="20" height="20" style="display:block;"></div><div class="searchjet-journey-stat-value"><?php echo esc_js(__('AI', 'searchjet-instant-search')); ?></div><div class="searchjet-journey-stat-label"><?php echo esc_js(__('Powered', 'searchjet-instant-search')); ?></div></div>' +
                '<div class="searchjet-journey-stat"><div class="searchjet-journey-stat-icon"><img src="' + searchjetImgUrl + 'dash-monitor-dark.svg" alt="" width="20" height="20" style="display:block;"></div><div class="searchjet-journey-stat-value"><?php echo esc_js(__('Mobile', 'searchjet-instant-search')); ?></div><div class="searchjet-journey-stat-label"><?php echo esc_js(__('Optimized', 'searchjet-instant-search')); ?></div></div>' +
                '</div></div>';

            modal.appendChild(header);
            modal.appendChild(body);
            overlay.appendChild(modal);
            document.body.appendChild(overlay);

            document.getElementById('how-it-works-close').onclick = function() {
                document.body.removeChild(overlay);
                stopJourneyAnim();
            };
            overlay.addEventListener('click', function(e) {
                if (e.target === overlay) {
                    document.body.removeChild(overlay);
                    stopJourneyAnim();
                }
            });

            setTimeout(startModalJourneyAnim, 300);

            var demoInput = document.getElementById('modal-demo-search');
            if (demoInput) {
                demoInput.addEventListener('input', function() {
                    var val = this.value.toLowerCase().trim();
                    var rd = document.getElementById('modal-demo-results');
                    if (!rd) return;
                    if (val.length < 2) { rd.innerHTML = ''; return; }
                    var all = [];
                    sampleQueries.forEach(function(q) { q.results.forEach(function(r) { all.push(r); }); });
                    var m = all.filter(function(r) { return r.title.toLowerCase().indexOf(val) > -1 || r.category.toLowerCase().indexOf(val) > -1; });
                    if (m.length === 0) { rd.innerHTML = '<div style="text-align:center;padding:16px;color:#64748b;font-size:14px;">No results found</div>'; return; }
                    rd.innerHTML = m.slice(0, 3).map(function(r) {
                        return '<div class="searchjet-journey-result-card"><div class="searchjet-journey-result-img"><img src="' + searchjetImgUrl + r.icon + '.svg" alt="" width="24" height="24" style="display:block;"></div>' +
                            '<div class="searchjet-journey-result-info"><div class="searchjet-journey-result-title">' + r.title + '</div>' +
                            '<div class="searchjet-journey-result-meta"><span class="searchjet-journey-result-rating">' + r.rating + '</span>' +
                            '<span>(' + r.reviews + ')</span><span class="searchjet-journey-result-price">' + r.price + '</span>' +
                            '<span class="searchjet-journey-result-stock">' + r.stock + '</span></div></div></div>';
                    }).join('');
                });
            }
        }

        var modalQueryIndex = 0;
        var modalJourneyRunning = false;

        function startModalJourneyAnim() {
            if (modalJourneyRunning) return;
            modalJourneyRunning = true;
            modalStep1();
        }

        function modalStep1() {
            var q = sampleQueries[modalQueryIndex];
            var el = document.getElementById('modal-typed-text');
            var list = document.getElementById('modal-results-list');
            if (!el || !list) { modalJourneyRunning = false; return; }

            list.innerHTML = '';
            document.querySelectorAll('#modal-step-processing .check').forEach(function(c) {
                c.innerHTML = '<img src="' + searchjetImgUrl + 'dash-clock-gray.svg" alt="" width="16" height="16" style="display:block;">';
            });

            var i = 0;
            el.textContent = '';
            var t = setInterval(function() {
                if (i < q.typed.length) { el.textContent += q.typed[i]; i++; }
                else { clearInterval(t); setTimeout(modalStep2, 400); }
            }, 60);
        }

        function modalStep2() {
            var items = ['modal-proc-typo', 'modal-proc-intent', 'modal-proc-rank'];
            var idx = 0;
            var pi = setInterval(function() {
                if (idx < items.length) {
                    var el = document.getElementById(items[idx]);
                    if (el) {
                        var c = el.querySelector('.check');
                        c.innerHTML = '<img src="' + searchjetImgUrl + 'dash-check-green.svg" alt="" width="16" height="16" style="display:block;">';
                    }
                    idx++;
                } else { clearInterval(pi); setTimeout(modalStep3, 300); }
            }, 350);
        }

        function modalStep3() {
            var q = sampleQueries[modalQueryIndex];
            var list = document.getElementById('modal-results-list');
            if (!list) { modalJourneyRunning = false; return; }

            list.innerHTML = '';
            q.results.forEach(function(r, i) {
                setTimeout(function() {
                    var card = document.createElement('div');
                    card.className = 'searchjet-journey-result-card';
                    card.innerHTML = '<div class="searchjet-journey-result-img"><img src="' + searchjetImgUrl + r.icon + '.svg" alt="" width="24" height="24" style="display:block;"></div>' +
                        '<div class="searchjet-journey-result-info"><div class="searchjet-journey-result-title">' + r.title + '</div>' +
                        '<div class="searchjet-journey-result-meta"><span class="searchjet-journey-result-rating">' + r.rating + '</span>' +
                        '<span>(' + r.reviews + ')</span><span class="searchjet-journey-result-price">' + r.price + '</span>' +
                        '<span class="searchjet-journey-result-stock">' + r.stock + '</span></div>' +
                        '<div style="font-size:12px;color:#64748b;margin-top:4px;">' + r.category + '</div></div>';
                    list.appendChild(card);
                }, i * 200);
            });

            setTimeout(function() {
                modalQueryIndex = (modalQueryIndex + 1) % sampleQueries.length;
                modalJourneyRunning = false;
                setTimeout(startModalJourneyAnim, 3500);
            }, q.results.length * 200 + 500);
        }

        document.addEventListener('DOMContentLoaded', function() {
            var showBtn = document.getElementById('searchjet-show-how-it-works');
            if (showBtn) {
                showBtn.addEventListener('click', function() {
                    showHowItWorksModal();
                });
            }

            var hasSeenWelcome = localStorage.getItem('searchjet_welcome_seen');
            if (!hasSeenWelcome) {
                localStorage.setItem('searchjet_welcome_seen', '1');
                setTimeout(function() {
                    showSetupWizard();
                }, 800);
            }
        });
        </script>

        <script>
        document.addEventListener('DOMContentLoaded', function() {
            var setupBtn = document.getElementById('searchjet-start-setup');
            if (setupBtn) {
                setupBtn.addEventListener('click', function() { showSetupWizard(); });
            }

            function showSetupWizard() {
                var overlay = document.createElement('div');
                overlay.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(21,42,83,0.6);z-index:100000;display:flex;align-items:center;justify-content:center;animation:fadeIn 0.2s ease;';

                var modal = document.createElement('div');
                modal.style.cssText = 'background:#fff;border-radius:16px;max-width:520px;width:90%;box-shadow:0 25px 60px rgba(0,0,0,0.3);overflow:hidden;transform:translateY(0);animation:slideUp 0.3s ease;';

                var header = document.createElement('div');
                header.style.cssText = 'background:linear-gradient(135deg,#152A53,#2563eb);padding:28px 28px 24px;position:relative;';
                header.innerHTML = '<div style="display:flex;align-items:center;gap:12px;margin-bottom:6px;">' +
                    '<div style="width:40px;height:40px;background:rgba(255,255,255,0.15);border-radius:10px;display:flex;align-items:center;justify-content:center;">' +
                    '<img src="' + searchjetImgUrl + 'dash-search-white.svg" alt="" width="22" height="22" style="display:block;"></div>' +
                    '<h2 style="margin:0;font-size:20px;font-weight:700;color:white;">' + '<?php echo esc_js(__('Welcome to SearchJet!', 'searchjet-instant-search')); ?>' + '</h2></div>' +
                    '<p style="margin:0;font-size:14px;color:rgba(255,255,255,0.75);">' + '<?php echo esc_js(__('Get AI-powered instant search running in 2 minutes', 'searchjet-instant-search')); ?>' + '</p>' +
                    '<button id="wizard-close" style="position:absolute;top:16px;right:16px;width:32px;height:32px;border-radius:50%;border:none;background:rgba(255,255,255,0.15);color:white;font-size:18px;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:background 0.2s;" onmouseover="this.style.background=\'rgba(255,255,255,0.25)\'" onmouseout="this.style.background=\'rgba(255,255,255,0.15)\'">&times;</button>';

                var body = document.createElement('div');
                body.style.cssText = 'padding:28px;';

                var steps = document.createElement('div');
                steps.style.cssText = 'display:flex;gap:8px;margin-bottom:24px;';
                steps.innerHTML = '<div class="wiz-step active" data-step="1" style="flex:1;height:4px;border-radius:2px;background:#2563eb;transition:background 0.3s;"></div>' +
                    '<div class="wiz-step" data-step="2" style="flex:1;height:4px;border-radius:2px;background:#e9ecef;transition:background 0.3s;"></div>';
                body.appendChild(steps);

                var content = document.createElement('div');
                content.id = 'wiz-content';
                body.appendChild(content);

                var footer = document.createElement('div');
                footer.id = 'wiz-footer';
                footer.style.cssText = 'padding:0 28px 28px;';
                body.appendChild(footer);

                showStep1(content, footer, steps);

                modal.appendChild(header);
                modal.appendChild(body);
                overlay.appendChild(modal);
                document.body.appendChild(overlay);

                document.getElementById('wizard-close').onclick = function() { document.body.removeChild(overlay); };
                overlay.addEventListener('click', function(e) {
                    if (e.target === overlay) document.body.removeChild(overlay);
                });

                var style = document.createElement('style');
                style.textContent = '@keyframes fadeIn{from{opacity:0}to{opacity:1}}@keyframes slideUp{from{transform:translateY(20px);opacity:0}to{transform:translateY(0);opacity:1}}@keyframes pulse{0%{opacity:1}50%{opacity:0.5}100%{opacity:1}}';
                document.head.appendChild(style);
            }

            function showStep1(content, footer, steps, overlay) {
                content.innerHTML =
                    '<h3 style="margin:0 0 8px;font-size:18px;font-weight:600;color:#152A53;">' + '<?php echo esc_js(__('Transform Your Site Search', 'searchjet-instant-search')); ?>' + '</h3>' +
                    '<p style="margin:0 0 20px;font-size:14px;color:#6c757d;">' + '<?php echo esc_js(__('Here\'s what SearchJet brings to your site:', 'searchjet-instant-search')); ?>' + '</p>' +
                    '<div style="display:flex;flex-direction:column;gap:10px;margin-bottom:20px;">' +
                    '<div style="display:flex;align-items:center;gap:14px;padding:14px 16px;background:#f8f9fa;border-radius:10px;border-left:3px solid #2563eb;">' +
                    '<div style="width:38px;height:38px;border-radius:10px;background:linear-gradient(135deg,#2563eb,#667eea);display:flex;align-items:center;justify-content:center;flex-shrink:0;"><img src="' + searchjetImgUrl + 'dash-zap2-white.svg" alt="" width="18" height="18" style="display:block;"></div>' +
                    '<div><strong style="display:block;font-size:14px;color:#212529;">' + '<?php echo esc_js(__('Lightning Fast', 'searchjet-instant-search')); ?>' + '</strong><span style="font-size:13px;color:#6c757d;">' + '<?php echo esc_js(__('Instant search results as users type', 'searchjet-instant-search')); ?>' + '</span></div></div>' +
                    '<div style="display:flex;align-items:center;gap:14px;padding:14px 16px;background:#f8f9fa;border-radius:10px;border-left:3px solid #667eea;">' +
                    '<div style="width:38px;height:38px;border-radius:10px;background:linear-gradient(135deg,#667eea,#764ba2);display:flex;align-items:center;justify-content:center;flex-shrink:0;"><img src="' + searchjetImgUrl + 'dash-clock-white.svg" alt="" width="18" height="18" style="display:block;"></div>' +
                    '<div><strong style="display:block;font-size:14px;color:#212529;">' + '<?php echo esc_js(__('AI-Powered', 'searchjet-instant-search')); ?>' + '</strong><span style="font-size:13px;color:#6c757d;">' + '<?php echo esc_js(__('Smart typo tolerance and relevance ranking', 'searchjet-instant-search')); ?>' + '</span></div></div>' +
                    '<div style="display:flex;align-items:center;gap:14px;padding:14px 16px;background:#f8f9fa;border-radius:10px;border-left:3px solid #28a745;">' +
                    '<div style="width:38px;height:38px;border-radius:10px;background:linear-gradient(135deg,#28a745,#20c997);display:flex;align-items:center;justify-content:center;flex-shrink:0;"><img src="' + searchjetImgUrl + 'dash-barchart2-white.svg" alt="" width="18" height="18" style="display:block;"></div>' +
                    '<div><strong style="display:block;font-size:14px;color:#212529;">' + '<?php echo esc_js(__('Analytics', 'searchjet-instant-search')); ?>' + '</strong><span style="font-size:13px;color:#6c757d;">' + '<?php echo esc_js(__('Track search performance and insights', 'searchjet-instant-search')); ?>' + '</span></div></div>' +
                    '</div>';

                footer.innerHTML = '<button class="searchjet-btn searchjet-btn-primary" id="wiz-next" style="width:100%;padding:14px;font-size:15px;">' + '<?php echo esc_js(__('Continue to Setup', 'searchjet-instant-search')); ?>' + '</button>';

                var next = footer.querySelector('#wiz-next');
                if (next) {
                    next.onclick = function() {
                        steps.querySelector('[data-step="1"]').style.background = '#28a745';
                        steps.querySelector('[data-step="2"]').style.background = '#2563eb';
                        showStep2(content, footer, steps, overlay);
                    };
                }
            }

            function showStep2(content, footer, steps, overlay) {
                content.innerHTML =
                    '<h3 style="margin:0 0 8px;font-size:18px;font-weight:600;color:#152A53;">' + '<?php echo esc_js(__('Connect to SearchJet', 'searchjet-instant-search')); ?>' + '</h3>' +
                    '<p style="margin:0 0 16px;font-size:14px;color:#6c757d;">' + '<?php echo esc_js(__('Enter your API key to link your site with SearchJet\'s search engine.', 'searchjet-instant-search')); ?>' + '</p>' +
                    '<div style="background:#f0f7ff;border:1px solid #bfdbfe;border-radius:10px;padding:16px;margin-bottom:20px;display:flex;gap:12px;align-items:flex-start;">' +
                    '<img src="' + searchjetImgUrl + 'dash-help-blue.svg" alt="" width="20" height="20" style="display:block;flex-shrink:0;margin-top:1px;">' +
                    '<div><strong style="font-size:13px;color:#1e40af;display:block;margin-bottom:2px;">' + '<?php echo esc_js(__('Don\'t have an account?', 'searchjet-instant-search')); ?>' + '</strong>' +
                    '<span style="font-size:13px;color:#2563eb;"><a href="https://app.searchjetengine.com/register" target="_blank" style="color:#2563eb;font-weight:500;">' + '<?php echo esc_js(__('Sign up free', 'searchjet-instant-search')); ?>' + '</a> ' + '<?php echo esc_js(__('— no credit card required', 'searchjet-instant-search')); ?>' + '</span></div></div>' +
                    '<div style="margin-bottom:4px;">' +
                    '<label style="font-size:14px;font-weight:600;color:#212529;display:block;margin-bottom:6px;">' + '<?php echo esc_js(__('API Key', 'searchjet-instant-search')); ?>' + '</label>' +
                    '<input type="text" id="wizard-api-key" placeholder="' + '<?php echo esc_js(__('Paste your API key here', 'searchjet-instant-search')); ?>' + '" style="width:100%;padding:14px 16px;border:2px solid #e9ecef;border-radius:10px;font-size:14px;box-sizing:border-box;transition:border-color 0.2s;" onfocus="this.style.borderColor=\'#2563eb\'" onblur="this.style.borderColor=\'#e9ecef\'">' +
                    '<p style="margin:6px 0 0;font-size:12px;color:#6c757d;">' + '<?php echo esc_js(__('Found at', 'searchjet-instant-search')); ?>' + ' <a href="https://app.searchjetengine.com/dashboard" target="_blank" style="color:#2563eb;">app.searchjetengine.com/dashboard</a></p>' +
                    '</div>';

                footer.innerHTML = '<div style="display:flex;gap:10px;">' +
                    '<button id="wiz-back" class="searchjet-btn searchjet-btn-secondary" style="flex:1;padding:14px;font-size:14px;">' + '<?php echo esc_js(__('Back', 'searchjet-instant-search')); ?>' + '</button>' +
                    '<button id="wiz-save" class="searchjet-btn searchjet-btn-primary" style="flex:3;padding:14px;font-size:14px;position:relative;">' + '<?php echo esc_js(__('Save & Go to Settings', 'searchjet-instant-search')); ?>' + '</button>' +
                    '</div>';

                document.getElementById('wiz-back').onclick = function() {
                    steps.querySelector('[data-step="2"]').style.background = '#e9ecef';
                    steps.querySelector('[data-step="1"]').style.background = '#2563eb';
                showStep1(content, footer, steps, overlay);
                };

                document.getElementById('wiz-save').onclick = function() {
                    var key = document.getElementById('wizard-api-key').value.trim();
                    if (!key) {
                        document.getElementById('wizard-api-key').style.borderColor = '#dc3545';
                        document.getElementById('wizard-api-key').placeholder = '<?php echo esc_js(__('Please enter your API key', 'searchjet-instant-search')); ?>';
                        return;
                    }
                    var btn = document.getElementById('wiz-save');
                    btn.disabled = true;
                    btn.textContent = '<?php echo esc_js(__('Saving...', 'searchjet-instant-search')); ?>';
                    jQuery.post(ajaxurl, {
                        action: 'searchjet_save_api_key',
                        nonce: '<?php echo esc_js(wp_create_nonce('searchjet_wizard_nonce')); ?>',
                        api_key: key
                    }, function(response) {
                        if (response.success) {
                            window.location.href = '<?php echo esc_js(admin_url('admin.php?page=searchjet-settings')); ?>';
                        } else {
                            btn.disabled = false;
                            btn.textContent = '<?php echo esc_js(__('Save & Go to Settings', 'searchjet-instant-search')); ?>';
                            alert(response.data.message || '<?php echo esc_js(__('Failed to save API key', 'searchjet-instant-search')); ?>');
                        }
                    }).fail(function() {
                        btn.disabled = false;
                        btn.textContent = '<?php echo esc_js(__('Save & Go to Settings', 'searchjet-instant-search')); ?>';
                        alert('<?php echo esc_js(__('Connection error. Please try again.', 'searchjet-instant-search')); ?>');
                    });
                };
            }
        });
        </script>
        <?php
    }

    public static function ajaxSaveApiKey(): void {
        check_ajax_referer('searchjet_wizard_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Insufficient permissions']);
        }

        $key = isset($_POST['api_key']) ? sanitize_text_field(wp_unslash($_POST['api_key'])) : '';
        if (empty($key)) {
            wp_send_json_error(['message' => 'API key is empty']);
        }

        update_option('searchjet_hosted_api_key', $key);
        \SearchJet\Admin\EnhancedSettingsPage::fetchAndPersistClientInfo($key);
        $client_info = get_option('searchjet_client_info', []);

        wp_send_json_success([
            'connected' => !empty($client_info),
        ]);
    }

    private static function renderOngoingGuidance($limits, $indexed_count, $client_info, $features = []): void {
        $search_used = $limits['used_search_queries'] ?? 0;
        $search_limit = \SearchJet\Services\PlanManager::get_limit('search_queries_per_month') ?: null;
        $plan = $client_info['plan'] ?? 'free';
        $searches_today = get_transient('searchjet_searches_today') ?: 0;

        $guidance_items = [];

        if ($search_limit && $search_used > ($search_limit * 0.8)) {
            $guidance_items[] = [
                'type' => 'warning',
                'icon' => '<img src="' . esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-alert-amber.svg') . '" alt="" width="24" height="24" style="display:block;">',
                'title' => __('High Usage Alert', 'searchjet-instant-search'),
                'message' => sprintf(__('You\'ve used %d%% of your monthly search quota. Consider upgrading your plan.', 'searchjet-instant-search'), round(($search_used / $search_limit) * 100)),
                'action' => ['text' => __('Upgrade Plan', 'searchjet-instant-search'), 'url' => 'https://searchjetengine.com/pricing']
            ];
        }

        if ($searches_today > 50) {
            $guidance_items[] = [
                'type' => 'success',
                'icon' => '<img src="' . esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-trending-green2.svg') . '" alt="" width="24" height="24" style="display:block;">',
                'title' => __('Great Search Activity!', 'searchjet-instant-search'),
                'message' => sprintf(__('Your site had %d searches today. Users are actively engaging with your search.', 'searchjet-instant-search'), $searches_today),
                'action' => ['text' => __('View Analytics', 'searchjet-instant-search'), 'url' => admin_url('admin.php?page=searchjet-analytics')]
            ];
        }

        if ($indexed_count > 0 && $searches_today < 5) {
            $guidance_items[] = [
                'type' => 'info',
                'icon' => '<img src="' . esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-pin-indigo.svg') . '" alt="" width="24" height="24" style="display:block;">',
                'title' => __('Boost Search Visibility', 'searchjet-instant-search'),
                'message' => __('Low search activity detected. Consider adding a prominent search box or promoting search features.', 'searchjet-instant-search'),
                'action' => ['text' => __('Customization Tips', 'searchjet-instant-search'), 'url' => admin_url('admin.php?page=searchjet-search-ui')]
            ];
        }

        if ($plan === 'free' && $search_used > 500) {
            $guidance_items[] = [
                'type' => 'info',
                'icon' => '<img src="' . esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-edit-indigo.svg') . '" alt="" width="24" height="24" style="display:block;">',
                'title' => __('Ready to Scale?', 'searchjet-instant-search'),
                'message' => __('Your search usage suggests you might benefit from a paid plan.', 'searchjet-instant-search'),
                'action' => ['text' => __('Compare Plans', 'searchjet-instant-search'), 'url' => 'https://searchjetengine.com/pricing']
            ];
        }

        $last_reindex = get_option('searchjet_last_reindex_time', 0);
        if ($last_reindex && (time() - $last_reindex) > (7 * 24 * 60 * 60)) {
            $guidance_items[] = [
                'type' => 'info',
                'icon' => '<img src="' . esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-refresh-indigo.svg') . '" alt="" width="24" height="24" style="display:block;">',
                'title' => __('Content Refresh Recommended', 'searchjet-instant-search'),
                'message' => __('It\'s been a week since your last reindex. Consider refreshing your search index.', 'searchjet-instant-search'),
                'action' => ['text' => __('Reindex Now', 'searchjet-instant-search'), 'url' => admin_url('admin.php?page=searchjet-indexing')]
            ];
        }

        if (empty($guidance_items)) {
            $tips = [
                __('Make your search interface match your brand with custom colors and themes.', 'searchjet-instant-search'),
                __('Track search queries and user behavior to optimize your content strategy.', 'searchjet-instant-search'),
                __('Set up automated workflows to optimize search performance.', 'searchjet-instant-search'),
            ];
            $guidance_items[] = [
                'type' => 'tip',
                'icon' => '<img src="' . esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-shield-indigo.svg') . '" alt="" width="24" height="24" style="display:block;">',
                'title' => __('Customize Your Search', 'searchjet-instant-search'),
                'message' => $tips[array_rand($tips)],
                'action' => ['text' => __('Get Started', 'searchjet-instant-search'), 'url' => admin_url('admin.php?page=searchjet-search-ui')]
            ];
        }

        if (!empty($guidance_items)): ?>
            <div class="searchjet-guidance-section mb-8">
                <h3 style="font-size:18px;font-weight:600;margin-bottom:16px;color:#152A53;">
                    <img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-pin-navy.svg'); ?>" alt="" width="22" height="22" style="display:inline-block;vertical-align:middle;margin-right:6px;">
                    <?php esc_html_e('Recommendations', 'searchjet-instant-search'); ?>
                </h3>
                <div class="searchjet-guidance-grid">
                    <?php foreach ($guidance_items as $item): ?>
                        <div class="searchjet-guidance-card searchjet-guidance-<?php echo esc_attr($item['type']); ?>">
                            <div class="searchjet-guidance-icon"><?php echo wp_kses_post($item['icon']); ?></div>
                            <div class="searchjet-guidance-content">
                                <h4 class="mb-1 text-[#152A53]"><?php echo esc_html($item['title']); ?></h4>
                                <p class="text-sm text-slate-600 mb-3"><?php echo esc_html($item['message']); ?></p>
                                <?php if (isset($item['action'])): ?>
                                    <a href="<?php echo esc_url($item['action']['url']); ?>"
                                       class="searchjet-btn searchjet-btn-sm searchjet-btn-secondary"
                                                                               <?php
                                        $url_host = wp_parse_url($item['action']['url'], PHP_URL_HOST);
                                        $site_host = wp_parse_url(admin_url(), PHP_URL_HOST);
                                        ?>
                                        <?php if ($url_host && $url_host !== $site_host): ?>target="_blank"<?php endif; ?>>
                                        <?php echo esc_html($item['action']['text']); ?>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif;
    }

    public static function maybeRenderChatbot(): void {
        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'searchjet') === false) return;
        if (!current_user_can('manage_options')) return;

        $faqs = [
            ['q' => __('How do I get an API key?', 'searchjet-instant-search'),
             'a' => __('Sign up free at app.searchjetengine.com/register (no credit card required). Copy your API key from the dashboard and paste it in SearchJet → Settings.', 'searchjet-instant-search'),
             'l' => 'https://app.searchjetengine.com/register'],
            ['q' => __('How do I connect SearchJet to my site?', 'searchjet-instant-search'),
             'a' => __('Go to SearchJet → Settings, paste your API key, and click Save Settings. The connection status will update automatically.', 'searchjet-instant-search'),
             'l' => admin_url('admin.php?page=searchjet-settings')],
            ['q' => __('How do I index my content?', 'searchjet-instant-search'),
             'a' => __('Go to SearchJet → Indexing and click "Start Indexing". SearchJet will automatically index your posts, pages, and products. You can also use Bulk Re-Index for targeted reindexing.', 'searchjet-instant-search'),
             'l' => admin_url('admin.php?page=searchjet-indexing')],
            ['q' => __('How long does indexing take?', 'searchjet-instant-search'),
             'a' => __('For most sites, initial indexing completes within a few minutes. Large sites (10,000+ documents) may take longer. You can monitor progress in Task History.', 'searchjet-instant-search'),
             'l' => admin_url('admin.php?page=searchjet-task-history')],
            ['q' => __('How do I customize the search UI?', 'searchjet-instant-search'),
             'a' => __('Go to SearchJet → Search UI to customize theme style, colors, display options (thumbnail, price, category, excerpt, rating, stock), and see a live preview of your changes.', 'searchjet-instant-search'),
             'l' => admin_url('admin.php?page=searchjet-search-ui')],
            ['q' => __('Does SearchJet work with WooCommerce?', 'searchjet-instant-search'),
             'a' => __('Yes! SearchJet fully supports WooCommerce product search, including thumbnails, prices, ratings, stock status, and category filtering.', 'searchjet-instant-search'),
             'l' => 'https://searchjetengine.com/docs/woocommerce'],
            ['q' => __('What is Bulk Re-Index?', 'searchjet-instant-search'),
             'a' => __('Bulk Re-Index lets you refresh your search index in three modes: Global Sync (everything), Targeted Sync (specific post types), and Differential Sync (specific date range).', 'searchjet-instant-search'),
             'l' => admin_url('admin.php?page=searchjet-bulk-reindex')],
            ['q' => __('What are AI Agents?', 'searchjet-instant-search'),
             'a' => __('AI Agents are intelligent assistants for managing search. They include Configuration agents (setup), Content Analysis agents (quality scoring), and Merchandising agents (boost rules, synonyms).', 'searchjet-instant-search'),
             'l' => admin_url('admin.php?page=searchjet-agents')],
            ['q' => __('How do I view search analytics?', 'searchjet-instant-search'),
             'a' => __('Go to SearchJet → Analytics to see search volume, top queries, zero-result queries, indexed documents, and reindex activity.', 'searchjet-instant-search'),
             'l' => admin_url('admin.php?page=searchjet-analytics')],
            ['q' => __('What plans are available?', 'searchjet-instant-search'),
             'a' => __('Free: 10,000 searches/mo, 1,000 pages, 50 AI answers. Pro ($19/mo): 50,000 searches, 25,000 pages, semantic search. Growth ($79/mo): 250,000 searches, 100,000 pages. Enterprise ($299/mo): unlimited everything.', 'searchjet-instant-search'),
             'l' => 'https://searchjetengine.com/pricing'],
            ['q' => __('What is the free tier?', 'searchjet-instant-search'),
             'a' => __('The free tier includes 10,000 searches/month, 1,000 indexed pages, 1 site, 7 days analytics, and 50 AI answers/month. No credit card required.', 'searchjet-instant-search'),
             'l' => 'https://searchjetengine.com/pricing'],
            ['q' => __('What does the Pro plan include?', 'searchjet-instant-search'),
             'a' => __('Pro ($19/mo) includes 50,000 searches/month, 25,000 indexed pages, 5 sites, 30 days analytics, 500 AI answers/month, 8 reindexes/day, AI Semantic Search, and 24h priority support.', 'searchjet-instant-search'),
             'l' => 'https://searchjetengine.com/pricing'],
            ['q' => __('What does the Growth plan include?', 'searchjet-instant-search'),
             'a' => __('Growth ($79/mo) includes 250,000 searches/month, 100,000 indexed pages, 3 sites, 90 days analytics, 5,000 AI answers/month, 20 reindexes/day, AI Semantic Search, and 4h priority support.', 'searchjet-instant-search'),
             'l' => 'https://searchjetengine.com/pricing'],
            ['q' => __('What does the Enterprise plan include?', 'searchjet-instant-search'),
             'a' => __('Enterprise ($299/mo) includes unlimited searches, pages, sites, and analytics. 100,000 AI answers/month, unlimited reindexes, AI Semantic Search, 1h priority support, and a dedicated instance.', 'searchjet-instant-search'),
             'l' => 'https://searchjetengine.com/pricing'],
            ['q' => __('How do I upgrade my plan?', 'searchjet-instant-search'),
             'a' => __('Visit searchjetengine.com/pricing to compare plans and upgrade. Your new limits activate instantly after payment.', 'searchjet-instant-search'),
             'l' => 'https://searchjetengine.com/pricing'],
            ['q' => __('What post types are indexed?', 'searchjet-instant-search'),
             'a' => __('By default, SearchJet indexes posts, pages, and products (if WooCommerce is active). You can configure additional post types in Index Settings.', 'searchjet-instant-search'),
             'l' => admin_url('admin.php?page=searchjet-index-settings')],
            ['q' => __('How do I check index health?', 'searchjet-instant-search'),
             'a' => __('Go to SearchJet → Index Health to monitor index status, error rates, document counts, and last sync times for each content type.', 'searchjet-instant-search'),
             'l' => admin_url('admin.php?page=searchjet-index-health')],
            ['q' => __('Can I use SearchJet with other search plugins?', 'searchjet-instant-search'),
             'a' => __('SearchJet replaces WordPress default search. Disable other search plugins first if needed. Toggle "Disable Search Override" in Settings to fall back.', 'searchjet-instant-search'),
             'l' => admin_url('admin.php?page=searchjet-settings')],
            ['q' => __('How do I contact support?', 'searchjet-instant-search'),
             'a' => __('Visit searchjetengine.com/contact for support. For documentation and guides, check searchjetengine.com/docs/.', 'searchjet-instant-search'),
             'l' => 'https://searchjetengine.com/contact'],
        ];

        ?>
        <div class="searchjet-chatbot-float">
            <div class="searchjet-chatbot-panel" id="searchjet-chatbot-panel">
                <div class="searchjet-chatbot-panel-header">
                    <div class="sj-chatbot-header-avatar">
                        <img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-search-white.svg'); ?>" alt="" width="22" height="22" style="display:block;">
                    </div>
                    <div>
                        <h3><?php esc_html_e('SearchJet AI Bot', 'searchjet-instant-search'); ?></h3>
                        <span class="sj-chatbot-status"><?php esc_html_e('Ask me anything about SearchJet', 'searchjet-instant-search'); ?></span>
                    </div>
                    <button class="searchjet-chatbot-close" id="searchjet-chatbot-close">&times;</button>
                </div>
                <div class="searchjet-chatbot-panel-body" id="searchjet-chatbot-body">
                    <div class="searchjet-chatbot-message bot">
                        <div class="avatar sj-avatar-bot">
                            <img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-search-white.svg'); ?>" alt="" width="16" height="16" style="display:block;">
                        </div>
                        <div class="bubble"><?php esc_html_e('Hi! I\'m SearchJet Assistant. How can I help you today?', 'searchjet-instant-search'); ?></div>
                    </div>
                    <div class="sj-quick-questions" id="sj-quick-questions">
                        <button class="sj-quick-btn" data-query="How do I get started?">
                            <span class="sj-quick-icon"><img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-rocket.svg'); ?>" alt="" width="13" height="13" style="display:block;"></span> <?php esc_html_e('Getting Started', 'searchjet-instant-search'); ?>
                        </button>
                        <button class="sj-quick-btn" data-query="How do I index content?">
                            <span class="sj-quick-icon"><img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-package.svg'); ?>" alt="" width="13" height="13" style="display:block;"></span> <?php esc_html_e('Indexing', 'searchjet-instant-search'); ?>
                        </button>
                        <button class="sj-quick-btn" data-query="What plans are available?">
                            <span class="sj-quick-icon"><img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-gem.svg'); ?>" alt="" width="13" height="13" style="display:block;"></span> <?php esc_html_e('Plans & Pricing', 'searchjet-instant-search'); ?>
                        </button>
                        <button class="sj-quick-btn" data-query="How do I customize search UI?">
                            <span class="sj-quick-icon"><img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-palette.svg'); ?>" alt="" width="13" height="13" style="display:block;"></span> <?php esc_html_e('Customize UI', 'searchjet-instant-search'); ?>
                        </button>
                        <button class="sj-quick-btn" data-query="WooCommerce integration">
                            <span class="sj-quick-icon"><img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-cart.svg'); ?>" alt="" width="13" height="13" style="display:block;"></span> <?php esc_html_e('WooCommerce', 'searchjet-instant-search'); ?>
                        </button>
                        <button class="sj-quick-btn" data-query="How do I contact support?">
                            <span class="sj-quick-icon"><img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-chat.svg'); ?>" alt="" width="13" height="13" style="display:block;"></span> <?php esc_html_e('Support', 'searchjet-instant-search'); ?>
                        </button>
                    </div>
                    <div id="searchjet-chatbot-matches"></div>
                    <div id="searchjet-chatbot-noresult" style="display:none;">
                        <div class="searchjet-chatbot-message bot">
                            <div class="avatar sj-avatar-bot">
                                <img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-help-white.svg'); ?>" alt="" width="16" height="16" style="display:block;">
                            </div>
                            <div class="bubble"><?php esc_html_e('I couldn\'t find a specific answer. Try these resources:', 'searchjet-instant-search'); ?></div>
                        </div>
                        <div class="searchjet-chatbot-links">
                            <a href="https://searchjetengine.com/docs/" target="_blank" class="searchjet-chatbot-link">
                                <img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-book-blue.svg'); ?>" alt="" width="18" height="18" style="display:block;flex-shrink:0;">
                                <?php esc_html_e('Full Documentation', 'searchjet-instant-search'); ?>
                            </a>
                            <a href="https://searchjetengine.com/contact" target="_blank" class="searchjet-chatbot-link">
                                <img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-phone-blue.svg'); ?>" alt="" width="18" height="18" style="display:block;flex-shrink:0;">
                                <?php esc_html_e('Contact Support', 'searchjet-instant-search'); ?>
                            </a>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=searchjet-docs')); ?>" class="searchjet-chatbot-link">
                                <img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-help-blue.svg'); ?>" alt="" width="18" height="18" style="display:block;flex-shrink:0;">
                                <?php esc_html_e('Plugin Docs Hub', 'searchjet-instant-search'); ?>
                            </a>
                        </div>
                    </div>
                </div>
                <div class="searchjet-chatbot-panel-footer">
                    <input type="text" id="searchjet-chatbot-input" placeholder="<?php esc_attr_e('Type your question...', 'searchjet-instant-search'); ?>" autocomplete="off">
                    <button id="searchjet-chatbot-send">
                        <img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-send-white.svg'); ?>" alt="" width="16" height="16" style="display:block;">
                    </button>
                </div>
            </div>
            <div class="searchjet-chatbot-tooltip" id="searchjet-chatbot-tooltip"><?php esc_html_e('Need help? I\'m here for you!', 'searchjet-instant-search'); ?></div>
            <button class="searchjet-chatbot-btn" id="searchjet-chatbot-btn" aria-label="<?php esc_attr_e('Open help chat', 'searchjet-instant-search'); ?>">
                <img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/dash-message-white.svg'); ?>" alt="" width="24" height="24" style="display:block;">
                <span class="sj-chatbot-badge" id="sj-chatbot-badge">1</span>
            </button>
        </div>

        <script>
        var searchjetFAQ = <?php echo wp_json_encode($faqs, JSON_UNESCAPED_UNICODE); ?>;
        var searchjetAdminUrl = <?php echo wp_json_encode(admin_url('/')); ?>;
        </script>
        <script>
        document.addEventListener('DOMContentLoaded', function() {
            var chatBtn = document.getElementById('searchjet-chatbot-btn');
            var chatPanel = document.getElementById('searchjet-chatbot-panel');
            var chatClose = document.getElementById('searchjet-chatbot-close');
            var chatInput = document.getElementById('searchjet-chatbot-input');
            var chatSend = document.getElementById('searchjet-chatbot-send');
            var matchesDiv = document.getElementById('searchjet-chatbot-matches');
            var noresultDiv = document.getElementById('searchjet-chatbot-noresult');
            var quickBtns = document.querySelectorAll('.sj-quick-btn');
            var badge = document.getElementById('sj-chatbot-badge');

            function playNotifSound() {
                try {
                    var ctx = new (window.AudioContext || window.webkitAudioContext)();
                    var osc = ctx.createOscillator();
                    var gain = ctx.createGain();
                    osc.connect(gain);
                    gain.connect(ctx.destination);
                    osc.frequency.value = 880;
                    osc.type = 'sine';
                    gain.gain.setValueAtTime(0.15, ctx.currentTime);
                    gain.gain.exponentialRampToValueAtTime(0.01, ctx.currentTime + 0.3);
                    osc.start(ctx.currentTime);
                    osc.stop(ctx.currentTime + 0.3);
                    setTimeout(function() {
                        var osc2 = ctx.createOscillator();
                        var gain2 = ctx.createGain();
                        osc2.connect(gain2);
                        gain2.connect(ctx.destination);
                        osc2.frequency.value = 1320;
                        osc2.type = 'sine';
                        gain2.gain.setValueAtTime(0.12, ctx.currentTime);
                        gain2.gain.exponentialRampToValueAtTime(0.01, ctx.currentTime + 0.25);
                        osc2.start(ctx.currentTime);
                        osc2.stop(ctx.currentTime + 0.25);
                    }, 150);
                } catch(e) {}
            }

            function togglePanel(open) {
                if (!chatPanel) return;
                chatPanel.classList.toggle('open', open);
                if (open) {
                    if (badge) badge.style.display = 'none';
                    if (chatInput) chatInput.focus();
                }
            }

            if (chatBtn && chatPanel) {
                chatBtn.addEventListener('click', function() {
                    togglePanel(!chatPanel.classList.contains('open'));
                });
            }
            if (chatClose && chatPanel) {
                chatClose.addEventListener('click', function() { togglePanel(false); });
            }
            document.addEventListener('click', function(e) {
                if (chatPanel && chatPanel.classList.contains('open')) {
                    var f = document.querySelector('.searchjet-chatbot-float');
                    if (f && !f.contains(e.target)) togglePanel(false);
                }
            });

            quickBtns.forEach(function(btn) {
                btn.addEventListener('click', function() {
                    var query = this.getAttribute('data-query');
                    if (chatInput) chatInput.value = query;
                    searchFAQ(query);
                    quickBtns.forEach(function(b) { b.classList.remove('sj-quick-active'); });
                    btn.classList.add('sj-quick-active');
                });
            });

            function searchFAQ(query) {
                if (!matchesDiv || !noresultDiv) return;
                var q = query.toLowerCase().trim();
                if (!q) {
                    matchesDiv.innerHTML = '';
                    noresultDiv.style.display = 'none';
                    quickBtns.forEach(function(b) { b.classList.remove('sj-quick-active'); });
                    return;
                }
                var words = q.split(/\s+/).filter(Boolean);
                var scored = searchjetFAQ.map(function(f) {
                    var haystack = (f.q + ' ' + f.a).toLowerCase();
                    var score = 0;
                    words.forEach(function(w) {
                        if (haystack.indexOf(w) > -1) score += 1;
                    });
                    return { faq: f, score: score };
                }).filter(function(s) { return s.score > 0; });
                scored.sort(function(a, b) { return b.score - a.score; });
                var top = scored.slice(0, 3);
                if (top.length === 0) {
                    matchesDiv.innerHTML = '';
                    noresultDiv.style.display = 'block';
                    return;
                }
                noresultDiv.style.display = 'none';
                matchesDiv.innerHTML = top.map(function(s) {
                    var faq = s.faq;
                    var link = faq.l && faq.l.indexOf('http') === 0 ? faq.l : (searchjetAdminUrl.replace(/\/+$/, '') + '/' + (faq.l || '').replace(/^\//, ''));
                    var isExternal = faq.l && faq.l.indexOf('http') === 0;
                    return '<div class="searchjet-chatbot-message bot sj-msg-animate">' +
                        '<div class="avatar sj-avatar-bot"><img src="' + searchjetImgUrl + 'dash-search-white.svg" alt="" width="16" height="16" style="display:block;"></div>' +
                        '<div class="bubble"><strong>' + faq.q + '</strong><br>' + faq.a +
                        (link ? ' <a href="' + link + '" ' + (isExternal ? 'target="_blank"' : '') + ' class="sj-learn-more">' + '<?php echo esc_js(__('Learn more', 'searchjet-instant-search')); ?>' + ' →</a>' : '') +
                        '</div></div>';
                }).join('');
            }

            var debounceTimer;
            if (chatInput) {
                chatInput.addEventListener('input', function() {
                    clearTimeout(debounceTimer);
                    debounceTimer = setTimeout(function() { searchFAQ(chatInput.value); }, 200);
                });
                chatInput.addEventListener('keydown', function(e) {
                    if (e.key === 'Enter') searchFAQ(chatInput.value);
                });
            }
            if (chatSend) {
                chatSend.addEventListener('click', function() {
                    if (chatInput) searchFAQ(chatInput.value);
                });
            }

            var hasSeenHelp = localStorage.getItem('searchjet_help_seen');
            if (!hasSeenHelp) {
                localStorage.setItem('searchjet_help_seen', '1');
                setTimeout(function() {
                    playNotifSound();
                    togglePanel(true);
                    if (badge) badge.style.display = 'flex';
                }, 1200);
            }
        });
        </script>
        <?php
    }
}
