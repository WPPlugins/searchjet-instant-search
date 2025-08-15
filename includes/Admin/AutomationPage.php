<?php
namespace SearchJet\Admin;

use SearchJet\Automations\Registry as AutomationsRegistry;

class AutomationPage
{
    public static function init(): void
    {
        add_action('admin_init', [self::class, 'registerSettings']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueueAssets']);

        // simple webhook ping
        add_action('wp_ajax_searchjet_automation_test_webhook', [self::class, 'ajaxTestWebhook']);
    }


    public static function registerSettings(): void
    {
        register_setting('searchjet_automations', 'searchjet_automations_enabled', [
            'type'              => 'boolean',
            'sanitize_callback' => 'absint',
            'default'           => 0,
        ]);

        register_setting('searchjet_automations', 'searchjet_webhook_url', [
            'type'              => 'string',
            'sanitize_callback' => 'esc_url_raw',
            'default'           => '',
        ]);

        register_setting('searchjet_automations', 'searchjet_webhook_secret', [
            'type'              => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default'           => '',
        ]);

        // Provider selection and provider-specific URLs
        register_setting('searchjet_automations', 'searchjet_webhook_provider', [
            'type'              => 'string',
            'sanitize_callback' => function ($v) {
                $v = sanitize_key((string) $v);
                return in_array($v, ['custom','n8n','zapier'], true) ? $v : 'custom';
            },
            'default'           => 'custom',
        ]);

        register_setting('searchjet_automations', 'searchjet_webhook_url_n8n', [
            'type'              => 'string',
            'sanitize_callback' => 'esc_url_raw',
            'default'           => '',
        ]);

        register_setting('searchjet_automations', 'searchjet_webhook_url_zapier', [
            'type'              => 'string',
            'sanitize_callback' => 'esc_url_raw',
            'default'           => '',
        ]);

        // list of enabled built-ins; empty = all on
        register_setting('searchjet_automations', 'searchjet_automation_filters', [
            'type'              => 'array',
            'sanitize_callback' => function ($v) {
                $v = is_array($v) ? $v : [];
                $v = array_map('sanitize_key', $v);
                $v = array_values(array_filter($v, static fn($k) => $k !== '__none__' && $k !== ''));
                $v = array_values(array_unique($v));
                return $v;
            },
            'default'           => [],
        ]);
    }

    public static function enqueueAssets(string $hook): void
    {
        if (strpos((string) $hook, 'searchjet-automations') === false && (empty($_GET['page']) || $_GET['page'] !== 'searchjet-automations')) {
            return;
        }

        wp_enqueue_style(
            'searchjet-admin-automations',
            plugin_dir_url(dirname(__DIR__)) . 'assets/css/automations.css',
            [],
            '1.1.0'
        );
        wp_enqueue_script(
            'searchjet-admin-automations',
            plugin_dir_url(dirname(__DIR__)) . 'assets/js/automations.js',
            ['jquery'],
            '1.1.0',
            true
        );
        wp_localize_script('searchjet-admin-automations', 'SearchJetAutomations', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('searchjet_automation_nonce'),
        ]);
    }

