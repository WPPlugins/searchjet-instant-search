<?php
namespace SearchJet\Admin;

use SearchJet\Helpers\IndexHelper;
use SearchJet\Services\Reindexer;
use SearchJet\API\SearchJetRemoteClient;


class SettingsPage {

    /**
     * Register WordPress admin hooks and manual reindex action.
     */
    public static function init() {
        add_action('admin_menu', [self::class, 'registerMenu']);
        add_action('admin_init', [self::class, 'registerSettings']);
        add_action('wp_ajax_searchjet_reindex_batch', [self::class, 'reindex_batch']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueueScripts']);
        // Always fetch client info when settings page is submitted and API key is present
        if (
            isset($_POST['option_page']) &&
            $_POST['option_page'] === 'searchjet_settings'
        ) {
            $new_key = trim($_POST['searchjet_hosted_api_key'] ?? '');
            if (!empty($new_key)) {
                $client_info = SearchJetRemoteClient::fetchClientInfo($new_key);
                update_option('searchjet_client_info', $client_info);
            } else {
                delete_option('searchjet_client_info');
            }
        }
    }

    /**
     * Register the settings page in the WordPress admin menu.
     */
    public static function registerMenu() {
        add_options_page(
            'SearchJet Settings',
            'SearchJet',
            'manage_options',
            'searchjet-settings',
            [self::class, 'render']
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
    }

    /**
     * Render the admin settings page and handle the manual reindex form.
     */
    public static function render() {

        // Additional admin notices for hosted service plan enforcement
        $client_info = get_option('searchjet_client_info', []);
        $current_domain = parse_url(home_url(), PHP_URL_HOST);
        if (!empty($client_info)) {
            $client_domain = $client_info['domain'] ?? '';
            // Normalize client and current domains to prevent mismatch due to scheme or trailing slashes
            $client_domain = parse_url($client_domain, PHP_URL_HOST) ?? trim(str_replace(['http://', 'https://'], '', rtrim($client_domain, '/')));
            $current_domain = parse_url($current_domain, PHP_URL_HOST) ?? trim(str_replace(['http://', 'https://'], '', rtrim($current_domain, '/')));
            $daily_limit = $client_info['limits']['daily_limit'] ?? null;
            $used_today = $client_info['limits']['used_today'] ?? 0;

            if (!empty($client_domain) && !empty($current_domain) && $client_domain !== $current_domain) {
                echo '<div class="notice notice-error"><p><strong>' . esc_html__('SearchJet Error:', 'searchjet-instant-search') . '</strong> ' .
                    esc_html__('The API key is registered for a different domain (', 'searchjet-instant-search') .
                    esc_html($client_domain) . ').</p></div>';
            }

            if ($daily_limit !== null && $used_today >= $daily_limit) {
                echo '<div class="notice notice-warning"><p><strong>' . esc_html__('SearchJet Limit Reached:', 'searchjet-instant-search') . '</strong> ' .
                    esc_html__('You have reached your daily search query limit (', 'searchjet-instant-search') .
                    esc_html($used_today) . '/' . esc_html($daily_limit) . ').</p></div>';
            }

            if (is_null($daily_limit)) {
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
        <div id="searchjet-settings">
        <div class="wrap">
            <h1><?php esc_html_e('SearchJet Settings', 'searchjet-instant-search'); ?></h1>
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
            <form method="post" action="options.php">
                <?php
                settings_fields('searchjet_settings');
                do_settings_sections('searchjet_settings');
                // Removed $searchjet_use_hosted and $sj_hosted_checked variables as hosted fields are always shown.
                ?>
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
                        </td>
                    </tr>

                    <!-- Exclusions Section -->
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

                    <?php
                    if (!empty($client_info)) :
                    ?>
                    <tr class="searchjet-api-key-row searchjet-hosted">
                        <th colspan="2"><h2 style="margin-top: 20px;"><?php esc_html_e('Search Analytic', 'searchjet-instant-search'); ?></h2></th>
                    </tr>
                    <?php
                    $search_analytics = \SearchJet\API\SearchJetRemoteClient::fetchSearchAnalytics();
                    ?>
                    <?php if (!empty($search_analytics)) : ?>
                        <tr class="searchjet-api-key-row searchjet-hosted">
                            <td colspan="2">
                                <div class="searchjet-usage-grid">
                                    <div>
                                        <strong><?php esc_html_e('Top Queries', 'searchjet-instant-search'); ?></strong><br>
                                        <code><?php echo !empty($search_analytics['top_queries']) ? implode(', ', array_slice($search_analytics['top_queries'], 0, 5)) : esc_html__('None', 'searchjet-instant-search'); ?></code>
                                    </div>
                                    <div>
                                        <strong><?php esc_html_e('Zero Result Queries', 'searchjet-instant-search'); ?></strong><br>
                                        <code><?php echo !empty($search_analytics['zero_result_queries']) ? implode(', ', array_slice($search_analytics['zero_result_queries'], 0, 5)) : esc_html__('None', 'searchjet-instant-search'); ?></code>
                                    </div>
                                    <div>
                                        <strong><?php esc_html_e('Total Searches', 'searchjet-instant-search'); ?></strong><br>
                                        <code><?php echo intval($search_analytics['total_searches'] ?? 0); ?></code>
                                    </div>
                                    <div>
                                        <strong><?php esc_html_e('Searches by Day (last 7)', 'searchjet-instant-search'); ?></strong><br>
                                        <code>
                                            <?php
                                            if (!empty($search_analytics['search_volume_by_day'])) {
                                                foreach ($search_analytics['search_volume_by_day'] as $day => $count) {
                                                    echo esc_html("$day: $count") . '<br>';
                                                }
                                            } else {
                                                echo esc_html__('No data', 'searchjet-instant-search');
                                            }
                                            ?>
                                        </code>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>

                    <!-- Plan Usage Summary -->
                    <tr class="searchjet-api-key-row searchjet-hosted">
                        <th colspan="2"><h2 style="margin-top: 20px;"><?php esc_html_e('API Usage Report', 'searchjet-instant-search'); ?></h2></th>
                    </tr>
                    <tr class="searchjet-api-key-row searchjet-hosted">
                        <td colspan="2">
                            <div class="searchjet-usage-grid">
                                <div><strong><?php esc_html_e('Current Plan', 'searchjet-instant-search'); ?></strong><br><code><?php echo esc_html($client_info['plan'] ?? 'Free'); ?></code></div>
                                <div><strong><?php esc_html_e('Monthly Search Limit', 'searchjet-instant-search'); ?></strong><br><code><?php echo esc_html($client_info['usage_limits']['search_queries_per_month'] ?? ''); ?></code></div>
                                <div><strong><?php esc_html_e('Index Limit', 'searchjet-instant-search'); ?></strong><br><code><?php echo isset($client_info['usage_limits']['max_indexed_pages']) && $client_info['usage_limits']['max_indexed_pages'] !== null ? esc_html($client_info['usage_limits']['max_indexed_pages']) : 'Unlimited'; ?></code></div>
                                <div><strong><?php esc_html_e('Currently Indexed Documents', 'searchjet-instant-search'); ?></strong><br><code><?php echo $indexed_count !== null ? esc_html($indexed_count) : esc_html__('Unable to retrieve', 'searchjet-instant-search'); ?></code></div>
                                <div><strong><?php esc_html_e('Reindexing Per Day', 'searchjet-instant-search'); ?></strong><br><code><?php echo isset($client_info['usage_limits']['reindexing_per_day']) && $client_info['usage_limits']['reindexing_per_day'] !== null ? esc_html($client_info['usage_limits']['reindexing_per_day']) : 'Unlimited'; ?></code></div>
                            </div>
                        </td>
                    </tr>
                    <?php endif; ?>

                </table>
                <?php submit_button(); ?>
            </form>

            <form method="post" action="" id="searchjet-reindex-form" style="display:none;">
                <?php wp_nonce_field('searchjet_reindex_action', 'searchjet_nonce'); ?>
            </form>
            <div style="margin-top: 10px;">
                <button id="searchjet_reindex" class="button button-secondary">
                    <?php esc_html_e('Reindex Now', 'searchjet-instant-search'); ?>
                </button>
            </div>
            <div id="searchjet-progress-container" style="margin-top: 20px; display: none;">
                <label><?php esc_html_e('Reindex Progress:', 'searchjet-instant-search'); ?></label>
                <div style="width: 100%; background-color: #f3f3f3; border: 1px solid #ccc; border-radius: 4px;">
                    <div id="searchjet-progress-bar" style="width: 0%; background-color: #0073aa; height: 20px; color: white; text-align: center; line-height: 20px; border-radius: 4px;">
                        0%
                    </div>
                </div>
            </div>
            <p class="description"><?php esc_html_e('Click to reindex all published posts, pages, and products into Meilisearch. This may take a few moments.', 'searchjet-instant-search'); ?></p>
        </div>
        <style>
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
        </div>
        <?php

    }

    public static function reindex_batch(){

        check_ajax_referer('searchjet_reindex_nonce');

        $offset = intval($_POST['offset']);
        $limit  = intval($_POST['limit']);
        $reindexer = new \SearchJet\Services\Reindexer();
        $result = $reindexer->reindexBatch($offset, $limit);
        $count = is_array($result) ? ($result['count'] ?? 0) : $result;
        $message = is_array($result) ? ($result['message'] ?? '') : '';

        $client_info = get_option('searchjet_client_info');
        $max_pages = $client_info['usage_limits']['max_indexed_pages'] ?? null;
        $current_count = \SearchJet\API\SearchJetRemoteClient::fetchDocumentCount();

        $done = ($count < $limit);

        if ($max_pages !== null && $current_count >= $max_pages) {
            wp_send_json_error([
                'message' => __('Index limit reached. You have indexed ' . $current_count . ' documents, which meets or exceeds your plan\'s limit of ' . $max_pages . '.', 'searchjet-instant-search'),
                'processed' => $count,
                'nextOffset' => $offset + $limit,
                'done' => true,
            ]);
        }

        wp_send_json_success([
            'processed' => $count,
            'nextOffset' => $offset + $limit,
            'done' => $done,
            'message' => $message,
        ]);
        
    }

    public static function enqueueScripts($hook) {
        if ($hook !== 'settings_page_searchjet-settings') {
            return;
        }

        wp_enqueue_script('searchjet-admin', SEARCHJET_PLUGIN_URL . 'assets/js/admin-reindex.js', ['jquery'], '1.0', true);
        wp_localize_script('searchjet-admin', 'SearchJetReindex', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('searchjet_reindex_nonce'),
            'batchSize'=> 100,
        ]);
    }
}
