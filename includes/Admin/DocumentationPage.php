<?php
namespace SearchJet\Admin;

class DocumentationPage {
    
    public static function init() {
        add_action('admin_menu', [self::class, 'registerMenu']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueueAssets']);
    }

    public static function registerMenu() {
        add_submenu_page(
            'searchjet',
            __('Documentation', 'searchjet-instant-search'),
            __('Documentation', 'searchjet-instant-search'),
            'manage_options',
            'searchjet-docs',
            [self::class, 'render']
        );
    }

    public static function enqueueAssets($hook) {
        if ($hook !== 'searchjet_page_searchjet-docs') return;
        wp_enqueue_style(
            'searchjet-admin-tailwind',
            SEARCHJET_PLUGIN_URL . 'assets/css/admin-tailwind.css',
            [],
            '1.0.0'
        );
        
        wp_enqueue_style(
            'searchjet-docs',
            SEARCHJET_PLUGIN_URL . 'assets/css/admin-style-enhanced.css',
            [],
            '1.0.0'
        );

        wp_enqueue_script(
            'searchjet-docs',
            SEARCHJET_PLUGIN_URL . 'assets/js/admin-enhanced.js',
            ['jquery'],
            '1.0.0',
            true
        );
    }

    public static function render() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'searchjet-instant-search'));
        }

        $plugin_version = defined('SEARCHJET_VERSION') ? SEARCHJET_VERSION : '1.7.0';
        ?>
        <div class="searchjet-admin-wrap">
            <div class="searchjet-docs-hub">
                <!-- Hero -->
                <div class="searchjet-docs-hero">
                    <h1><?php _e('SearchJet Documentation', 'searchjet-instant-search'); ?></h1>
                    <p><?php _e('Everything you need to set up, configure, and optimize SearchJet for your WordPress site.', 'searchjet-instant-search'); ?></p>
                    <div class="searchjet-docs-hero-links">
                        <a href="https://searchjetengine.com/docs/guides/get-started/quick-start-guide/" target="_blank" class="searchjet-docs-hero-btn primary">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><polyline points="13 2 13 9 20 9"/></svg>
                            <?php _e('Quick Start Guide', 'searchjet-instant-search'); ?>
                        </a>
                        <a href="https://searchjetengine.com/docs" target="_blank" class="searchjet-docs-hero-btn secondary">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                            <?php _e('Online Documentation', 'searchjet-instant-search'); ?>
                        </a>
                    </div>
                </div>

                <!-- Quick Links Cards -->
                <div class="searchjet-docs-cards">
                    <a href="https://searchjetengine.com/docs/guides/get-started/quick-start-guide/" target="_blank" class="searchjet-docs-card">
                        <div class="searchjet-docs-card-icon">🚀</div>
                        <h3><?php _e('Quick Start', 'searchjet-instant-search'); ?></h3>
                        <p><?php _e('Get up and running in minutes. Install, connect, and start searching.', 'searchjet-instant-search'); ?></p>
                    </a>
                    <a href="https://searchjetengine.com/docs/guides/get-started/admin-panel-guide/" target="_blank" class="searchjet-docs-card">
                        <div class="searchjet-docs-card-icon">⚙️</div>
                        <h3><?php _e('Admin Panel Guide', 'searchjet-instant-search'); ?></h3>
                        <p><?php _e('Learn how to configure settings, manage exclusions, and customize your search.', 'searchjet-instant-search'); ?></p>
                    </a>
                    <a href="https://searchjetengine.com/docs/guides/features/searchjet-connect/" target="_blank" class="searchjet-docs-card">
                        <div class="searchjet-docs-card-icon">🔗</div>
                        <h3><?php _e('SearchJet Connect', 'searchjet-instant-search'); ?></h3>
                        <p><?php _e('Connect multiple sites to a single SearchJet account for unified management.', 'searchjet-instant-search'); ?></p>
                    </a>
                    <a href="https://searchjetengine.com/docs/guides/features/ai-agents/" target="_blank" class="searchjet-docs-card">
                        <div class="searchjet-docs-card-icon">🤖</div>
                        <h3><?php _e('AI Agents', 'searchjet-instant-search'); ?></h3>
                        <p><?php _e('Create intelligent automation agents to optimize your search experience.', 'searchjet-instant-search'); ?></p>
                    </a>
                    <a href="https://searchjetengine.com/docs/guides/features/roadmap/" target="_blank" class="searchjet-docs-card">
                        <div class="searchjet-docs-card-icon">🗺️</div>
                        <h3><?php _e('Roadmap', 'searchjet-instant-search'); ?></h3>
                        <p><?php _e('See what features are coming and vote on what matters most to you.', 'searchjet-instant-search'); ?></p>
                    </a>
                    <a href="https://searchjetengine.com/docs/guides/troubleshooting/common-issues/" target="_blank" class="searchjet-docs-card">
                        <div class="searchjet-docs-card-icon">🔧</div>
                        <h3><?php _e('Troubleshooting', 'searchjet-instant-search'); ?></h3>
                        <p><?php _e('Solutions to common issues and answers to frequently asked questions.', 'searchjet-instant-search'); ?></p>
                    </a>
                </div>

                <!-- Sentient AI Cross-Promotion -->
                <div class="searchjet-docs-promo" style="background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%); border: 1px solid #bbf7d0; border-radius: 16px; padding: 32px; margin-bottom: 32px;">
                    <div style="display: flex; align-items: flex-start; gap: 24px; flex-wrap: wrap;">
                        <div style="flex: 1; min-width: 300px;">
                            <div style="display: inline-flex; align-items: center; gap: 8px; background: #16a34a; color: white; padding: 4px 12px; border-radius: 20px; font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 16px;">
                                <span>Recommended</span>
                            </div>
                            <h3 style="font-size: 20px; font-weight: 700; color: #166534; margin: 0 0 12px;">Add AI Chat to Your Site</h3>
                            <p style="font-size: 15px; color: #15803d; margin: 0 0 16px; line-height: 1.6;">
                                Looking for an AI chatbot? <strong>Sentient AI</strong> combines AI-powered conversations with semantic search, WooCommerce support, and WordPress Autopilot — all from your WordPress dashboard.
                            </p>
                            <ul style="font-size: 14px; color: #166534; margin: 0 0 20px; padding-left: 20px; line-height: 1.8;">
                                <li>Multi-provider AI (OpenAI, Claude, Gemini)</li>
                                <li>Semantic vector search with Local Brain</li>
                                <li>Browser-based FAQ matching (zero API cost)</li>
                                <li>WooCommerce product lookup & order status</li>
                            </ul>
                            <a href="https://wordpress.org/plugins/sentient-ai/" target="_blank" class="searchjet-btn searchjet-btn-primary" style="background: #16a34a; border-color: #16a34a;">
                                <?php _e('Get Sentient AI Free', 'searchjet-instant-search'); ?> →
                            </a>
                        </div>
                        <div style="flex-shrink: 0; text-align: center;">
                            <div style="width: 80px; height: 80px; background: linear-gradient(135deg, #16a34a, #22c55e); border-radius: 16px; display: flex; align-items: center; justify-content: center; font-size: 40px; margin: 0 auto;">🧠</div>
                        </div>
                    </div>
                </div>

                <!-- Version Info -->
                <div class="searchjet-docs-version">
                    <h3><?php _e('Plugin Information', 'searchjet-instant-search'); ?></h3>
                    <div class="searchjet-docs-version-badge">v<?php echo esc_html($plugin_version); ?></div>
                    <div class="searchjet-docs-version-changelog">
                        <strong><?php _e("What's New:", 'searchjet-instant-search'); ?></strong>
                        <ul>
                            <li><?php _e('AI-powered typo correction and semantic search', 'searchjet-instant-search'); ?></li>
                            <li><?php _e('Real-time indexing with instant updates', 'searchjet-instant-search'); ?></li>
                            <li><?php _e('WooCommerce product search with rich results', 'searchjet-instant-search'); ?></li>
                            <li><?php _e('Customizable search UI with theme integration', 'searchjet-instant-search'); ?></li>
                            <li><?php _e('Advanced analytics dashboard', 'searchjet-instant-search'); ?></li>
                        </ul>
                    </div>
                    <div style="margin-top:16px;">
                        <a href="https://searchjetengine.com/pricing" target="_blank" class="searchjet-btn searchjet-btn-primary"><?php _e('View Plans & Pricing', 'searchjet-instant-search'); ?> →</a>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
}
