<?php
namespace SearchJet\Shortcodes;

if (!defined('ABSPATH')) {
    exit;
}

class SearchForm {
    private static function getHostUrl() {
        $hostUrl = get_option('searchjet_host_url');
        return untrailingslashit($hostUrl);
    }

    public static function init() {
        add_shortcode('searchjet_form', [self::class, 'render']);
    
    }


    /**
     * [searchjet_form placeholder="Search..." show_button="true" products_only="false" class=""]
     *
     * @param array $atts Shortcode attributes (values arrive as text, so "false" must mean false).
     */
    public static function render($atts = []) {
        $atts = shortcode_atts([
            'placeholder'   => '',
            'show_button'   => 'true',
            'products_only' => 'false',
            'class'         => '',
        ], is_array($atts) ? $atts : [], 'searchjet_form');

        return \SearchJet\Embed\SearchBox::render($atts);
    }
}

SearchForm::init();