<?php
namespace SearchJet\Admin;

class SearchUIPage {

    const SETTINGS_GROUP = 'searchjet_search_ui';

    public static function init(): void {
        add_action('admin_enqueue_scripts', [self::class, 'enqueueAssets']);
        add_action('admin_init', [self::class, 'registerSettings']);
        add_action('admin_notices', [self::class, 'renderSemanticNotice']);
        add_action('admin_post_searchjet_dismiss_semantic_notice', [self::class, 'dismissSemanticNotice']);
    }

    /**
     * Since 2.2.3: tell owners on Pro and higher that semantic search is in their plan (it is off by default).
     * Only on SearchJet's own admin pages, only while it is off, and gone for good once dismissed (per user).
     */
    public static function renderSemanticNotice(): void {
        if (!current_user_can('manage_options')) return;
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || strpos((string) $screen->id, 'searchjet') === false || strpos((string) $screen->id, 'searchjet-search-ui') !== false) return;
        $info = get_option('searchjet_client_info', []);
        $plan = is_array($info) && isset($info['plan']) ? $info['plan'] : 'free';
        if (!\SearchJet\Services\PlanManager::plan_has_semantic_search($plan) || get_option('searchjet_semantic_enabled', 0)) return;
        if (get_user_meta(get_current_user_id(), 'searchjet_semantic_notice_dismissed', true)) return;

