<?php
namespace SearchJet\Shortcodes;

class SearchForm {
    private static function getHostUrl() {
        $hostUrl = get_option('searchjet_host_url');
        return untrailingslashit($hostUrl);
    }

    public static function init() {
        add_shortcode('searchjet_form', [self::class, 'render']);
    
    }


    public static function render() {
        ob_start();
        ?>
        <form id="searchjet-form">
            <input type="text" id="searchjet-query" placeholder="Search..." />
            <div id="searchjet-results"></div>
        </form>
        <?php
        return ob_get_clean();
    }
}

SearchForm::init();