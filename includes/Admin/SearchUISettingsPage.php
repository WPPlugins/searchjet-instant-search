<?php
namespace SearchJet\Admin;

class SearchUISettingsPage {
    public static function init() {
        add_action('admin_init', [__CLASS__, 'register_settings']);
    }

    public static function render() {
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__('Search Result UI Settings', 'searchjet-instant-search'); ?></h1>
            <form method="post" action="options.php">
                <?php
                settings_fields('searchjet_ui_options');
                do_settings_sections('searchjet-ui-settings');
                submit_button();
                ?>
            </form>
        </div>
        <?php
    }

    public static function register_settings() {
        register_setting('searchjet_ui_options', 'searchjet_ui_options', [
            'sanitize_callback' => [self::class, 'sanitize_checkboxes']
        ]);

        add_settings_section(
            'searchjet_ui_main',
            'Search Display Elements',
            function() {
                echo '<p>' . esc_html__('Choose which elements to show in live search results.', 'searchjet-instant-search') . '</p>';
            },
            'searchjet-ui-settings'
        );

        $fields = [
            'show_thumbnail' => 'Show product thumbnail',
            'show_price' => 'Show product price',
            'show_rating' => 'Show star rating and reviews',
            'show_stock' => 'Show stock status',
            'show_category' => 'Show product category or brand',
            'highlight_term' => 'Highlight search keywords',
            'view_all_link' => 'Show “View All Results” link'
        ];

        foreach ($fields as $key => $label) {
            add_settings_field(
                $key,
                $label,
                function() use ($key) {
                    $options = get_option('searchjet_ui_options', []);
                    echo '<input type="checkbox" name="searchjet_ui_options[' . esc_attr($key) . ']" value="1" ' . checked(1, $options[$key] ?? true, false) . ' />';
                },
                'searchjet-ui-settings',
                'searchjet_ui_main'
            );
        }
    }

    public static function sanitize_checkboxes($input) {
        $fields = [
            'show_thumbnail',
            'show_price',
            'show_rating',
            'show_stock',
            'show_category',
            'highlight_term',
            'view_all_link'
        ];

        $sanitized = [];

        foreach ($fields as $field) {
            $sanitized[$field] = isset($input[$field]) ? 1 : 0;
        }

        return $sanitized;
    }
}