    public static function ajaxTestWebhook(): void
    {
        check_ajax_referer('searchjet_automation_nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Permission denied', 'searchjet-instant-search')]);
        }

        $url    = trim((string) get_option('searchjet_webhook_url', ''));
        $secret = trim((string) get_option('searchjet_webhook_secret', ''));

        if ($url === '') {
            wp_send_json_error(['message' => __('Webhook URL is empty.', 'searchjet-instant-search')]);
        }

        $payload = [
            'site'    => home_url('/'),
            'event'   => 'searchjet.test',
            'payload' => ['message' => 'Webhook test from SearchJet WP'],
            'ts'      => time(),
        ];
        $body = wp_json_encode($payload);

        $headers = [
            'Content-Type'          => 'application/json',
            'X-SearchJet-Timestamp' => (string) $payload['ts'],
        ];
        if ($secret !== '') {
            $headers['X-SearchJet-Signature'] =
                'sha256=' . hash_hmac('sha256', $body . '|' . $payload['ts'], $secret);
        }

        $resp = wp_remote_post($url, ['timeout' => 10, 'headers' => $headers, 'body' => $body]);

        if (is_wp_error($resp)) {
            wp_send_json_error(['message' => $resp->get_error_message()]);
        }
        wp_send_json_success(['code' => wp_remote_retrieve_response_code($resp)]);
    }

    public static function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(__('You do not have sufficient permissions to access this page.', 'searchjet-instant-search'));
        }

        $enabled        = (int) get_option('searchjet_automations_enabled', 0);
        $webhook_url    = (string) get_option('searchjet_webhook_url', '');
        $webhook_secret = (string) get_option('searchjet_webhook_secret', '');
        $provider       = (string) get_option('searchjet_webhook_provider', 'custom');
        $url_n8n        = (string) get_option('searchjet_webhook_url_n8n', '');
        $url_zapier     = (string) get_option('searchjet_webhook_url_zapier', '');
        // Read raw option to distinguish "not set" vs "saved empty"
        $filters_raw = get_option('searchjet_automation_filters', null);
        $filters     = is_array($filters_raw) ? $filters_raw : [];
        $all_by_default = is_null($filters_raw); // only true if never saved before

        // Ensure built-ins are registered before we attempt to list them
        if (class_exists(AutomationsRegistry::class)) {
            AutomationsRegistry::init();
        }
        $builtin = class_exists(AutomationsRegistry::class) ? AutomationsRegistry::all() : [];
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__('SearchJet Automations', 'searchjet-instant-search'); ?></h1>
            <p class="description">
                <?php esc_html_e('Automations allow SearchJet to trigger actions (via webhooks) when certain events occur. For example, "Zero‑Result Burst" will fire when a specified number of zero‑result searches happen within a short time. You can manage which built‑ins are active and where events are sent below.', 'searchjet-instant-search'); ?>
            </p>

            <form action="options.php" method="post">
                <?php settings_fields('searchjet_automations'); ?>
                <table class="form-table" role="presentation">
                    <tbody>
                        <tr>
                            <th scope="row"><?php esc_html_e('Enable Automations', 'searchjet-instant-search'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="searchjet_automations_enabled" value="1" <?php checked($enabled, 1); ?> />
                                    <?php esc_html_e('Turn on background triggers and webhook dispatch', 'searchjet-instant-search'); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Provider', 'searchjet-instant-search'); ?></th>
                            <td>
                                <fieldset>
                                    <label style="margin-right:12px;">
                                        <input type="radio" name="searchjet_webhook_provider" value="custom" <?php checked($provider, 'custom'); ?> />
                                        <?php esc_html_e('Custom Webhook', 'searchjet-instant-search'); ?>
                                    </label>
                                    <label style="margin-right:12px;">
                                        <input type="radio" name="searchjet_webhook_provider" value="n8n" <?php checked($provider, 'n8n'); ?> />
                                        <?php esc_html_e('n8n', 'searchjet-instant-search'); ?>
                                    </label>
                                    <label>
                                        <input type="radio" name="searchjet_webhook_provider" value="zapier" <?php checked($provider, 'zapier'); ?> />
                                        <?php esc_html_e('Zapier', 'searchjet-instant-search'); ?>
                                    </label>
                                </fieldset>
                                <p class="description"><?php esc_html_e('Choose your automation provider. Each provider can have its own webhook URL.', 'searchjet-instant-search'); ?></p>
                            </td>
                        </tr>
                        <tr class="sj-provider sj-provider-custom">
                            <th scope="row"><label for="searchjet_webhook_url"><?php esc_html_e('Custom Webhook URL', 'searchjet-instant-search'); ?></label></th>
                            <td>
                                <input type="url" class="regular-text" id="searchjet_webhook_url" name="searchjet_webhook_url" value="<?php echo esc_attr($webhook_url); ?>" placeholder="https://hooks.example.com/..." />
                            </td>
                        </tr>
                        <tr class="sj-provider sj-provider-n8n">
                            <th scope="row"><label for="searchjet_webhook_url_n8n"><?php esc_html_e('n8n Webhook URL', 'searchjet-instant-search'); ?></label></th>
                            <td>
                                <input type="url" class="regular-text" id="searchjet_webhook_url_n8n" name="searchjet_webhook_url_n8n" value="<?php echo esc_attr($url_n8n); ?>" placeholder="https://n8n.example.com/webhook/..." />
                            </td>
                        </tr>
                        <tr class="sj-provider sj-provider-zapier">
                            <th scope="row"><label for="searchjet_webhook_url_zapier"><?php esc_html_e('Zapier Webhook URL', 'searchjet-instant-search'); ?></label></th>
                            <td>
                                <input type="url" class="regular-text" id="searchjet_webhook_url_zapier" name="searchjet_webhook_url_zapier" value="<?php echo esc_attr($url_zapier); ?>" placeholder="https://hooks.zapier.com/hooks/catch/..." />
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="searchjet_webhook_secret"><?php esc_html_e('Webhook Secret (HMAC)', 'searchjet-instant-search'); ?></label></th>
                            <td>
                                <input type="text" class="regular-text" id="searchjet_webhook_secret" name="searchjet_webhook_secret" value="<?php echo esc_attr($webhook_secret); ?>" />
                                <p class="description"><?php esc_html_e('If set, requests include X-SearchJet-Signature.', 'searchjet-instant-search'); ?></p>
                            </td>
                        </tr>

                        <?php if (!empty($builtin)) : ?>
                        <tr>
                            <th scope="row"><?php esc_html_e('Available Automations', 'searchjet-instant-search'); ?></th>
                            <td>
                                <input type="hidden" name="searchjet_automation_filters[]" value="__none__" />
                                <?php foreach ($builtin as $arrKey => $def) :
                                    $defId = isset($def['id']) ? sanitize_key($def['id']) : sanitize_key(is_string($arrKey) ? $arrKey : (string) $arrKey);
                                    $checked = $all_by_default ? true : in_array($defId, $filters, true); ?>
                                    <label style="display:block;margin:4px 0;">
                                        <input type="checkbox" name="searchjet_automation_filters[]" value="<?php echo esc_attr($defId); ?>" <?php checked($checked); ?> />
                                        <strong><?php echo esc_html($def['label'] ?? $defId); ?></strong>
                                        <span class="description" style="margin-left:6px;">— <?php echo esc_html($def['description'] ?? ''); ?></span>
                                    </label>
                                <?php endforeach; ?>
                                <p class="description"><?php esc_html_e('Uncheck to disable a specific built-in automation.', 'searchjet-instant-search'); ?></p>
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
                <?php submit_button(); ?>
            </form>

            <hr />
            <h2><?php esc_html_e('Connection Test', 'searchjet-instant-search'); ?></h2>
            <p><button class="button button-secondary" id="searchjet-automation-test"><?php esc_html_e('Send test event', 'searchjet-instant-search'); ?></button></p>

            <script>
            (function(){
                const btn = document.getElementById('searchjet-automation-test');
                if(!btn) return;
                function toggleProviderRows(){
                    const val = document.querySelector('input[name="searchjet_webhook_provider"]:checked')?.value || 'custom';
                    document.querySelectorAll('.sj-provider').forEach(el => el.style.display = 'none');
                    const rows = document.querySelectorAll('.sj-provider-' + val);
                    rows.forEach(el => el.style.display = 'table-row');
                }
                document.querySelectorAll('input[name="searchjet_webhook_provider"]').forEach(r => r.addEventListener('change', toggleProviderRows));
                toggleProviderRows();
                btn.addEventListener('click', function(e){
                    e.preventDefault();
                    btn.disabled = true;
                    const txt = btn.textContent;
                    btn.textContent = '...';
                    jQuery.post(ajaxurl, {
                        action: 'searchjet_automation_test_webhook',
                        _ajax_nonce: SearchJetAutomations.nonce
                    }).done(function(resp){
                        alert(resp && resp.success ? ('OK ' + (resp.data && resp.data.code ? resp.data.code : '')) : (resp.data && resp.data.message ? resp.data.message : 'Error'));
                    }).always(function(){ btn.disabled = false; btn.textContent = txt; });
                });
            })();
            </script>
        </div>
        <?php
    }
}