<?php
/**
 * SearchJet Index Settings Page
 *
 * Allows users to configure index settings directly from WordPress admin,
 * including searchable/filterable attributes, ranking rules, and sorting options.
 */

namespace SearchJet\Admin;

use SearchJet\API\SearchJetRemoteClient;
use SearchJet\Services\TaskStatusTracker;

class IndexSettingsPage {

    const MENU_SLUG = 'searchjet-index-settings';

    public static function init() {
        add_action('admin_menu', [self::class, 'register_menu']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_scripts']);
        add_action('wp_ajax_searchjet_load_index_settings', [self::class, 'ajax_load_settings']);
        add_action('wp_ajax_searchjet_save_index_settings', [self::class, 'ajax_save_settings']);
        add_action('wp_ajax_searchjet_load_index_stats', [self::class, 'ajax_load_stats']);
    }

    public static function register_menu() {
        add_submenu_page(
            'searchjet-instant-search',
            __('Index Settings', 'searchjet-instant-search'),
            __('Index Settings', 'searchjet-instant-search'),
            'manage_options',
            self::MENU_SLUG,
            [self::class, 'render_page']
        );
    }

    public static function enqueue_scripts($hook) {
        if ($hook !== 'searchjet_page_' . self::MENU_SLUG) {
            return;
        }

        wp_enqueue_style(
            'searchjet-admin-tailwind',
            SEARCHJET_PLUGIN_URL . 'assets/css/admin-tailwind.css',
            [],
            '1.0.0'
        );

        wp_enqueue_style(
            'searchjet-index-settings',
            SEARCHJET_PLUGIN_URL . 'assets/css/index-settings.css',
            [],
            SEARCHJET_VERSION
        );

        wp_enqueue_script(
            'searchjet-index-settings',
            SEARCHJET_PLUGIN_URL . 'assets/js/admin-index-settings.js',
            ['jquery'],
            SEARCHJET_VERSION,
            true
        );

        wp_localize_script('searchjet-index-settings', 'searchjetIndexSettings', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('searchjet_index_settings_nonce'),
            'strings' => [
                'saving' => __('Saving...', 'searchjet-instant-search'),
                'saved' => __('Settings saved!', 'searchjet-instant-search'),
                'error' => __('Failed to save settings', 'searchjet-instant-search'),
                'loading' => __('Loading settings...', 'searchjet-instant-search'),
            ],
        ]);
    }
    
