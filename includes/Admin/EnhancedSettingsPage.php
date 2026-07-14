<?php
namespace SearchJet\Admin;

use SearchJet\API\SearchJetRemoteClient;
use SearchJet\Services\Reindexer;
use SearchJet\Services\TaskStatusTracker;

class EnhancedSettingsPage {
    
    public static function init() {
        add_action('admin_menu', [self::class, 'registerMenu']);
        add_action('admin_init', [self::class, 'registerSettings']);
        add_action('wp_ajax_searchjet_reindex_all', [self::class, 'handleReindex']);
        add_action('wp_ajax_searchjet_enhanced_reindex', [self::class, 'handleReindex']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueueAssets']);
        
        self::handleSettingsSubmission();
        self::handleTokenConnect();
        self::maybeRefreshClientInfo();
    }

    public static function registerMenu() {
        add_menu_page(
            'SearchJet',
            'SearchJet',
            'manage_options',
            'searchjet',
            [self::class, 'render'],
            'dashicons-search',
            56
        );
        
        // Add submenu pages
        add_submenu_page(
            'searchjet',
            __('Analytics', 'searchjet-instant-search'),
            __('Analytics', 'searchjet-instant-search'),
            'manage_options',
            'searchjet-analytics',
            [self::class, 'renderAnalytics']
        );
        
        add_submenu_page(
            'searchjet',
            __('Automations', 'searchjet-instant-search'),
            __('Automations', 'searchjet-instant-search'),
            'manage_options',
            'searchjet-automations',
            [self::class, 'renderAutomationsProxy']
        );
        
        add_submenu_page(
            'searchjet',
            __('AI Agents', 'searchjet-instant-search'),
            __('AI Agents', 'searchjet-instant-search'),
            'manage_options',
            'searchjet-agents',
            [self::class, 'renderAgentsProxy']
        );
    }

    public static function registerSettings() {
        $settings = [
            'searchjet_hosted_api_key' => ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field'],
            'searchjet_exclude_post_types' => ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field'],
            'searchjet_include_status' => ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field'],
            'searchjet_exclude_sticky' => ['type' => 'boolean', 'sanitize_callback' => 'absint'],
            'searchjet_exclude_protected' => ['type' => 'boolean', 'sanitize_callback' => 'absint'],
            'searchjet_exclude_mime_types' => ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field'],
            'searchjet_search_mode' => ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field', 'default' => 'js'],
            'searchjet_disable_search_mode' => ['type' => 'boolean', 'sanitize_callback' => 'absint'],
            'searchjet_attributes' => ['type' => 'string', 'sanitize_callback' => [self::class, 'sanitizeAttributes']],
            'searchjet_theme' => ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field'],
            'searchjet_primary_color' => ['type' => 'string', 'sanitize_callback' => 'sanitize_hex_color'],
            'searchjet_max_results' => ['type' => 'integer', 'sanitize_callback' => 'absint'],
            'searchjet_show_thumbnails' => ['type' => 'boolean', 'sanitize_callback' => 'absint'],
            'searchjet_show_prices' => ['type' => 'boolean', 'sanitize_callback' => 'absint'],
            'searchjet_show_categories' => ['type' => 'boolean', 'sanitize_callback' => 'absint'],
            'searchjet_show_excerpts' => ['type' => 'boolean', 'sanitize_callback' => 'absint'],
            'searchjet_show_rating' => ['type' => 'boolean', 'sanitize_callback' => 'absint'],
            'searchjet_show_stock' => ['type' => 'boolean', 'sanitize_callback' => 'absint'],
            'searchjet_ui_options' => ['type' => 'array', 'sanitize_callback' => [self::class, 'sanitizeUiOptions']],
        ];

        foreach ($settings as $option => $args) {
            register_setting('searchjet_settings', $option, $args);
        }
    }

    public static function sanitizeAttributes($value) {
        $value = is_string($value) ? trim($value) : '';
        $parts = preg_split('/[\n,]+/', $value);
        $parts = array_values(array_filter(array_map('trim', (array)$parts), function($v){ return $v !== ''; }));
        return implode(', ', $parts);
    }

    public static function sanitizeUiOptions($value) {
        if (!is_array($value)) {
            return [];
        }
        
        $defaults = [
            'show_thumbnail' => 1,
            'show_price' => 1,
            'show_rating' => 1,
            'show_stock' => 1,
            'show_category' => 1,
            'show_excerpts' => 1,
            'highlight_term' => 1,
            'view_all_link' => 1,
        ];
        
        $sanitized = [];
        foreach ($defaults as $key => $default) {
            $sanitized[$key] = isset($value[$key]) ? (int) $value[$key] : $default;
        }
        
        return $sanitized;
    }

    public static function enqueueAssets($hook) {
        $searchjet_pages = [
            'toplevel_page_searchjet',
            'searchjet_page_searchjet-analytics',
            'searchjet_page_searchjet-automations'
        ];
        
        if (!in_array($hook, $searchjet_pages)) return;

        wp_enqueue_style(
            'searchjet-admin-tailwind',
            SEARCHJET_PLUGIN_URL . 'assets/css/admin-tailwind.css',
            [],
            '1.0.0'
        );

        wp_enqueue_script(
            'searchjet-admin-enhanced',
            SEARCHJET_PLUGIN_URL . 'assets/js/admin-enhanced.js',
            ['jquery'],
            '1.0.0',
            true
        );

        $attrs_raw  = get_option('searchjet_attributes', '');
        $attrs_list = array_values(array_filter(array_map('trim', preg_split('/[\n,]+/', (string) $attrs_raw)), function($v){ return $v !== ''; }));
        
        wp_localize_script('searchjet-admin-enhanced', 'SearchJetAdmin', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('searchjet_reindex_nonce'),
            'ajax_action' => 'searchjet_reindex_all',
            'search_mode' => get_option('searchjet_search_mode', 'js'),
            'attributes' => $attrs_list,
            'batch_size' => 100,
            'strings' => [
                'connecting' => __('Connecting...', 'searchjet-instant-search'),
                'connected' => __('Connected', 'searchjet-instant-search'),
                'disconnected' => __('Disconnected', 'searchjet-instant-search'),
                'reindexing' => __('Reindexing...', 'searchjet-instant-search'),
                'complete' => __('Complete', 'searchjet-instant-search'),
                'error' => __('Error', 'searchjet-instant-search'),
            ]
        ]);
    }

    private static function handleSettingsSubmission() {
        if (!is_admin()) { return; }
        if (!isset($_POST['option_page']) || $_POST['option_page'] !== 'searchjet_settings') { return; }
        if (!current_user_can('manage_options')) { return; }
        if (!isset($_POST['_wpnonce']) || !wp_verify_nonce($_POST['_wpnonce'], 'searchjet_settings-options')) { return; }

        $new_key = isset($_POST['searchjet_hosted_api_key']) ? trim((string) wp_unslash($_POST['searchjet_hosted_api_key'])) : '';
        $old_key = trim((string) get_option('searchjet_hosted_api_key', ''));

        if ($new_key === '' && $old_key !== '') {
            // Key cleared by user
            self::clearClientState();
            update_option('searchjet_hosted_api_key', '');
            return;
        }

        if ($new_key !== '' && $new_key !== $old_key) {
            // Key changed
            update_option('searchjet_hosted_api_key', $new_key);
            self::clearClientState();
            self::fetchAndPersistClientInfo($new_key);
        }
    }

    private static function handleTokenConnect() {
        // Token connect feature disabled
        return;
    }

    private static function clearClientState() {
        delete_transient('searchjet_usage_limits');
        delete_option('searchjet_client_info');
        delete_option('searchjet_site_id');
    }

    private static function persistClientInfo(array $client_info, $fallback_site_id = 0) {
        update_option('searchjet_client_info', $client_info);
        if (!empty($client_info['usage_limits'])) {
            set_transient('searchjet_usage_limits', $client_info['usage_limits'], 300); // 5 min
        }
        if (!empty($client_info['site_id'])) {
            update_option('searchjet_site_id', (int) $client_info['site_id']);
        } elseif (!empty($fallback_site_id)) {
            update_option('searchjet_site_id', (int) $fallback_site_id);
        }
    }

    private static function fetchAndPersistClientInfo($api_key, $fallback_site_id = 0) {
        if (empty($api_key)) { return; }
        // Force refresh to get latest data
        $client_info = SearchJetRemoteClient::fetchClientInfo($api_key, true);
        if (is_array($client_info)) {
            self::persistClientInfo($client_info, $fallback_site_id);
        } else {
            // Clear stale data if fetch fails
            self::clearClientState();
        }
    }

    private static function maybeRefreshClientInfo() {
        if (!is_admin() || !isset($_GET['page']) || $_GET['page'] !== 'searchjet') return;
        
        $existing_key = trim(get_option('searchjet_hosted_api_key', ''));
        if ($existing_key) {
            // Always refresh on admin page visit to get latest reindex counts
            self::fetchAndPersistClientInfo($existing_key);
        }
    }

