<?php
namespace SearchJet\Admin;

class SettingsPage {

    public static function init(): void {
        add_action('admin_enqueue_scripts', [self::class, 'enqueueAssets']);
        add_action('admin_post_searchjet_disconnect', [self::class, 'handleDisconnect']);
    }

    public static function enqueueAssets($hook): void {
        if ($hook !== 'searchjet_page_searchjet-settings') return;

        wp_enqueue_style('searchjet-admin-overview', SEARCHJET_PLUGIN_URL . 'assets/css/admin-overview.css', [], SEARCHJET_VERSION);
    }

    /** Disconnect: forget the key and go back to WordPress Mode. The index stays on the service until deleted in the account. */
    public static function handleDisconnect(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'searchjet-instant-search'), 403);
        }
        check_admin_referer('searchjet_disconnect');
        delete_option('searchjet_hosted_api_key'); // also clears the saved account details (EnhancedSettingsPage::onApiKeyDeleted)
        delete_option('searchjet_client_info');
        delete_option('searchjet_connected_at');
        delete_option('searchjet_semantic_refused');
        update_option('searchjet_local_cache_gen', (int) get_option('searchjet_local_cache_gen', 1) + 1, false);
        set_transient('searchjet_connect_notice_' . get_current_user_id(), [
            'type'    => 'success',
            'message' => __('Disconnected. Search now runs on your own site (WordPress Mode). Your index stays on SearchJetEngine until you delete it in your account.', 'searchjet-instant-search'),
        ], 60);
        wp_safe_redirect(admin_url('admin.php?page=searchjet-settings'));
        exit;
    }

    public static function render(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'searchjet-instant-search'));
        }

        // Auto-validate if key exists but client_info is missing
        $api_key = get_option('searchjet_hosted_api_key', '');
        $client_info = get_option('searchjet_client_info', []);
        if (!empty($api_key) && empty($client_info)) {
            \SearchJet\API\SearchJetRemoteClient::fetchClientInfo($api_key, true);
            // Re-read after attempt — persistClientInfo may have run inside fetchClientInfo callers
            // but we also need to handle the case where it didn't
            $client_info = get_option('searchjet_client_info', []);
            if (empty($client_info)) {
                // Try explicit persist as fallback
                $info = \SearchJet\API\SearchJetRemoteClient::fetchClientInfo($api_key, false);
                if (is_array($info)) {
                    update_option('searchjet_client_info', $info);
                    $client_info = $info;
                }
            }
        }
        $is_connected = !empty($client_info) && !empty($api_key);
        $mode = \SearchJet\Helpers\Mode::current();
        $plan = is_array($client_info) && !empty($client_info['plan']) ? ucfirst(strtolower((string) $client_info['plan'])) : '';
        ?>
        <div class="wrap sj-wrap">
            <h1 class="wp-heading-inline"><?php esc_html_e('Settings', 'searchjet-instant-search'); ?></h1>
            <?php if ($is_connected) : ?>
                <span class="sj-pill sj-pill--live"><?php esc_html_e('Cloud Mode · connected', 'searchjet-instant-search'); ?></span>
            <?php elseif ('wordpress' === $mode) : ?>
                <span class="sj-pill sj-pill--live"><?php esc_html_e('WordPress Mode', 'searchjet-instant-search'); ?></span>
            <?php elseif ('cloud' === $mode) : ?>
                <span class="sj-pill sj-pill--off"><?php esc_html_e('Key not accepted', 'searchjet-instant-search'); ?></span>
            <?php else : ?>
                <span class="sj-pill sj-pill--off"><?php esc_html_e('Paused', 'searchjet-instant-search'); ?></span>
            <?php endif; ?>
            <hr class="wp-header-end">

            <?php if (!empty($_GET['updated'])) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
                <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Saved.', 'searchjet-instant-search'); ?></p></div>
            <?php endif; ?>
            <?php settings_errors('searchjet_settings'); ?>
            <?php Connect::renderNotice(); ?>

            <div class="sj-grid">
                <?php if (Connect::takeFirstIndexRequest()): ?>
                <div class="sj-card sj-card--wide sj-card--cloud" id="searchjet-first-index">
                    <h2 id="searchjet-first-index-title"><?php esc_html_e('Indexing your content…', 'searchjet-instant-search'); ?></h2>
                    <p id="searchjet-first-index-text"><?php esc_html_e('Sending your posts, pages and products to SearchJet. This usually takes under a minute; you can leave this page open.', 'searchjet-instant-search'); ?></p>
                    <p class="sj-actions" style="display:none" id="searchjet-first-index-actions">
                        <a class="button button-primary" target="_blank" rel="noopener" href="<?php echo esc_url(home_url('/')); ?>"><?php esc_html_e('Try search on your site', 'searchjet-instant-search'); ?></a>
                        <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=searchjet-search-ui')); ?>"><?php esc_html_e('Customize how results look', 'searchjet-instant-search'); ?></a>
                    </p>
                </div>
                <script>
                (function () {
                    var title = document.getElementById('searchjet-first-index-title');
                    var text = document.getElementById('searchjet-first-index-text');
                    var actions = document.getElementById('searchjet-first-index-actions');
                    var body = new URLSearchParams({ action: 'searchjet_reindex_all', nonce: '<?php echo esc_js(wp_create_nonce('searchjet_reindex_nonce')); ?>' });
                    function fail(msg) {
                        title.textContent = '<?php echo esc_js(__('Indexing did not finish', 'searchjet-instant-search')); ?>';
                        text.textContent = (msg ? msg + ' ' : '') + '<?php echo esc_js(__('You can start it again from SearchJet → Indexing.', 'searchjet-instant-search')); ?>';
                    }
                    fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: body })
                        .then(function (r) { return r.json(); })
                        .then(function (res) {
                            if (res && res.success) {
                                var n = res.data && (res.data.processed || res.data.document_count) || 0;
                                title.textContent = '<?php echo esc_js(__('Search is live', 'searchjet-instant-search')); ?>';
                                text.textContent = n
                                    ? '<?php /* translators: %d: number of posts, pages and products sent to SearchJet */ echo esc_js(__('Indexed %d items. Visitors now get instant results as they type.', 'searchjet-instant-search')); ?>'.replace('%d', n)
                                    : '<?php echo esc_js(__('Your content was sent. Visitors now get instant results as they type.', 'searchjet-instant-search')); ?>';
                                actions.style.display = 'block';
                            } else {
                                fail(res && res.data && res.data.message ? String(res.data.message) : '');
                            }
                        })
                        .catch(function () { fail(''); });
                })();
                </script>
                <?php endif; ?>

                <?php if (!$is_connected) : ?>
                <section class="sj-card sj-card--wide sj-card--cloud">
                    <h2><?php esc_html_e('Connect a free SearchJetEngine account (optional)', 'searchjet-instant-search'); ?></h2>
                    <p class="sj-lead"><?php esc_html_e('Your search already works without one. A free account adds typo tolerance, search statistics, and takes the search load off your server. Sign in or create the account, approve this site, and you come straight back. No key to copy.', 'searchjet-instant-search'); ?></p>
                    <p class="sj-actions">
                        <a href="<?php echo esc_url(Connect::startUrl()); ?>" class="button button-primary button-hero" id="searchjet-connect-button"><?php esc_html_e('Connect to SearchJetEngine', 'searchjet-instant-search'); ?></a>
                        <span class="sj-pill sj-pill--off"><?php esc_html_e('Beta', 'searchjet-instant-search'); ?></span>
                    </p>
                    <p class="sj-fine"><?php esc_html_e('Opens app.searchjetengine.com. Free plan, no credit card. After connecting, your public posts, pages and products and what visitors search for are sent to the SearchJetEngine service (see "External services" in the plugin\'s readme). You can disconnect at any time.', 'searchjet-instant-search'); ?></p>

                    <details class="sj-details">
                        <summary><?php esc_html_e('I already have a key', 'searchjet-instant-search'); ?></summary>
                        <p class="sj-fine"><?php esc_html_e('For staging sites, hosts that block outgoing requests, or a key you already have. Use the secret key from your SearchJetEngine dashboard.', 'searchjet-instant-search'); ?></p>
                        <form method="post" action="options.php" autocomplete="off">
                            <?php settings_fields('searchjet_settings'); ?>
                            <input type="hidden" name="searchjet_disable_search_mode" value="<?php echo (int) get_option('searchjet_disable_search_mode', 0); ?>">
                            <input type="hidden" name="searchjet_delete_data_on_uninstall" value="<?php echo (int) get_option('searchjet_delete_data_on_uninstall', 0); ?>">
                            <p><input type="password" id="searchjet_hosted_api_key" name="searchjet_hosted_api_key" value="<?php echo esc_attr($api_key); ?>" class="regular-text" placeholder="<?php esc_attr_e('Paste your API key here', 'searchjet-instant-search'); ?>" autocomplete="off"></p>
                            <p><button type="submit" class="button"><?php esc_html_e('Save key and connect', 'searchjet-instant-search'); ?></button></p>
                        </form>
                    </details>
                </section>

                <?php OverviewPage::render_types_card(); OverviewPage::render_extra_fields_card(); OverviewPage::render_tuning_card(); ?>

                <section class="sj-card sj-card--wide">
                    <h2><?php esc_html_e('Your data', 'searchjet-instant-search'); ?></h2>
                    <p><?php esc_html_e('In WordPress Mode nothing is sent anywhere: searches run on your own database, and the plugin keeps no search statistics.', 'searchjet-instant-search'); ?></p>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="sj-inline-form">
                        <input type="hidden" name="action" value="<?php echo esc_attr(OverviewPage::ACTION); ?>">
                        <input type="hidden" name="what" value="delete_data">
                        <?php wp_nonce_field(OverviewPage::ACTION); ?>
                        <label>
                            <input type="checkbox" name="value" value="1" <?php checked(get_option('searchjet_delete_data_on_uninstall'), 1); ?>>
                            <strong><?php esc_html_e('Delete SearchJet data when the plugin is deleted', 'searchjet-instant-search'); ?></strong>
                        </label>
                        <p class="sj-actions"><button type="submit" class="button"><?php esc_html_e('Save', 'searchjet-instant-search'); ?></button></p>
                    </form>
                </section>

                <?php else : ?>

                <?php OverviewPage::render_types_card(); OverviewPage::render_extra_fields_card(); OverviewPage::render_tuning_card(); ?>

                <form method="post" action="options.php" autocomplete="off" class="sj-card--wide sj-formgrid">
                    <?php settings_fields('searchjet_settings'); ?>

                    <section class="sj-card sj-card--wide">
                        <h2><?php esc_html_e('Connected to SearchJetEngine', 'searchjet-instant-search'); ?></h2>
                        <p class="sj-lead">
                            <?php
                            /* translators: %s: plan name, for example Free */
                            printf(esc_html__('Search runs on the SearchJetEngine service. Plan: %s.', 'searchjet-instant-search'), '<strong>' . esc_html($plan ?: __('Free', 'searchjet-instant-search')) . '</strong>');
                            ?>
                        </p>
                        <p>
                            <label for="searchjet_hosted_api_key"><strong><?php esc_html_e('API key', 'searchjet-instant-search'); ?></strong></label><br>
                            <input type="password" id="searchjet_hosted_api_key" name="searchjet_hosted_api_key" value="<?php echo esc_attr($api_key); ?>" class="regular-text" autocomplete="off">
                        </p>
                        <p class="sj-actions">
                            <a href="<?php echo esc_url(Connect::startUrl()); ?>" class="button"><?php esc_html_e('Reconnect', 'searchjet-instant-search'); ?></a>
                            <span class="sj-fine" style="margin:0"><?php esc_html_e('Reconnecting creates a new secret key for this site. The key saved here stops working.', 'searchjet-instant-search'); ?></span>
                        </p>
                    </section>

                    <section class="sj-card sj-card--wide" style="margin-top:16px">
                        <h2><?php esc_html_e('Advanced', 'searchjet-instant-search'); ?></h2>
                        <p>
                            <input type="hidden" name="searchjet_disable_search_mode" value="0">
                            <label><input type="checkbox" name="searchjet_disable_search_mode" value="1" <?php checked(get_option('searchjet_disable_search_mode'), 1); ?>>
                                <strong><?php esc_html_e('Disable the search results page takeover', 'searchjet-instant-search'); ?></strong></label><br>
                            <span class="sj-fine"><?php esc_html_e('Use your theme\'s own results page. Visitors who press Enter see the theme\'s results.', 'searchjet-instant-search'); ?></span>
                        </p>
                        <p>
                            <input type="hidden" name="searchjet_delete_data_on_uninstall" value="0">
                            <label><input type="checkbox" name="searchjet_delete_data_on_uninstall" value="1" <?php checked(get_option('searchjet_delete_data_on_uninstall'), 1); ?>>
                                <strong><?php esc_html_e('Delete SearchJet data when the plugin is deleted', 'searchjet-instant-search'); ?></strong></label><br>
                            <span class="sj-fine"><?php esc_html_e('Removes this plugin\'s settings from WordPress. It does not delete your index on SearchJetEngine.', 'searchjet-instant-search'); ?></span>
                        </p>
                        <p class="sj-actions"><button type="submit" class="button button-primary"><?php esc_html_e('Save settings', 'searchjet-instant-search'); ?></button></p>
                    </section>
                </form>

                <section class="sj-card sj-card--wide">
                    <h2><?php esc_html_e('Disconnect', 'searchjet-instant-search'); ?></h2>
                    <p><?php esc_html_e('Go back to WordPress Mode: search runs on your own site, nothing more is sent to SearchJetEngine. Your index stays on the service until you delete it in your SearchJetEngine account.', 'searchjet-instant-search'); ?></p>
                    <p class="sj-actions">
                        <a class="button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=searchjet_disconnect'), 'searchjet_disconnect')); ?>" onclick="return confirm('<?php echo esc_js(__('Disconnect from SearchJetEngine and switch to WordPress Mode?', 'searchjet-instant-search')); ?>');"><?php esc_html_e('Disconnect', 'searchjet-instant-search'); ?></a>
                    </p>
                </section>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
}