    public static function render_page() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'searchjet-instant-search'));
        }

        $api_key = get_option('searchjet_hosted_api_key', '');
        if (empty($api_key)) {
            ?>
            <div class="sj-settings-wrapper">
                <div class="sj-header-wrapper">
                    <div class="sj-header-bg"></div>
                    <div class="sj-header-content">
                        <h1 class="sj-header-title"><?php _e('Index Settings', 'searchjet-instant-search'); ?></h1>
                        <p class="sj-header-description"><?php _e('Configure search index attributes and ranking rules', 'searchjet-instant-search'); ?></p>
                    </div>
                </div>
                <div class="sj-main-container">
                    <div class="sj-card sj-card-warning">
                        <div class="sj-card-body sj-text-center">
                            <div class="sj-warning-icon">
                                <svg width="32" height="32" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/></svg>
                            </div>
                            <h3><?php _e('API Key Required', 'searchjet-instant-search'); ?></h3>
                            <p><?php _e('Please configure your SearchJet API key in the main settings to access index configuration.', 'searchjet-instant-search'); ?></p>
                            <a href="<?php echo admin_url('admin.php?page=searchjet'); ?>" class="sj-btn-primary">
                                <?php _e('Go to Settings', 'searchjet-instant-search'); ?>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            <?php
            return;
        }

        ?>
        <div class="sj-settings-wrapper">
            <div class="sj-header-wrapper">
                <div class="sj-header-bg"></div>
                <div class="sj-header-glow"></div>
                <div class="sj-header-content">
                    <div class="sj-badge-wrapper">
                        <span class="sj-badge-icon">
                            <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        </span>
                        <span class="sj-badge-text"><?php _e('Configuration', 'searchjet-instant-search'); ?></span>
                    </div>
                    <h1 class="sj-header-title"><?php _e('Index Settings', 'searchjet-instant-search'); ?></h1>
                    <p class="sj-header-description"><?php _e('Configure searchable attributes, filters, and ranking rules for your search index.', 'searchjet-instant-search'); ?></p>
                </div>
            </div>

            <div class="sj-main-container">
                <div class="sj-content-grid">
                    <div class="sj-main-column">
                        <div class="sj-card">
                            <div class="sj-card-header">
                                <div class="sj-card-icon sj-icon-blue">
                                    <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4m0 5c0 2.21-3.582 4-8 4s-8-1.79-8-4"/></svg>
                                </div>
                                <div class="sj-card-title-group">
                                    <h3><?php _e('Index Configuration', 'searchjet-instant-search'); ?></h3>
                                    <p><?php _e('Define how your content is searched and displayed', 'searchjet-instant-search'); ?></p>
                                </div>
                            </div>
                            
                            <form id="searchjet-index-settings-form" class="sj-card-body">
                                <?php wp_nonce_field('searchjet_index_settings_nonce', 'searchjet_nonce'); ?>

                                <div id="searchjet-form-loading" class="sj-loading-state">
                                    <div class="sj-spinner"></div>
                                    <p><?php _e('Loading index settings...', 'searchjet-instant-search'); ?></p>
                                </div>

                                <div id="searchjet-form-content" class="sj-form-sections hidden">
                                    <div class="sj-form-section">
                                        <div class="sj-section-header">
                                            <div>
                                                <h4><?php _e('Searchable Attributes', 'searchjet-instant-search'); ?></h4>
                                                <p><?php _e('Fields used for text search. Order matters - top fields have higher priority.', 'searchjet-instant-search'); ?></p>
                                            </div>
                                            <button type="button" class="sj-btn-add" data-type="searchable">
                                                <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                                                <?php _e('Add', 'searchjet-instant-search'); ?>
                                            </button>
                                        </div>
                                        <div id="searchjet-searchable-attributes" class="sj-tags-container"></div>
                                    </div>

                                    <div class="sj-form-section">
                                        <div class="sj-section-header">
                                            <div>
                                                <h4><?php _e('Filterable Attributes', 'searchjet-instant-search'); ?></h4>
                                                <p><?php _e('Fields available for filtering and faceted search.', 'searchjet-instant-search'); ?></p>
                                            </div>
                                            <button type="button" class="sj-btn-add" data-type="filterable">
                                                <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                                                <?php _e('Add', 'searchjet-instant-search'); ?>
                                            </button>
                                        </div>
                                        <div id="searchjet-filterable-attributes" class="sj-tags-container"></div>
                                    </div>

                                    <div class="sj-form-section">
                                        <div class="sj-section-header">
                                            <div>
                                                <h4><?php _e('Sortable Attributes', 'searchjet-instant-search'); ?></h4>
                                                <p><?php _e('Fields that can be used to sort search results.', 'searchjet-instant-search'); ?></p>
                                            </div>
                                            <button type="button" class="sj-btn-add" data-type="sortable">
                                                <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                                                <?php _e('Add', 'searchjet-instant-search'); ?>
                                            </button>
                                        </div>
                                        <div id="searchjet-sortable-attributes" class="sj-tags-container"></div>
                                    </div>

                                    <div class="sj-form-section sj-section-highlight">
                                        <div class="sj-section-header">
                                            <div>
                                                <h4><?php _e('Ranking Rules', 'searchjet-instant-search'); ?></h4>
                                                <p><?php _e('Define the importance order for search result ranking.', 'searchjet-instant-search'); ?></p>
                                            </div>
                                        </div>
                                        <textarea
                                            id="searchjet-ranking-rules"
                                            name="ranking_rules"
                                            rows="2"
                                            placeholder="words, typo, proximity, attribute, sort, exactness"
                                            class="sj-textarea"
                                        ></textarea>
                                        <p class="sj-help-text"><?php _e('Comma-separated list: words, typo, proximity, attribute, sort, exactness', 'searchjet-instant-search'); ?></p>
                                    </div>

                                    <div class="sj-form-actions">
                                        <span id="last-saved" class="sj-save-status"></span>
                                        <button type="submit" class="sj-btn-primary">
                                            <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                            <?php _e('Save Changes', 'searchjet-instant-search'); ?>
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    <div class="sj-sidebar">
                        <div class="sj-card">
                            <div class="sj-card-header sj-header-compact">
                                <div class="sj-card-icon sj-icon-green">
                                    <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                                </div>
                                <div class="sj-card-title-group">
                                    <h3><?php _e('Index Stats', 'searchjet-instant-search'); ?></h3>
                                </div>
                            </div>
                            <div class="sj-card-body">
                                <div id="searchjet-stats-loading" class="sj-stats-loading">
                                    <div class="sj-mini-spinner"></div>
                                    <span><?php _e('Loading...', 'searchjet-instant-search'); ?></span>
                                </div>
                                <div id="searchjet-stats-content" class="sj-stats-grid hidden">
                                    <div class="sj-stat-item">
                                        <span class="sj-stat-label"><?php _e('Documents', 'searchjet-instant-search'); ?></span>
                                        <span class="sj-stat-value" id="stat-documents">-</span>
                                    </div>
                                    <div class="sj-stat-item">
                                        <span class="sj-stat-label"><?php _e('Indexing', 'searchjet-instant-search'); ?></span>
                                        <span class="sj-stat-value" id="stat-indexing">-</span>
                                    </div>
                                    <div class="sj-stat-item">
                                        <span class="sj-stat-label"><?php _e('Queue', 'searchjet-instant-search'); ?></span>
                                        <span class="sj-stat-value" id="stat-pending">-</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="sj-card sj-card-tip">
                            <div class="sj-card-body sj-body-dark">
                                <div class="sj-tip-icon">
                                    <svg width="24" height="24" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                </div>
                                <h4><?php _e('Tip', 'searchjet-instant-search'); ?></h4>
                                <p><?php _e('Searchable attributes are weighted by order. Place the most important fields at the top for better search results.', 'searchjet-instant-search'); ?></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    public static function ajax_load_settings() {
        check_ajax_referer('searchjet_index_settings_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'searchjet-instant-search'));
        }

        $settings = SearchJetRemoteClient::getIndexSettings();

        if (!$settings) {
            wp_send_json_error(__('Failed to load index settings', 'searchjet-instant-search'));
        }

        // Always include 'language' in filterable attributes for WPML/Polylang support.
        if ( isset( $settings['filterableAttributes'] ) && is_array( $settings['filterableAttributes'] ) ) {
            if ( ! in_array( 'language', $settings['filterableAttributes'], true ) ) {
                $settings['filterableAttributes'][] = 'language';
            }
        }

        wp_send_json_success($settings);
    }

    public static function ajax_save_settings() {
        check_ajax_referer('searchjet_index_settings_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'searchjet-instant-search'));
        }

        $settings = [];

        if (isset($_POST['searchableAttributes'])) {
            $attrs = json_decode(stripslashes($_POST['searchableAttributes']), true);
            if (is_array($attrs)) {
                $settings['searchableAttributes'] = array_filter(array_map('sanitize_text_field', $attrs));
            }
        }

        if (isset($_POST['filterableAttributes'])) {
            $attrs = json_decode(stripslashes($_POST['filterableAttributes']), true);
            if (is_array($attrs)) {
                $settings['filterableAttributes'] = array_filter(array_map('sanitize_text_field', $attrs));
                // Always include 'language' for WPML/Polylang support.
                if ( ! in_array( 'language', $settings['filterableAttributes'], true ) ) {
                    $settings['filterableAttributes'][] = 'language';
                }
            }
        }

        if (isset($_POST['sortableAttributes'])) {
            $attrs = json_decode(stripslashes($_POST['sortableAttributes']), true);
            if (is_array($attrs)) {
                $settings['sortableAttributes'] = array_filter(array_map('sanitize_text_field', $attrs));
            }
        }

        if (isset($_POST['displayedAttributes'])) {
            $attrs = json_decode(stripslashes($_POST['displayedAttributes']), true);
            if (is_array($attrs)) {
                $settings['displayedAttributes'] = array_filter(array_map('sanitize_text_field', $attrs));
            }
        }

        if (isset($_POST['rankingRules'])) {
            $rules = sanitize_text_field($_POST['rankingRules']);
            if (!empty($rules)) {
                $parsed_rules = array_filter(array_map('trim', explode(',', $rules)));
                if (!empty($parsed_rules)) {
                    $settings['rankingRules'] = array_values($parsed_rules);
                }
            }
        }

        if (empty($settings)) {
            wp_send_json_error(__('No settings to save', 'searchjet-instant-search'));
        }

        $result = SearchJetRemoteClient::updateIndexSettings($settings);

        if (!$result) {
            wp_send_json_error(__('Failed to update index settings', 'searchjet-instant-search'));
        }

        $task_uid = $result['taskUid'] ?? ('settings-' . time() . '-' . wp_generate_uuid4());
        TaskStatusTracker::recordTask($task_uid, 'settings', [
            'settings_changed' => array_keys($settings),
        ]);

        wp_send_json_success([
            'message' => __('Index settings updated successfully!', 'searchjet-instant-search'),
            'taskUid' => $task_uid,
        ]);
    }

    public static function ajax_load_stats() {
        check_ajax_referer('searchjet_index_settings_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions', 'searchjet-instant-search'));
        }

        $stats = SearchJetRemoteClient::fetchDocumentCount();
        $statsData = [
            'numberOfDocuments' => $stats ?? 0,
            'isIndexing' => false,
            'pendingTasks' => 0,
        ];

        wp_send_json_success($statsData);
    }
}
