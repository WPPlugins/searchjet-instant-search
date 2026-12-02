<?php
namespace SearchJet\Integrations;

class WPMLSupport {

    public static function init() {
        if (!defined('ICL_SITEPRESS_VERSION')) {
            return;
        }

        add_filter('searchjet_index_document', [self::class, 'addLanguageToDocument'], 10, 2);
    }

    public static function addLanguageToDocument($doc, $post) {
        // Same code the search box filters on (see IndexHelper::current_language()).
        $doc['language'] = \SearchJet\Helpers\IndexHelper::post_language($post);

        return $doc;
    }
}