    public static function handleReindex() {
        if (!current_user_can('manage_options')) {
            error_log('[SearchJet] Reindex denied: insufficient permissions for user ' . (wp_get_current_user()->user_login ?? 'unknown'));
            wp_send_json_error(['message' => __('Insufficient permissions', 'searchjet-instant-search')]);
        }

        check_ajax_referer('searchjet_reindex_nonce', 'nonce');

        try {
            $api_key = get_option('searchjet_hosted_api_key', '');
            if (empty($api_key)) {
                error_log('[SearchJet] Reindex failed: no API key configured');
                wp_send_json_error([
                    'message' => __('No API key configured. Please enter your SearchJet API key in the Connection tab.', 'searchjet-instant-search'),
                    'done' => true,
                ]);
            }

            // Pre-flight: test API connectivity
            $client_info = \SearchJet\API\SearchJetRemoteClient::fetchClientInfo($api_key, true);
            if ($client_info === null) {
                error_log('[SearchJet] Reindex failed: API key validation failed (fetchClientInfo returned null)');
                wp_send_json_error([
                    'message' => __('Cannot connect to SearchJet servers. Your API key may be invalid or the service is temporarily unavailable. Please check your API key in the Connection tab.', 'searchjet-instant-search'),
                    'done' => true,
                    'error' => 'api_connectivity',
                ]);
            }

            $reindexer = new \SearchJet\Services\Reindexer();
            $result = $reindexer->reindex_all();

            $message = $result['message'] ?? __('Reindexing completed successfully', 'searchjet-instant-search');
            $total = $result['total_indexed'] ?? 0;

            if (isset($result['error'])) {
                wp_send_json_error([
                    'message' => $message,
                    'processed' => $total,
                    'done' => true,
                    'error' => $result['error'],
                    'quota' => $result['quota'] ?? null,
                    'upgrade_url' => $result['upgrade_url'] ?? null,
                ]);
            }

            delete_transient('searchjet_document_count');
            \SearchJet\Services\PlanManager::clear_cache();
            update_option('searchjet_last_reindex_time', time());

            // Wait briefly for API to process, then fetch count with retries
            $current_count = null;
            for ($i = 0; $i < 3; $i++) {
                usleep(1000000); // 1 second
                delete_transient('searchjet_document_count');
                $current_count = \SearchJet\API\SearchJetRemoteClient::fetchDocumentCount();
                if ($current_count !== null && $current_count > 0) {
                    break;
                }
            }
            $current_count = $current_count ?? 0;

            // Only check limit if max_pages is set and is a positive number (skip check if -1 or null, which means unlimited)
            $client_info = get_option('searchjet_client_info', []);
            $max_pages = $client_info['usage_limits']['max_indexed_pages'] ?? null;
            if ($max_pages !== null && $max_pages > 0 && $current_count !== null && $current_count >= $max_pages) {
                error_log('[SearchJet] Index limit reached: ' . $current_count . ' >= ' . $max_pages);
                wp_send_json_error([
                    'message' => sprintf(__('Index limit reached. You have indexed %d documents, which meets or exceeds your plan\'s limit of %d.', 'searchjet-instant-search'), $current_count, $max_pages),
                    'processed' => $total,
                    'done' => true,
                ]);
            }

            $task_uid = 'reindex-' . time() . '-' . wp_generate_uuid4();
            TaskStatusTracker::recordCompletedTask($task_uid, 'reindex', [
                'mode' => 'full',
                'post_count' => $total,
            ]);

            wp_send_json_success([
                'processed' => $total,
                'document_count' => $current_count,
                'done' => true,
                'message' => $message,
            ]);
        } catch (\Throwable $e) {
            error_log('[SearchJet] Reindex exception: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());

            $task_uid = 'reindex-' . time() . '-' . wp_generate_uuid4();
            TaskStatusTracker::recordFailedTask($task_uid, 'reindex', [
                'error' => $e->getMessage(),
            ]);

            wp_send_json_error([
                'message' => __('Reindexing failed: ', 'searchjet-instant-search') . $e->getMessage(),
                'done' => true,
            ]);
        }
    }

    public static function render() {
        $client_info = get_option('searchjet_client_info', []);
        $api_key = get_option('searchjet_hosted_api_key', '');
        $is_connected = !empty($client_info) && !empty($api_key);
        $limits = get_transient('searchjet_usage_limits') ?: [];
        delete_transient('searchjet_document_count');
        $indexed_count = SearchJetRemoteClient::fetchDocumentCount();
        if ($indexed_count === null) {
            // Retry once after a short delay if first attempt failed
            usleep(500000);
            $indexed_count = SearchJetRemoteClient::fetchDocumentCount();
        }
        $indexed_count = $indexed_count ?? 0;
        $plan = strtolower($client_info['plan'] ?? 'free');
        $is_free_plan = $plan === 'free';
        
        ?>
        <div class="searchjet-admin-wrap min-h-screen bg-gradient-to-br from-slate-50 to-slate-100">
            <!-- Header with gradient background -->
            <div class="bg-gradient-to-r from-[#152A53] to-[#2563eb] text-white px-8 py-6 shadow-lg">
                <div class="max-w-6xl mx-auto flex items-center justify-between">
                    <div>
                        <h1 class="text-3xl text-white mb-1"><?php _e('SearchJet', 'searchjet-instant-search'); ?></h1>
                        <p class="text-blue-100 text-xl"><?php _e('AI-Powered Instant Search for WordPress & WooCommerce', 'searchjet-instant-search'); ?></p>
                    </div>
                    <!-- Connection Status -->
                    <div class="searchjet-connection-status flex items-center gap-2 bg-white px-4 py-2 rounded-lg shadow-lg border-2 border-yellow-400">
                        <div class="searchjet-connection-indicator w-2 h-2 bg-green-500 rounded-full animate-pulse <?php echo $is_connected ? 'connected' : ''; ?>"></div>
                        <div>
                            <strong class="text-sm text-[#152A53]"><?php echo $is_connected ? __('Connected', 'searchjet-instant-search') : __('Not Connected', 'searchjet-instant-search'); ?></strong>
                            <?php if ($is_connected): ?>
                                <div class="text-xs text-slate-500">
                                    <?php printf(__('Plan: %s', 'searchjet-instant-search'), esc_html($client_info['plan'] ?? 'Free')); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="searchjet-content">
                <?php if (!$is_connected): ?>
                    <div class="searchjet-setup-banner">
                        <div class="searchjet-setup-content">
                            <h2>🚀 <?php _e('Get Started with SearchJet', 'searchjet-instant-search'); ?></h2>
                            <p><?php _e('Enable AI-powered instant search in 2 minutes', 'searchjet-instant-search'); ?></p>
                            <button type="button" class="searchjet-btn searchjet-btn-primary searchjet-btn-lg" id="searchjet-start-setup">
                                <?php _e('Start Setup Wizard', 'searchjet-instant-search'); ?>
                            </button>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($is_connected): ?>
                    <!-- Post-Connection Checklist -->
                    <?php if ($indexed_count === 0): ?>
                        <div class="bg-gradient-to-r from-blue-900 to-blue-600 rounded-xl p-6 mb-8 text-white">
                            <h3 class="text-xl text-white font-bold mb-4">🎉 <?php _e('Great! You\'re connected to SearchJet', 'searchjet-instant-search'); ?></h3>
                            <p class="text-blue-100 mb-6"><?php _e('Complete these steps to activate your search:', 'searchjet-instant-search'); ?></p>
                            <div class="space-y-4">
                                <div class="flex items-center space-x-4 bg-white/20 rounded-lg p-4">
                                    <span class="w-8 h-8 bg-green-500 rounded-full flex items-center justify-center text-white font-bold">✓</span>
                                    <span class="text-white/90"><?php _e('Connected to SearchJet', 'searchjet-instant-search'); ?></span>
                                </div>
                                <div class="flex items-center justify-between bg-white/10 rounded-lg p-4" id="checklist-index">
                                    <div class="flex items-center space-x-4">
                                        <span class="w-8 h-8 bg-yellow-500 rounded-full flex items-center justify-center text-white">⏳</span>
                                        <span class="text-white/90"><?php _e('Index your content', 'searchjet-instant-search'); ?></span>
                                    </div>
                                    <a href="#indexing" class="bg-white text-blue-600 px-4 py-2 rounded-lg text-sm font-medium hover:bg-blue-50 transition-colors" onclick="window.searchJetSwitchToTab('indexing'); return false;">
                                        <?php _e('Index Now', 'searchjet-instant-search'); ?>
                                    </a>
                                </div>
                                <div class="flex items-center space-x-4 bg-white/10 rounded-lg p-4">
                                    <span class="w-8 h-8 bg-gray-400 rounded-full flex items-center justify-center text-white">⏳</span>
                                    <span class="text-white/90"><?php _e('Test search functionality', 'searchjet-instant-search'); ?></span>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php
                        // Show plan notice for free tier
                        if (!empty($client_info) && ($client_info['plan'] ?? 'free') === 'free') {
                            echo '<div class="searchjet-alert searchjet-alert-info bg-gradient-to-r from-amber-100 via-yellow-100 to-orange-200 border border-amber-400 rounded-2xl p-5 mb-6 shadow-lg ring-2 ring-amber-300 transform transition-all duration-200 hover:shadow-xl">';
                            echo '<div class="flex flex-col items-center gap-1"><strong class="text-amber-950 text-xl font-extrabold tracking-wide">' . esc_html__('Using Free Tier:', 'searchjet-instant-search') . '</strong><br>';
                            echo '<span class="text-amber-800">' . esc_html__(' You are limited to 1,000 search queries and 200 indexed pages per month. For more features, upgrade at ', 'searchjet-instant-search');
                            echo '<a href="https://searchjetengine.com/pricing" target="_blank" class="font-semibold text-amber-700 hover:text-amber-900 underline decoration-amber-400 hover:decoration-amber-600">SearchJet Pricing</a>.</span></div>';
                            echo '</div>';
                        }
                    ?>
                    <!-- Ongoing Guidance Section -->
                    <?php self::renderOngoingGuidance($limits, $indexed_count, $client_info); ?>
                    <!-- Statistics Grid -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
                        <div class="bg-white rounded-xl p-6 text-center border border-blue-200 shadow-lg hover:shadow-xl transition-shadow">
                            <div class="text-5xl font-bold mb-2 bg-gradient-to-r from-blue-900 to-blue-600 bg-clip-text text-transparent">
                                <?php echo number_format($limits['used_search_queries'] ?? 0); ?>
                            </div>
                            <div class="text-gray-600 text-sm mb-4"><?php _e('Searches This Month', 'searchjet-instant-search'); ?></div>
                            <?php if (isset($limits['search_queries_per_month'])): ?>
                                <div class="w-full bg-gray-200 rounded-full h-2 mb-2">
                                    <div class="bg-gradient-to-r from-blue-900 to-blue-600 h-2 rounded-full" style="width: <?php echo min(100, ($limits['used_search_queries'] / $limits['search_queries_per_month']) * 100); ?>%"></div>
                                </div>
                                <div class="text-xs text-gray-500">
                                    <?php printf(__('%s of %s', 'searchjet-instant-search'), 
                                        number_format($limits['used_search_queries']), 
                                        number_format($limits['search_queries_per_month'])); ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="bg-white rounded-xl p-6 text-center border border-blue-200 shadow-lg hover:shadow-xl transition-shadow">
                            <div class="text-5xl font-bold mb-2 bg-gradient-to-r from-blue-900 to-blue-600 bg-clip-text text-transparent">
                                <?php echo number_format($indexed_count); ?>
                            </div>
                            <div class="text-gray-600 text-sm mb-4"><?php _e('Indexed Documents', 'searchjet-instant-search'); ?></div>
                            <?php if ($indexed_count === 0): ?>
                                <a href="#indexing" class="bg-blue-600 text-white px-4 py-2 rounded-lg text-sm font-medium hover:bg-blue-700 hover:text-white transition-colors" onclick="window.searchJetSwitchToTab('indexing'); return false;">
                                    <?php _e('Start Indexing', 'searchjet-instant-search'); ?>
                                </a>
                            <?php elseif (isset($limits['max_indexed_pages']) && $limits['max_indexed_pages'] > 0): ?>
                                <div class="w-full bg-gray-200 rounded-full h-2 mb-2">
                                    <div class="bg-gradient-to-r from-blue-900 to-blue-600 h-2 rounded-full" style="width: <?php echo min(100, ($indexed_count / $limits['max_indexed_pages']) * 100); ?>%"></div>
                                </div>
                                <div class="text-xs text-gray-500">
                                    <?php printf(__('%s of %s', 'searchjet-instant-search'),
                                        number_format($indexed_count),
                                        number_format($limits['max_indexed_pages'])); ?>
                                </div>
                            <?php elseif (isset($limits['max_indexed_pages']) && $limits['max_indexed_pages'] <= 0): ?>
                                <div class="text-xs text-gray-500">
                                    <?php _e('Unlimited', 'searchjet-instant-search'); ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="bg-white rounded-xl p-6 text-center border border-blue-200 shadow-lg hover:shadow-xl transition-shadow">
                            <div class="text-5xl font-bold mb-2 bg-gradient-to-r from-blue-900 to-blue-600 bg-clip-text text-transparent">
                                <?php echo $limits['reindexes_today'] ?? 0; ?>
                            </div>
                            <div class="text-gray-600 text-sm mb-4"><?php _e('Reindexes Today', 'searchjet-instant-search'); ?></div>
                            <?php if (isset($limits['reindexing_per_day'])): ?>
                                <div class="text-xs text-gray-500">
                                    <?php printf(__('Limit: %s/day', 'searchjet-instant-search'), $limits['reindexing_per_day']); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    

                <?php endif; ?>

                <!-- Navigation -->
                <div class="searchjet-nav">
                    <div class="nav-tab-wrapper ">
                        <a href="#connection" class="nav-tab nav-tab-active"><?php _e('Connection', 'searchjet-instant-search'); ?></a>
                        <a href="#indexing" class="nav-tab"><?php _e('Indexing', 'searchjet-instant-search'); ?></a>
                        <a href="#exclusions" class="nav-tab"><?php _e('Exclusions', 'searchjet-instant-search'); ?></a>
                        <a href="#ui-customization" class="nav-tab"><?php _e('UI & Styling', 'searchjet-instant-search'); ?></a>
                        <a href="#advanced" class="nav-tab"><?php _e('Advanced', 'searchjet-instant-search'); ?></a>
                        <a href="#documentation" class="nav-tab"><?php _e('Documentation', 'searchjet-instant-search'); ?></a>
                    </div>
                </div>

                <form method="post" action="options.php" id="searchjet-settings-form" autocomplete="off">
                    <?php settings_fields('searchjet_settings'); ?>

                    <!-- Connection Tab -->
                    <div id="connection" class="searchjet-tab-content active">
                        <div class="searchjet-card">
                            <h2><?php _e('API Connection', 'searchjet-instant-search'); ?>
                                <div class="searchjet-connection-status">
                                    <div class="searchjet-connection-indicator <?php echo $is_connected ? 'connected' : ''; ?>"></div>
                                    <div>
                                        <strong><?php echo $is_connected ? __('Connected', 'searchjet-instant-search') : __('Not Connected', 'searchjet-instant-search'); ?></strong>
                                        <?php if ($is_connected): ?>
                                            <div class="searchjet-connection-plan"><?php printf(__('Plan: %s', 'searchjet-instant-search'), esc_html($client_info['plan'] ?? 'Free')); ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </h2>
                            
                            <div class="searchjet-form-group">
                                <label for="searchjet_hosted_api_key"><?php _e('SearchJet API Key', 'searchjet-instant-search'); ?></label>
                                <div class="searchjet-api-key-group">
                                    <input type="password"
                                           id="searchjet_hosted_api_key"
                                           name="searchjet_hosted_api_key"
                                           value="<?php echo esc_attr($api_key); ?>"
                                           class="searchjet-input"
                                           placeholder="<?php _e('Enter your API key from SearchJet dashboard', 'searchjet-instant-search'); ?>">
                                    <span class="searchjet-api-key-toggle">
                                        <svg class="searchjet-eye-icon searchjet-eye-open" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                        <svg class="searchjet-eye-icon searchjet-eye-closed" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display: none;"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                                    </span>
                                </div>
                                <?php if (empty($api_key)): ?>
                                    <div class="description">
                                        <?php _e('Get your API key from your SearchJet dashboard. This connects your WordPress site to SearchJet\'s search engine.', 'searchjet-instant-search'); ?>
                                        <a href="https://app.searchjetengine.com/dashboard" target="_blank" style="margin-left: 8px;"><?php _e('Get API Key →', 'searchjet-instant-search'); ?></a>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <?php if (!$api_key): ?>
                                <div style="margin-top: 20px;">
                                    <?php
                                    $connect_url = 'https://app.searchjetengine.com/register';
                                    ?>
                                    <a href="<?php echo esc_url($connect_url); ?>" class="searchjet-btn searchjet-btn-primary">
                                        <?php _e('Connect to SearchJet', 'searchjet-instant-search'); ?>
                                    </a>
                                    <a href="https://app.searchjetengine.com/dashboard" target="_blank" class="searchjet-btn searchjet-btn-secondary">
                                        <?php _e('Go to Dashboard', 'searchjet-instant-search'); ?>
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Indexing Tab -->
                    <div id="indexing" class="searchjet-tab-content">
                        <div class="searchjet-card">
                            <h2><?php _e('Index Management', 'searchjet-instant-search'); ?></h2>
                            
                            <div class="searchjet-form-group">
                                <button type="button" id="searchjet-reindex-btn" class="searchjet-btn searchjet-btn-primary searchjet-btn-lg">
                                    <?php _e('Reindex All Content', 'searchjet-instant-search'); ?>
                                </button>
                                <div class="description">
                                    <?php _e('Rebuild the search index with all published content.', 'searchjet-instant-search'); ?>
                                </div>
                            </div>

                            <div id="searchjet-reindex-progress" style="display: none;">
                                <div class="searchjet-progress">
                                    <div class="searchjet-progress-bar" id="searchjet-progress-bar"></div>
                                </div>
                                <div class="searchjet-progress-text" id="searchjet-progress-text"></div>
                            </div>

                            <div class="searchjet-form-group">
                                <label><?php _e('Custom Attributes', 'searchjet-instant-search'); ?></label>
                                <div class="searchjet-attributes-container">
                                    <div class="searchjet-attributes-presets">
                                        <h4><?php _e('Quick Presets', 'searchjet-instant-search'); ?></h4>
                                        <div class="searchjet-preset-buttons">
                                            <button type="button" class="searchjet-preset-btn" data-preset="basic"><?php _e('Basic', 'searchjet-instant-search'); ?></button>
                                            <button type="button" class="searchjet-preset-btn" data-preset="woocommerce"><?php _e('WooCommerce', 'searchjet-instant-search'); ?></button>
                                            <button type="button" class="searchjet-preset-btn" data-preset="advanced"><?php _e('Advanced', 'searchjet-instant-search'); ?></button>
                                        </div>
                                    </div>
                                    
                                    <div class="searchjet-attributes-builder">
                                        <h4><?php _e('Selected Attributes', 'searchjet-instant-search'); ?></h4>
                                        <div id="searchjet-attributes-list" class="searchjet-attributes-list"></div>
                                        <div class="searchjet-add-attribute">
                                            <input type="text" id="searchjet-new-attribute" class="searchjet-input" placeholder="<?php _e('Add custom attribute...', 'searchjet-instant-search'); ?>">
                                            <button type="button" id="searchjet-add-btn" class="searchjet-btn searchjet-btn-secondary"><?php _e('Add', 'searchjet-instant-search'); ?></button>
                                        </div>
                                    </div>
                                    
                                    <textarea id="searchjet_attributes" 
                                             name="searchjet_attributes" 
                                             style="display: none;"><?php echo esc_textarea(get_option('searchjet_attributes', '')); ?></textarea>
                                </div>
                                <div class="description">
                                    <?php _e('Select which data fields to retrieve from SearchJet for search results. More attributes may slow down search performance.', 'searchjet-instant-search'); ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Exclusions Tab -->
                    <div id="exclusions" class="searchjet-tab-content">
                        <div class="searchjet-card">
                            <h2><?php _e('Content Exclusions', 'searchjet-instant-search'); ?></h2>
                            
                            <!-- Post Types Section -->
                            <div class="searchjet-exclusion-section">
                                <h3><?php _e('Post Types', 'searchjet-instant-search'); ?></h3>
                                <div class="searchjet-exclusion-container">
                                    <div class="searchjet-available-items">
                                        <h4><?php _e('Available Post Types', 'searchjet-instant-search'); ?></h4>
                                        <div id="searchjet-available-post-types" class="searchjet-items-list">
                                            <?php
                                            $all_post_types = get_post_types(['show_ui' => true], 'objects');
                                            $excluded_types = array_filter(array_map('trim', explode(',', get_option('searchjet_exclude_post_types', ''))));
                                            foreach ($all_post_types as $post_type) {
                                                if (!in_array($post_type->name, $excluded_types)) {
                                                    echo '<div class="searchjet-item" data-value="' . esc_attr($post_type->name) . '">';
                                                    echo '<span>' . esc_html($post_type->label) . ' (' . esc_html($post_type->name) . ')</span>';
                                                    echo '<button type="button" class="searchjet-exclude-item">→</button>';
                                                    echo '</div>';
                                                }
                                            }
                                            ?>
                                        </div>
                                    </div>
                                    <div class="searchjet-excluded-items">
                                        <h4><?php _e('Excluded Post Types', 'searchjet-instant-search'); ?></h4>
                                        <div id="searchjet-excluded-post-types" class="searchjet-items-list">
                                            <?php
                                            foreach ($excluded_types as $excluded_type) {
                                                if ($excluded_type && isset($all_post_types[$excluded_type])) {
                                                    $post_type = $all_post_types[$excluded_type];
                                                    echo '<div class="searchjet-item excluded" data-value="' . esc_attr($excluded_type) . '">';
                                                    echo '<button type="button" class="searchjet-include-item">←</button>';
                                                    echo '<span>' . esc_html($post_type->label) . ' (' . esc_html($excluded_type) . ')</span>';
                                                    echo '</div>';
                                                }
                                            }
                                            ?>
                                        </div>
                                    </div>
                                </div>
                                <input type="hidden" id="searchjet_exclude_post_types" name="searchjet_exclude_post_types" value="<?php echo esc_attr(get_option('searchjet_exclude_post_types')); ?>">
                            </div>

                            <!-- Post Status Section -->
                            <div class="searchjet-exclusion-section">
                                <h3><?php _e('Post Status', 'searchjet-instant-search'); ?></h3>
                                <div class="searchjet-status-options">
                                    <?php
	                                    $all_statuses = ['publish', 'private', 'draft', 'pending', 'future'];
	                                    $included_statuses = array_filter(array_map('trim', explode(',', get_option('searchjet_include_status', 'publish'))));
	                                    if (empty($included_statuses)) {
	                                        $included_statuses = ['publish'];
	                                    }
	                                    $included_status_value = implode(', ', $included_statuses);
	                                    foreach ($all_statuses as $status) {
                                        $checked = in_array($status, $included_statuses) ? 'checked' : '';
                                        echo '<label class="searchjet-status-option">';
                                        echo '<input type="checkbox" class="searchjet-status-checkbox" value="' . esc_attr($status) . '" ' . $checked . '>';
                                        echo '<span class="searchjet-status-label">' . esc_html(ucfirst($status)) . '</span>';
                                        echo '</label>';
                                    }
                                    ?>
                                </div>
	                                <input type="hidden" id="searchjet_include_status" name="searchjet_include_status" value="<?php echo esc_attr($included_status_value); ?>">
                                <div class="description">
                                    <?php _e('Select which post statuses to include in search indexing.', 'searchjet-instant-search'); ?>
                                </div>
                            </div>

                            <!-- Special Options -->
                            <div class="searchjet-exclusion-section">
                                <h3><?php _e('Special Content', 'searchjet-instant-search'); ?></h3>
                                <div class="searchjet-special-options">
                                    <label class="searchjet-toggle-option">
                                        <input type="checkbox" name="searchjet_exclude_sticky" value="1" <?php checked(get_option('searchjet_exclude_sticky'), 1); ?>>
                                        <span class="searchjet-toggle-slider"></span>
                                        <span class="searchjet-toggle-label"><?php _e('Exclude Sticky Posts', 'searchjet-instant-search'); ?></span>
                                    </label>
                                    <label class="searchjet-toggle-option">
                                        <input type="checkbox" name="searchjet_exclude_protected" value="1" <?php checked(get_option('searchjet_exclude_protected'), 1); ?>>
                                        <span class="searchjet-toggle-slider"></span>
                                        <span class="searchjet-toggle-label"><?php _e('Exclude Password-Protected Posts', 'searchjet-instant-search'); ?></span>
                                    </label>
                                </div>
                            </div>

                            <!-- MIME Types Section -->
                            <div class="searchjet-exclusion-section">
                                <h3><?php _e('File Types (MIME)', 'searchjet-instant-search'); ?></h3>
                                <div class="searchjet-mime-container">
                                    <div class="searchjet-mime-presets">
                                        <button type="button" class="searchjet-mime-preset" data-types="image/jpeg,image/png,image/gif"><?php _e('Images', 'searchjet-instant-search'); ?></button>
                                        <button type="button" class="searchjet-mime-preset" data-types="application/pdf"><?php _e('PDFs', 'searchjet-instant-search'); ?></button>
                                        <button type="button" class="searchjet-mime-preset" data-types="video/mp4,video/avi"><?php _e('Videos', 'searchjet-instant-search'); ?></button>
                                        <button type="button" class="searchjet-mime-preset" data-types="audio/mp3,audio/wav"><?php _e('Audio', 'searchjet-instant-search'); ?></button>
                                    </div>
                                    <div class="searchjet-mime-list" id="searchjet-mime-list"></div>
                                    <div class="searchjet-add-mime">
                                        <input type="text" id="searchjet-new-mime" class="searchjet-input" placeholder="<?php _e('Add MIME type...', 'searchjet-instant-search'); ?>">
                                        <button type="button" id="searchjet-add-mime-btn" class="searchjet-btn searchjet-btn-secondary"><?php _e('Add', 'searchjet-instant-search'); ?></button>
                                    </div>
                                </div>
                                <input type="hidden" id="searchjet_exclude_mime_types" name="searchjet_exclude_mime_types" value="<?php echo esc_attr(get_option('searchjet_exclude_mime_types')); ?>">
                                <div class="description">
                                    <?php _e('Exclude specific file types from being indexed.', 'searchjet-instant-search'); ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- UI Customization Tab -->
                    <div id="ui-customization" class="searchjet-tab-content">
                        <!-- Sample Search Demo -->
                        <div class="searchjet-card">
                            <h2><?php _e('Try SearchJet Demo', 'searchjet-instant-search'); ?></h2>
                            <p><?php _e('Experience how SearchJet works with this interactive demo:', 'searchjet-instant-search'); ?></p>
                            <div id="searchjet-demo-container" class="searchjet-demo-container">
                                <div class="searchjet-demo-search">
                                    <input type="text" class="searchjet-demo-input" placeholder="<?php _e('Try typing "sample" or "product"...', 'searchjet-instant-search'); ?>">
                                </div>
                                <div class="searchjet-demo-results" style="display: none;"></div>
                            </div>
                        </div>
                        
                        <div class="searchjet-flex-row">
                            <div class="searchjet-card">
                                <h2><?php _e('Search UI Customization', 'searchjet-instant-search'); ?></h2>
                                
                                <div class="searchjet-form-group">
                                    <label for="searchjet_theme"><?php _e('Theme Style', 'searchjet-instant-search'); ?></label>
                                    <select name="searchjet_theme" id="searchjet_theme" class="searchjet-select">
                                        <option value="default" <?php selected(get_option('searchjet_theme'), 'default'); ?>>
                                            <?php _e('Default', 'searchjet-instant-search'); ?>
                                        </option>
                                        <option value="dark" <?php selected(get_option('searchjet_theme'), 'dark'); ?>>
                                            <?php _e('Dark Mode', 'searchjet-instant-search'); ?>
                                        </option>
                                        <option value="minimal" <?php selected(get_option('searchjet_theme'), 'minimal'); ?>>
                                            <?php _e('Minimal', 'searchjet-instant-search'); ?>
                                        </option>
                                        <option value="rounded" <?php selected(get_option('searchjet_theme'), 'rounded'); ?>>
                                            <?php _e('Rounded', 'searchjet-instant-search'); ?>
                                        </option>
                                    </select>
                                    <div class="description">
                                        <?php _e('Choose a pre-built theme style for the search interface.', 'searchjet-instant-search'); ?>
                                    </div>
                                </div>

                                <div class="searchjet-form-group">
                                    <label for="searchjet_primary_color"><?php _e('Text Color', 'searchjet-instant-search'); ?></label>
                                    <input type="color" 
                                           id="searchjet_primary_color" 
                                           name="searchjet_primary_color" 
                                           value="<?php echo esc_attr(get_option('searchjet_primary_color', '#000000')); ?>" 
                                           class="searchjet-color-input">
                                    <div class="description">
                                        <?php _e('Text color for search results.', 'searchjet-instant-search'); ?>
                                    </div>
                                </div>

                                <div class="searchjet-form-group">
                                    <label for="searchjet_max_results"><?php _e('Max Results', 'searchjet-instant-search'); ?></label>
                                    <input type="number" 
                                           id="searchjet_max_results" 
                                           name="searchjet_max_results" 
                                           value="<?php echo esc_attr(get_option('searchjet_max_results', 10)); ?>" 
                                           min="3" 
                                           max="20" 
                                           class="searchjet-input">
                                    <div class="description">
                                        <?php _e('Maximum number of results to show in dropdown.', 'searchjet-instant-search'); ?>
                                    </div>
                                </div>

                                <div class="searchjet-form-group">
                                    <label><?php _e('Display Options', 'searchjet-instant-search'); ?></label>
                                    <div class="searchjet-checkbox-group">
                                        <label class="searchjet-checkbox-option">
                                            <input type="checkbox" name="searchjet_show_thumbnails" value="1" <?php checked(get_option('searchjet_show_thumbnails', 1)); ?>>
                                            <span><?php _e('Show Product Thumbnails', 'searchjet-instant-search'); ?></span>
                                        </label>
                                        <label class="searchjet-checkbox-option">
                                            <input type="checkbox" name="searchjet_show_prices" value="1" <?php checked(get_option('searchjet_show_prices', 1)); ?>>
                                            <span><?php _e('Show Product Prices', 'searchjet-instant-search'); ?></span>
                                        </label>
                                        <label class="searchjet-checkbox-option">
                                            <input type="checkbox" name="searchjet_show_categories" value="1" <?php checked(get_option('searchjet_show_categories', 0)); ?> <?php disabled($is_free_plan, true); ?>>
                                            <span><?php _e('Show Product Categories', 'searchjet-instant-search'); ?><?php echo $is_free_plan ? ' <a href="https://searchjetengine.com/pricing/" target="_blank" rel="noopener noreferrer" style="color:#dc2626; font-weight:700; text-decoration:underline;" onmouseover="this.style.color=\'#b91c1c\'" onmouseout="this.style.color=\'#dc2626\'">(Pro)</a>' : ''; ?></span>
                                        </label>
                                        <label class="searchjet-checkbox-option">
                                            <input type="checkbox" name="searchjet_show_excerpts" value="1" <?php checked(get_option('searchjet_show_excerpts', 0)); ?> <?php disabled($is_free_plan, true); ?>>
                                            <span><?php _e('Show Content Excerpts', 'searchjet-instant-search'); ?><?php echo $is_free_plan ? ' <a href="https://searchjetengine.com/pricing/" target="_blank" rel="noopener noreferrer" style="color:#dc2626; font-weight:700; text-decoration:underline;" onmouseover="this.style.color=\'#b91c1c\'" onmouseout="this.style.color=\'#dc2626\'">(Pro)</a>' : ''; ?></span>
                                        </label>
                                        <label class="searchjet-checkbox-option">
                                            <input type="checkbox" name="searchjet_show_rating" value="1" <?php checked(get_option('searchjet_show_rating', 0)); ?> <?php disabled($is_free_plan, true); ?>>
                                            <span><?php _e('Show Product Ratings', 'searchjet-instant-search'); ?><?php echo $is_free_plan ? ' <a href="https://searchjetengine.com/pricing/" target="_blank" rel="noopener noreferrer" style="color:#dc2626; font-weight:700; text-decoration:underline;" onmouseover="this.style.color=\'#b91c1c\'" onmouseout="this.style.color=\'#dc2626\'">(Pro)</a>' : ''; ?></span>
                                        </label>
                                        <label class="searchjet-checkbox-option">
                                            <input type="checkbox" name="searchjet_show_stock" value="1" <?php checked(get_option('searchjet_show_stock', 0)); ?> <?php disabled($is_free_plan, true); ?>>
                                            <span><?php _e('Show Stock Status', 'searchjet-instant-search'); ?><?php echo $is_free_plan ? ' <a href="https://searchjetengine.com/pricing/" target="_blank" rel="noopener noreferrer" style="color:#dc2626; font-weight:700; text-decoration:underline;" onmouseover="this.style.color=\'#b91c1c\'" onmouseout="this.style.color=\'#dc2626\'">(Pro)</a>' : ''; ?></span>
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <!-- Live Preview -->
                            <div class="searchjet-card">
                                <h2><?php _e('Live Preview', 'searchjet-instant-search'); ?>
                                    <span class="searchjet-preview-live-icon">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9z"/></svg>
                                    </span>
                                </h2>
                                <div class="searchjet-preview-container">
                                    <div class="searchjet-preview-search">
                                        <input type="text" placeholder="<?php _e('Search products...', 'searchjet-instant-search'); ?>" class="searchjet-preview-input" readonly>
                                        <span class="searchjet-preview-search-icon">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                        </span>
                                    </div>
                                    <div id="searchjet-preview-results" class="searchjet-preview-results" style="--searchjet-primary-color: <?php echo esc_attr(get_option('searchjet_primary_color', '#000000')); ?>">
                                        <h3 class="searchjet-group-title"><?php _e('Products', 'searchjet-instant-search'); ?> (3)</h3>
                                        <a href="#" class="searchjet-hit product-hit" onclick="return false;">
                                            <img src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='48' height='48' fill='%23ddd'%3E%3Crect width='48' height='48'/%3E%3C/svg%3E" alt="Product" class="product-image" style="display: <?php echo get_option('searchjet_show_thumbnails', 1) ? 'block' : 'none'; ?>">
                                            <div class="hit-details">
                                                <div class="hit-title"><?php _e('Wireless Headphones', 'searchjet-instant-search'); ?></div>
                                                <div class="hit-description" style="display: <?php echo get_option('searchjet_show_excerpts', 1) ? 'block' : 'none'; ?>"><?php _e('Premium noise-cancelling wireless headphones', 'searchjet-instant-search'); ?></div>
                                                <div class="hit-meta" style="display: <?php echo get_option('searchjet_show_categories', 1) ? 'block' : 'none'; ?>"><?php _e('Electronics', 'searchjet-instant-search'); ?></div>
                                                <div class="hit-rating" style="display: <?php echo get_option('searchjet_show_rating', 1) ? 'block' : 'none'; ?>">★★★★☆ (4.2)</div>
                                                <div class="hit-stock" style="display: <?php echo get_option('searchjet_show_stock', 1) ? 'block' : 'none'; ?>"><?php _e('In Stock', 'searchjet-instant-search'); ?></div>
                                            </div>
                                            <div class="hit-price" style="display: <?php echo get_option('searchjet_show_prices', 1) ? 'block' : 'none'; ?>">$79.99</div>
                                        </a>
                                        <a href="#" class="searchjet-hit product-hit" onclick="return false;">
                                            <img src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='48' height='48' fill='%23ddd'%3E%3Crect width='48' height='48'/%3E%3C/svg%3E" alt="Product" class="product-image" style="display: <?php echo get_option('searchjet_show_thumbnails', 1) ? 'block' : 'none'; ?>">
                                            <div class="hit-details">
                                                <div class="hit-title"><?php _e('Running Shoes', 'searchjet-instant-search'); ?></div>
                                                <div class="hit-description" style="display: <?php echo get_option('searchjet_show_excerpts', 1) ? 'block' : 'none'; ?>"><?php _e('Lightweight running shoes with cushioned sole', 'searchjet-instant-search'); ?></div>
                                                <div class="hit-meta" style="display: <?php echo get_option('searchjet_show_categories', 1) ? 'block' : 'none'; ?>"><?php _e('Sports', 'searchjet-instant-search'); ?></div>
                                                <div class="hit-rating" style="display: <?php echo get_option('searchjet_show_rating', 1) ? 'block' : 'none'; ?>">★★★★★ (4.8)</div>
                                                <div class="hit-stock" style="display: <?php echo get_option('searchjet_show_stock', 1) ? 'block' : 'none'; ?>"><?php _e('In Stock', 'searchjet-instant-search'); ?></div>
                                            </div>
                                            <div class="hit-price" style="display: <?php echo get_option('searchjet_show_prices', 1) ? 'block' : 'none'; ?>">$129.99</div>
                                        </a>
                                        <a href="#" class="searchjet-hit product-hit" onclick="return false;">
                                            <img src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='48' height='48' fill='%23ddd'%3E%3Crect width='48' height='48'/%3E%3C/svg%3E" alt="Product" class="product-image" style="display: <?php echo get_option('searchjet_show_thumbnails', 1) ? 'block' : 'none'; ?>">
                                            <div class="hit-details">
                                                <div class="hit-title"><?php _e('Coffee Maker', 'searchjet-instant-search'); ?></div>
                                                <div class="hit-description" style="display: <?php echo get_option('searchjet_show_excerpts', 1) ? 'block' : 'none'; ?>"><?php _e('Programmable 12-cup coffee maker', 'searchjet-instant-search'); ?></div>
                                                <div class="hit-meta" style="display: <?php echo get_option('searchjet_show_categories', 1) ? 'block' : 'none'; ?>"><?php _e('Home & Kitchen', 'searchjet-instant-search'); ?></div>
                                                <div class="hit-rating" style="display: <?php echo get_option('searchjet_show_rating', 1) ? 'block' : 'none'; ?>">★★★☆☆ (3.5)</div>
                                                <div class="hit-stock" style="display: <?php echo get_option('searchjet_show_stock', 1) ? 'block' : 'none'; ?>"><?php _e('In Stock', 'searchjet-instant-search'); ?></div>
                                            </div>
                                            <div class="hit-price" style="display: <?php echo get_option('searchjet_show_prices', 1) ? 'block' : 'none'; ?>">$49.99</div>
                                        </a>
                                        <h3 class="searchjet-group-title"><?php _e('Pages', 'searchjet-instant-search'); ?> (3)</h3>
                                        <a href="#" class="searchjet-hit page-hit" onclick="return false;">
                                            <div class="page-icon">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6z"/></svg>
                                            </div>
                                            <div class="hit-details">
                                                <div class="hit-title"><?php _e('About Us', 'searchjet-instant-search'); ?></div>
                                                <div class="hit-description" style="display: <?php echo get_option('searchjet_show_excerpts', 1) ? 'block' : 'none'; ?>"><?php _e('Learn more about our company history and team', 'searchjet-instant-search'); ?></div>
                                            </div>
                                        </a>
                                        <a href="#" class="searchjet-hit page-hit" onclick="return false;">
                                            <div class="page-icon">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6z"/></svg>
                                            </div>
                                            <div class="hit-details">
                                                <div class="hit-title"><?php _e('Shipping Policy', 'searchjet-instant-search'); ?></div>
                                                <div class="hit-description" style="display: <?php echo get_option('searchjet_show_excerpts', 1) ? 'block' : 'none'; ?>"><?php _e('Shipping rates, delivery times, and tracking info', 'searchjet-instant-search'); ?></div>
                                            </div>
                                        </a>
                                        <a href="#" class="searchjet-hit page-hit" onclick="return false;">
                                            <div class="page-icon">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6z"/></svg>
                                            </div>
                                            <div class="hit-details">
                                                <div class="hit-title"><?php _e('Contact Us', 'searchjet-instant-search'); ?></div>
                                                <div class="hit-description" style="display: <?php echo get_option('searchjet_show_excerpts', 1) ? 'block' : 'none'; ?>"><?php _e('Get in touch with our support team', 'searchjet-instant-search'); ?></div>
                                            </div>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Advanced Tab -->
                    <div id="advanced" class="searchjet-tab-content">
                        <div class="searchjet-card">
                            <h2><?php _e('Advanced Settings', 'searchjet-instant-search'); ?></h2>
                            
                            <div class="searchjet-form-group">
                                <label>
                                    <input type="checkbox" 
                                           name="searchjet_disable_search_mode" 
                                           value="1" 
                                           <?php checked(get_option('searchjet_disable_search_mode'), 1); ?>>
                                    <?php _e('Disable Search Override', 'searchjet-instant-search'); ?>
                                </label>
                                <div class="description">
                                    <?php _e('Disable SearchJet and use WordPress default search.', 'searchjet-instant-search'); ?>
                                </div>
                            </div>


                        </div>
                    </div>

                    <!-- Documentation Tab -->
                    <div id="documentation" class="searchjet-tab-content">
                        <div class="searchjet-card">
                            <h2><?php _e('Search Jet Engine Documentation', 'searchjet-instant-search'); ?></h2>

                            <a href="https://searchjetengine.com/docs/" target="_blank" rel="noopener noreferrer" class="searchjet-docs-banner">
                                <div class="searchjet-docs-banner-icon"><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg></div>
                                <div class="searchjet-docs-banner-text">
                                    <strong><?php _e('Full Documentation & Guides', 'searchjet-instant-search'); ?></strong>
                                    <span><?php _e('Visit searchjetengine.com/docs for complete guides, API references, and integration tutorials.', 'searchjet-instant-search'); ?></span>
                                </div>
                                <div class="searchjet-docs-banner-arrow">→</div>
                            </a>

                            <div class="searchjet-docs-quicklinks">
                                <a href="https://searchjetengine.com/docs/guides/get-started/quick-start-guide/" target="_blank" class="searchjet-quicklink-card">
                                    <span class="searchjet-quicklink-icon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4.5 16.5c-1.5 1.26-2 5-2 5s3.74-.5 5-2c.71-.84.7-2.13-.09-2.91a2.18 2.18 0 0 0-2.91-.09z"/><path d="M12 15l-3-3a22 22 0 0 1 2-3.95A12.88 12.88 0 0 1 22 2c0 2.72-.78 7.5-6 11a22.35 22.35 0 0 1-4 2z"/><path d="M9 12H4s.55-3.03 2-4c1.62-1.08 5 0 5 0"/><path d="M12 15v5s3.03-.55 4-2c1.08-1.62 0-5 0-5"/></svg></span>
                                    <span class="searchjet-quicklink-label"><?php _e('Quick Start', 'searchjet-instant-search'); ?></span>
                                </a>
                                <a href="https://app.searchjetengine.com/api/documentation" target="_blank" class="searchjet-quicklink-card">
                                    <span class="searchjet-quicklink-icon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg></span>
                                    <span class="searchjet-quicklink-label"><?php _e('API Docs', 'searchjet-instant-search'); ?></span>
                                </a>
                                <a href="https://searchjetengine.com/integrations/" target="_blank" class="searchjet-quicklink-card">
                                    <span class="searchjet-quicklink-icon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22v-5"/><path d="M9 8V2"/><path d="M15 8V2"/><path d="M18 8v5a6 6 0 0 1-6 6 6 6 0 0 1-6-6V8z"/></svg></span>
                                    <span class="searchjet-quicklink-label"><?php _e('Integrations', 'searchjet-instant-search'); ?></span>
                                </a>
                                <a href="https://searchjetengine.com/docs/guides/troubleshooting/" target="_blank" class="searchjet-quicklink-card">
                                    <span class="searchjet-quicklink-icon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg></span>
                                    <span class="searchjet-quicklink-label"><?php _e('Troubleshooting', 'searchjet-instant-search'); ?></span>
                                </a>
                            </div>

                            <div class="searchjet-docs-nav">
                                <div class="searchjet-docs-tabs">
                                    <button type="button" class="searchjet-docs-tab active" data-tab="overview"><?php _e('Overview', 'searchjet-instant-search'); ?></button>
                                    <button type="button" class="searchjet-docs-tab" data-tab="api"><?php _e('API Reference', 'searchjet-instant-search'); ?></button>
                                    <button type="button" class="searchjet-docs-tab" data-tab="features"><?php _e('Features', 'searchjet-instant-search'); ?></button>
                                    <button type="button" class="searchjet-docs-tab" data-tab="troubleshooting"><?php _e('Troubleshooting', 'searchjet-instant-search'); ?></button>
                                </div>
                            </div>

                            <div class="searchjet-docs-content">
                                <!-- Overview Tab - Live Search Journey -->
                                <div id="docs-overview" class="searchjet-docs-section active">
                                    <div class="searchjet-journey">
                                        <div class="searchjet-journey-header">
                                            <h3><?php _e('See SearchJet in Action', 'searchjet-instant-search'); ?></h3>
                                            <p><?php _e('Watch what happens when a visitor searches on your site', 'searchjet-instant-search'); ?></p>
                                        </div>

                                        <!-- Step 1: Visitor Types -->
                                        <div class="searchjet-journey-story">
                                            <div class="searchjet-journey-step" id="searchjet-step-typing">
                                                <div class="searchjet-journey-step-label">
                                                    <span class="step-icon typing">👤</span>
                                                    <?php _e('Step 1: Visitor Types', 'searchjet-instant-search'); ?>
                                                </div>
                                                <div class="searchjet-journey-typing">
                                                    <div class="searchjet-journey-searchbox">
                                                        <span class="searchjet-journey-typed-text" id="searchjet-typed-text"></span><span class="cursor"></span>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="searchjet-journey-arrow">
                                                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><polyline points="19 12 12 19 5 12"/></svg>
                                            </div>

                                            <!-- Step 2: AI Processing -->
                                            <div class="searchjet-journey-step" id="searchjet-step-processing">
                                                <div class="searchjet-journey-step-label">
                                                    <span class="step-icon processing">🧠</span>
                                                    <?php _e('Step 2: AI Processing (~30ms)', 'searchjet-instant-search'); ?>
                                                </div>
                                                <div class="searchjet-journey-processing-content">
                                                    <div class="searchjet-journey-processing-item" id="searchjet-proc-typo">
                                                        <span class="check pending">⏳</span>
                                                        <span><?php _e('Typo detected: wirelss → wireless', 'searchjet-instant-search'); ?></span>
                                                    </div>
                                                    <div class="searchjet-journey-processing-item" id="searchjet-proc-intent">
                                                        <span class="check pending">⏳</span>
                                                        <span><?php _e('Intent understood: headphones', 'searchjet-instant-search'); ?></span>
                                                    </div>
                                                    <div class="searchjet-journey-processing-item" id="searchjet-proc-rank">
                                                        <span class="check pending">⏳</span>
                                                        <span><?php _e('AI ranking by relevance + popularity', 'searchjet-instant-search'); ?></span>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="searchjet-journey-arrow">
                                                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><polyline points="19 12 12 19 5 12"/></svg>
                                            </div>

                                            <!-- Step 3: Results Appear -->
                                            <div class="searchjet-journey-step" id="searchjet-step-results">
                                                <div class="searchjet-journey-step-label">
                                                    <span class="step-icon results">⚡</span>
                                                    <?php _e('Step 3: Results Appear (instantly)', 'searchjet-instant-search'); ?>
                                                </div>
                                                <div class="searchjet-journey-results-list" id="searchjet-results-list">
                                                    <!-- Results will appear here -->
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Try It Yourself -->
                                        <div class="searchjet-journey-demo">
                                            <div class="searchjet-journey-demo-header">
                                                <h4>
                                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                                    <?php _e('Try It Yourself', 'searchjet-instant-search'); ?>
                                                </h4>
                                                <span class="try-badge"><?php _e('Interactive', 'searchjet-instant-search'); ?></span>
                                            </div>
                                            <div class="searchjet-journey-demo-input-wrapper">
                                                <svg class="searchjet-journey-demo-search-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                                <input type="text" class="searchjet-journey-demo-input" id="searchjet-demo-search" placeholder="<?php esc_attr_e('Try searching: wireless headphones, running shoes, coffee...', 'searchjet-instant-search'); ?>" />
                                            </div>
                                            <div class="searchjet-journey-demo-results" id="searchjet-demo-results"></div>
                                        </div>

                                        <!-- Stats -->
                                        <div class="searchjet-journey-stats">
                                            <div class="searchjet-journey-stat">
                                                <div class="searchjet-journey-stat-icon">⚡</div>
                                                <div class="searchjet-journey-stat-value">&lt;50ms</div>
                                                <div class="searchjet-journey-stat-label"><?php _e('Search Speed', 'searchjet-instant-search'); ?></div>
                                            </div>
                                            <div class="searchjet-journey-stat">
                                                <div class="searchjet-journey-stat-icon">🎯</div>
                                                <div class="searchjet-journey-stat-value">99.9%</div>
                                                <div class="searchjet-journey-stat-label"><?php _e('Uptime', 'searchjet-instant-search'); ?></div>
                                            </div>
                                            <div class="searchjet-journey-stat">
                                                <div class="searchjet-journey-stat-icon">🧠</div>
                                                <div class="searchjet-journey-stat-value"><?php _e('AI-Powered', 'searchjet-instant-search'); ?></div>
                                                <div class="searchjet-journey-stat-label"><?php _e('Search Engine', 'searchjet-instant-search'); ?></div>
                                            </div>
                                            <div class="searchjet-journey-stat">
                                                <div class="searchjet-journey-stat-icon">📱</div>
                                                <div class="searchjet-journey-stat-value"><?php _e('Mobile', 'searchjet-instant-search'); ?></div>
                                                <div class="searchjet-journey-stat-label"><?php _e('Optimized', 'searchjet-instant-search'); ?></div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Quick Start Guide -->
                                    <div class="searchjet-getting-started" style="margin-top:24px;">
                                        <h4><?php _e('Getting Started', 'searchjet-instant-search'); ?></h4>
                                        <ol>
                                            <li><?php _e('Connect your site to SearchJet using your private key', 'searchjet-instant-search'); ?></li>
                                            <li><?php _e('Run the initial content indexing', 'searchjet-instant-search'); ?></li>
                                            <li><?php _e('Configure your search settings and exclusions', 'searchjet-instant-search'); ?></li>
                                            <li><?php _e('Customize the search UI to match your theme', 'searchjet-instant-search'); ?></li>
                                            <li><?php _e('Monitor performance through the analytics dashboard', 'searchjet-instant-search'); ?></li>
                                        </ol>
                                        <a href="https://searchjetengine.com/docs/guides/get-started/quick-start-guide/" target="_blank" class="searchjet-btn searchjet-btn-primary" style="margin-top:16px;"><?php _e('Read Full Quick Start Guide', 'searchjet-instant-search'); ?> →</a>
                                    </div>
                                </div>

                                <!-- API Reference Tab -->
                                <div id="docs-api" class="searchjet-docs-section">
                                    <div class="searchjet-api-header">
                                        <h3><?php _e('REST API Endpoints', 'searchjet-instant-search'); ?></h3>
                                        <a href="https://app.searchjetengine.com/api/documentation" target="_blank" class="searchjet-btn searchjet-btn-primary searchjet-btn-sm">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                                            <?php _e('Open Full API Docs', 'searchjet-instant-search'); ?>
                                        </a>
                                    </div>

                                    <p class="searchjet-api-intro"><?php _e('SearchJet provides a RESTful API for managing search, indexing, analytics, and AI agents. All endpoints use the namespace', 'searchjet-instant-search'); ?> <code>searchjet/v1</code>.</p>

                                    <div class="searchjet-api-section">
                                        <div class="searchjet-api-section-header">
                                            <span class="searchjet-api-method get">GET</span>
                                            <h4><?php _e('Health Check', 'searchjet-instant-search'); ?></h4>
                                        </div>
                                        <div class="searchjet-code-block">
                                            <code>GET /wp-json/searchjet/v1/ping</code>
                                        </div>
                                        <p><?php _e('Simple health check endpoint to verify the plugin is active and responding.', 'searchjet-instant-search'); ?></p>
                                    </div>

                                    <div class="searchjet-api-section">
                                        <div class="searchjet-api-section-header">
                                            <span class="searchjet-api-method post">POST</span>
                                            <h4><?php _e('Search Analytics', 'searchjet-instant-search'); ?></h4>
                                        </div>
                                        <div class="searchjet-code-block">
                                            <code>POST /wp-json/searchjet/v1/log</code>
                                        </div>
                                        <p><?php _e('Log search analytics data including queries, results count, and user behavior.', 'searchjet-instant-search'); ?></p>
                                    </div>

                                    <div class="searchjet-api-section">
                                        <div class="searchjet-api-section-header">
                                            <span class="searchjet-api-method get">GET</span>
                                            <span class="searchjet-api-method post">POST</span>
                                            <h4><?php _e('AI Agents', 'searchjet-instant-search'); ?></h4>
                                        </div>
                                        <div class="searchjet-code-block">
                                            <code>GET /wp-json/searchjet/v1/ai-agents</code><br>
                                            <code>POST /wp-json/searchjet/v1/ai-agents</code>
                                        </div>
                                        <p><?php _e('Manage AI agent configurations and retrieve agent status.', 'searchjet-instant-search'); ?></p>
                                    </div>

                                    <div class="searchjet-api-section">
                                        <div class="searchjet-api-section-header">
                                            <span class="searchjet-api-method get">GET</span>
                                            <span class="searchjet-api-method post">POST</span>
                                            <h4><?php _e('Automations', 'searchjet-instant-search'); ?></h4>
                                        </div>
                                        <div class="searchjet-code-block">
                                            <code>GET /wp-json/searchjet/v1/automations</code><br>
                                            <code>POST /wp-json/searchjet/v1/automations/settings</code>
                                        </div>
                                        <p><?php _e('Configure and manage search automations and optimization rules.', 'searchjet-instant-search'); ?></p>
                                    </div>

                                    <div class="searchjet-api-section">
                                        <div class="searchjet-api-section-header">
                                            <span class="searchjet-api-method js">JS</span>
                                            <h4><?php _e('JavaScript API', 'searchjet-instant-search'); ?></h4>
                                        </div>
                                        <div class="searchjet-code-block">
                                            <code>searchJet.search(query, options)</code><br>
                                            <code>searchJet.logSearch(query, results, metadata)</code><br>
                                            <code>searchJet.recordZeroResult(query)</code>
                                        </div>
                                        <p><?php _e('Client-side JavaScript methods for custom search integration.', 'searchjet-instant-search'); ?></p>
                                    </div>

                                    <a href="https://app.searchjetengine.com/api/documentation" target="_blank" class="searchjet-btn searchjet-btn-primary" style="margin-top:20px;">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:6px;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
                                        <?php _e('View Full API Documentation', 'searchjet-instant-search'); ?> →
                                    </a>
                                </div>

                                <!-- Features Tab -->
                                <div id="docs-features" class="searchjet-docs-section">
                                    <h3><?php _e('Advanced Features', 'searchjet-instant-search'); ?></h3>

                                    <div class="searchjet-features-grid">
                                        <div class="searchjet-feature-detail">
                                            <div class="searchjet-feature-header">
                                                <span class="searchjet-feature-emoji"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg></span>
                                                <h4><?php _e('Search Modes', 'searchjet-instant-search'); ?></h4>
                                            </div>
                                            <ul>
                                                <li><strong><?php _e('JavaScript Mode:', 'searchjet-instant-search'); ?></strong> <?php _e('Instant search with real-time results as users type', 'searchjet-instant-search'); ?></li>
                                                <li><strong><?php _e('Template Mode:', 'searchjet-instant-search'); ?></strong> <?php _e('Server-side rendering for better SEO and compatibility', 'searchjet-instant-search'); ?></li>
                                            </ul>
                                        </div>

                                        <div class="searchjet-feature-detail">
                                            <div class="searchjet-feature-header">
                                                <span class="searchjet-feature-emoji"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg></span>
                                                <h4><?php _e('Content Indexing', 'searchjet-instant-search'); ?></h4>
                                            </div>
                                            <ul>
                                                <li><?php _e('Automatic indexing of posts, pages, and custom post types', 'searchjet-instant-search'); ?></li>
                                                <li><?php _e('WooCommerce product support with pricing and inventory', 'searchjet-instant-search'); ?></li>
                                                <li><?php _e('Custom field and metadata indexing', 'searchjet-instant-search'); ?></li>
                                                <li><?php _e('Flexible exclusion rules and filters', 'searchjet-instant-search'); ?></li>
                                            </ul>
                                        </div>

                                        <div class="searchjet-feature-detail">
                                            <div class="searchjet-feature-header">
                                                <span class="searchjet-feature-emoji"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="10" rx="2"/><circle cx="12" cy="5" r="2"/><path d="M12 7v4"/><line x1="8" y1="16" x2="8" y2="16"/><line x1="16" y1="16" x2="16" y2="16"/></svg></span>
                                                <h4><?php _e('AI Capabilities', 'searchjet-instant-search'); ?></h4>
                                            </div>
                                            <ul>
                                                <li><?php _e('Typo tolerance and fuzzy matching', 'searchjet-instant-search'); ?></li>
                                                <li><?php _e('Semantic search understanding', 'searchjet-instant-search'); ?></li>
                                                <li><?php _e('Auto-complete and search suggestions', 'searchjet-instant-search'); ?></li>
                                                <li><?php _e('Intelligent result ranking', 'searchjet-instant-search'); ?></li>
                                            </ul>
                                        </div>

                                        <div class="searchjet-feature-detail">
                                            <div class="searchjet-feature-header">
                                                <span class="searchjet-feature-emoji"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22v-5"/><path d="M9 8V2"/><path d="M15 8V2"/><path d="M18 8v5a6 6 0 0 1-6 6 6 6 0 0 1-6-6V8z"/></svg></span>
                                                <h4><?php _e('Integrations', 'searchjet-instant-search'); ?></h4>
                                            </div>
                                            <ul>
                                                <li><?php _e('WooCommerce - Products, categories, and attributes', 'searchjet-instant-search'); ?></li>
                                                <li><?php _e('Advanced Custom Fields (ACF)', 'searchjet-instant-search'); ?></li>
                                                <li><?php _e('Elementor and page builders', 'searchjet-instant-search'); ?></li>
                                                <li><?php _e('WPML and multilingual support', 'searchjet-instant-search'); ?></li>
                                                <li><?php _e('SEO plugins (Yoast, RankMath)', 'searchjet-instant-search'); ?></li>
                                            </ul>
                                        </div>
                                    </div>

                                    <a href="https://searchjetengine.com/features/" target="_blank" class="searchjet-btn searchjet-btn-primary" style="margin-top:20px;">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:6px;"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/></svg>
                                        <?php _e('Explore All Advanced Features', 'searchjet-instant-search'); ?> →
                                    </a>
                                </div>
                                <div id="docs-troubleshooting" class="searchjet-docs-section">
                                    <h3><?php _e('Common Issues & Solutions', 'searchjet-instant-search'); ?></h3>

                                    <div class="searchjet-troubleshoot-item">
                                        <h4><?php _e('Search not working', 'searchjet-instant-search'); ?></h4>
                                        <ul>
                                            <li><?php _e('Verify API key is correctly entered and valid', 'searchjet-instant-search'); ?></li>
                                            <li><?php _e('Check that content has been indexed', 'searchjet-instant-search'); ?></li>
                                            <li><?php _e('Ensure search mode is properly configured', 'searchjet-instant-search'); ?></li>
                                            <li><?php _e('Clear browser cache and try again', 'searchjet-instant-search'); ?></li>
                                        </ul>
                                    </div>

                                    <div class="searchjet-troubleshoot-item">
                                        <h4><?php _e('Indexing issues', 'searchjet-instant-search'); ?></h4>
                                        <ul>
                                            <li><?php _e('Check your plan limits for indexed pages', 'searchjet-instant-search'); ?></li>
                                            <li><?php _e('Review exclusion settings for post types', 'searchjet-instant-search'); ?></li>
                                            <li><?php _e('Verify content is published and accessible', 'searchjet-instant-search'); ?></li>
                                            <li><?php _e('Try manual reindexing from the Indexing tab', 'searchjet-instant-search'); ?></li>
                                        </ul>
                                    </div>

                                    <div class="searchjet-troubleshoot-item">
                                        <h4><?php _e('Performance issues', 'searchjet-instant-search'); ?></h4>
                                        <ul>
                                            <li><?php _e('Switch to JavaScript mode for faster results', 'searchjet-instant-search'); ?></li>
                                            <li><?php _e('Reduce the number of indexed attributes', 'searchjet-instant-search'); ?></li>
                                            <li><?php _e('Optimize your exclusion rules', 'searchjet-instant-search'); ?></li>
                                            <li><?php _e('Check for plugin conflicts', 'searchjet-instant-search'); ?></li>
                                        </ul>
                                    </div>

                                    <div class="searchjet-troubleshoot-help">
                                        <h4><?php _e('Getting Help', 'searchjet-instant-search'); ?></h4>
                                        <div class="searchjet-help-links">
                                            <a href="https://searchjetengine.com/docs/" target="_blank" class="searchjet-help-link">
                                                <span class="searchjet-help-link-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg></span>
                                                <span><?php _e('Official Documentation', 'searchjet-instant-search'); ?></span>
                                            </a>
                                            <a href="https://searchjetengine.com/vector-search-demo/" target="_blank" class="searchjet-help-link">
                                                <span class="searchjet-help-link-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 3h6"/><path d="M10 9V3"/><path d="M14 9V3"/><path d="M6 21h12"/><path d="M10 9l-4 8h8l-4-8"/></svg></span>
                                                <span><?php _e('Live Demo', 'searchjet-instant-search'); ?></span>
                                            </a>
                                            <a href="https://searchjetengine.com/contact/" target="_blank" class="searchjet-help-link">
                                                <span class="searchjet-help-link-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg></span>
                                                <span><?php _e('WordPress Support Forum', 'searchjet-instant-search'); ?></span>
                                            </a>
                                            <a href="https://searchjetengine.com/pricing" target="_blank" class="searchjet-help-link">
                                                <span class="searchjet-help-link-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12l4 6-10 13L2 9z"/><path d="M11 3l-9 6h18"/><path d="M2 9l9.5 13"/><path d="M22 9l-9.5 13"/><path d="M12 22V9"/></svg></span>
                                                <span><?php _e('Upgrade Plans', 'searchjet-instant-search'); ?></span>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div style="margin-top: 32px; display: flex; gap: 16px; align-items: center;">
                        <button type="submit" class="searchjet-btn searchjet-btn-primary searchjet-btn-lg">
                            <?php _e('Save Settings', 'searchjet-instant-search'); ?>
                        </button>
                        <button type="button" id="searchjet-discard-btn" class="searchjet-btn searchjet-btn-secondary searchjet-btn-lg" style="display: none;">
                            <?php _e('Discard Changes', 'searchjet-instant-search'); ?>
                        </button>
                        <div id="searchjet-draft-indicator" class="searchjet-draft-indicator" style="display: none;">
                            <span class="searchjet-draft-dot"></span>
                            <?php _e('Unsaved changes', 'searchjet-instant-search'); ?>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <script>
        function toggleApiKey() {
            const input = document.getElementById('searchjet_hosted_api_key');
            const button = document.querySelector('.searchjet-api-key-toggle');
            const eyeOpen = button.querySelector('.searchjet-eye-open');
            const eyeClosed = button.querySelector('.searchjet-eye-closed');

            if (input.type === 'password') {
                input.type = 'text';
                eyeOpen.style.display = 'none';
                eyeClosed.style.display = 'block';
            } else {
                input.type = 'password';
                eyeOpen.style.display = 'block';
                eyeClosed.style.display = 'none';
            }
        }

        // Draft management
        let originalFormData = {};
        let hasUnsavedChanges = false;

        function captureOriginalData() {
            const settingsForm = document.getElementById('searchjet-settings-form');
            const formData = new FormData(settingsForm);
            originalFormData = {};
            for (let [key, value] of formData.entries()) {
                originalFormData[key] = value;
            }
            settingsForm.querySelectorAll('input[type="checkbox"]').forEach(checkbox => {
                if (!checkbox.checked) {
                    originalFormData[checkbox.name] = '';
                }
            });
        }

        function detectChanges() {
            const settingsForm = document.getElementById('searchjet-settings-form');
            const currentData = new FormData(settingsForm);
            let changed = false;

            for (let [key, value] of currentData.entries()) {
                if (originalFormData[key] !== value) {
                    changed = true;
                    break;
                }
            }

            if (!changed) {
                settingsForm.querySelectorAll('input[type="checkbox"]').forEach(checkbox => {
                    const currentValue = checkbox.checked ? checkbox.value : '';
                    if (originalFormData[checkbox.name] !== currentValue) {
                        changed = true;
                    }
                });
            }

            hasUnsavedChanges = changed;
            toggleDraftIndicator(changed);
        }

        function toggleDraftIndicator(show) {
            const indicator = document.getElementById('searchjet-draft-indicator');
            const discardBtn = document.getElementById('searchjet-discard-btn');
            
            if (show) {
                indicator.style.display = 'flex';
                discardBtn.style.display = 'inline-flex';
            } else {
                indicator.style.display = 'none';
                discardBtn.style.display = 'none';
            }
        }

        function discardChanges() {
            const settingsForm = document.getElementById('searchjet-settings-form');
            
            Object.keys(originalFormData).forEach(key => {
                const field = settingsForm.querySelector(`[name="${key}"]`);
                if (field) {
                    if (field.type === 'checkbox') {
                        field.checked = originalFormData[key] === field.value;
                    } else {
                        field.value = originalFormData[key] || '';
                    }
                }
            });

            // Clear only SearchJet-specific storage keys
            const searchjetKeys = [
                'searchjet_draft_data',
                'searchjet_active_tab',
                'searchjet_log_batch',
                'searchjet_skip_tutorials'
            ];
            searchjetKeys.forEach(key => {
                localStorage.removeItem(key);
                sessionStorage.removeItem(key);
            });
            
            // Clear WordPress auto-save data
            if (window.wp && window.wp.autosave) {
                window.wp.autosave.server.suspend();
            }
            
            hasUnsavedChanges = false;
            toggleDraftIndicator(false);
            
            // Recapture original data to reset baseline
            setTimeout(() => {
                captureOriginalData();
            }, 100);
        }

        // Tab switching
        document.addEventListener('DOMContentLoaded', function() {
            function getTabFromHash(hash) {
                if (!hash || hash.charAt(0) !== '#') {
                    return null;
                }

                return Array.from(document.querySelectorAll('.nav-tab')).find(tab => {
                    return tab.getAttribute('href') === hash;
                }) || null;
            }

            window.searchJetSwitchToTab = function(tabId, shouldScroll) {
                const hash = '#' + String(tabId || '').replace(/^#/, '');
                const targetTab = getTabFromHash(hash);
                const targetContent = document.getElementById(hash.substring(1));
                const tabs = document.querySelectorAll('.nav-tab');
                const contents = document.querySelectorAll('.searchjet-tab-content');

                if (!targetTab || !targetContent) {
                    return false;
                }

                tabs.forEach(tab => tab.classList.remove('nav-tab-active'));
                contents.forEach(content => content.classList.remove('active'));

                targetTab.classList.add('nav-tab-active');
                targetContent.classList.add('active');

                if (window.location.hash !== hash) {
                    history.replaceState(null, '', hash);
                }

                try {
                    localStorage.setItem('searchjet_active_tab', hash.substring(1));
                } catch(e) {}

                if (shouldScroll !== false) {
                    targetContent.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }

                return true;
            };

            // Handle hash-based navigation
            function switchToTabFromHash() {
                const hash = window.location.hash;
                if (hash) {
                    window.searchJetSwitchToTab(hash, false);
                }
            }
            
            // Switch to tab on page load if hash exists
            switchToTabFromHash();
            
            // Listen for hash changes
            window.addEventListener('hashchange', switchToTabFromHash);
            // Completely disable all auto-save and draft functionality
            if (window.wp && window.wp.autosave) {
                window.wp.autosave.server.suspend();
                window.wp.autosave.local.suspend();
            }
            
            // Clear only SearchJet-specific storage data
            try {
                const searchjetKeys = [
                    'searchjet_draft_data',
                    'searchjet_active_tab',
                    'searchjet_log_batch',
                    'searchjet_skip_tutorials'
                ];
                searchjetKeys.forEach(key => {
                    localStorage.removeItem(key);
                    sessionStorage.removeItem(key);
                });
            } catch(e) {}
            
            // Disable browser form restoration
            const settingsForm = document.getElementById('searchjet-settings-form');
            if (settingsForm) {
                settingsForm.setAttribute('autocomplete', 'off');
                settingsForm.querySelectorAll('input, textarea, select').forEach(field => {
                    field.setAttribute('autocomplete', 'off');
                });
            }
            
            captureOriginalData();
            // API Key toggle
            const apiKeyToggle = document.querySelector('.searchjet-api-key-toggle');
            if (apiKeyToggle) {
                apiKeyToggle.addEventListener('click', function() {
                    const input = document.getElementById('searchjet_hosted_api_key');
                    const eyeOpen = this.querySelector('.searchjet-eye-open');
                    const eyeClosed = this.querySelector('.searchjet-eye-closed');
                    
                    if (input.type === 'password') {
                        input.type = 'text';
                        eyeOpen.style.display = 'none';
                        eyeClosed.style.display = 'block';
                    } else {
                        input.type = 'password';
                        eyeOpen.style.display = 'block';
                        eyeClosed.style.display = 'none';
                    }
                });
            }
            
            const tabs = document.querySelectorAll('.nav-tab');
            
            tabs.forEach(tab => {
                tab.addEventListener('click', function(e) {
                    e.preventDefault();

                    const target = this.getAttribute('href').substring(1);
                    window.searchJetSwitchToTab(target, false);
                });
            });

            // Documentation tabs
            const docsTabs = document.querySelectorAll('.searchjet-docs-tab');
            const docsSections = document.querySelectorAll('.searchjet-docs-section');
            
            docsTabs.forEach(tab => {
                tab.addEventListener('click', function() {
                    const targetTab = this.getAttribute('data-tab');
                    
                    docsTabs.forEach(t => t.classList.remove('active'));
                    docsSections.forEach(s => s.classList.remove('active'));
                    
                    this.classList.add('active');
                    document.getElementById('docs-' + targetTab).classList.add('active');

                    if (targetTab === 'overview') {
                        startJourneyAnimation();
                    }
                });
            });

            // Live Search Journey Animation
            const sampleQueries = [
                { typed: 'wirelss headphnes', corrected: 'wireless headphones', results: [
                    { icon: '🎧', title: 'Wireless Headphones Pro', rating: '★★★★☆', reviews: '128', price: '$79.99', stock: 'In Stock', category: 'Electronics > Audio > Headphones' },
                    { icon: '🎵', title: 'Wireless Earbuds Mini', rating: '★★★★★', reviews: '89', price: '$49.99', stock: 'In Stock', category: 'Electronics > Audio > Earbuds' }
                ]},
                { typed: 'runing shoess', corrected: 'running shoes', results: [
                    { icon: '👟', title: 'Running Shoes Ultra', rating: '★★★★★', reviews: '256', price: '$129.99', stock: 'In Stock', category: 'Sports > Footwear > Running' },
                    { icon: '🏃', title: 'Marathon Pro Trainer', rating: '★★★★☆', reviews: '184', price: '$99.99', stock: 'Low Stock', category: 'Sports > Footwear > Running' }
                ]},
                { typed: 'offee mugs', corrected: 'coffee mugs', results: [
                    { icon: '☕', title: 'Ceramic Coffee Mug Set', rating: '★★★★★', reviews: '312', price: '$24.99', stock: 'In Stock', category: 'Kitchen > Drinkware > Mugs' },
                    { icon: '🫖', title: 'Travel Coffee Tumbler', rating: '★★★★☆', reviews: '167', price: '$34.99', stock: 'In Stock', category: 'Kitchen > Drinkware > Travel' }
                ]}
            ];
            let currentQueryIndex = 0;
            let journeyAnimationRunning = false;

            function startJourneyAnimation() {
                if (journeyAnimationRunning) return;
                journeyAnimationRunning = true;
                runJourneyStep1();
            }

            function runJourneyStep1() {
                const query = sampleQueries[currentQueryIndex];
                const typedEl = document.getElementById('searchjet-typed-text');
                const resultsList = document.getElementById('searchjet-results-list');
                if (!typedEl || !resultsList) { journeyAnimationRunning = false; return; }

                // Reset
                resultsList.innerHTML = '';
                document.querySelectorAll('.searchjet-journey-processing-item .check').forEach(c => { c.className = 'check pending'; c.textContent = '⏳'; });

                let charIndex = 0;
                typedEl.textContent = '';
                const typeInterval = setInterval(() => {
                    if (charIndex < query.typed.length) {
                        typedEl.textContent += query.typed[charIndex];
                        charIndex++;
                    } else {
                        clearInterval(typeInterval);
                        setTimeout(runJourneyStep2, 400);
                    }
                }, 60);
            }

            function runJourneyStep2() {
                const items = ['searchjet-proc-typo', 'searchjet-proc-intent', 'searchjet-proc-rank'];
                let idx = 0;
                const processInterval = setInterval(() => {
                    if (idx < items.length) {
                        const el = document.getElementById(items[idx]);
                        if (el) {
                            const check = el.querySelector('.check');
                            check.className = 'check';
                            check.textContent = '✓';
                        }
                        idx++;
                    } else {
                        clearInterval(processInterval);
                        setTimeout(runJourneyStep3, 300);
                    }
                }, 350);
            }

            function runJourneyStep3() {
                const query = sampleQueries[currentQueryIndex];
                const resultsList = document.getElementById('searchjet-results-list');
                if (!resultsList) { journeyAnimationRunning = false; return; }

                resultsList.innerHTML = '';
                query.results.forEach((r, i) => {
                    setTimeout(() => {
                        const card = document.createElement('div');
                        card.className = 'searchjet-journey-result-card';
                        card.innerHTML = '<div class="searchjet-journey-result-img">' + r.icon + '</div>' +
                            '<div class="searchjet-journey-result-info">' +
                            '<div class="searchjet-journey-result-title">' + r.title + '</div>' +
                            '<div class="searchjet-journey-result-meta">' +
                            '<span class="searchjet-journey-result-rating">' + r.rating + '</span>' +
                            '<span>(' + r.reviews + ')</span>' +
                            '<span class="searchjet-journey-result-price">' + r.price + '</span>' +
                            '<span class="searchjet-journey-result-stock">' + r.stock + '</span>' +
                            '</div>' +
                            '<div style="font-size:12px;color:#64748b;margin-top:4px;">' + r.category + '</div>' +
                            '</div>';
                        resultsList.appendChild(card);
                    }, i * 200);
                });

                setTimeout(() => {
                    currentQueryIndex = (currentQueryIndex + 1) % sampleQueries.length;
                    journeyAnimationRunning = false;
                    setTimeout(() => {
                        if (document.getElementById('docs-overview') && document.getElementById('docs-overview').classList.contains('active')) {
                            startJourneyAnimation();
                        }
                    }, 3500);
                }, query.results.length * 200 + 500);
            }

            // Demo search box
            const demoInput = document.getElementById('searchjet-demo-search');
            if (demoInput) {
                demoInput.addEventListener('input', function() {
                    const val = this.value.toLowerCase().trim();
                    const resultsDiv = document.getElementById('searchjet-demo-results');
                    if (!resultsDiv) return;

                    if (val.length < 2) { resultsDiv.innerHTML = ''; return; }

                    const allResults = sampleQueries.flatMap(q => q.results);
                    const matches = allResults.filter(r => r.title.toLowerCase().includes(val) || r.category.toLowerCase().includes(val));

                    if (matches.length === 0) {
                        resultsDiv.innerHTML = '<div style="text-align:center;padding:16px;color:#64748b;font-size:14px;">' + '<?php echo esc_js(__('No results found. Try a different search.', 'searchjet-instant-search')); ?>' + '</div>';
                        return;
                    }

                    resultsDiv.innerHTML = matches.slice(0, 3).map(r =>
                        '<div class="searchjet-journey-result-card">' +
                        '<div class="searchjet-journey-result-img">' + r.icon + '</div>' +
                        '<div class="searchjet-journey-result-info">' +
                        '<div class="searchjet-journey-result-title">' + r.title + '</div>' +
                        '<div class="searchjet-journey-result-meta">' +
                        '<span class="searchjet-journey-result-rating">' + r.rating + '</span>' +
                        '<span>(' + r.reviews + ')</span>' +
                        '<span class="searchjet-journey-result-price">' + r.price + '</span>' +
                        '<span class="searchjet-journey-result-stock">' + r.stock + '</span>' +
                        '</div></div></div>'
                    ).join('');
                });
            }

            // Start animation on page load if overview is visible
            setTimeout(() => {
                if (document.getElementById('docs-overview') && document.getElementById('docs-overview').classList.contains('active')) {
                    startJourneyAnimation();
                }
            }, 500);

            // Attributes builder
            const attributesPresets = {
                basic: ['id', 'title', 'url', 'type', 'excerpt'],
                woocommerce: ['id', 'title', 'url', 'type', 'excerpt', 'image', 'price', 'sku', 'stock_status', 'categories'],
                advanced: ['id', 'title', 'url', 'type', 'excerpt', 'image', 'price', 'sku', 'stock_status', 'categories', 'tags', 'meta', 'author']
            };
            
            let selectedAttributes = [];
            
            function initAttributesBuilder() {
                const attributesField = document.getElementById('searchjet_attributes');
                if (!attributesField) {
                    return;
                }

                const currentValue = attributesField.value;
                selectedAttributes = currentValue ? currentValue.split(',').map(attr => attr.trim()).filter(attr => attr) : [];
                renderAttributesList();
            }
            
            function renderAttributesList(notifyChange = false) {
                const container = document.getElementById('searchjet-attributes-list');
                if (!container) {
                    return;
                }

                container.innerHTML = '';
                
                selectedAttributes.forEach((attr, index) => {
                    const item = document.createElement('div');
                    item.className = 'searchjet-attribute-item';

                    const name = document.createElement('span');
                    name.className = 'searchjet-attribute-name';
                    name.textContent = attr;

                    const removeButton = document.createElement('button');
                    removeButton.type = 'button';
                    removeButton.className = 'searchjet-remove-attr';
                    removeButton.dataset.index = String(index);
                    removeButton.textContent = '×';

                    item.appendChild(name);
                    item.appendChild(removeButton);
                    container.appendChild(item);
                });
                
                updateHiddenField(notifyChange);
                updatePresetActiveState();
            }
            
            function updateHiddenField(notifyChange = false) {
                const attributesField = document.getElementById('searchjet_attributes');
                if (!attributesField) {
                    return;
                }

                attributesField.value = selectedAttributes.join(', ');

                if (notifyChange) {
                    attributesField.dispatchEvent(new Event('input', { bubbles: true }));
                    attributesField.dispatchEvent(new Event('change', { bubbles: true }));
                }
            }
            
            function addAttribute(attr) {
                if (attr && !selectedAttributes.includes(attr)) {
                    selectedAttributes.push(attr);
                    renderAttributesList(true);
                }
            }
            
            function removeAttribute(index) {
                selectedAttributes.splice(index, 1);
                renderAttributesList(true);
            }
            
            function applyPreset(presetName) {
                if (!attributesPresets[presetName]) {
                    return;
                }

                selectedAttributes = [...attributesPresets[presetName]];
                renderAttributesList(true);
            }

            function updatePresetActiveState() {
                document.querySelectorAll('.searchjet-preset-btn').forEach(btn => {
                    const preset = btn.getAttribute('data-preset');
                    const presetAttributes = attributesPresets[preset] || [];
                    const isActive = presetAttributes.length === selectedAttributes.length
                        && presetAttributes.every((attr, index) => attr === selectedAttributes[index]);

                    btn.classList.toggle('active', isActive);
                    btn.setAttribute('aria-pressed', isActive ? 'true' : 'false');
                });
            }

            // Setup wizard functionality
            const setupBtn = document.getElementById('searchjet-start-setup');
            if (setupBtn) {
                setupBtn.addEventListener('click', function() {
                    showSetupWizard();
                });
            }
            
            function showSetupWizard() {
                const modal = document.createElement('div');
                modal.className = 'searchjet-modal';
                modal.innerHTML = `
                    <div class="searchjet-modal-content">
                        <div class="searchjet-modal-header">
                            <h2>Welcome to SearchJet!</h2>
                            <button class="searchjet-modal-close">&times;</button>
                        </div>
                        <div class="searchjet-modal-body">
                            <div class="searchjet-wizard-step active" data-step="1">
                                <h3>Transform Your Site Search</h3>
                                <div class="searchjet-benefits">
                                    <div class="searchjet-benefit">
                                        <span class="searchjet-benefit-icon">&#9889;</span>
                                        <div>
                                            <strong>Lightning Fast</strong><br>
                                            Instant search results as users type
                                        </div>
                                    </div>
                                    <div class="searchjet-benefit">
                                        <span class="searchjet-benefit-icon">&#129302;</span>
                                        <div>
                                            <strong>AI-Powered</strong><br>
                                            Smart typo tolerance and relevance
                                        </div>
                                    </div>
                                    <div class="searchjet-benefit">
                                        <span class="searchjet-benefit-icon">&#128202;</span>
                                        <div>
                                            <strong>Analytics</strong><br>
                                            Track search performance and insights
                                        </div>
                                    </div>
                                </div>
                                <button class="searchjet-btn searchjet-btn-primary" onclick="nextWizardStep()">Let's Get Started!</button>
                            </div>
                            
                            <div class="searchjet-wizard-step" data-step="2">
                                <h3>Connect to SearchJet</h3>
                                <p>Enter your API key from the SearchJet dashboard to connect your site.</p>
                                <p style="margin-bottom: 16px;"><a href="https://app.searchjetengine.com/register" target="_blank" style="color: #2563eb; text-decoration: underline;">Don't have an account? Sign up free</a></p>
                                <div id="manual-connect" style="margin-top: 16px;">
                                    <input type="text" id="wizard-api-key" placeholder="Enter your API key" class="searchjet-input" style="width: 100%; margin-bottom: 12px;">
                                    <button class="searchjet-btn searchjet-btn-primary" onclick="saveApiKey()">Save & Continue</button>
                                </div>
                                <p style="margin-top: 16px; color: #666; font-size: 13px;">Find your API key at <a href="https://app.searchjetengine.com/dashboard" target="_blank" style="color: #2563eb;">app.searchjetengine.com/dashboard</a></p>
                            </div>
                        </div>
                    </div>
                `;
                
                document.body.appendChild(modal);
                
                // Close modal functionality
                modal.querySelector('.searchjet-modal-close').addEventListener('click', function() {
                    document.body.removeChild(modal);
                });
                
                modal.addEventListener('click', function(e) {
                    if (e.target === modal) {
                        document.body.removeChild(modal);
                    }
                });
            }
            
            window.nextWizardStep = function() {
                const currentStep = document.querySelector('.searchjet-wizard-step.active');
                const nextStep = document.querySelector(`[data-step="${parseInt(currentStep.dataset.step) + 1}"]`);
                
                if (nextStep) {
                    currentStep.classList.remove('active');
                    nextStep.classList.add('active');
                }
            };
            
            window.saveApiKey = function() {
                const apiKey = document.getElementById('wizard-api-key').value.trim();
                if (apiKey) {
                    document.getElementById('searchjet_hosted_api_key').value = apiKey;
                    document.querySelector('.searchjet-modal').remove();
                    // Switch to connection tab and show success message
                    document.querySelector('a[href="#connection"]').click();
                    // Show inline success notice
                    const notice = document.createElement('div');
                    notice.className = 'notice notice-success is-dismissible';
                    notice.innerHTML = '<p><strong>SearchJet:</strong> API key entered. Click <strong>Save Settings</strong> below, then index your content.</p>';
                    const header = document.querySelector('.searchjet-admin-wrap .searchjet-content');
                    if (header) {
                        header.insertBefore(notice, header.firstChild);
                    }
                }
            };
            
            // Auto-trigger reindex after API key is saved
            const apiKeyInput = document.getElementById('searchjet_hosted_api_key');
            if (apiKeyInput) {
                let lastValue = apiKeyInput.value;
                apiKeyInput.addEventListener('input', function() {
                    const newValue = this.value.trim();
                    if (newValue && newValue !== lastValue && newValue.length > 10) {
                        setTimeout(() => {
                            showIndexingPrompt();
                        }, 1000);
                    }
                    lastValue = newValue;
                });
            }
            
            function showIndexingPrompt() {
                showCelebrationModal('api_connected', () => {
                    // Switch to indexing tab
	                    window.searchJetSwitchToTab('indexing');
                    // Start interactive tutorial
                    setTimeout(() => {
                        startInteractiveTutorial('indexing');
                    }, 500);
                });
            }
            
            function showCelebrationModal(type, callback) {
                const celebrations = {
                    api_connected: {
                        title: '🎉 API Connected!',
                        message: 'Great! Your site is now connected to SearchJet. Let\'s index your content to make it searchable.',
                        action: 'Index Content Now'
                    },
                    indexing_complete: {
                        title: '✨ Content Indexed!',
                        message: 'Perfect! Your content is now searchable. Let\'s test the search functionality.',
                        action: 'Test Search'
                    },
                    setup_complete: {
                        title: '🚀 Setup Complete!',
                        message: 'Congratulations! SearchJet is now active on your site. Your visitors will love the fast, AI-powered search.',
                        action: 'View Analytics'
                    }
                };
                
                const config = celebrations[type];
                const modal = document.createElement('div');
                modal.className = 'searchjet-celebration-modal';
                modal.innerHTML = `
                    <div class="searchjet-celebration-content">
                        <div class="searchjet-celebration-animation">
                            <div class="searchjet-celebration-icon">${config.title.split(' ')[0]}</div>
                        </div>
                        <h2>${config.title}</h2>
                        <p>${config.message}</p>
                        <div class="searchjet-celebration-actions">
                            <button class="searchjet-btn searchjet-btn-primary searchjet-btn-lg" onclick="this.closest('.searchjet-celebration-modal').remove(); ${callback ? 'arguments[0]()' : ''}">
                                ${config.action}
                            </button>
                            <button class="searchjet-btn searchjet-btn-secondary" onclick="this.closest('.searchjet-celebration-modal').remove()">
                                Maybe Later
                            </button>
                        </div>
                    </div>
                `;
                
                document.body.appendChild(modal);
                
                // Auto-remove after 10 seconds
                setTimeout(() => {
                    if (modal.parentNode) {
                        modal.remove();
                    }
                }, 10000);
                
                // Execute callback when primary button is clicked
                modal.querySelector('.searchjet-btn-primary').addEventListener('click', () => {
                    if (callback) callback();
                });
            }
            
            function startInteractiveTutorial(step) {
                const tutorials = {
                    indexing: {
                        target: '#searchjet-reindex-btn',
                        title: 'Index Your Content',
                        message: 'Click this button to scan and index all your content. This makes it searchable through SearchJet.',
                        position: 'bottom'
                    },
                    search_test: {
                        target: '.searchjet-preview-input',
                        title: 'Test Your Search',
                        message: 'Try typing in this search box to see how your new search works!',
                        position: 'bottom'
                    }
                };
                
                const config = tutorials[step];
                if (!config) return;
                
                const target = document.querySelector(config.target);
                if (!target) return;
                
                // Create tutorial overlay
                const overlay = document.createElement('div');
                overlay.className = 'searchjet-tutorial-overlay';
                overlay.innerHTML = `
                    <div class="searchjet-tutorial-backdrop"></div>
                    <div class="searchjet-tutorial-tooltip" data-position="${config.position}">
                        <div class="searchjet-tutorial-content">
                            <h3>${config.title}</h3>
                            <p>${config.message}</p>
                            <div class="searchjet-tutorial-actions">
                                <button class="searchjet-btn searchjet-btn-primary searchjet-btn-sm" onclick="this.closest('.searchjet-tutorial-overlay').remove()">
                                    Got it!
                                </button>
                                <button class="searchjet-btn searchjet-btn-secondary searchjet-btn-sm" onclick="this.closest('.searchjet-tutorial-overlay').remove(); localStorage.setItem('searchjet_skip_tutorials', '1')">
                                    Skip tutorials
                                </button>
                            </div>
                        </div>
                        <div class="searchjet-tutorial-arrow"></div>
                    </div>
                `;
                
                document.body.appendChild(overlay);
                
                // Position tooltip relative to target
                const tooltip = overlay.querySelector('.searchjet-tutorial-tooltip');
                const targetRect = target.getBoundingClientRect();
                
                if (config.position === 'bottom') {
                    tooltip.style.top = (targetRect.bottom + 10) + 'px';
                    tooltip.style.left = (targetRect.left + targetRect.width / 2) + 'px';
                    tooltip.style.transform = 'translateX(-50%)';
                }
                
                // Highlight target element
                target.style.position = 'relative';
                target.style.zIndex = '100001';
                target.style.boxShadow = '0 0 0 4px rgba(102, 126, 234, 0.5)';
                target.style.borderRadius = '8px';
                
                // Clean up when tutorial is closed
                overlay.addEventListener('click', (e) => {
                    if (e.target === overlay || e.target.classList.contains('searchjet-tutorial-backdrop')) {
                        target.style.position = '';
                        target.style.zIndex = '';
                        target.style.boxShadow = '';
                        target.style.borderRadius = '';
                        overlay.remove();
                    }
                });
            }
            
            // Sample search demo
            function initSampleSearchDemo() {
                const demoContainer = document.getElementById('searchjet-demo-container');
                if (!demoContainer) return;
                
                const demoInput = demoContainer.querySelector('.searchjet-demo-input');
                const demoResults = demoContainer.querySelector('.searchjet-demo-results');
                
                if (!demoInput || !demoResults) return;
                
                const sampleResults = [
                    { title: 'Sample Product 1', type: 'product', price: '$29.99', image: '📱' },
                    { title: 'Sample Blog Post', type: 'post', excerpt: 'This is a sample blog post...', image: '📄' },
                    { title: 'Sample Page', type: 'page', excerpt: 'This is a sample page...', image: '📋' }
                ];
                
                demoInput.addEventListener('input', function() {
                    const query = this.value.toLowerCase();
                    
                    if (!query) {
                        demoResults.innerHTML = '';
                        demoResults.style.display = 'none';
                        return;
                    }
                    
                    const filteredResults = sampleResults.filter(item => 
                        item.title.toLowerCase().includes(query)
                    );
                    
                    if (filteredResults.length === 0) {
                        demoResults.innerHTML = '<div class="searchjet-demo-no-results">No results found</div>';
                    } else {
                        demoResults.innerHTML = filteredResults.map(item => `
                            <div class="searchjet-demo-result">
                                <div class="searchjet-demo-icon">${item.image}</div>
                                <div class="searchjet-demo-details">
                                    <div class="searchjet-demo-title">${item.title}</div>
                                    ${item.excerpt ? `<div class="searchjet-demo-excerpt">${item.excerpt}</div>` : ''}
                                    ${item.price ? `<div class="searchjet-demo-price">${item.price}</div>` : ''}
                                </div>
                            </div>
                        `).join('');
                    }
                    
                    demoResults.style.display = 'block';
                });
            }
            
            // Initialize demo when page loads
            setTimeout(initSampleSearchDemo, 1000);
            
            // Initialize sample search demo
            initSampleSearchDemo();
            
            // Check if we should show tutorial
            if (!localStorage.getItem('searchjet_skip_tutorials')) {
                // Show tutorial after successful indexing
                const originalHandleReindex = window.SearchJetAdminApp?.handleReindex;
                if (typeof originalHandleReindex === 'function') {
                    window.SearchJetAdminApp.handleReindex = function() {
                        const result = originalHandleReindex.apply(this, arguments);
                        
                        // Show celebration after successful reindex
                        setTimeout(() => {
                            const reindexBtn = document.getElementById('searchjet-reindex-btn');
                            if (reindexBtn && reindexBtn.classList.contains('searchjet-btn-success')) {
                                showCelebrationModal('indexing_complete', () => {
	                                    window.searchJetSwitchToTab('ui-customization');
                                    setTimeout(() => startInteractiveTutorial('search_test'), 500);
                                });
                            }
                        }, 2000);
                        
                        return result;
                    };
                }
            }
            
            // Reindex functionality is handled by external JS

            // Draft detection
            const formElement = document.getElementById('searchjet-settings-form');
            if (formElement) {
                formElement.addEventListener('input', detectChanges);
                formElement.addEventListener('change', detectChanges);
            }

            // Discard changes button
            const discardBtn = document.getElementById('searchjet-discard-btn');
            if (discardBtn) {
                discardBtn.addEventListener('click', function() {
                    if (confirm('<?php _e('Are you sure you want to discard all unsaved changes?', 'searchjet-instant-search'); ?>')) {
                        discardChanges();
                        // Also clear any stored drafts
                        if (window.SearchJetAdmin && window.SearchJetAdmin.discardDraft) {
                            window.SearchJetAdmin.discardDraft();
                        }
                    }
                });
            }

            // Warn before leaving page with unsaved changes
            window.addEventListener('beforeunload', function(e) {
                if (hasUnsavedChanges) {
                    e.preventDefault();
                    e.returnValue = '<?php _e('You have unsaved changes. Are you sure you want to leave?', 'searchjet-instant-search'); ?>';
                    return e.returnValue;
                }
            });

            // Reset draft state after successful form submission
            if (formElement) {
                formElement.addEventListener('submit', function() {
                    localStorage.removeItem('searchjet_draft_data');
                    sessionStorage.removeItem('searchjet_draft_data');
                    hasUnsavedChanges = false;
                });
            }
            
            // Initialize attributes builder
            initAttributesBuilder();
            
            // Preset buttons
            document.querySelectorAll('.searchjet-preset-btn').forEach(btn => {
                btn.addEventListener('click', function() {
                    const preset = this.getAttribute('data-preset');
                    applyPreset(preset);
                    detectChanges();
                });
            });
            
            // Add attribute button
            const addAttributeButton = document.getElementById('searchjet-add-btn');
            if (addAttributeButton) {
                addAttributeButton.addEventListener('click', function() {
                    const input = document.getElementById('searchjet-new-attribute');
                    if (!input) {
                        return;
                    }

                    const value = input.value.trim();
                    if (value) {
                        addAttribute(value);
                        input.value = '';
                        detectChanges();
                    }
                });
            }
            
            // Add attribute on Enter key
            const newAttributeInput = document.getElementById('searchjet-new-attribute');
            if (newAttributeInput) {
                newAttributeInput.addEventListener('keypress', function(e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        const addButton = document.getElementById('searchjet-add-btn');
                        if (addButton) {
                            addButton.click();
                        }
                    }
                });
            }
            
            // Remove attribute buttons (delegated)
            const attributesList = document.getElementById('searchjet-attributes-list');
            if (attributesList) {
                attributesList.addEventListener('click', function(e) {
                    if (e.target.classList.contains('searchjet-remove-attr')) {
                        const index = parseInt(e.target.getAttribute('data-index'));
                        removeAttribute(index);
                        detectChanges();
                    }
                });
            }
            
            // Exclusions functionality
            function initExclusions() {
                // Post types exclusion
                document.querySelectorAll('.searchjet-exclude-item').forEach(btn => {
                    btn.addEventListener('click', function() {
                        const item = this.parentElement;
                        const value = item.getAttribute('data-value');
                        movePostType(value, 'exclude');
                    });
                });
                
                document.querySelectorAll('.searchjet-include-item').forEach(btn => {
                    btn.addEventListener('click', function() {
                        const item = this.parentElement;
                        const value = item.getAttribute('data-value');
                        movePostType(value, 'include');
                    });
                });
                
                // Post status checkboxes
                document.querySelectorAll('.searchjet-status-checkbox').forEach(checkbox => {
                    checkbox.addEventListener('change', updatePostStatuses);
                });
                
                // MIME types
                initMimeTypes();
                
                document.querySelectorAll('.searchjet-mime-preset').forEach(btn => {
                    btn.addEventListener('click', function() {
                        const types = this.getAttribute('data-types').split(',');
                        types.forEach(type => addMimeType(type.trim()));
                    });
                });
                
                document.getElementById('searchjet-add-mime-btn').addEventListener('click', function() {
                    const input = document.getElementById('searchjet-new-mime');
                    const value = input.value.trim();
                    if (value) {
                        addMimeType(value);
                        input.value = '';
                    }
                });
            }
            
            function movePostType(value, action) {
                const availableContainer = document.getElementById('searchjet-available-post-types');
                const excludedContainer = document.getElementById('searchjet-excluded-post-types');
                const item = document.querySelector(`[data-value="${value}"]`);
                
                if (action === 'exclude') {
                    item.classList.add('excluded');
                    item.innerHTML = item.innerHTML.replace('→', '←').replace('searchjet-exclude-item', 'searchjet-include-item');
                    excludedContainer.appendChild(item);
                } else {
                    item.classList.remove('excluded');
                    item.innerHTML = item.innerHTML.replace('←', '→').replace('searchjet-include-item', 'searchjet-exclude-item');
                    availableContainer.appendChild(item);
                }
                
                // Update event listeners
                const btn = item.querySelector('button');
                btn.replaceWith(btn.cloneNode(true));
                const newBtn = item.querySelector('button');
                newBtn.addEventListener('click', function() {
                    movePostType(value, action === 'exclude' ? 'include' : 'exclude');
                });
                
                updateExcludedPostTypes();
                detectChanges();
            }
            
            function updateExcludedPostTypes() {
                const excluded = Array.from(document.querySelectorAll('#searchjet-excluded-post-types .searchjet-item'))
                    .map(item => item.getAttribute('data-value'));
                document.getElementById('searchjet_exclude_post_types').value = excluded.join(', ');
            }
            
            function updatePostStatuses() {
                const checked = Array.from(document.querySelectorAll('.searchjet-status-checkbox:checked'))
                    .map(cb => cb.value);
                document.getElementById('searchjet_include_status').value = checked.join(', ');
                detectChanges();
            }
            
            let excludedMimeTypes = [];
            
            function initMimeTypes() {
                const currentValue = document.getElementById('searchjet_exclude_mime_types').value;
                excludedMimeTypes = currentValue ? currentValue.split(',').map(type => type.trim()).filter(type => type) : [];
                renderMimeTypes();
            }
            
            function renderMimeTypes() {
                const container = document.getElementById('searchjet-mime-list');
                container.innerHTML = '';
                
                excludedMimeTypes.forEach((type, index) => {
                    const item = document.createElement('div');
                    item.className = 'searchjet-mime-item';
                    item.innerHTML = `
                        <span class="searchjet-mime-name">${type}</span>
                        <button type="button" class="searchjet-remove-mime" data-index="${index}">×</button>
                    `;
                    container.appendChild(item);
                });
                
                updateMimeTypesField();
            }
            
            function addMimeType(type) {
                if (type && !excludedMimeTypes.includes(type)) {
                    excludedMimeTypes.push(type);
                    renderMimeTypes();
                    detectChanges();
                }
            }
            
            function removeMimeType(index) {
                excludedMimeTypes.splice(index, 1);
                renderMimeTypes();
                detectChanges();
            }
            
            function updateMimeTypesField() {
                document.getElementById('searchjet_exclude_mime_types').value = excludedMimeTypes.join(', ');
            }
            
            // MIME type removal (delegated)
            document.addEventListener('click', function(e) {
                if (e.target.classList.contains('searchjet-remove-mime')) {
                    const index = parseInt(e.target.getAttribute('data-index'));
                    removeMimeType(index);
                }
            });
            
            // Initialize exclusions
            initExclusions();
            
            // Initialize live preview
            initLivePreview();
        });
        
        function initLivePreview() {
            const preview = document.getElementById('searchjet-preview-results');
            if (!preview) return;
            
            // Theme selector
            const themeSelect = document.getElementById('searchjet_theme');
            if (themeSelect) {
                themeSelect.addEventListener('change', updatePreview);
            }
            
            // Color picker with immediate feedback
            const colorInput = document.getElementById('searchjet_primary_color');
            if (colorInput) {
                colorInput.addEventListener('input', updatePreview);
                colorInput.addEventListener('change', updatePreview);
            }
            
            // Display options
            document.querySelectorAll('input[name^="searchjet_show_"]').forEach(checkbox => {
                checkbox.addEventListener('change', updatePreview);
            });
            
            updatePreview();
        }
        
        function updatePreview() {
            const preview = document.getElementById('searchjet-preview-results');
            if (!preview) return;
            
            // Apply theme
            const theme = document.getElementById('searchjet_theme')?.value || 'default';
            preview.className = 'searchjet-preview-results';
            if (theme && theme !== 'default') {
                preview.classList.add(`searchjet-theme-${theme}`);
            }
            
            // Apply custom color
            const color = document.getElementById('searchjet_primary_color')?.value;
            if (color) {
                preview.style.setProperty('--searchjet-primary-color', color);
            }
            
            // Toggle display options
            const showThumbnails = document.querySelector('input[name="searchjet_show_thumbnails"]')?.checked ?? true;
            const showPrices = document.querySelector('input[name="searchjet_show_prices"]')?.checked ?? true;
            const showCategories = document.querySelector('input[name="searchjet_show_categories"]')?.checked ?? false;
            const showExcerpts = document.querySelector('input[name="searchjet_show_excerpts"]')?.checked ?? false;
            const showRating = document.querySelector('input[name="searchjet_show_rating"]')?.checked ?? false;
            const showStock = document.querySelector('input[name="searchjet_show_stock"]')?.checked ?? false;
            
            // Update all elements
            const elements = {
                '.product-image': showThumbnails,
                '.hit-price': showPrices,
                '.hit-meta': showCategories,
                '.hit-description': showExcerpts,
                '.hit-rating': showRating,
                '.hit-stock': showStock
            };
            
            Object.entries(elements).forEach(([selector, show]) => {
                preview.querySelectorAll(selector).forEach(el => {
                    el.style.display = show ? '' : 'none';
                });
            });
            
            // Add visual feedback
            preview.style.transition = 'all 0.3s ease';
            preview.style.transform = 'scale(0.98)';
            setTimeout(() => {
                preview.style.transform = 'scale(1)';
            }, 150);
        }
        </script>
        <?php
    }

    // Add missing methods from original SettingsPage
    public static function renderAnalytics() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'searchjet-instant-search'));
        }

        // Fetch client info and analytics
        $client_info = get_option('searchjet_client_info', []);
        delete_transient('searchjet_document_count');
        $indexed_count = SearchJetRemoteClient::fetchDocumentCount();
        $limits = get_transient('searchjet_usage_limits');
        $search_used = $limits['used_search_queries'] ?? 0;
        $index_used = $limits['used_indexed_pages'] ?? 0;
        $reindexes_today = $limits['reindexes_today'] ?? 0;
        $search_analytics = self::normalizeSearchAnalytics(SearchJetRemoteClient::fetchSearchAnalytics());
        if (empty($search_analytics['top_queries']) && empty($search_analytics['zero_result_queries'])) {
            $search_analytics = self::getLocalSearchAnalytics();
        }
        
        // Limits & progress calculations
        $search_limit = $client_info['usage_limits']['search_queries_per_month'] ?? null;
        $index_limit = $client_info['usage_limits']['max_indexed_pages'] ?? null;
        $reindex_limit = $client_info['usage_limits']['reindexing_per_day'] ?? null;
        
        ?>
        <div class="searchjet-admin-wrap">
            <div class="searchjet-header bg-gradient-to-r from-[#152A53] to-[#2563eb] text-white px-8 py-6 shadow-lg">
            <div class="max-w-6xl mx-auto flex items-center justify-between">    
            <h1 class="text-3xl text-white mb-1"><?php _e('Analytics', 'searchjet-instant-search'); ?></h1>
                <div class="subtitle text-blue-100 text-xl"><?php _e('Search performance insights and usage statistics', 'searchjet-instant-search'); ?></div>
            </div>
            </div>

            <div class="searchjet-content">
                <?php if (empty($client_info)) : ?>
                    <div class="searchjet-alert searchjet-alert-info">
                        <div>
                            <strong><?php _e('Connect Required', 'searchjet-instant-search'); ?></strong><br>
                            <?php _e('Connect your site to SearchJet to view analytics and performance data.', 'searchjet-instant-search'); ?>
                            <a href="<?php echo admin_url('admin.php?page=searchjet'); ?>" class="searchjet-btn searchjet-btn-primary" style="margin-top: 10px;">
                                <?php _e('Go to Settings', 'searchjet-instant-search'); ?>
                            </a>
                        </div>
                    </div>
                <?php else : ?>


                <!-- GA4 Tracker Notice -->
                <div class="searchjet-alert searchjet-alert-info">
                    <div>
                        <?php echo sprintf(
                            esc_html__('Want to track your site analytics alongside search performance? Install our lightweight %1$sLean GA4 Tracker%2$s plugin to add Google Analytics 4 easily.', 'searchjet-instant-search'),
                            '<a href="https://wordpress.org/plugins/lean-ga4-tracker/" target="_blank">',
                            '</a>'
                        ); ?>
                    </div>
                </div>
                
                    <!-- Usage Statistics -->
                    <div class="searchjet-grid searchjet-grid-4">
                        <div class="searchjet-stat-card">
                            <div class="searchjet-stat-number"><?php echo number_format($search_used); ?></div>
                            <div class="searchjet-stat-label"><?php _e('Searches This Month', 'searchjet-instant-search'); ?></div>
                            <?php if ($search_limit): ?>
                                <div class="searchjet-progress">
                                    <div class="searchjet-progress-bar" style="width: <?php echo min(100, ($search_used / $search_limit) * 100); ?>%"></div>
                                </div>
                                <div class="searchjet-progress-text">
                                    <?php printf(__('%s of %s', 'searchjet-instant-search'), number_format($search_used), number_format($search_limit)); ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="searchjet-stat-card">
                            <div class="searchjet-stat-number"><?php echo number_format($indexed_count); ?></div>
                            <div class="searchjet-stat-label"><?php _e('Indexed Documents', 'searchjet-instant-search'); ?></div>
                            <?php if ($index_limit): ?>
                                <div class="searchjet-progress">
                                    <div class="searchjet-progress-bar" style="width: <?php echo min(100, ($indexed_count / $index_limit) * 100); ?>%"></div>
                                </div>
                                <div class="searchjet-progress-text">
                                    <?php printf(__('%s of %s', 'searchjet-instant-search'), number_format($indexed_count), number_format($index_limit)); ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="searchjet-stat-card">
                            <div class="searchjet-stat-number"><?php echo $reindexes_today; ?></div>
                            <div class="searchjet-stat-label"><?php _e('Reindexes Today', 'searchjet-instant-search'); ?></div>
                            <?php if ($reindex_limit): ?>
                                <div class="searchjet-progress-text">
                                    <?php printf(__('Limit: %s/day', 'searchjet-instant-search'), $reindex_limit); ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="searchjet-stat-card">
                            <div class="searchjet-stat-number"><?php echo esc_html($client_info['plan'] ?? 'Free'); ?></div>
                            <div class="searchjet-stat-label"><?php _e('Current Plan', 'searchjet-instant-search'); ?></div>
                            <div class="searchjet-progress-text">
                                <a href="https://searchjetengine.com/pricing" target="_blank"><?php _e('Upgrade Plan', 'searchjet-instant-search'); ?></a>
                            </div>
                        </div>
                    </div>

                    <?php if (!empty($search_analytics)) : ?>
                        <!-- Analytics Data -->
                        <div class="searchjet-grid searchjet-grid-2" style="margin-top: 32px;">
                            <div class="searchjet-card">
                                <h2><?php _e('Top Search Queries', 'searchjet-instant-search'); ?></h2>
                                <?php if (!empty($search_analytics['top_queries'])): ?>
                                    <div class="searchjet-analytics-list">
                                        <?php foreach (array_slice($search_analytics['top_queries'], 0, 10) as $item): ?>
                                            <div class="searchjet-analytics-item">
                                                <span class="query"><?php echo esc_html($item['query']); ?></span>
                                                <span class="count"><?php echo number_format($item['count'] ?? 0); ?></span>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="searchjet-empty-state">
                                        <p><?php _e('No search queries recorded yet.', 'searchjet-instant-search'); ?></p>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="searchjet-card">
                                <h2><?php _e('Zero-Result Queries', 'searchjet-instant-search'); ?></h2>
                                <?php if (!empty($search_analytics['zero_result_queries'])): ?>
                                    <div class="searchjet-analytics-list">
                                        <?php foreach (array_slice($search_analytics['zero_result_queries'], 0, 10) as $item): ?>
                                            <div class="searchjet-analytics-item">
                                                <span class="query"><?php echo esc_html($item['query']); ?></span>
                                                <span class="count"><?php echo number_format($item['count'] ?? 0); ?></span>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="searchjet-empty-state">
                                        <p><?php _e('No zero-result queries recorded.', 'searchjet-instant-search'); ?></p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if (!empty($search_analytics['search_volume_by_day'])): ?>
                            <div class="searchjet-card" style="margin-top: 32px;">
                                <h2><?php _e('Daily Search Volume', 'searchjet-instant-search'); ?></h2>
                                <div class="searchjet-table-container">
                                    <table class="searchjet-table">
                                        <thead>
                                            <tr>
                                                <th><?php _e('Date', 'searchjet-instant-search'); ?></th>
                                                <th><?php _e('Searches', 'searchjet-instant-search'); ?></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($search_analytics['search_volume_by_day'] as $day => $count): ?>
                                                <tr>
                                                    <td><?php echo esc_html($day); ?></td>
                                                    <td><?php echo number_format($count); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="searchjet-card" style="margin-top: 32px;">
                            <div class="searchjet-empty-state">
                                <h3><?php _e('No Analytics Data', 'searchjet-instant-search'); ?></h3>
                                <p><?php _e('Analytics data will appear here once users start searching your site.', 'searchjet-instant-search'); ?></p>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    public static function renderAutomationsProxy() {
        if (class_exists('\SearchJet\Admin\AutomationPage') && is_callable(['\SearchJet\Admin\AutomationPage', 'render'])) {
            \SearchJet\Admin\AutomationPage::render();
            return;
        }
        
        // Enhanced fallback design
        ?>
        <div class="searchjet-admin-wrap">
            <div class="searchjet-header">
                <h1><?php _e('Automations', 'searchjet-instant-search'); ?></h1>
                <div class="subtitle"><?php _e('Intelligent search optimization and automated improvements', 'searchjet-instant-search'); ?></div>
            </div>

            <div class="searchjet-content">
                <div class="searchjet-alert searchjet-alert-info">
                    <div>
                        <strong><?php _e('Automations Module', 'searchjet-instant-search'); ?></strong><br>
                        <?php _e('The Automations module provides intelligent search optimization features.', 'searchjet-instant-search'); ?>
                    </div>
                </div>

                <div class="searchjet-grid searchjet-grid-2">
                    <div class="searchjet-card">
                        <h2><?php _e('Zero-Result Query Detection', 'searchjet-instant-search'); ?></h2>
                        <p><?php _e('Automatically detect when users search for terms that return no results and take action to improve content or search configuration.', 'searchjet-instant-search'); ?></p>
                        <div class="searchjet-feature-list">
                            <div class="searchjet-feature-item">
                                <span class="searchjet-feature-icon">🔍</span>
                                <span><?php _e('Real-time monitoring', 'searchjet-instant-search'); ?></span>
                            </div>
                            <div class="searchjet-feature-item">
                                <span class="searchjet-feature-icon">📊</span>
                                <span><?php _e('Trend analysis', 'searchjet-instant-search'); ?></span>
                            </div>
                            <div class="searchjet-feature-item">
                                <span class="searchjet-feature-icon">⚡</span>
                                <span><?php _e('Automated alerts', 'searchjet-instant-search'); ?></span>
                            </div>
                        </div>
                    </div>

                    <div class="searchjet-card">
                        <h2><?php _e('Search Performance Optimization', 'searchjet-instant-search'); ?></h2>
                        <p><?php _e('Continuously optimize search performance based on user behavior and search patterns.', 'searchjet-instant-search'); ?></p>
                        <div class="searchjet-feature-list">
                            <div class="searchjet-feature-item">
                                <span class="searchjet-feature-icon">🎯</span>
                                <span><?php _e('Query optimization', 'searchjet-instant-search'); ?></span>
                            </div>
                            <div class="searchjet-feature-item">
                                <span class="searchjet-feature-icon">📈</span>
                                <span><?php _e('Performance tracking', 'searchjet-instant-search'); ?></span>
                            </div>
                            <div class="searchjet-feature-item">
                                <span class="searchjet-feature-icon">🔧</span>
                                <span><?php _e('Auto-tuning', 'searchjet-instant-search'); ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="searchjet-card">
                    <h2><?php _e('Configuration', 'searchjet-instant-search'); ?></h2>
                    <div class="searchjet-grid searchjet-grid-2">
                        <div class="searchjet-form-group">
                            <label><?php _e('Zero-Result Threshold', 'searchjet-instant-search'); ?></label>
                            <input type="number" value="<?php echo esc_attr(get_option('searchjet_zr_threshold', 5)); ?>" class="searchjet-input" readonly>
                            <div class="description"><?php _e('Number of zero-result searches before triggering automation.', 'searchjet-instant-search'); ?></div>
                        </div>
                        <div class="searchjet-form-group">
                            <label><?php _e('Time Window (seconds)', 'searchjet-instant-search'); ?></label>
                            <input type="number" value="<?php echo esc_attr(get_option('searchjet_zr_window', 600)); ?>" class="searchjet-input" readonly>
                            <div class="description"><?php _e('Time window for counting zero-result searches.', 'searchjet-instant-search'); ?></div>
                        </div>
                    </div>
                    <div class="searchjet-form-group">
                        <label>
                            <input type="checkbox" <?php checked(get_option('searchjet_automations_enabled', 1)); ?> disabled>
                            <?php _e('Enable Automations', 'searchjet-instant-search'); ?>
                        </label>
                        <div class="description"><?php _e('Enable or disable automated search optimizations.', 'searchjet-instant-search'); ?></div>
                    </div>
                </div>

                <div class="searchjet-alert searchjet-alert-warning">
                    <div>
                        <strong><?php _e('Module Not Available', 'searchjet-instant-search'); ?></strong><br>
                        <?php _e('The Automations module is not currently available. Please ensure it is properly installed and initialized.', 'searchjet-instant-search'); ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    public static function renderAgentsProxy() {
        if (class_exists('\SearchJet\Admin\AgentsPage') && is_callable(['\SearchJet\Admin\AgentsPage', 'render'])) {
            \SearchJet\Admin\AgentsPage::render();
            return;
        }
        echo '<div class="wrap"><h1>' . esc_html__('SearchJet AI Agents', 'searchjet-instant-search') . '</h1>';
        echo '<p>' . esc_html__('The AI Agents module is not available. Please make sure it is included and initialized.', 'searchjet-instant-search') . '</p></div>';
    }
    
    private static function renderOngoingGuidance($limits, $indexed_count, $client_info) {
        $search_used = $limits['used_search_queries'] ?? 0;
        $search_limit = $limits['search_queries_per_month'] ?? null;
        $plan = $client_info['plan'] ?? 'free';
        $searches_today = get_transient('searchjet_searches_today') ?: 0;
        
        // Determine guidance based on usage patterns
        $guidance_items = [];
        
        // Usage optimization tips
        if ($search_limit && $search_used > ($search_limit * 0.8)) {
            $guidance_items[] = [
                'type' => 'warning',
                'icon' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#f59e0b" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
                'title' => __('High Usage Alert', 'searchjet-instant-search'),
                'message' => sprintf(__('You\'ve used %d%% of your monthly search quota. Consider upgrading your plan.', 'searchjet-instant-search'), round(($search_used / $search_limit) * 100)),
                'action' => [
                    'text' => __('Upgrade Plan', 'searchjet-instant-search'),
                    'url' => 'https://searchjetengine.com/pricing'
                ]
            ];
        }
        
        // Performance insights
        if ($searches_today > 50) {
            $guidance_items[] = [
                'type' => 'success',
                'icon' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#22c55e" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>',
                'title' => __('Great Search Activity!', 'searchjet-instant-search'),
                'message' => sprintf(__('Your site had %d searches today. Users are actively engaging with your search.', 'searchjet-instant-search'), $searches_today),
                'action' => [
                    'text' => __('View Analytics', 'searchjet-instant-search'),
                    'url' => admin_url('admin.php?page=searchjet-analytics')
                ]
            ];
        }
        
        // Content optimization
        if ($indexed_count > 0 && $searches_today < 5) {
            $guidance_items[] = [
                'type' => 'info',
                'icon' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#667eea" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2a7 7 0 0 1 7 7c0 2.5-1.3 4.7-3.3 6L12 18l-3.7-3C6.3 13.7 5 11.5 5 9a7 7 0 0 1 7-7z"/><line x1="9" y1="21" x2="15" y2="21"/></svg>',
                'title' => __('Boost Search Visibility', 'searchjet-instant-search'),
                'message' => __('Low search activity detected. Consider adding a prominent search box or promoting search features.', 'searchjet-instant-search'),
                'action' => [
                    'text' => __('Customization Tips', 'searchjet-instant-search'),
                    'url' => '#ui-customization',
                    'onclick' => 'switchToSearchJetTab("ui-customization"); return false;',
                ]
            ];
        }
        
        // Plan recommendations
        if ($plan === 'free' && $search_used > 500) {
            $guidance_items[] = [
                'type' => 'info',
                'icon' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#667eea" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4.5 16.5c-1.5 1.26-2 5-2 5s3.74-.5 5-2c.71-.84.7-2.13-.09-2.91a2.18 2.18 0 0 0-2.91-.09z"/><path d="M12 15l-3-3a22 22 0 0 1 2-3.95A12.88 12.88 0 0 1 22 2c0 2.72-.78 7.5-6 11a22.35 22.35 0 0 1-4 2z"/><path d="M9 12H4s.55-3.03 2-4c1.62-1.08 5 0 5 0"/><path d="M12 15v5s3.03-.55 4-2c1.08-1.62 0-5 0-5"/></svg>',
                'title' => __('Ready to Scale?', 'searchjet-instant-search'),
                'message' => __('Your search usage suggests you might benefit from a paid plan with more features and higher limits.', 'searchjet-instant-search'),
                'action' => [
                    'text' => __('Compare Plans', 'searchjet-instant-search'),
                    'url' => 'https://searchjetengine.com/pricing'
                ]
            ];
        }
        
        // Maintenance reminders
        $last_reindex = get_option('searchjet_last_reindex_time', 0);
        if ($last_reindex && (time() - $last_reindex) > (7 * 24 * 60 * 60)) { // 7 days
            $guidance_items[] = [
                'type' => 'info',
                'icon' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#667eea" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>',
                'title' => __('Content Refresh Recommended', 'searchjet-instant-search'),
                'message' => __('It\'s been a week since your last reindex. Consider refreshing your search index to include recent content.', 'searchjet-instant-search'),
                'action' => [
                    'text' => __('Reindex Now', 'searchjet-instant-search'),
                    'url' => '#indexing',
                    'onclick' => 'window.searchJetSwitchToTab(\'indexing\')'
                ]
            ];
        }
        
        // Default helpful tips if no specific guidance
        if (empty($guidance_items)) {
            $tips = [
                [
                    'icon' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#667eea" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg>',
                    'title' => __('Customize Your Search', 'searchjet-instant-search'),
                    'message' => __('Make your search interface match your brand with custom colors and themes.', 'searchjet-instant-search'),
                    'action' => [
                        'text' => __('Customize UI', 'searchjet-instant-search'),
                        'url' => '#ui-customization',
                        'onclick' => 'window.searchJetSwitchToTab(\'ui-customization\')'
                    ]
                ],
                [
                    'icon' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#667eea" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>',
                    'title' => __('Monitor Performance', 'searchjet-instant-search'),
                    'message' => __('Track search queries and user behavior to optimize your content strategy.', 'searchjet-instant-search'),
                    'action' => [
                        'text' => __('View Analytics', 'searchjet-instant-search'),
                        'url' => admin_url('admin.php?page=searchjet-analytics')
                    ]
                ],
                [
                    'icon' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#667eea" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>',
                    'title' => __('Explore Automations', 'searchjet-instant-search'),
                    'message' => __('Set up automated workflows to optimize search performance and user experience.', 'searchjet-instant-search'),
                    'action' => [
                        'text' => __('Learn More', 'searchjet-instant-search'),
                        'url' => admin_url('admin.php?page=searchjet-automations')
                    ]
                ]
            ];
            
            // Show random tip
            $guidance_items[] = array_merge($tips[array_rand($tips)], ['type' => 'tip']);
        }
        
        if (!empty($guidance_items)): ?>
            <div class="searchjet-guidance-section">
                <h3><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:middle;margin-right:6px;"><path d="M12 2a7 7 0 0 1 7 7c0 2.5-1.3 4.7-3.3 6L12 18l-3.7-3C6.3 13.7 5 11.5 5 9a7 7 0 0 1 7-7z"/><line x1="9" y1="21" x2="15" y2="21"/></svg> <?php _e('Recommendations', 'searchjet-instant-search'); ?></h3>
                <div class="searchjet-guidance-grid">
                    <?php foreach ($guidance_items as $item): ?>
                        <div class="searchjet-guidance-card searchjet-guidance-<?php echo esc_attr($item['type']); ?>">
                            <div class="searchjet-guidance-icon"><?php echo $item['icon']; ?></div>
                            <div class="searchjet-guidance-content">
                                <h4 class="mb-1 text-[#152A53]"><?php echo esc_html($item['title']); ?></h4>
                                <p class="text-sm text-slate-600 mb-3"><?php echo esc_html($item['message']); ?></p>
                                <?php if (isset($item['action'])): ?>
                                    <a href="<?php echo esc_url($item['action']['url']); ?>" 
                                       class="searchjet-btn searchjet-btn-sm searchjet-btn-secondary border-[#2563eb] text-[#2563eb] hover:bg-[#2563eb] hover:text-white"
                                       <?php if (isset($item['action']['onclick'])): ?>onclick="<?php echo esc_attr($item['action']['onclick']); ?>; return false;"<?php endif; ?>
                                       <?php if (strpos($item['action']['url'], 'http') === 0): ?>target="_blank"<?php endif; ?>>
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

    private static function normalizeSearchAnalytics($analytics) {
        if (!is_array($analytics)) {
            return [];
        }

        if (isset($analytics['data']) && is_array($analytics['data'])) {
            $analytics = $analytics['data'];
        }

        $analytics['top_queries'] = self::normalizeQueryList(
            $analytics['top_queries']
                ?? $analytics['top_search_queries']
                ?? $analytics['queries']
                ?? []
        );

        $analytics['zero_result_queries'] = self::normalizeQueryList(
            $analytics['zero_result_queries']
                ?? $analytics['zero_results']
                ?? $analytics['no_result_queries']
                ?? []
        );

        return $analytics;
    }

    private static function getLocalSearchAnalytics() {
        $logs = get_option('searchjet_log_backlog', []);
        if (!is_array($logs) || empty($logs)) {
            return [];
        }

        $query_counts = [];
        $zero_result_counts = [];
        $volume_by_day = [];

        foreach ($logs as $log) {
            if (!is_array($log)) {
                continue;
            }

            $query = trim((string) ($log['query'] ?? ''));
            if ($query === '') {
                continue;
            }

            $count_key = strtolower($query);
            $query_counts[$count_key]['query'] = $query;
            $query_counts[$count_key]['count'] = ($query_counts[$count_key]['count'] ?? 0) + 1;

            $results = isset($log['results']) ? (int) $log['results'] : (int) ($log['results_count'] ?? 0);
            if ($results === 0) {
                $zero_result_counts[$count_key]['query'] = $query;
                $zero_result_counts[$count_key]['count'] = ($zero_result_counts[$count_key]['count'] ?? 0) + 1;
            }

            $timestamp = isset($log['ts']) ? (int) $log['ts'] : time();
            if ($timestamp > 9999999999) {
                $timestamp = (int) floor($timestamp / 1000);
            }
            $day = date_i18n('Y-m-d', $timestamp);
            $volume_by_day[$day] = ($volume_by_day[$day] ?? 0) + 1;
        }

        $sort_by_count = function ($a, $b) {
            return $b['count'] <=> $a['count'];
        };

        usort($query_counts, $sort_by_count);
        usort($zero_result_counts, $sort_by_count);
        ksort($volume_by_day);

        return [
            'top_queries' => array_values($query_counts),
            'zero_result_queries' => array_values($zero_result_counts),
            'search_volume_by_day' => $volume_by_day,
        ];
    }

    private static function normalizeQueryList($items) {
        if (!is_array($items)) {
            return [];
        }

        $normalized = [];
        foreach ($items as $query => $item) {
            if (is_string($item)) {
                $normalized[] = [
                    'query' => $item,
                    'count' => 0,
                ];
                continue;
            }

            if (is_numeric($item)) {
                $normalized[] = [
                    'query' => is_string($query) ? $query : '',
                    'count' => (int) $item,
                ];
                continue;
            }

            if (!is_array($item)) {
                continue;
            }

            $normalized[] = [
                'query' => $item['query'] ?? $item['term'] ?? $item['search_term'] ?? (is_string($query) ? $query : ''),
                'count' => (int) ($item['count'] ?? $item['searches'] ?? $item['total'] ?? 0),
            ];
        }

        return array_values(array_filter($normalized, function ($item) {
            return $item['query'] !== '';
        }));
    }
}
