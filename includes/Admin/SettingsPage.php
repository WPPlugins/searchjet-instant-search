<?php
namespace SearchJet\Admin;

use SearchJet\Helpers\IndexHelper;
use SearchJet\Services\Reindexer;
use SearchJet\API\SearchJetRemoteClient;
use SearchJet\API\SearchUISettingsPage;

class SettingsPage {

    /**
     * Register WordPress admin hooks and manual reindex action.
     */
    public static function init() {
        add_action('admin_menu', [self::class, 'registerMenu']);
        add_action('admin_init', [self::class, 'registerSettings']);
        add_action('wp_ajax_searchjet_reindex_all', [self::class, 'reindex_all']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueueScripts']);

        // Centralized handlers
        self::handleSettingsSubmission();
        self::handleTokenConnect();
        self::maybeRefreshClientInfo();
        
        \SearchJet\Admin\SearchUISettingsPage::init();
    }
    /**
     * Clear cached/derived client state.
     */
    private static function clearClientState() {
        delete_transient('searchjet_usage_limits');
        delete_option('searchjet_client_info');
        delete_option('searchjet_site_id');
    }

    /**
     * Persist client info and limits safely.
     */
    private static function persistClientInfo(array $client_info, $fallback_site_id = 0) {
        update_option('searchjet_client_info', $client_info);
        if (!empty($client_info['usage_limits'])) {
            set_transient('searchjet_usage_limits', $client_info['usage_limits'], 600); // 10 min
        }
        if (!empty($client_info['site_id'])) {
            update_option('searchjet_site_id', (int) $client_info['site_id']);
        } elseif (!empty($fallback_site_id)) {
            update_option('searchjet_site_id', (int) $fallback_site_id);
        }
    }

    /**
     * Fetch fresh client info for api key and persist.
     */
    private static function fetchAndPersistClientInfo($api_key, $fallback_site_id = 0) {
        if (empty($api_key)) { return; }
        $client_info = SearchJetRemoteClient::fetchClientInfo($api_key);
        if (is_array($client_info)) {
            self::persistClientInfo($client_info, $fallback_site_id);
        }
    }

    /**
     * Handle settings form submission (API key manual entry).
     */
    private static function handleSettingsSubmission() {
        if (!is_admin()) { return; }
        if (!isset($_POST['option_page']) || $_POST['option_page'] !== 'searchjet_settings') { return; }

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

    /**
     * Handle SearchJet token connection flow via `?searchjet_token=`.
     */
    private static function handleTokenConnect() {
        if (!is_admin() || !isset($_GET['searchjet_token'])) { return; }
        if (!current_user_can('manage_options')) {
            add_action('admin_notices', function () {
                echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('You do not have permission to connect SearchJet.', 'searchjet-instant-search') . '</p></div>';
            });
            return;
        }

        $token = sanitize_text_field(wp_unslash($_GET['searchjet_token']));
        if ($token === '') {
            add_action('admin_notices', function () {
                echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('Invalid connection token.', 'searchjet-instant-search') . '</p></div>';
            });
            return;
        }

        $url = 'https://app.searchjetengine.com/api/v1/site/key-info?token=' . rawurlencode($token);
        $response = wp_safe_remote_get($url, [
            'timeout' => 12,
            'headers' => [
                'Accept' => 'application/json',
                'User-Agent' => 'SearchJetWP/' . (defined('SEARCHJET_VERSION') ? SEARCHJET_VERSION : 'dev'),
            ],
        ]);

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            add_action('admin_notices', function () {
                echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('Failed to connect to SearchJet. Please try again.', 'searchjet-instant-search') . '</p></div>';
            });
            return;
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($data)) {
            add_action('admin_notices', function () {
                echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('Failed to connect to SearchJet: invalid response.', 'searchjet-instant-search') . '</p></div>';
            });
            return;
        }

        $api_key = isset($data['api_key']) ? sanitize_text_field($data['api_key']) : '';
        $site_id = isset($data['site_id']) ? (int) $data['site_id'] : (isset($data['id']) ? (int) $data['id'] : 0);

        if ($api_key === '') {
            add_action('admin_notices', function () {
                echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('Failed to connect to SearchJet: missing API key.', 'searchjet-instant-search') . '</p></div>';
            });
            return;
        }

        // If key changed, update and clear stale state
        $old_key = trim((string) get_option('searchjet_hosted_api_key', ''));
        if ($old_key !== $api_key) {
            update_option('searchjet_hosted_api_key', $api_key);
            self::clearClientState();
        }

        self::fetchAndPersistClientInfo($api_key, $site_id);

        add_action('admin_notices', function () {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('SearchJet is now connected successfully.', 'searchjet-instant-search') . '</p></div>';
        });

        // Redirect to the SearchJet top-level admin page
        $redirect = admin_url('admin.php?page=searchjet');
        wp_safe_redirect($redirect);
        exit;
    }

    /**
     * Refresh client info when landing on settings page (lightweight, non-redundant).
     */
    private static function maybeRefreshClientInfo() {
        if (!is_admin() || !isset($_GET['page']) || $_GET['page'] !== 'searchjet') { return; }
        $existing_key = trim((string) get_option('searchjet_hosted_api_key', ''));
        if ($existing_key === '') { return; }
        // Only refresh if we have no client_info cached
        $client_info = get_option('searchjet_client_info', []);
        if (empty($client_info)) {
            self::fetchAndPersistClientInfo($existing_key);
        }
    }

    /**
     * Register the settings page in the WordPress admin menu.
     */
    public static function registerMenu() {
        // Allow other admin pages to reuse/override the parent slug if needed.
        $parent = apply_filters('searchjet/admin_parent_slug', 'searchjet');
        // Top-level "SearchJet" menu
        add_menu_page(
            'SearchJet Settings',
            'SearchJet',
            'manage_options',
            $parent,
            [self::class, 'render'],
            'dashicons-search',
            56
        );
        // Optional: explicit "Settings" submenu pointing to the same screen
        add_submenu_page(
            $parent,
            'SearchJet Settings',
            'Settings',
            'manage_options',
            'searchjet',
            [self::class, 'render']
        );
        // Analytics submenu
        add_submenu_page(
            $parent,
            'SearchJet Analytics',
            'Analytics',
            'manage_options',
            'searchjet-analytics',
            [self::class, 'renderAnalytics']
        );
        // Automations submenu
        add_submenu_page(
            $parent,
            __('SearchJet Automations', 'searchjet-instant-search'),
            __('Automations', 'searchjet-instant-search'),
            'manage_options',
            'searchjet-automations',
            [self::class, 'renderAutomationsProxy']
        );

        // AI Agents submenu
        add_submenu_page(
            $parent,
            __('SearchJet AI Agents', 'searchjet-instant-search'),
            __('AI Agents', 'searchjet-instant-search'),
            'manage_options',
            'searchjet-agents',
            [self::class, 'renderAgentsProxy']
        );

        add_submenu_page(
            $parent,
            __('Search UI Settings', 'searchjet-instant-search'), // Page title
            __('Search UI', 'searchjet-instant-search'),          // Menu label
            'manage_options',                                     // Capability
            'searchjet-ui-settings',                              // Slug (was wrong)
            [\SearchJet\Admin\SearchUISettingsPage::class, 'render'] // Callback (important)
        );

    }

    /**
     * Register the plugin's settings options.
     */
    public static function registerSettings() {
        register_setting('searchjet_settings', 'searchjet_hosted_api_key', array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
        ));
        // Exclusion options
        register_setting('searchjet_settings', 'searchjet_exclude_post_types', ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field']);
        register_setting('searchjet_settings', 'searchjet_include_status', ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field']);
        register_setting('searchjet_settings', 'searchjet_exclude_sticky', ['type' => 'boolean', 'sanitize_callback' => 'absint']);
        register_setting('searchjet_settings', 'searchjet_exclude_protected', ['type' => 'boolean', 'sanitize_callback' => 'absint']);
        register_setting('searchjet_settings', 'searchjet_exclude_mime_types', ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field']);
        // Search mode setting
        register_setting('searchjet_settings', 'searchjet_search_mode', [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => 'js'
        ]);
        // Disable search mode override setting
        register_setting('searchjet_settings', 'searchjet_disable_search_mode', ['type' => 'boolean', 'sanitize_callback' => 'absint']);
        // Custom attributes setting
        register_setting('searchjet_settings', 'searchjet_attributes', [
            'type' => 'string',
            'sanitize_callback' => function($value){
                $value = is_string($value) ? trim($value) : '';
                // Support comma or newline separated entries; normalize to comma+space string
                $parts = preg_split('/[\n,]+/', $value);
                $parts = array_values(array_filter(array_map('trim', (array)$parts), function($v){ return $v !== ''; }));
                return implode(', ', $parts);
            },
            'default' => ''
        ]);
    }


    /**
     * Render the admin settings page and handle the manual reindex form.
     */
    public static function render() {

        // Load cached client info; init() handles refresh if needed
        $client_info = get_option('searchjet_client_info', []);
        $existing_key = trim(get_option('searchjet_hosted_api_key', ''));
        if (!empty($client_info)) {

            $plan = $client_info['plan'] ?? 'free';

            $limits = get_transient('searchjet_usage_limits');

            $search_used = $limits['used_search_queries'] ?? 0;

            $index_used = $limits['used_indexed_pages'] ?? 0;

            $reindexes_today = $limits['reindexes_today'] ?? 0;
            
            $reindexing_per_day = $limits['reindexing_per_day'] ?? 0;

            // Deprecated daily limit check removed

            if ($plan === 'free') {
                echo '<div class="notice notice-info"><p><strong>' . esc_html__('Using Free Tier:', 'searchjet-instant-search') . '</strong> ' .
                    esc_html__('You are limited to 1,000 search queries and 200 indexed pages per month. For more features, upgrade at ', 'searchjet-instant-search') .
                    '<a href="https://searchjetengine.com/pricing" target="_blank">SearchJet Pricing</a>.</p></div>';
            }
        }

        // Get count from SearchJet API
        $indexed_count = SearchJetRemoteClient::fetchDocumentCount();

        if (
            isset($_POST['searchjet_reindex']) &&
            current_user_can('manage_options') &&
            check_admin_referer('searchjet_reindex_action', 'searchjet_nonce')
        ) {
            do_action('searchjet_manual_reindex');
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Reindexing initiated.', 'searchjet-instant-search') . '</p></div>';
        }
        ?>
        <style>
        #searchjet_reindex_wrapper{
            margin: 20px 0;
        }
        #searchjet-progress-container{
        margin-top: 20px; display: none;
        }
        #searchjet-settings .form-table th {
            padding-top: 15px;
            font-weight: 600;
            font-size: 14px;
            color: #222;
        }

        #searchjet-settings h2 {
            border-left: 4px solid #007cba;
            padding-left: 10px;
            font-size: 16px;
            margin-top: 30px;
            margin-bottom: 10px;
            color: #0073aa;
        }

