<?php
namespace SearchJet\Helpers;

class IndexHelper {

    /**
     * Normalize a string for indexing.
     *
     * @param string $text
     * @return string
     */
    public static function normalizeText(string $text): string {
        return strtolower(trim(preg_replace('/\s+/', ' ', $text)));
    }

    /**
     * Generate a slug from a string.
     *
     * @param string $text
     * @return string
     */
    public static function slugify(string $text): string {
        $text = strtolower(trim($text));
        $text = preg_replace('/[^a-z0-9-]/', '-', $text);
        $text = preg_replace('/-+/', '-', $text);
        return trim($text, '-');
    }

    /**
     * Truncate text to a specified length, appending ellipsis if needed.
     *
     * @param string $text
     * @param int $length
     * @return string
     */
    public static function truncate(string $text, int $length = 150): string {
        return strlen($text) > $length ? substr($text, 0, $length) . '...' : $text;
    }

    /**
     * Convert a string to title case.
     *
     * @param string $text
     * @return string
     */
    public static function titleCase(string $text): string {
        return ucwords(strtolower($text));
    }

    /**
     * Remove HTML tags and extra whitespace from text.
     *
     * @param string $text
     * @return string
     */
    public static function cleanText(string $text): string {
        return trim(preg_replace('/\s+/', ' ', strip_tags($text)));
    }

    /**
     * Language code stored on a post's search document.
     *
     * The search box filters on `language = "<code>"` with the code from current_language(),
     * so both must come from the same source. WPML and Polylang (through its WPML API layer)
     * answer the `wpml_post_language_details` filter with codes like "en" or "pt-br".
     * Without either plugin the site locale is cut to its language part ("en_US" → "en").
     *
     * @param \WP_Post|int $post Post or post ID.
     * @return string Lowercase language code.
     */
    public static function post_language($post): string {
        $post_id = is_object($post) ? (int) $post->ID : (int) $post;

        $details = apply_filters('wpml_post_language_details', null, $post_id);
        if (is_array($details) && !empty($details['language_code']) && is_string($details['language_code'])) {
            return strtolower($details['language_code']);
        }

        return self::locale_language();
    }

    /**
     * Language the visitor is browsing in, or '' when the site is not multilingual.
     *
     * '' means "do not filter by language". WPML returns 'all' in some admin screens;
     * that is treated as no filter as well.
     *
     * @return string Lowercase language code or ''.
     */
    public static function current_language(): string {
        $code = apply_filters('wpml_current_language', null);
        if (!is_string($code) || '' === $code || 'all' === $code) {
            return '';
        }
        return strtolower($code);
    }

    /**
     * Language part of the site locale: "en_US" → "en", "ar" → "ar".
     *
     * @return string
     */
    public static function locale_language(): string {
        $locale = (string) get_locale();
        $parts  = preg_split('/[_-]/', $locale);
        return strtolower($parts[0] ?? '');
    }

    /**
     * Generate a random alphanumeric string.
     *
     * @param int $length
     * @return string
     */
    public static function randomString(int $length = 10): string {
        return substr(str_shuffle(str_repeat('0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ', ceil($length / 62))), 0, $length);
    }
}
