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
                'post_status'    => 'publish',
                'posts_per_page' => $batchSize,
                'paged'          => $page,
                'fields'         => 'ids',
            ]);

            if (!$query->have_posts()) {
                break;
            }

            $post_ids = $query->posts;
            $posts = array_map('get_post', $post_ids);

            $this->client->bulkIndexPosts($posts);
            $page++;

        } while (true);
    }

    public function reindexBatch($offset = 0, $limit = 100) {
        $query = new \WP_Query([
            'post_type'      => ['post', 'page', 'product'],
            'post_status'    => 'publish',
            'posts_per_page' => $limit,
            'offset'         => $offset,
            'fields'         => 'ids',
        ]);

        if (!$query->have_posts()) {
            return false;
        }

        $post_ids = $query->posts;
        $posts = array_map('get_post', $post_ids);
        $this->client->bulkIndexPosts($posts);

        return count($post_ids);
    }

}