<?php
namespace SearchJet\Services;

class Reindexer {

    protected $client;

    public function __construct() {
        $this->client = new MeilisearchClient();
    }

    public function reindexAll($batchSize = 100) {
        $page = 1;

        do {
            $query = new \WP_Query([
                'post_type'      => ['post', 'page', 'product'],
                'post_status'    => array_diff(['publish'], array_map('trim', explode(',', get_option('searchjet_exclude_status', '')))),
                'posts_per_page' => $batchSize,
                'paged'          => $page,
                'fields'         => 'ids',
            ]);

            if (!$query->have_posts()) {
                break;
            }

            $post_ids = $query->posts;
            $posts = array_map('get_post', $post_ids);

            $exclude_protected = get_option('searchjet_exclude_protected');
            if ($exclude_protected) {
                $posts = array_filter($posts, function($post) {
                    return empty($post->post_password);
                });
            }

            $exclude_mimes = array_filter(array_map('trim', explode(',', get_option('searchjet_exclude_mime_types', ''))));
            if (!empty($exclude_mimes)) {
                $posts = array_filter($posts, function($post) use ($exclude_mimes) {
                    $mime_type = get_post_mime_type($post);
                    return !$mime_type || !in_array($mime_type, $exclude_mimes);
                });
            }

            $this->client->bulkIndexPosts($posts);
            $page++;

        } while (true);
    }

    public function reindexBatch($offset = 0, $limit = 100) {
        $exclude_sticky = get_option('searchjet_exclude_sticky');
        $args = [
            'post_type'      => array_diff(['post', 'page', 'product'], array_map('trim', explode(',', get_option('searchjet_exclude_post_types', '')))),
            'post_status'    => array_diff(['publish'], array_map('trim', explode(',', get_option('searchjet_exclude_status', '')))),
            'posts_per_page' => $limit,
            'offset'         => $offset,
            'fields'         => 'ids',
        ];

        if ($exclude_sticky) {
            $args['post__not_in'] = get_option('sticky_posts');
        }

        $query = new \WP_Query($args);

        if (!$query->have_posts()) {
            return false;
        }

        $post_ids = $query->posts;
        $posts = array_map('get_post', $post_ids);

        $exclude_protected = get_option('searchjet_exclude_protected');
        if ($exclude_protected) {
            $posts = array_filter($posts, function($post) {
                return empty($post->post_password);
            });
        }

        $exclude_mimes = array_filter(array_map('trim', explode(',', get_option('searchjet_exclude_mime_types', ''))));
        if (!empty($exclude_mimes)) {
            $posts = array_filter($posts, function($post) use ($exclude_mimes) {
                $mime_type = get_post_mime_type($post);
                return !$mime_type || !in_array($mime_type, $exclude_mimes);
            });
        }

        $this->client->bulkIndexPosts($posts);

        return count($post_ids);
    }

}