        #searchjet-settings code {
            background: #f6f7f7;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 13px;
            color: #333;
        }

        #searchjet-settings .notice-info {
            background: #eef9ff;
            border-left-color: #00a0d2;
        }

        #searchjet-settings input[type="text"] {
            max-width: 500px;
        }

        #searchjet-settings .button-primary {
            margin-top: 20px;
        }

        #searchjet-settings .button-secondary {
            margin-top: 10px;
        }

        .searchjet-usage-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 20px;
            margin-top: 10px;
        }

        .searchjet-usage-grid div {
            background: #fff;
            border: 1px solid #ddd;
            padding: 15px;
            border-radius: 6px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
        }
        </style>
        <div id="searchjet-settings">
        <div class="wrap">
            <h1><?php esc_html_e('SearchJet Settings', 'searchjet-instant-search'); ?></h1>
            <div class="notice notice-info is-dismissible">
                <p>
                    <?php echo sprintf(
                        esc_html__('Want to track your site analytics alongside search performance? Install our lightweight %1$sLean GA4 Tracker%2$s plugin to add Google Analytics 4 easily.', 'searchjet-instant-search'),
                        '<a href="https://wordpress.org/plugins/lean-ga4-tracker/" target="_blank">',
                        '</a>'
                    ); ?>
                </p>
            </div>
            <?php if (empty($client_info)) : ?>
            <div class="notice notice-info">
                <p>
                    <?php echo sprintf(
                        esc_html__('To use SearchJet’s hosted service, please visit the %1$sSearchJet Dashboard%2$s to create a project and obtain your API key.', 'searchjet-instant-search'),
                        '<a href="https://app.searchjetengine.com/dashboard" target="_blank">',
                        '</a>'
                    ); ?>
                </p>
            </div>
            <?php endif; ?>
            <h2 class="nav-tab-wrapper">
                <a href="#searchjet-tab-general" class="nav-tab nav-tab-active"><?php esc_html_e('General', 'searchjet-instant-search'); ?></a>
                <a href="#searchjet-tab-exclusions" class="nav-tab"><?php esc_html_e('Exclusions', 'searchjet-instant-search'); ?></a>
                <a href="#searchjet-tab-rendering" class="nav-tab"><?php esc_html_e('Search Rendering', 'searchjet-instant-search'); ?></a>
            </h2>
            <form method="post" action="options.php">
                <?php
                settings_fields('searchjet_settings');
                do_settings_sections('searchjet_settings');
                ?>
                <div id="searchjet-tab-general" class="searchjet-tab-content active">
                    <table class="form-table">
                        <tr class="searchjet-api-key-row searchjet-hosted">
                            <th colspan="2"><h2 style="margin-top: 20px;"><?php esc_html_e('SearchJet Hosted API Key', 'searchjet-instant-search'); ?></h2></th>
                        </tr>
                        <tr class="searchjet-api-key-row searchjet-hosted">
                            <th scope="row">
                                <label for="searchjet_hosted_api_key"><?php esc_html_e('SearchJet API Key', 'searchjet-instant-search'); ?></label>
                            </th>
                            <td>
                                <input type="text" id="searchjet_hosted_api_key" name="searchjet_hosted_api_key" value="<?php echo esc_attr(get_option('searchjet_hosted_api_key')); ?>" class="regular-text" placeholder="<?php esc_attr_e('Enter your SearchJet API key', 'searchjet-instant-search'); ?>">
                                <p class="description"><?php esc_html_e('Get your API key from your SearchJet dashboard.', 'searchjet-instant-search'); ?></p>
                                <p><a href="https://app.searchjetengine.com/dashboard" target="_blank"><?php esc_html_e('Go to SearchJet Dashboard', 'searchjet-instant-search'); ?></a></p>
                                <p>
                                    <?php
                                    $site_url = site_url();
                                    $site_name = get_bloginfo('name');
                                    $link_url = 'https://app.searchjetengine.com/link?site=' . urlencode($site_url)
                                        . '&redirect=' . urlencode(admin_url('admin.php?page=searchjet'))
                                        . '&label=' . urlencode($site_name);
                                    ?>
                                    <a href="<?php echo esc_url($link_url); ?>" class="button button-secondary">
                                        <?php esc_html_e('Connect to SearchJet', 'searchjet-instant-search'); ?>
                                    </a>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div><div id="searchjet-tab-exclusions" class="searchjet-tab-content">
                    <table class="form-table">
                        <tr class="searchjet-exclusions">
                            <th colspan="2"><h2 style="margin-top: 30px;"><?php esc_html_e('Content Exclusions', 'searchjet-instant-search'); ?></h2></th>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="searchjet_exclude_post_types"><?php esc_html_e('Exclude Post Types', 'searchjet-instant-search'); ?></label>
                            </th>
                            <td>
                                <input type="text" id="searchjet_exclude_post_types" name="searchjet_exclude_post_types" value="<?php echo esc_attr(get_option('searchjet_exclude_post_types')); ?>" class="regular-text" placeholder="attachment, product">
                                <p class="description"><?php esc_html_e('Comma-separated list of post types to exclude.', 'searchjet-instant-search'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="searchjet_include_status"><?php esc_html_e('Include Post Statuses', 'searchjet-instant-search'); ?></label>
                            </th>
                            <td>
                                <input type="text" id="searchjet_include_status" name="searchjet_include_status" value="<?php echo esc_attr(get_option('searchjet_include_status')); ?>" class="regular-text" placeholder="publish">
                                <p class="description"><?php esc_html_e('Comma-separated list of post statuses to include in indexing. Default is "publish".', 'searchjet-instant-search'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="searchjet_exclude_sticky"><?php esc_html_e('Exclude Sticky Posts?', 'searchjet-instant-search'); ?></label>
                            </th>
                            <td>
                                <label><input type="checkbox" name="searchjet_exclude_sticky" value="1" <?php checked(get_option('searchjet_exclude_sticky'), 1); ?> /> <?php esc_html_e('Yes', 'searchjet-instant-search'); ?></label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="searchjet_exclude_protected"><?php esc_html_e('Exclude Password-Protected Posts?', 'searchjet-instant-search'); ?></label>
                            </th>
                            <td>
                                <label><input type="checkbox" name="searchjet_exclude_protected" value="1" <?php checked(get_option('searchjet_exclude_protected'), 1); ?> /> <?php esc_html_e('Yes', 'searchjet-instant-search'); ?></label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="searchjet_exclude_mime_types"><?php esc_html_e('Exclude MIME Types', 'searchjet-instant-search'); ?></label>
                            </th>
                            <td>
                                <input type="text" id="searchjet_exclude_mime_types" name="searchjet_exclude_mime_types" value="<?php echo esc_attr(get_option('searchjet_exclude_mime_types')); ?>" class="regular-text" placeholder="image/jpeg, application/pdf">
                                <p class="description"><?php esc_html_e('Comma-separated MIME types to exclude.', 'searchjet-instant-search'); ?></p>
                            </td>
                        </tr>
                    </table>
                </div><div id="searchjet-tab-rendering" class="searchjet-tab-content">
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('Disable Search Rendering Mode override?', 'searchjet-instant-search'); ?></th>
                            <td>
                                <label><input type="checkbox" name="searchjet_disable_search_mode" value="1" <?php checked(get_option('searchjet_disable_search_mode'), 1); ?> />
                                <?php esc_html_e('Disable and fallback to WordPress default search rendering.', 'searchjet-instant-search'); ?></label>
                            </td>
                        </tr>
                        <!-- Search Rendering Mode -->
                        <?php if (!get_option('searchjet_disable_search_mode')) : ?>
                        <tr>
                            <th scope="row">
                                <label for="searchjet_search_mode"><?php esc_html_e('Search Rendering Mode', 'searchjet-instant-search'); ?></label>
                            </th>
                            <td>
                                <select name="searchjet_search_mode" id="searchjet_search_mode">
                                    <option value="js" <?php selected(get_option('searchjet_search_mode'), 'js'); ?>><?php esc_html_e('JavaScript (Instant)', 'searchjet-instant-search'); ?></option>
                                    <option value="template" <?php selected(get_option('searchjet_search_mode'), 'template'); ?>><?php esc_html_e('Template Override (PHP)', 'searchjet-instant-search'); ?></option>
                                </select>
                                <p class="description"><?php esc_html_e('Choose how the main search results page is rendered.', 'searchjet-instant-search'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="searchjet_attributes"><?php esc_html_e('Attributes to Retrieve (optional)', 'searchjet-instant-search'); ?></label>
                            </th>
                            <td>
                                <textarea id="searchjet_attributes" name="searchjet_attributes" rows="3" class="large-text" placeholder="id, title, url, type, excerpt, image, thumbnail, price, currency, sku, stock_status"><?php echo esc_textarea(get_option('searchjet_attributes', '')); ?></textarea>
                                <p class="description"><?php esc_html_e('Comma- or newline-separated keys to request from SearchJet. Leave blank to use plan defaults from the server. This populates `SearchJetSettings.attributes` for the frontend.', 'searchjet-instant-search'); ?></p>
                            </td>
                        </tr>
                        <?php endif; ?>
                    </table>
                </div>
                <?php submit_button(); ?>
            </form>
            <form method="post" action="" id="searchjet-reindex-form" style="display:none;">
                <?php wp_nonce_field('searchjet_reindex_action', 'searchjet_nonce'); ?>
            </form>
            <div id="searchjet_reindex_wrapper">
                <button id="searchjet_reindex" class="button button-primary">
                    <?php esc_html_e('Reindex Now', 'searchjet-instant-search'); ?>
                </button>
            </div>
            <div id="searchjet-progress-container">
                <label><?php esc_html_e('Reindex Progress:', 'searchjet-instant-search'); ?></label>
                <div style="width: 100%; background-color: #f3f3f3; border: 1px solid #ccc; border-radius: 4px;">
                    <div id="searchjet-progress-bar" style="width: 0%; background-color: #0073aa; height: 20px; color: white; text-align: center; line-height: 20px; border-radius: 4px;">
                        0%
                    </div>
                </div>
            </div>
            <p class="description"><?php esc_html_e('Click to reindex all published posts, pages, and products into Meilisearch. This may take a few moments.', 'searchjet-instant-search'); ?></p>
            <style>
                .searchjet-tab-content { display: none; }
                .searchjet-tab-content.active { display: block; }
            </style>
            <script>
                document.addEventListener('DOMContentLoaded', function () {
                    const tabs = document.querySelectorAll('.nav-tab');
                    const contents = document.querySelectorAll('.searchjet-tab-content');
                    tabs.forEach(tab => {
                        tab.addEventListener('click', function (e) {
                            e.preventDefault();
                            tabs.forEach(t => t.classList.remove('nav-tab-active'));
                            contents.forEach(c => c.classList.remove('active'));
                            this.classList.add('nav-tab-active');
                            const target = this.getAttribute('href');
                            document.querySelector(target).classList.add('active');
                        });
                    });
                });
            </script>
        </div>
        </div>
        <?php

    }

    public static function reindex_all() {
        check_ajax_referer('searchjet_reindex_nonce');

        $reindexer = new \SearchJet\Services\Reindexer();
        $result = $reindexer->reindexAll();

        $message = $result['message'] ?? '';
        $total = $result['total_indexed'] ?? 0;

        $client_info = get_option('searchjet_client_info');
        $max_pages = $client_info['usage_limits']['max_indexed_pages'] ?? null;
        $current_count = \SearchJet\API\SearchJetRemoteClient::fetchDocumentCount();

        if ($max_pages !== null && $current_count >= $max_pages) {
            wp_send_json_error([
                'message' => __('Index limit reached. You have indexed ' . $current_count . ' documents, which meets or exceeds your plan\'s limit of ' . $max_pages . '.', 'searchjet-instant-search'),
                'processed' => $total,
                'done' => true,
            ]);
        }

        wp_send_json_success([
            'processed' => $total,
            'done' => true,
            'message' => $message,
        ]);
    }

    public static function enqueueScripts($hook) {
        // For top-level menu the hook suffix is "toplevel_page_{slug}"
        if (
            $hook !== 'toplevel_page_searchjet'
            && $hook !== 'searchjet_page_searchjet-analytics'
            && $hook !== 'searchjet_page_searchjet-automations'
            && $hook !== 'searchjet_page_searchjet-agents'
        ) {
            return;
        }

        wp_enqueue_script('searchjet-admin', SEARCHJET_PLUGIN_URL . 'assets/js/admin-reindex.js', ['jquery'], '1.0', true);
        $attrs_raw  = get_option('searchjet_attributes', '');
        $attrs_list = array_values(array_filter(array_map('trim', preg_split('/[\n,]+/', (string) $attrs_raw)), function($v){ return $v !== ''; }));
        wp_localize_script('searchjet-admin', 'SearchJetReindex', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('searchjet_reindex_nonce'),
            'ajax_action' => 'searchjet_reindex_all',
            'search_mode' => get_option('searchjet_search_mode', 'js'),
            'attributes' => $attrs_list,
        ]);
    }

    public static function renderAnalytics() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'searchjet-instant-search'));
        }

        // Fetch client info and analytics
        $client_info = get_option('searchjet_client_info', []);
        $indexed_count = \SearchJet\API\SearchJetRemoteClient::fetchDocumentCount();
        $limits = get_transient('searchjet_usage_limits');
        $search_used = $limits['used_search_queries'] ?? 0;
        $index_used = $limits['used_indexed_pages'] ?? 0;
        $reindexes_today = $limits['reindexes_today'] ?? 0;

        $search_analytics = \SearchJet\API\SearchJetRemoteClient::fetchSearchAnalytics();
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('SearchJet Analytics', 'searchjet-instant-search'); ?></h1>
            <?php if (empty($client_info)) : ?>
                <div class="notice notice-info"><p><?php esc_html_e('Connect your site to SearchJet to view analytics.', 'searchjet-instant-search'); ?></p></div>
            <?php else : ?>
                <style>
                /* Layout */
                .searchjet-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-top: 12px; }
                .searchjet-wide { grid-column: 1 / -1; }

                /* Cards */
                .searchjet-card { background: #fff; border: 1px solid #dcdcde; border-radius: 8px; padding: 14px 16px; }
                .searchjet-card h3 { margin: 0 0 8px; font-size: 14px; font-weight: 600; color: #1d2327; }
                .searchjet-kpi { font-size: 22px; font-weight: 700; color: #101517; }
                .muted { color: #646970; font-size: 12px; }

                /* Badges & lists */
                .searchjet-list { list-style: none; margin: 0; padding: 0; }
                .searchjet-list li { display: flex; align-items: center; justify-content: space-between; padding: 6px 0; border-bottom: 1px dashed #edf0f2; }
                .searchjet-list li:last-child { border-bottom: 0; }
                .searchjet-pill { display: inline-block; padding: 2px 8px; border-radius: 999px; background: #f0f6fc; color: #0a66c2; font-size: 12px; line-height: 18px; }
                .searchjet-badge { display: inline-block; min-width: 22px; text-align: center; padding: 2px 6px; border-radius: 12px; background: #f6f7f7; color: #2c3338; font-size: 12px; }

                /* Progress */
                .searchjet-progress { background: #f6f7f7; border: 1px solid #dcdcde; border-radius: 999px; height: 8px; overflow: hidden; }
                .searchjet-progress > span { display: block; height: 100%; background: #2271b1; width: 0; }
                .searchjet-pct { font-size: 12px; color: #646970; margin-left: 6px; }

                /* Tables (compact) */
                .searchjet-table { width: 100%; border-collapse: collapse; }
                .searchjet-table th, .searchjet-table td { text-align: left; padding: 6px 8px; border-bottom: 1px solid #f0f0f1; font-size: 13px; }
                .searchjet-table th { color: #50575e; font-weight: 600; }
                </style>

                <?php
                    // Limits & progress calculations (safe if missing)
                    $search_limit   = $client_info['usage_limits']['search_queries_per_month'] ?? null;
                    $index_limit    = $client_info['usage_limits']['max_indexed_pages'] ?? null;
                    $reindex_limit  = $client_info['usage_limits']['reindexing_per_day'] ?? null;

                    $search_pct = (is_numeric($search_limit) && $search_limit > 0)
                        ? min(100, (int) round(($search_used / $search_limit) * 100)) : null;
                    $index_pct = (is_numeric($index_limit) && $index_limit > 0)
                        ? min(100, (int) round(($index_used / $index_limit) * 100)) : null;
                ?>

                <div class="searchjet-grid">
                    <div class="searchjet-card">
                        <h3><?php esc_html_e('Current Plan', 'searchjet-instant-search'); ?></h3>
                        <div class="searchjet-kpi"><?php echo esc_html($client_info['plan'] ?? 'Free'); ?></div>
                        <div class="muted"><?php esc_html_e('API access & usage limits are based on your plan.', 'searchjet-instant-search'); ?></div>
                    </div>
                    <div class="searchjet-card">
                        <h3><?php esc_html_e('Total Searches (month)', 'searchjet-instant-search'); ?></h3>
                        <div class="searchjet-kpi"><?php echo (int) $search_used; ?></div>
                        <?php if ($search_pct !== null): ?>
                            <div class="muted"><?php echo esc_html($search_used . ' / ' . $search_limit); ?> <span class="searchjet-pct"><?php echo esc_html($search_pct . '%'); ?></span></div>
                            <div class="searchjet-progress" aria-hidden="true"><span style="width: <?php echo (int) $search_pct; ?>%"></span></div>
                        <?php else: ?>
                            <div class="muted"><?php esc_html_e('Unlimited or not set', 'searchjet-instant-search'); ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="searchjet-card">
                        <h3><?php esc_html_e('Indexed Documents', 'searchjet-instant-search'); ?></h3>
                        <div class="searchjet-kpi"><?php echo (int) $indexed_count; ?></div>
                        <?php if ($index_pct !== null): ?>
                            <div class="muted"><?php echo esc_html($index_used . ' / ' . $index_limit); ?> <span class="searchjet-pct"><?php echo esc_html($index_pct . '%'); ?></span></div>
                            <div class="searchjet-progress" aria-hidden="true"><span style="width: <?php echo (int) $index_pct; ?>%"></span></div>
                        <?php else: ?>
                            <div class="muted"><?php esc_html_e('Unlimited or not set', 'searchjet-instant-search'); ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="searchjet-card">
                        <h3><?php esc_html_e('Reindexes Today', 'searchjet-instant-search'); ?></h3>
                        <div class="searchjet-kpi"><?php echo (int) $reindexes_today; ?></div>
                        <div class="muted">
                            <?php if (is_numeric($reindex_limit) && $reindex_limit >= 0): ?>
                                <?php echo esc_html(sprintf(__('Limit: %s/day', 'searchjet-instant-search'), (string) $reindex_limit)); ?>
                            <?php else: ?>
                                <?php esc_html_e('No daily limit', 'searchjet-instant-search'); ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <?php if (!empty($search_analytics)) : ?>
                    <div class="searchjet-grid" style="margin-top: 16px;">
                        <div class="searchjet-card">
                            <h3><?php esc_html_e('Top Queries', 'searchjet-instant-search'); ?></h3>
                            <?php if (!empty($search_analytics['top_queries'])): ?>
                                <ul class="searchjet-list">
                                <?php foreach (array_slice($search_analytics['top_queries'], 0, 10) as $item): ?>
                                    <li>
                                        <span class="searchjet-pill"><?php echo esc_html($item['query']); ?></span>
                                        <span class="searchjet-badge"><?php echo (int) ($item['count'] ?? 0); ?></span>
                                    </li>
                                <?php endforeach; ?>
                                </ul>
                            <?php else: ?>
                                <div class="muted"><?php esc_html_e('No query data yet.', 'searchjet-instant-search'); ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="searchjet-card">
                            <h3><?php esc_html_e('Zero‑Result Queries', 'searchjet-instant-search'); ?></h3>
                            <?php if (!empty($search_analytics['zero_result_queries'])): ?>
                                <ul class="searchjet-list">
                                <?php foreach (array_slice($search_analytics['zero_result_queries'], 0, 10) as $item): ?>
                                    <li>
                                        <span class="searchjet-pill"><?php echo esc_html($item['query']); ?></span>
                                        <span class="searchjet-badge"><?php echo (int) ($item['count'] ?? 0); ?></span>
                                    </li>
                                <?php endforeach; ?>
                                </ul>
                            <?php else: ?>
                                <div class="muted"><?php esc_html_e('No zero‑result data.', 'searchjet-instant-search'); ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="searchjet-card searchjet-wide">
                            <h3><?php esc_html_e('Searches by Day', 'searchjet-instant-search'); ?></h3>
                            <?php if (!empty($search_analytics['search_volume_by_day'])): ?>
                                <table class="searchjet-table" role="table">
                                    <thead>
                                        <tr>
                                            <th><?php esc_html_e('Date', 'searchjet-instant-search'); ?></th>
                                            <th><?php esc_html_e('Searches', 'searchjet-instant-search'); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($search_analytics['search_volume_by_day'] as $day => $count): ?>
                                            <tr>
                                                <td><?php echo esc_html($day); ?></td>
                                                <td><?php echo (int) $count; ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <div class="muted"><?php esc_html_e('No daily volume yet.', 'searchjet-instant-search'); ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php
    }
    /**
     * Proxy renderer for the Automations admin screen.
     */
    public static function renderAutomationsProxy() {
        if (class_exists('\SearchJet\Admin\AutomationPage') && is_callable(['\SearchJet\Admin\AutomationPage', 'render'])) {
            \SearchJet\Admin\AutomationPage::render();
            return;
        }
        echo '<div class="wrap"><h1>' . esc_html__('SearchJet Automations', 'searchjet-instant-search') . '</h1>';
        echo '<p>' . esc_html__('The Automations module is not available. Please make sure it is included and initialized.', 'searchjet-instant-search') . '</p></div>';
    }

    /**
     * Proxy renderer for the AI Agents admin screen.
     */
    public static function renderAgentsProxy() {
        if (class_exists('\SearchJet\Admin\AgentsPage') && is_callable(['\SearchJet\Admin\AgentsPage', 'render'])) {
            \SearchJet\Admin\AgentsPage::render();
            return;
        }
        echo '<div class="wrap"><h1>' . esc_html__('SearchJet AI Agents', 'searchjet-instant-search') . '</h1>';
        echo '<p>' . esc_html__('The AI Agents module is not available. Please make sure it is included and initialized.', 'searchjet-instant-search') . '</p></div>';
    }
}
