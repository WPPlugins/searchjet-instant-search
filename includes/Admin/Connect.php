<?php
/**
 * "Connect to SearchJet": one-click setup instead of pasting the secret key.
 *
 * Authorization-code flow with PKCE (RFC 7636, S256). The browser only ever carries a one-time code;
 * this site's server swaps it for the secret key. The code verifier never leaves the server.
 *
 * 1. start():        admin clicks Connect -> verifier + state stored in a transient for 10 minutes
 *                    -> browser goes to app.searchjetengine.com/connect/wordpress.
 * 2. The admin approves on the app, which sends the browser back to the Settings page with
 *    searchjet_code + state (or searchjet_error=access_denied).
 * 3. handleReturn(): checks state, swaps the code for the key at /api/v1/connect/token,
 *    saves it like a pasted key, and redirects to the clean Settings URL.
 *
 * @package SearchJet
 * @since 2.1.0
 */

namespace SearchJet\Admin;

if (!defined('ABSPATH')) {
    exit;
}

class Connect {

    const ACTION        = 'searchjet_connect';
    const SETTINGS_SLUG = 'searchjet-settings';
    const SETTINGS_HOOK = 'searchjet_page_searchjet-settings';
    const TTL           = 600; // 10 minutes to approve on the app.

    public static function init(): void {
        add_action('admin_post_' . self::ACTION, [self::class, 'start']);
        add_action('load-' . self::SETTINGS_HOOK, [self::class, 'handleReturn']);
        add_action('admin_notices', [self::class, 'renderSetupNotice']);
        add_action('admin_post_searchjet_dismiss_setup_notice', [self::class, 'dismissSetupNotice']);
    }

    /**
     * Connected = a key is saved and the account details were fetched with it.
     */
    public static function isConnected(): bool {
        return '' !== trim((string) get_option('searchjet_hosted_api_key', '')) && !empty(get_option('searchjet_client_info', []));
    }

    /**
     * True when the connected SearchJet site has never been indexed (a new site).
     */
    public static function neverIndexed(): bool {
        // A reindex from this WordPress site counts if it happened since the current key was connected. An older
        // one can be left over from an earlier account or install, so it is ignored.
        $local     = (int) get_option('searchjet_last_reindex_time', 0);
        $connected = (int) get_option('searchjet_connected_at', 0);
        if ($local > 0 && $local >= $connected) {
            return false;
        }
        // The account may also know about content indexed from elsewhere (another install of the same site).
        $info   = get_option('searchjet_client_info', []);
        $limits = is_array($info) && isset($info['usage_limits']) && is_array($info['usage_limits']) ? $info['usage_limits'] : [];
        return empty($limits['used_indexed_pages']) && empty($limits['last_reindexed']);
    }

    /**
     * After a site is connected (Connect or a pasted key): if it was never indexed, ask the Settings page to
     * start the first index for this user, so search works without a trip to the Indexing page.
     */
    public static function queueFirstIndex(): bool {
        if (!self::isConnected() || !self::neverIndexed()) {
            return false;
        }
        // Nothing was indexed yet, so a local count of "today's reindexes" can only be left over from another site.
        delete_option('searchjet_reindex_daily');
        set_transient('searchjet_first_index_' . get_current_user_id(), 1, 900); // 15 minutes
        return true;
    }

    /**
     * Read (once) whether the Settings page should start the first index now.
     */
    public static function takeFirstIndexRequest(): bool {
        $key = 'searchjet_first_index_' . get_current_user_id();
        if (!get_transient($key)) {
            return false;
        }
        delete_transient($key);
        return self::isConnected();
    }