        $settings = admin_url('admin.php?page=searchjet-search-ui#searchjet-semantic-settings');
        $dismiss  = wp_nonce_url(admin_url('admin-post.php?action=searchjet_dismiss_semantic_notice'), 'searchjet_dismiss_semantic_notice');
        echo '<div class="notice notice-info searchjet-semantic-notice"><p><strong>'
            . esc_html__('New: semantic search is included in your plan.', 'searchjet-instant-search') . '</strong> '
            . esc_html__('It finds products by what shoppers mean, not only by the exact words they type ("warm coat for winter" can also find a "Down Puffer Jacket"). It is off until you turn it on.', 'searchjet-instant-search')
            . ' <a href="' . esc_url($settings) . '">' . esc_html__('Turn it on in Search UI', 'searchjet-instant-search') . '</a>'
            . ' <a href="' . esc_url($dismiss) . '" style="margin-left:8px;">' . esc_html__('Dismiss', 'searchjet-instant-search') . '</a></p></div>';
    }

    public static function dismissSemanticNotice(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'searchjet-instant-search'));
        }
        check_admin_referer('searchjet_dismiss_semantic_notice');
        update_user_meta(get_current_user_id(), 'searchjet_semantic_notice_dismissed', 1);
        wp_safe_redirect(wp_get_referer() ? wp_get_referer() : admin_url('admin.php?page=searchjet'));
        exit;
    }

    /**
     * Register the Search UI options under a dedicated option group.
     *
     * Each form must use its own settings group containing exactly the options
     * it posts. On modern WordPress, options.php calls update_option() with a
     * null value for every whitelisted option missing from the POST, so sharing
     * the core `searchjet_settings` group here would wipe unrelated settings
     * (including the API key).
     */
    public static function registerSettings(): void {
        $settings = [
            'searchjet_theme'              => ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field'],
            'searchjet_primary_color'      => ['type' => 'string', 'sanitize_callback' => 'sanitize_hex_color'],
            'searchjet_max_results'        => ['type' => 'integer', 'sanitize_callback' => 'absint'],
            'searchjet_show_thumbnails'    => ['type' => 'boolean', 'sanitize_callback' => 'absint'],
            'searchjet_show_prices'        => ['type' => 'boolean', 'sanitize_callback' => 'absint'],
            'searchjet_show_categories'    => ['type' => 'boolean', 'sanitize_callback' => 'absint'],
            'searchjet_show_excerpts'      => ['type' => 'boolean', 'sanitize_callback' => 'absint'],
            'searchjet_show_rating'        => ['type' => 'boolean', 'sanitize_callback' => 'absint'],
            'searchjet_show_stock'         => ['type' => 'boolean', 'sanitize_callback' => 'absint'],
            // Since 2.6.0: marking the typed words in results, and how many letters start a search.
            'searchjet_highlight_terms'    => ['type' => 'boolean', 'sanitize_callback' => 'absint', 'default' => 1],
            'searchjet_highlight_style'    => ['type' => 'string', 'sanitize_callback' => [self::class, 'clean_highlight_style'], 'default' => 'background'],
            'searchjet_min_chars'          => ['type' => 'integer', 'sanitize_callback' => [self::class, 'clean_min_chars'], 'default' => 2],
            // Since 2.9.0: matching categories, brands and tags above the results; recent searches on an empty box.
            'searchjet_suggest_terms'      => ['type' => 'boolean', 'sanitize_callback' => [self::class, 'clean_suggest_terms'], 'default' => 1],
            'searchjet_recent_searches'    => ['type' => 'boolean', 'sanitize_callback' => 'absint', 'default' => 1],
            // Since 2.8.0: full-screen search on phones.
            'searchjet_mobile_overlay'     => ['type' => 'boolean', 'sanitize_callback' => 'absint', 'default' => 1],
            'searchjet_overlay_breakpoint' => ['type' => 'integer', 'sanitize_callback' => [self::class, 'clean_overlay_breakpoint'], 'default' => 782],
            // Since 2.7.0: print SearchJet's search box where the theme prints its own.
            'searchjet_replace_theme_search' => ['type' => 'boolean', 'sanitize_callback' => 'absint', 'default' => 0],
            // Since 2.2.3. Semantic search is sent only on Pro and higher (PlanManager::semantic_search_settings).
            'searchjet_semantic_enabled'   => ['type' => 'boolean', 'sanitize_callback' => 'absint', 'default' => 0],
            'searchjet_semantic_ratio'     => ['type' => 'number', 'sanitize_callback' => ['\SearchJet\Services\PlanManager', 'sanitize_semantic_ratio'], 'default' => 0.5],
        ];

        foreach ($settings as $option => $args) {
            register_setting(self::SETTINGS_GROUP, $option, $args);
        }
    }

    /** 'background' or 'bold'. */
    public static function clean_highlight_style($value): string {
        return 'bold' === $value ? 'bold' : 'background';
    }

    /** Letters before search starts: a whole number from 1 to 5, 2 when odd. Also forgets the site search's cached answers. */
    public static function clean_min_chars($value): int {
        update_option('searchjet_local_cache_gen', (int) get_option('searchjet_local_cache_gen', 1) + 1, false);
        return is_numeric($value) ? max(1, min(5, (int) $value)) : 2;
    }

    /** The saved minimum, without side effects (for the storefront and the site's own search). */
    /** Saved by the checkbox; cached answers carry the suggestions, so drop them. */
    public static function clean_suggest_terms( $v ) {
        update_option( 'searchjet_local_cache_gen', (int) get_option( 'searchjet_local_cache_gen', 1 ) + 1, false );
        return absint( $v );
    }

    /** Width in pixels at or below which search opens full screen: 320 to 1200, normally 782 (WordPress's own phone width). */
    public static function clean_overlay_breakpoint( $v ) {
        $n = (int) $v;
        return ( $n < 320 || $n > 1200 ) ? 782 : $n;
    }

    public static function overlay_breakpoint() {
        return self::clean_overlay_breakpoint( get_option( 'searchjet_overlay_breakpoint', 782 ) );
    }

    public static function min_chars(): int {
        $v = get_option('searchjet_min_chars', 2);
        return is_numeric($v) ? max(1, min(5, (int) $v)) : 2;
    }

    public static function enqueueAssets($hook): void {
        if ($hook !== 'searchjet_page_searchjet-search-ui') return;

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

        // 2.6.0: the preview follows the settings as they are changed.
        wp_enqueue_script(
            'searchjet-search-ui-preview',
            SEARCHJET_PLUGIN_URL . 'assets/js/admin-search-ui-preview.js',
            [],
            SEARCHJET_VERSION,
            true
        );
    }

    public static function render(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'searchjet-instant-search'));
        }

        $client_info = get_option('searchjet_client_info', []);
        if (!is_array($client_info)) $client_info = [];
        $plan = strtolower($client_info['plan'] ?? 'free');

        ?>
        <div class="searchjet-admin-wrap">
            <div class="wrap sj-wrap" style="margin:20px 20px 0 2px;">
                <h1 class="wp-heading-inline"><?php esc_html_e('Search UI', 'searchjet-instant-search'); ?></h1>
                <hr class="wp-header-end">
                <p class="description"><?php esc_html_e('Choose how the instant results look. The preview below uses your own products and pages.', 'searchjet-instant-search'); ?></p>
            </div>

            <div class="searchjet-content max-w-6xl mx-auto">
                <form method="post" action="options.php" autocomplete="off">
                    <?php settings_fields(self::SETTINGS_GROUP); ?>

                    <div class="searchjet-flex-row">
                        <div class="searchjet-card">
                            <h2><?php esc_html_e('Search UI Customization', 'searchjet-instant-search'); ?></h2>

                            <div class="searchjet-form-group">
                                <label for="searchjet_theme"><?php esc_html_e('Theme Style', 'searchjet-instant-search'); ?></label>
                                <select name="searchjet_theme" id="searchjet_theme" class="searchjet-select">
                                    <option value="default" <?php selected(get_option('searchjet_theme', 'default'), 'default'); ?>><?php esc_html_e('Default', 'searchjet-instant-search'); ?></option>
                                    <option value="dark" <?php selected(get_option('searchjet_theme', 'default'), 'dark'); ?>><?php esc_html_e('Dark Mode', 'searchjet-instant-search'); ?></option>
                                    <option value="minimal" <?php selected(get_option('searchjet_theme', 'default'), 'minimal'); ?>><?php esc_html_e('Minimal', 'searchjet-instant-search'); ?></option>
                                    <option value="rounded" <?php selected(get_option('searchjet_theme', 'default'), 'rounded'); ?>><?php esc_html_e('Rounded', 'searchjet-instant-search'); ?></option>
                                </select>
                                <div class="description"><?php esc_html_e('Choose a pre-built theme style for the search interface.', 'searchjet-instant-search'); ?></div>
                            </div>

                            <div class="searchjet-form-group">
                                <label for="searchjet_primary_color"><?php esc_html_e('Text Color', 'searchjet-instant-search'); ?></label>
                                <input type="color"
                                       id="searchjet_primary_color"
                                       name="searchjet_primary_color"
                                       value="<?php echo esc_attr(get_option('searchjet_primary_color', '#000000')); ?>"
                                       class="searchjet-color-input">
                                <div class="description"><?php esc_html_e('Text color for search results.', 'searchjet-instant-search'); ?></div>
                            </div>

                            <div class="searchjet-form-group">
                                <label for="searchjet_max_results"><?php esc_html_e('Max Results', 'searchjet-instant-search'); ?></label>
                                <input type="number"
                                       id="searchjet_max_results"
                                       name="searchjet_max_results"
                                       value="<?php echo esc_attr(get_option('searchjet_max_results', 10)); ?>"
                                       min="3"
                                       max="20"
                                       class="searchjet-input">
                                <div class="description"><?php esc_html_e('Maximum number of results to show in dropdown.', 'searchjet-instant-search'); ?></div>
                            </div>

                            <?php if (\SearchJet\Helpers\Mode::is_cloud()) : // WordPress Mode has no semantic search; keep the saved values so connecting later finds them. ?>
                            <?php $sj_semantic_plan = \SearchJet\Services\PlanManager::plan_has_semantic_search($plan); ?>
                            <div class="searchjet-form-group" id="searchjet-semantic-settings">
                                <label><?php esc_html_e('Semantic Search (AI)', 'searchjet-instant-search'); ?></label>
                                <p class="description">
                                    <?php esc_html_e('Finds products by what shoppers mean, not only by the exact words they type. For example, "warm coat for winter" can also find a "Down Puffer Jacket". Exact words, product names and SKUs still count.', 'searchjet-instant-search'); ?>
                                </p>
                                <div class="searchjet-checkbox-group">
                                    <input type="hidden" name="searchjet_semantic_enabled" value="0">
                                    <label class="searchjet-checkbox-option">
                                        <input type="checkbox" name="searchjet_semantic_enabled" id="searchjet_semantic_enabled" value="1" <?php checked((int) get_option('searchjet_semantic_enabled', 0), 1); ?>>
                                        <span><?php esc_html_e('Turn on semantic search (off by default)', 'searchjet-instant-search'); ?></span>
                                    </label>
                                </div>
                                <p class="description">
                                    <?php esc_html_e('Good to know: searches can take a little longer, and a search with no good match may show the closest products instead of "No results found".', 'searchjet-instant-search'); ?>
                                </p>
                                <label for="searchjet_semantic_ratio"><?php esc_html_e('Balance between meaning and exact words', 'searchjet-instant-search'); ?></label>
                                <input type="number"
                                       id="searchjet_semantic_ratio"
                                       name="searchjet_semantic_ratio"
                                       value="<?php echo esc_attr(\SearchJet\Services\PlanManager::sanitize_semantic_ratio(get_option('searchjet_semantic_ratio', 0.5))); ?>"
                                       min="0"
                                       max="1"
                                       step="0.05"
                                       class="searchjet-input">
                                <div class="description">
                                    <?php esc_html_e('0 = exact words only, 1 = meaning only. 0.5 (recommended) uses both.', 'searchjet-instant-search'); ?>
                                    <?php $sj_semantic_refused = get_option('searchjet_semantic_refused'); ?>
                                    <?php if ($sj_semantic_plan && $sj_semantic_refused) : ?>
                                        <br><strong><?php esc_html_e('SearchJet turned semantic search down for this site, so searches use keywords only.', 'searchjet-instant-search'); ?></strong>
                                        <?php if (is_array($sj_semantic_refused) && 'semantic_not_enabled' === ($sj_semantic_refused['code'] ?? '')) : ?>
                                            <?php esc_html_e('Turn it on in your SearchJet dashboard (site settings).', 'searchjet-instant-search'); ?>
                                        <?php endif; ?>
                                        <?php esc_html_e('The plugin checks again every 12 hours and when you change these settings.', 'searchjet-instant-search'); ?>
                                    <?php elseif ($sj_semantic_plan) : ?>
                                        <?php esc_html_e('Included in your plan.', 'searchjet-instant-search'); ?>
                                    <?php else : ?>
                                        <?php esc_html_e('Available on the Pro plan and higher; on your plan searches use keywords only.', 'searchjet-instant-search'); ?>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <?php else : ?>
                                <input type="hidden" name="searchjet_semantic_enabled" value="<?php echo (int) get_option('searchjet_semantic_enabled', 0); ?>">
                                <input type="hidden" name="searchjet_semantic_ratio" value="<?php echo esc_attr(\SearchJet\Services\PlanManager::sanitize_semantic_ratio(get_option('searchjet_semantic_ratio', 0.5))); ?>">
                            <?php endif; ?>

                            <div class="searchjet-form-group">
                                <label><?php esc_html_e('Display Options', 'searchjet-instant-search'); ?></label>
                                <div class="searchjet-checkbox-group">
                                    <label class="searchjet-checkbox-option">
                                        <input type="checkbox" name="searchjet_show_thumbnails" value="1" <?php checked(get_option('searchjet_show_thumbnails', 1)); ?>>
                                        <span><?php esc_html_e('Show Product Thumbnails', 'searchjet-instant-search'); ?></span>
                                    </label>
                                    <label class="searchjet-checkbox-option">
                                        <input type="checkbox" name="searchjet_show_prices" value="1" <?php checked(get_option('searchjet_show_prices', 1)); ?>>
                                        <span><?php esc_html_e('Show Product Prices', 'searchjet-instant-search'); ?></span>
                                    </label>
                                    <label class="searchjet-checkbox-option">
                                        <input type="checkbox" name="searchjet_show_categories" value="1" <?php checked(get_option('searchjet_show_categories', 1)); ?>>
                                        <span><?php esc_html_e('Show Product Categories', 'searchjet-instant-search'); ?></span>
                                    </label>
                                    <label class="searchjet-checkbox-option">
                                        <input type="checkbox" name="searchjet_show_excerpts" value="1" <?php checked(get_option('searchjet_show_excerpts', 1)); ?>>
                                        <span><?php esc_html_e('Show Content Excerpts', 'searchjet-instant-search'); ?></span>
                                    </label>
                                    <label class="searchjet-checkbox-option">
                                        <input type="checkbox" name="searchjet_show_rating" value="1" <?php checked(get_option('searchjet_show_rating', 1)); ?>>
                                        <span><?php esc_html_e('Show Product Ratings', 'searchjet-instant-search'); ?></span>
                                    </label>
                                    <label class="searchjet-checkbox-option">
                                        <input type="checkbox" name="searchjet_show_stock" value="1" <?php checked(get_option('searchjet_show_stock', 1)); ?>>
                                        <span><?php esc_html_e('Show Stock Status', 'searchjet-instant-search'); ?></span>
                                    </label>
                                </div>
                            </div>

                            <div class="searchjet-form-group">
                                <label><?php esc_html_e('Matching words and when search starts', 'searchjet-instant-search'); ?></label>
                                <div class="searchjet-checkbox-group">
                                    <label class="searchjet-checkbox-option">
                                        <input type="hidden" name="searchjet_highlight_terms" value="0">
                                        <input type="checkbox" name="searchjet_highlight_terms" value="1" <?php checked(get_option('searchjet_highlight_terms', 1)); ?>>
                                        <span><?php esc_html_e('Highlight the words the visitor typed', 'searchjet-instant-search'); ?></span>
                                    </label>
                                </div>
                                <p>
                                    <label for="searchjet_highlight_style"><?php esc_html_e('Highlight style', 'searchjet-instant-search'); ?></label>
                                    <select id="searchjet_highlight_style" name="searchjet_highlight_style">
                                        <option value="background" <?php selected(self::clean_highlight_style(get_option('searchjet_highlight_style', 'background')), 'background'); ?>><?php esc_html_e('Coloured background', 'searchjet-instant-search'); ?></option>
                                        <option value="bold" <?php selected(self::clean_highlight_style(get_option('searchjet_highlight_style', 'background')), 'bold'); ?>><?php esc_html_e('Bold text', 'searchjet-instant-search'); ?></option>
                                    </select>
                                </p>
                                <p>
                                    <label for="searchjet_min_chars"><?php esc_html_e('Minimum characters', 'searchjet-instant-search'); ?></label>
                                    <input type="number" id="searchjet_min_chars" name="searchjet_min_chars" value="<?php echo (int) self::min_chars(); ?>" min="1" max="5" step="1" class="small-text">
                                    <span class="description"><?php esc_html_e('Letters typed before the search starts (1 to 5, normally 2).', 'searchjet-instant-search'); ?></span>
                                </p>
                            </div>
                        </div>

                        <div class="searchjet-card">
                            <h2><?php esc_html_e('Where the search box appears', 'searchjet-instant-search'); ?></h2>
                            <div class="searchjet-form-group">
                                <div class="searchjet-checkbox-group">
                                    <label class="searchjet-checkbox-option">
                                        <input type="hidden" name="searchjet_replace_theme_search" value="0">
                                        <input type="checkbox" id="searchjet_replace_theme_search" name="searchjet_replace_theme_search" value="1" <?php checked(get_option('searchjet_replace_theme_search', 0)); ?>>
                                        <span><?php esc_html_e("Use SearchJet's search box in my theme", 'searchjet-instant-search'); ?></span>
                                    </label>
                                </div>
                                <p class="description"><?php esc_html_e("Shows SearchJet's box wherever your theme prints its own search form. If your theme looks different afterwards, switch this off. Off by default.", 'searchjet-instant-search'); ?></p>
                                <p class="description"><?php esc_html_e('Or place a box yourself: the "SearchJet search" block, the "SearchJet search" widget, Appearance > Menus > SearchJet, or the shortcode [searchjet_form].', 'searchjet-instant-search'); ?></p>
                            </div>
                        </div>

                        <div class="searchjet-card">
                            <h2><?php esc_html_e('Helpful extras in the dropdown', 'searchjet-instant-search'); ?></h2>
                            <div class="searchjet-form-group">
                                <div class="searchjet-checkbox-group">
                                    <label class="searchjet-checkbox-option">
                                        <input type="hidden" name="searchjet_suggest_terms" value="0">
                                        <input type="checkbox" id="searchjet_suggest_terms" name="searchjet_suggest_terms" value="1" <?php checked(get_option('searchjet_suggest_terms', 1)); ?>>
                                        <span><?php esc_html_e('Show matching categories, brands and tags above the results', 'searchjet-instant-search'); ?></span>
                                    </label>
                                    <label class="searchjet-checkbox-option">
                                        <input type="hidden" name="searchjet_recent_searches" value="0">
                                        <input type="checkbox" id="searchjet_recent_searches" name="searchjet_recent_searches" value="1" <?php checked(get_option('searchjet_recent_searches', 1)); ?>>
                                        <span><?php esc_html_e('Show a visitor their recent searches when they click the empty box', 'searchjet-instant-search'); ?></span>
                                    </label>
                                </div>
                                <p class="description"><?php esc_html_e('Recent searches are kept only in the visitor\'s own browser. Nothing is sent to your site or anywhere else.', 'searchjet-instant-search'); ?></p>
                            </div>
                        </div>

                        <div class="searchjet-card">
                            <h2><?php esc_html_e('On phones', 'searchjet-instant-search'); ?></h2>
                            <div class="searchjet-form-group">
                                <div class="searchjet-checkbox-group">
                                    <label class="searchjet-checkbox-option">
                                        <input type="hidden" name="searchjet_mobile_overlay" value="0">
                                        <input type="checkbox" id="searchjet_mobile_overlay" name="searchjet_mobile_overlay" value="1" <?php checked(get_option('searchjet_mobile_overlay', 1)); ?>>
                                        <span><?php esc_html_e('Open search full screen on phones', 'searchjet-instant-search'); ?></span>
                                    </label>
                                </div>
                                <p>
                                    <label for="searchjet_overlay_breakpoint"><?php esc_html_e('Screens up to this width (pixels)', 'searchjet-instant-search'); ?></label>
                                    <input type="number" id="searchjet_overlay_breakpoint" name="searchjet_overlay_breakpoint" value="<?php echo (int) self::overlay_breakpoint(); ?>" min="320" max="1200" step="1" class="small-text">
                                    <span class="description"><?php esc_html_e('Normally 782. Wider screens keep the small dropdown under the box.', 'searchjet-instant-search'); ?></span>
                                </p>
                            </div>
                        </div>

                        <div class="searchjet-card">
                            <h2><?php esc_html_e('Live Preview', 'searchjet-instant-search'); ?></h2>
                            <div class="searchjet-preview-container">
                                <div class="searchjet-preview-search">
                                    <input type="text" placeholder="<?php esc_attr_e('Search products...', 'searchjet-instant-search'); ?>" class="searchjet-preview-input" readonly>
                                    <span class="searchjet-preview-search-icon">
                                        <img src="<?php echo esc_url(SEARCHJET_PLUGIN_URL . 'assets/img/searchui-search-gray.svg'); ?>" alt="" width="18" height="18" style="display:block;">
                                    </span>
                                </div>
                                <div id="searchjet-preview-results" class="searchjet-preview-results" data-sample="<?php echo esc_attr(self::preview_sample()); ?>" style="--searchjet-primary-color: <?php echo esc_attr(get_option('searchjet_primary_color', '#000000')); ?>">
                                    <?php self::render_preview_items(); ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div style="margin-top: 32px;">
                        <button type="submit" class="searchjet-btn searchjet-btn-primary searchjet-btn-lg">
                            <?php esc_html_e('Save Settings', 'searchjet-instant-search'); ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <?php
    }

    /**
     * The preview in the Search UI screen: the site's own latest products and pages, drawn with the same markup as the
     * dropdown. The tick boxes next to it show or hide the parts, as before. (Before 2.4.0 this was a made-up list.)
     */
    private static function render_preview_items(): void {
        $products = [];
        if (post_type_exists('product')) {
            $products = get_posts(['post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => 3, 'has_password' => false, 'orderby' => 'date', 'order' => 'DESC']);
        }
        $pages = get_posts(['post_type' => ['page', 'post'], 'post_status' => 'publish', 'posts_per_page' => 2, 'has_password' => false, 'orderby' => 'date', 'order' => 'DESC']);

        if (!$products && !$pages) {
            echo '<p class="description" style="padding:12px;">' . esc_html__('Add a product, post or page to see a preview with your own content.', 'searchjet-instant-search') . '</p>';
            return;
        }

        if ($products) {
            echo '<h3 class="searchjet-group-title">' . esc_html__('Products', 'searchjet-instant-search') . ' (' . (int) count($products) . ')</h3>';
            foreach ($products as $post) {
                $doc = \SearchJet\Services\DocumentBuilder::build($post);
                if (!$doc) {
                    continue;
                }
                $thumb = !empty($doc['thumbnail']) ? $doc['thumbnail'] : '';
                $cats  = !empty($doc['categories']) && is_array($doc['categories']) ? implode(', ', array_slice($doc['categories'], 0, 2)) : '';
                $price = isset($doc['price']) && '' !== $doc['price'] && null !== $doc['price'] ? self::format_price($doc) : '';
                $stock = !empty($doc['stock_status']) ? ('instock' === $doc['stock_status'] ? __('In stock', 'searchjet-instant-search') : ('outofstock' === $doc['stock_status'] ? __('Out of stock', 'searchjet-instant-search') : __('On backorder', 'searchjet-instant-search'))) : '';
                ?>
                <a href="#" class="searchjet-hit product-hit" onclick="return false;">
                    <?php if ($thumb) : ?>
                        <img src="<?php echo esc_url($thumb); ?>" alt="" class="product-thumbnail" width="48" height="48">
                    <?php else : ?>
                        <img src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='48' height='48' fill='%23ddd'%3E%3Crect width='48' height='48'/%3E%3C/svg%3E" alt="" class="product-thumbnail" width="48" height="48">
                    <?php endif; ?>
                    <div class="hit-details">
                        <div class="hit-title"><?php echo esc_html($doc['title']); ?></div>
                        <div class="hit-description" style="display: <?php echo get_option('searchjet_show_excerpts', 1) ? 'block' : 'none'; ?>"><?php echo esc_html(wp_trim_words((string) ($doc['excerpt'] ?? ''), 12)); ?></div>
                        <div class="hit-meta" style="display: <?php echo get_option('searchjet_show_categories', 1) ? 'block' : 'none'; ?>"><?php echo esc_html($cats); ?></div>
                        <div class="hit-rating" style="display: <?php echo get_option('searchjet_show_rating', 1) ? 'block' : 'none'; ?>"><?php echo esc_html(!empty($doc['rating']) ? '★ ' . $doc['rating'] . (!empty($doc['rating_count']) ? ' (' . $doc['rating_count'] . ')' : '') : '★ 4.5 (12)'); ?></div>
                        <div class="hit-stock" style="display: <?php echo get_option('searchjet_show_stock', 1) ? 'block' : 'none'; ?>"><?php echo esc_html($stock); ?></div>
                    </div>
                    <div class="hit-price" style="display: <?php echo get_option('searchjet_show_prices', 1) ? 'block' : 'none'; ?>"><?php echo esc_html($price); ?></div>
                </a>
                <?php
            }
        }

        if ($pages) {
            echo '<h3 class="searchjet-group-title">' . esc_html__('Pages', 'searchjet-instant-search') . ' (' . (int) count($pages) . ')</h3>';
            foreach ($pages as $post) {
                ?>
                <a href="#" class="searchjet-hit page-hit" onclick="return false;">
                    <div class="page-icon">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6z"/></svg>
                    </div>
                    <div class="hit-details">
                        <div class="hit-title"><?php echo esc_html(get_the_title($post)); ?></div>
                        <div class="hit-description" style="display: <?php echo get_option('searchjet_show_excerpts', 1) ? 'block' : 'none'; ?>"><?php echo esc_html(wp_trim_words(wp_strip_all_tags((string) get_the_excerpt($post)), 12)); ?></div>
                    </div>
                </a>
                <?php
            }
        }
    }

    /** The word the preview "types": the first word of at least 3 letters in the newest product or page title. */
    private static function preview_sample(): string {
        $posts = [];
        if (post_type_exists('product')) {
            $posts = get_posts(['post_type' => 'product', 'post_status' => 'publish', 'posts_per_page' => 1, 'has_password' => false, 'orderby' => 'date', 'order' => 'DESC']);
        }
        if (!$posts) {
            $posts = get_posts(['post_type' => ['page', 'post'], 'post_status' => 'publish', 'posts_per_page' => 1, 'has_password' => false, 'orderby' => 'date', 'order' => 'DESC']);
        }
        if ($posts) {
            foreach (preg_split('/[^\p{L}\p{N}]+/u', (string) get_the_title($posts[0]), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
                if (mb_strlen($word, 'UTF-8') >= 3) {
                    return $word;
                }
            }
        }
        return '';
    }

    private static function format_price(array $doc): string {
        $amount = is_numeric($doc['price']) ? (float) $doc['price'] : null;
        if (null === $amount) {
            return (string) $doc['price'];
        }
        if (function_exists('wc_price')) {
            return html_entity_decode(wp_strip_all_tags(wc_price($amount)), ENT_QUOTES, 'UTF-8');
        }
        return number_format_i18n($amount, 2) . (!empty($doc['currency']) ? ' ' . $doc['currency'] : '');
    }
}
