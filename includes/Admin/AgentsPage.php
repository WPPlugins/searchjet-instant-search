<?php
namespace SearchJet\Admin;

use SearchJet\AI\AgentRegistry;

class AgentsPage
{
    public static function init(): void
    {
        add_action('admin_init', [self::class, 'registerSettings']);
    }

    public static function registerSettings(): void
    {
        register_setting('searchjet_agents', 'searchjet_agents_enabled', [
            'type'              => 'boolean',
            'sanitize_callback' => 'absint',
            'default'           => 0,
        ]);

        // Which agents are enabled (per‑agent toggles)
        register_setting('searchjet_agents', 'searchjet_agents_enabled_ids', [
            'type'              => 'array',
            'sanitize_callback' => function ($value) {
                if (!is_array($value)) { return []; }
                $out = [];
                foreach ($value as $k) {
                    $out[] = sanitize_key((string) $k);
                }
                // de-duplicate
                return array_values(array_unique($out));
            },
            'default'           => [],
        ]);

        register_setting('searchjet_agents', 'searchjet_agents_notes', [
            'type'              => 'string',
            'sanitize_callback' => 'sanitize_textarea_field',
            'default'           => '',
        ]);
    }

    public static function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(__('You do not have sufficient permissions to access this page.', 'searchjet-instant-search'));
        }

        $enabled = (int) get_option('searchjet_agents_enabled', 0);
        $notes   = (string) get_option('searchjet_agents_notes', '');
        $tab     = isset($_GET['tab']) ? sanitize_key((string) $_GET['tab']) : 'overview';

        // Helpers
        $page_url = admin_url('admin.php?page=searchjet-agents');
        $nav = function (string $key) use ($page_url) {
            return esc_url(add_query_arg(['tab' => $key], $page_url));
        };

        // Data for Agents tab
        $agents  = AgentRegistry::all();
        // Option-driven enabled list; if empty and registry exposes enabledIds(), use that as a fallback.
        $enabledIds = (array) get_option('searchjet_agents_enabled_ids', []);
        if (empty($enabledIds) && method_exists(AgentRegistry::class, 'enabledIds')) {
            $enabledIds = (array) AgentRegistry::enabledIds();
        }
        $restUrl = esc_url_raw( rest_url('searchjet/v1/ai/dispatch') );
        $restNonce = wp_create_nonce('wp_rest');

        ?>
        <div class="wrap">
            <h1><?php echo esc_html__('SearchJet — AI Agents (Preview)', 'searchjet-instant-search'); ?></h1>
            <h2 class="nav-tab-wrapper" style="margin-top:10px;">
                <a href="<?php echo $nav('overview'); ?>" class="nav-tab <?php echo $tab === 'overview' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('Overview', 'searchjet-instant-search'); ?></a>
                <a href="<?php echo $nav('agents'); ?>" class="nav-tab <?php echo $tab === 'agents' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('Agents', 'searchjet-instant-search'); ?></a>
                <a href="<?php echo $nav('settings'); ?>" class="nav-tab <?php echo $tab === 'settings' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('Settings', 'searchjet-instant-search'); ?></a>
                <a href="<?php echo $nav('debug'); ?>" class="nav-tab <?php echo $tab === 'debug' ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('Debug', 'searchjet-instant-search'); ?></a>
            </h2>

            <?php if ($tab === 'overview') : ?>
                <div class="card" style="max-width:840px;">
                    <p class="description">
                        <?php esc_html_e('Agents will watch your search analytics and index state to suggest improvements (synonyms, filters, content gaps) and optionally trigger automations you approve. This is a preview UI — no external calls are made unless you enable them in Automations/Webhooks.', 'searchjet-instant-search'); ?>
                    </p>
                    <p>
                        <a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=searchjet-automations')); ?>"><?php esc_html_e('Open Automations', 'searchjet-instant-search'); ?></a>
                        <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=searchjet-analytics')); ?>" style="margin-left:6px;"><?php esc_html_e('View Analytics', 'searchjet-instant-search'); ?></a>
                    </p>
                    <?php if (!$enabled): ?>
                        <div class="notice notice-warning" style="margin:1em 0;">
                            <p><?php esc_html_e('Agents are currently disabled. Enable them in the Settings tab below.', 'searchjet-instant-search'); ?></p>
                        </div>
                    <?php else: ?>
                        <div class="notice notice-info" style="margin:1em 0;">
                            <p><?php esc_html_e('Agents are enabled. They will prepare suggestions based on search activity once available.', 'searchjet-instant-search'); ?></p>
                        </div>
                    <?php endif; ?>
                </div>

            <?php elseif ($tab === 'agents') : ?>
                <div class="card" style="max-width:980px;">
                    <h2><?php esc_html_e('Available Agents', 'searchjet-instant-search'); ?></h2>
                    <p class="description"><?php esc_html_e('These local agents run inside WordPress (no external AI). Use Automations to connect to external workflows if needed.', 'searchjet-instant-search'); ?></p>

                    <form action="options.php" method="post" style="margin-top:8px;">
                        <?php settings_fields('searchjet_agents'); ?>
                        <table class="widefat striped">
                            <thead>
                                <tr>
                                    <th style="width:48px;">ID</th>
                                    <th><?php esc_html_e('Name', 'searchjet-instant-search'); ?></th>
                                    <th><?php esc_html_e('Description', 'searchjet-instant-search'); ?></th>
                                    <th style="width:160px; text-align:center;"><?php esc_html_e('Enabled', 'searchjet-instant-search'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if (empty($agents)) : ?>
                                <tr><td colspan="4"><?php esc_html_e('No agents registered.', 'searchjet-instant-search'); ?></td></tr>
                            <?php else: ?>
                                <?php foreach ($agents as $id => $a): ?>
                                    <tr>
                                        <td><code><?php echo esc_html($id); ?></code></td>
                                        <td><strong><?php echo esc_html($a['name'] ?? $id); ?></strong></td>
                                        <td><?php echo esc_html($a['description'] ?? ''); ?></td>
                                        <td style="text-align:center;">
                                            <label>
                                                <input type="checkbox" name="searchjet_agents_enabled_ids[]" value="<?php echo esc_attr($id); ?>" <?php checked(in_array($id, (array)$enabledIds, true)); ?> />
                                                <?php esc_html_e('Enable', 'searchjet-instant-search'); ?>
                                            </label>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            </tbody>
                        </table>
                        <p style="margin-top:10px;">
                            <?php submit_button(__('Save Enabled Agents', 'searchjet-instant-search'), 'primary', 'submit', false); ?>
                        </p>
                    </form>

                    <h3 style="margin-top:20px;">
                        <?php esc_html_e('Quick Tester', 'searchjet-instant-search'); ?>
                    </h3>
                    <p class="description"><?php esc_html_e('Select an agent and send a small JSON payload to test its output. Only enabled agents will execute.', 'searchjet-instant-search'); ?></p>

                    <div id="searchjet-agent-tester" style="max-width:820px;">
                        <div style="display:flex; gap:8px; align-items:center; margin-bottom:8px;">
                            <select id="sj-agent-id">
                                <?php foreach ($agents as $id => $a): ?>
                                    <option value="<?php echo esc_attr($id); ?>" <?php selected(in_array($id, (array)$enabledIds, true)); ?>><?php echo esc_html($a['name'] ?? $id); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button class="button" id="sj-agent-run"><?php esc_html_e('Run', 'searchjet-instant-search'); ?></button>
                        </div>
                        <textarea id="sj-agent-payload" rows="4" style="width:100%;" placeholder='{"text":"Paste text here"}'></textarea>
                        <pre id="sj-agent-result" style="background:#f6f7f7; padding:12px; margin-top:8px; overflow:auto;"></pre>
                    </div>

                    <script>
                    (function(){
                        const runBtn = document.getElementById('sj-agent-run');
                        const sel    = document.getElementById('sj-agent-id');
                        const ta     = document.getElementById('sj-agent-payload');
                        const out    = document.getElementById('sj-agent-result');
                        const nonce  = <?php echo wp_json_encode($restNonce); ?>;
                        const url    = <?php echo wp_json_encode($restUrl); ?>;

                        function parseJSONSafe(txt){
                            try { return txt ? JSON.parse(txt) : {}; } catch(e){ return {}; }
                        }
                        function show(obj){ out.textContent = JSON.stringify(obj, null, 2); }

                        runBtn.addEventListener('click', function(e){
                            e.preventDefault();
                            const action  = sel.value;
                            const payload = parseJSONSafe(ta.value);
                            fetch(url, {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-WP-Nonce': nonce
                                },
                                body: JSON.stringify({ action, payload })
                            })
                            .then(r => r.json().catch(() => ({})))
                            .then(show)
                            .catch(err => show({ ok:false, error: String(err) }));
                        });
                    })();
                    </script>
                </div>

            <?php elseif ($tab === 'settings') : ?>
                <form action="options.php" method="post" style="max-width:900px;">
                    <?php settings_fields('searchjet_agents'); ?>
                    <table class="form-table" role="presentation">
                        <tbody>
                            <tr>
                                <th scope="row"><?php esc_html_e('Enable AI Agents (Preview)', 'searchjet-instant-search'); ?></th>
                                <td>
                                    <label>
                                        <input type="checkbox" name="searchjet_agents_enabled" value="1" <?php checked($enabled, 1); ?> />
                                        <?php esc_html_e('Turn on agent framework (no external calls until configured).', 'searchjet-instant-search'); ?>
                                    </label>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><label for="searchjet_agents_notes"><?php esc_html_e('Notes', 'searchjet-instant-search'); ?></label></th>
                                <td>
                                    <textarea id="searchjet_agents_notes" name="searchjet_agents_notes" rows="5" class="large-text" placeholder="<?php echo esc_attr__('e.g., Suggest synonyms for product search; avoid auto-changes on weekends', 'searchjet-instant-search'); ?>"><?php echo esc_textarea($notes); ?></textarea>
                                    <p class="description"><?php esc_html_e('Internal notes about how you want agents to behave for this site.', 'searchjet-instant-search'); ?></p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <?php submit_button(); ?>
                </form>
            <?php else : /* debug */ ?>
                <div class="card" style="max-width:900px;">
                    <h2><?php esc_html_e('Environment', 'searchjet-instant-search'); ?></h2>
                    <table class="widefat striped" style="margin-top:10px;">
                        <tbody>
                            <tr><td><?php esc_html_e('Site URL', 'searchjet-instant-search'); ?></td><td><?php echo esc_html(home_url('/')); ?></td></tr>
                            <tr><td><?php esc_html_e('WP Version', 'searchjet-instant-search'); ?></td><td><?php echo esc_html(get_bloginfo('version')); ?></td></tr>
                            <tr><td><?php esc_html_e('PHP Version', 'searchjet-instant-search'); ?></td><td><?php echo esc_html(PHP_VERSION); ?></td></tr>
                            <tr><td><?php esc_html_e('Agents Enabled', 'searchjet-instant-search'); ?></td><td><?php echo $enabled ? esc_html__('Yes', 'searchjet-instant-search') : esc_html__('No', 'searchjet-instant-search'); ?></td></tr>
                            <tr><td><?php esc_html_e('Automations Enabled', 'searchjet-instant-search'); ?></td><td><?php echo get_option('searchjet_automations_enabled') ? esc_html__('Yes', 'searchjet-instant-search') : esc_html__('No', 'searchjet-instant-search'); ?></td></tr>
                        </tbody>
                    </table>
                    <p style="margin-top:10px;">
                        <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=searchjet-automations')); ?>"><?php esc_html_e('Go to Automations', 'searchjet-instant-search'); ?></a>
                    </p>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
}