    /**
     * One notice on the Plugins and Dashboard screens until the site is connected, so a new install is not a
     * dead end. Dismissible per user; never shown on other screens.
     */
    public static function renderSetupNotice(): void {
        if (!current_user_can('manage_options') || self::isConnected()) {
            return;
        }
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || !in_array($screen->id, ['plugins', 'dashboard'], true)) {
            return;
        }
        if (get_user_meta(get_current_user_id(), 'searchjet_setup_notice_dismissed', true)) {
            return;
        }
        $dismiss = wp_nonce_url(admin_url('admin-post.php?action=searchjet_dismiss_setup_notice'), 'searchjet_dismiss_setup_notice');
        echo '<div class="notice notice-info"><p><strong>' . esc_html__('SearchJet is installed.', 'searchjet-instant-search') . '</strong> '
            . esc_html__('Connect it to turn on instant search. It takes about a minute, and your theme\'s search keeps working until then.', 'searchjet-instant-search')
            . '</p><p><a class="button button-primary" href="' . esc_url(self::startUrl()) . '">' . esc_html__('Connect to SearchJet', 'searchjet-instant-search') . '</a> '
            . '<a class="button" href="' . esc_url(self::settingsUrl()) . '">' . esc_html__('I have a key', 'searchjet-instant-search') . '</a> '
            . '<a href="' . esc_url($dismiss) . '" style="margin-left:8px;">' . esc_html__('Dismiss', 'searchjet-instant-search') . '</a></p></div>';
    }

    public static function dismissSetupNotice(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'searchjet-instant-search'), 403);
        }
        check_admin_referer('searchjet_dismiss_setup_notice');
        update_user_meta(get_current_user_id(), 'searchjet_setup_notice_dismissed', 1);
        wp_safe_redirect(wp_get_referer() ? wp_get_referer() : admin_url('plugins.php'));
        exit;
    }

    /**
     * Base URL of the SearchJet app. Filterable so a site (or a test) can point at another instance.
     */
    public static function appUrl(): string {
        $url = defined('SEARCHJET_API_BASE_URL') ? SEARCHJET_API_BASE_URL : 'https://app.searchjetengine.com';
        return rtrim((string) apply_filters('searchjet_connect_app_url', $url), '/');
    }

    /**
     * Link that starts Connect (nonce-protected, admins only).
     */
    public static function startUrl(): string {
        return wp_nonce_url(admin_url('admin-post.php?action=' . self::ACTION), self::ACTION);
    }

    public static function settingsUrl(): string {
        return admin_url('admin.php?page=' . self::SETTINGS_SLUG);
    }

    /**
     * PKCE S256 code challenge: base64url(sha256(verifier)) without padding (43 characters).
     */
    public static function challenge(string $verifier): string {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    /**
     * The app URL the browser is sent to.
     */
    public static function authorizeUrl(string $site_url, string $return_url, string $state, string $challenge, string $site_name): string {
        $query = [
            'site_url'              => $site_url,
            'return_url'            => $return_url,
            'state'                 => $state,
            'code_challenge'        => $challenge,
            'code_challenge_method' => 'S256',
            'site_name'             => $site_name,
        ];
        return self::appUrl() . '/connect/wordpress?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    private static function transientKey(int $user_id): string {
        return 'searchjet_connect_' . $user_id;
    }

    /**
     * admin-post.php?action=searchjet_connect
     */
    public static function start(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'searchjet-instant-search'), 403);
        }
        check_admin_referer(self::ACTION);

        // wp_generate_password(…, false) uses [A-Za-z0-9] only, which fits both formats.
        $verifier = wp_generate_password(64, false);
        $state    = wp_generate_password(32, false);

        set_transient(self::transientKey(get_current_user_id()), [
            'verifier' => $verifier,
            'state'    => $state,
        ], self::TTL);

        $url = self::authorizeUrl(
            home_url(),
            self::settingsUrl(),
            $state,
            self::challenge($verifier),
            wp_strip_all_tags((string) get_bloginfo('name'))
        );

        // External host: wp_safe_redirect() would refuse it.
        wp_redirect($url); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
        exit;
    }

    /**
     * Runs before the Settings page prints anything. Handles the browser coming back from the app.
     */
    public static function handleReturn(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- the state parameter is the CSRF check (OAuth).
        $has_code  = isset($_GET['searchjet_code']);
        $has_error = isset($_GET['searchjet_error']);
        if (!$has_code && !$has_error) {
            return;
        }
        if (!current_user_can('manage_options')) {
            return;
        }

        $state = isset($_GET['state']) ? sanitize_text_field(wp_unslash($_GET['state'])) : '';
        $code  = $has_code ? sanitize_text_field(wp_unslash($_GET['searchjet_code'])) : '';
        $error = $has_error ? sanitize_key(wp_unslash($_GET['searchjet_error'])) : '';
        // phpcs:enable

        $user_id = get_current_user_id();
        $pending = get_transient(self::transientKey($user_id));

        if (!is_array($pending) || empty($pending['state']) || $state === '' || !hash_equals((string) $pending['state'], $state)) {
            self::finish('error', __('The connection expired. Click Connect to SearchJet again.', 'searchjet-instant-search'));
        }

        delete_transient(self::transientKey($user_id)); // single use

        if ($has_error) {
            self::finish('warning', 'access_denied' === $error
                ? __('Connection cancelled. Your settings were not changed.', 'searchjet-instant-search')
                : __('SearchJet could not connect this site. Click Connect to SearchJet to try again.', 'searchjet-instant-search'));
        }

        $result = self::exchange($code, (string) $pending['verifier'], home_url());

        if (!$result['ok']) {
            self::finish('error', $result['message']);
        }

        $old_site_id = (int) get_option('searchjet_site_id', 0);
        update_option('searchjet_hosted_api_key', $result['api_key']);
        // Same as pasting a key: onApiKeyUpdated() clears the cached account details and fetches them again.
        // If the option did not change (same key), fetch anyway.
        if (empty(get_option('searchjet_client_info', []))) {
            EnhancedSettingsPage::fetchAndPersistClientInfo($result['api_key']);
        }

        // A different SearchJet site starts with a fresh local count of today's reindexes.
        if ($old_site_id !== (int) get_option('searchjet_site_id', 0)) {
            delete_option('searchjet_reindex_daily');
        }

        $label = isset($result['site']['label']) ? (string) $result['site']['label'] : '';
        if (self::queueFirstIndex()) {
            self::finish('success', $label !== ''
                /* translators: %s: site name in the SearchJet account */
                ? sprintf(__('Connected to SearchJet as "%s".', 'searchjet-instant-search'), $label)
                : __('Connected to SearchJet.', 'searchjet-instant-search'));
        }
        if (!self::neverIndexed()) {
            // Reconnect of a site that is already indexed: search keeps working, nothing else to do.
            self::finish('success', $label !== ''
                /* translators: %s: site name in the SearchJet account */
                ? sprintf(__('Connected to SearchJet as "%s". Your search keeps working; nothing else to do.', 'searchjet-instant-search'), $label)
                : __('Connected to SearchJet. Your search keeps working; nothing else to do.', 'searchjet-instant-search'));
        }
        self::finish('success', $label !== ''
            /* translators: %s: site name in the SearchJet account */
            ? sprintf(__('Connected to SearchJet as "%s". Next, index your content so search can find it.', 'searchjet-instant-search'), $label)
            : __('Connected to SearchJet. Next, index your content so search can find it.', 'searchjet-instant-search'), true);
    }

    /**
     * Swap the one-time code for the secret key, from this server.
     *
     * @return array{ok:bool, api_key?:string, site?:array, message?:string}
     */
    public static function exchange(string $code, string $verifier, string $site_url): array {
        $args = [
            'timeout' => 15,
            'headers' => ['Content-Type' => 'application/json', 'Accept' => 'application/json'],
            'body'    => wp_json_encode([
                'code'          => $code,
                'code_verifier' => $verifier,
                'site_url'      => $site_url,
            ]),
        ];
        $url = self::appUrl() . '/api/v1/connect/token';

        $response = wp_remote_post($url, $args);
        if (!is_wp_error($response) && 429 === (int) wp_remote_retrieve_response_code($response)) {
            sleep(2); // Rate limited (10 a minute per IP). The code is still valid for two minutes: retry once.
            $response = wp_remote_post($url, $args);
        }

        if (is_wp_error($response)) {
            return [
                'ok'      => false,
                'message' => __('This site could not reach SearchJet to finish connecting. Your host may block outgoing requests: paste the key instead (under "Have a key already?").', 'searchjet-instant-search'),
            ];
        }

        return self::readTokenResponse((int) wp_remote_retrieve_response_code($response), (string) wp_remote_retrieve_body($response));
    }

    /**
     * Turn the token endpoint's reply into a result. Pure, so it can be tested without HTTP.
     */
    public static function readTokenResponse(int $status, string $body): array {
        $data = json_decode($body, true);
        $data = is_array($data) ? $data : [];

        if (200 === $status) {
            $key = isset($data['api_key']) && is_string($data['api_key']) ? trim($data['api_key']) : '';
            if ($key === '' || !preg_match('/^[A-Za-z0-9_\-]{16,255}$/', $key)) {
                return ['ok' => false, 'message' => __('SearchJet sent an unexpected reply. Click Connect to SearchJet again.', 'searchjet-instant-search')];
            }
            return [
                'ok'      => true,
                'api_key' => $key,
                'site'    => isset($data['site']) && is_array($data['site']) ? $data['site'] : [],
            ];
        }

        if (400 === $status || 422 === $status) {
            return ['ok' => false, 'message' => __('The connection link expired or was already used. Click Connect to SearchJet again.', 'searchjet-instant-search')];
        }

        if (429 === $status) {
            return ['ok' => false, 'message' => __('Too many connection attempts. Wait a minute, then click Connect to SearchJet again.', 'searchjet-instant-search')];
        }

        $message = isset($data['message']) && is_string($data['message']) ? sanitize_text_field($data['message']) : '';
        return [
            'ok'      => false,
            'message' => $message !== ''
                /* translators: %s: error message from SearchJet */
                ? sprintf(__('SearchJet could not finish connecting: %s Your current settings were kept.', 'searchjet-instant-search'), $message)
                : __('SearchJet could not finish connecting. Your current settings were kept. Please try again.', 'searchjet-instant-search'),
        ];
    }

    /**
     * Remember the outcome for the next page view and drop the code from the address bar.
     */
    private static function finish(string $type, string $message, bool $index_button = false): void {
        set_transient('searchjet_connect_notice_' . get_current_user_id(), [
            'type'    => $type,
            'message' => $message,
            'index'   => $index_button,
        ], 120);
        wp_safe_redirect(self::settingsUrl());
        exit;
    }

    /**
     * Print (once) the outcome of the last Connect attempt. Called at the top of the Settings page.
     */
    public static function renderNotice(): void {
        $key    = 'searchjet_connect_notice_' . get_current_user_id();
        $notice = get_transient($key);
        if (!is_array($notice) || empty($notice['message'])) {
            return;
        }
        delete_transient($key);

        $class = in_array($notice['type'] ?? '', ['success', 'warning', 'error'], true) ? $notice['type'] : 'info';
        echo '<div class="notice notice-' . esc_attr($class) . '" style="margin:16px 0;"><p>' . esc_html($notice['message']);
        if (!empty($notice['index'])) {
            echo ' <a class="button button-primary" style="margin-left:8px;" href="' . esc_url(admin_url('admin.php?page=searchjet-indexing')) . '">'
                . esc_html__('Index your content', 'searchjet-instant-search') . '</a>';
        }
        echo '</p></div>';
    }
}
