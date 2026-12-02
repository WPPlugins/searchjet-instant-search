<?php
namespace SearchJet\API;

use SearchJet\Services\MeilisearchClient;
use SearchJet\Helpers\IndexScope;

/**
 * Keeps the SearchJet index in step with posts as they are saved, trashed and deleted.
 *
 * 2.2.1:
 * - Changes are collected during a request and sent once at the end (shutdown): one request per post even when
 *   several hooks fire, a batch for bulk actions, and documents built from the final saved data.
 * - WooCommerce changes made through its own code (REST/API, imports, stock going down with orders) reach the
 *   index: they fire woocommerce_update_product / stock-status hooks, not save_post.
 * - A post that leaves the indexed statuses (trash, draft, private…) is removed; a permanently deleted post is
 *   removed with the right document ID ("post-123").
 * - A save or removal the API turns away (rate limit, server error, no answer) is retried by WP-Cron instead of
 *   being lost until the next full reindex.
 */
class IndexSync {

    /** Option holding the retry queue: [post_id => ['action' => 'index'|'delete', 'attempts' => int]]. */
    const RETRY_OPTION = 'searchjet_sync_retry';

    /** WP-Cron hook that works through the retry queue. */
    const RETRY_HOOK = 'searchjet_retry_sync';

    /** Attempts per post before it is left for the next full reindex. */
    const MAX_ATTEMPTS = 5;

    /** Largest number of posts kept in the retry queue (oldest dropped first). */
    const MAX_QUEUE = 200;

    /** Documents per index request, posts per batch removal. */
    const INDEX_CHUNK = 50;
    const DELETE_CHUNK = 100;

    /** Changes to send at the end of this request: [post_id => 'index'|'delete']; the latest one wins. */
    private static $pending = [];

    /** Attempts already made for posts being retried right now (so a failed retry counts up, not from 1). */
    private static $retrying = [];

    /**
     * Register WordPress hooks for syncing post data with SearchJet.
     */
    public static function init() {
        add_action('save_post', [self::class, 'handleIndex'], 10, 3);
        add_action('transition_post_status', [self::class, 'handleStatusChange'], 10, 3);
        add_action('delete_post', [self::class, 'handleDelete']);
        add_action(self::RETRY_HOOK, [self::class, 'processRetryQueue']);

        // WooCommerce saves price, stock and other product data as meta: changes made through its CRUD (REST API,
        // imports, stock reduced by an order) never fire save_post.
        add_action('woocommerce_new_product', [self::class, 'handleProductChange']);
        add_action('woocommerce_update_product', [self::class, 'handleProductChange']);
        add_action('woocommerce_product_set_stock_status', [self::class, 'handleProductChange']);
        add_action('woocommerce_variation_set_stock_status', [self::class, 'handleVariationChange']);
        add_action('woocommerce_update_product_variation', [self::class, 'handleVariationChange']);
        // Since 2.2.4 the parent's document lists its variations' SKUs, so adding one updates the parent too
        // (removing or trashing one: handleDelete and handleStatusChange).
        add_action('woocommerce_new_product_variation', [self::class, 'handleVariationChange']);
    }

    /**
     * Statuses whose posts belong in the index.
     *
     * @return string[]
     */
    private static function allowedStatuses() {
        return (array) apply_filters(
            'searchjet_indexable_post_statuses',
            array_map('trim', explode(',', get_option('searchjet_include_status', 'publish')))
        );
    }

    /**
     * What a post's index entry should be now: 'index', 'delete' (it must not be searchable) or 'skip' (not ours
     * to touch: other post type, excluded on purpose, not published and never was).
     *
     * @param \WP_Post|null $post Post.
     * @return string
     */
    private static function decide($post) {
        if (!$post instanceof \WP_Post) return 'skip';
        if (!in_array($post->post_type, IndexScope::post_types(), true)) return 'skip';
        if (!in_array($post->post_status, self::allowedStatuses())) return 'skip';

        // Exclude sticky posts
        if (get_option('searchjet_exclude_sticky') && is_sticky($post->ID)) return 'skip';

        // Password-protected posts never go to the index. If this post was indexed before the password was set,
        // remove it.
        if (IndexScope::is_protected($post)) return 'delete';

        // Exclude MIME types (attachments only)
        if ($post->post_type === 'attachment') {
            $mime = get_post_mime_type($post->ID);
            if ($mime) {
                $excluded_mimes = array_map('trim', explode(',', get_option('searchjet_exclude_mime_types', '')));
                if (in_array($mime, $excluded_mimes)) return 'skip';
            }
        }

        return 'index';
    }

    /**
     * Index a post when it's saved or updated.
     *
     * @param int      $post_id Post ID.
     * @param \WP_Post $post    Post object.
     * @param bool     $update  Whether this is an existing post being updated.
     */
    public static function handleIndex($post_id, $post, $update) {
        $what = self::decide($post);
        if ($what !== 'skip') self::queue($post_id, $what);
    }

    /**
     * A WooCommerce product was created or changed through WooCommerce's own code.
     *
     * @param int $product_id Product ID.
     */
    public static function handleProductChange($product_id) {
        $what = self::decide(get_post((int) $product_id));
        if ($what !== 'skip') self::queue((int) $product_id, $what);
    }

    /**
     * A variation changed (stock status, price): the parent product's document shows it.
     *
     * @param int $variation_id Variation ID.
     */
    public static function handleVariationChange($variation_id) {
        $parent = (int) wp_get_post_parent_id((int) $variation_id);
        // Already queued in this request: flush() rebuilds it from fresh data anyway, and a variation must never
        // turn the parent's pending removal (product trashed or deleted with its variations) into an update.
        if ($parent && !isset(self::$pending[$parent])) self::handleProductChange($parent);
    }

    /**
     * A post that leaves the indexed statuses (moved to the trash, unpublished, made private…) leaves the index.
     * Before 2.2.1 a trashed product stayed searchable.
     *
     * @param string   $new_status New status.
     * @param string   $old_status Old status.
     * @param \WP_Post $post       Post.
     */
    public static function handleStatusChange($new_status, $old_status, $post) {
        if ($new_status === $old_status || !($post instanceof \WP_Post)) return;

        // A variation enabled, disabled or trashed: its parent's variation SKUs change.
        if ($post->post_type === 'product_variation') {
            self::handleVariationChange($post->ID);
            return;
        }

        $allowed = self::allowedStatuses();
        if (!in_array($old_status, $allowed, true) || in_array($new_status, $allowed, true)) return;

        if (!in_array($post->post_type, IndexScope::post_types(), true)) return;

        self::queue($post->ID, 'delete');
    }

    /**
     * Remove a post from the index when it is deleted for good.
     *
     * Sent for every post of an indexed type, whatever its status: before 2.2.1 a published post deleted directly
     * (WP-CLI, REST API, WooCommerce API) was never removed, and a post deleted from the trash was sent as
     * {"id": 123} instead of "post-123", so nothing was removed. Posts trashed under an older version are still in
     * the index, which is why the removal is sent again here even for trashed posts.
     *
     * @param int $post_id Post ID.
     */
    public static function handleDelete($post_id) {
        $post = get_post($post_id);
        if (!$post || $post->post_status === 'auto-draft') return;

        // A variation deleted for good (runs before the row is gone, so the parent is still known; the parent's
        // document is rebuilt at the end of the request, without this variation's SKU).
        if ($post->post_type === 'product_variation') {
            self::handleVariationChange($post->ID);
            return;
        }

        if (!in_array($post->post_type, IndexScope::post_types(), true)) return;

        self::queue($post_id, 'delete');
    }

    /**
     * Remember a change for the end of this request.
     *
     * @param int    $post_id Post ID.
     * @param string $action  'index' or 'delete'.
     */
    private static function queue($post_id, $action) {
        if (empty(self::$pending)) {
            add_action('shutdown', [self::class, 'flush']);
        }
        unset(self::$pending[(int) $post_id]); // keep the order of the latest change
        self::$pending[(int) $post_id] = $action;
    }

    /**
     * Send the changes collected during this request (hooked to shutdown). Every post is looked at again first,
     * so a post saved and then trashed in the same request is removed, not indexed. Failures go on the retry queue.
     */
    public static function flush() {
        $pending = self::$pending;
        self::$pending = [];
        if (empty($pending)) return;

        $index = [];
        $delete = [];
        foreach ($pending as $post_id => $action) {
            if ($action === 'delete') {
                $delete[] = $post_id;
                continue;
            }
            $post = get_post($post_id);
            $what = self::decide($post);
            if ($what === 'index') {
                $index[$post_id] = $post;
            } elseif ($what === 'delete' || !$post) {
                $delete[] = $post_id;
            }
        }

        try {
            $client = new MeilisearchClient();

            foreach (array_chunk($index, self::INDEX_CHUNK, true) as $chunk) {
                $result = count($chunk) === 1 ? $client->index_post(reset($chunk)) : $client->index_posts(array_values($chunk));
                self::settle(array_keys($chunk), 'index', $result);
            }

            foreach (array_chunk($delete, self::DELETE_CHUNK) as $chunk) {
                $result = count($chunk) === 1 ? $client->delete_post($chunk[0]) : $client->delete_posts($chunk);
                self::settle($chunk, 'delete', $result);
            }
            if (!empty($delete)) {
                delete_transient('searchjet_document_count');
            }
        } catch (\Exception $e) {
            error_log('[SearchJet] Sync failed for posts ' . implode(',', array_keys($pending)) . ': ' . $e->getMessage());
        }
    }

    /**
     * After a request: drop the posts from the retry queue on success, queue them for a retry on a retryable failure.
     *
     * @param int[]  $post_ids Posts in the request.
     * @param string $action   'index' or 'delete'.
     * @param array  $result   Result from MeilisearchClient.
     */
    private static function settle(array $post_ids, $action, $result) {
        foreach ($post_ids as $post_id) {
            if (!empty($result['success'])) {
                self::dequeue($post_id);
            } else {
                self::maybeQueueRetry($post_id, $action, $result);
            }
        }
    }

    /**
     * Whether a failed request is worth retrying: rate limit, server error or no answer at all. Not when the plan's
     * document limit is reached (also a 429, with a "quota" body), and not for other 4xx answers (bad key, bad
     * document): those would fail the same way again.
     *
     * @param array $result Result from MeilisearchClient.
     * @return bool
     */
    public static function isRetryable($result) {
        if (!is_array($result) || !array_key_exists('code', $result)) return false;
        if (!empty($result['quota_exceeded'])) return false;
        $code = (int) $result['code'];
        return $code === 0 || $code === 429 || $code >= 500;
    }

    /**
     * Seconds to wait before the next attempt: the API's Retry-After when it sends one (30 s to 30 min), else
     * 1, 2, 4, 8, 16 minutes.
     *
     * @param int $attempts    Attempts made so far (1 after the first failure).
     * @param int $retry_after Retry-After from the API, 0 if none.
     * @return int
     */
    public static function retryDelay($attempts, $retry_after = 0) {
        if ($retry_after > 0) {
            return (int) min(1800, max(30, $retry_after));
        }
        return (int) min(1800, 60 * (2 ** max(0, $attempts - 1)));
    }

    /**
     * Put a post on the retry queue (the latest action for a post wins) and make sure the cron event is scheduled.
     *
     * @param int    $post_id Post ID.
     * @param string $action  'index' or 'delete'.
     * @param array  $result  Result of the failed request.
     */
    private static function maybeQueueRetry($post_id, $action, $result) {
        if (!self::isRetryable($result)) return;

        $queue = get_option(self::RETRY_OPTION, []);
        if (!is_array($queue)) $queue = [];

        $before = isset($queue[$post_id]['attempts']) ? (int) $queue[$post_id]['attempts'] : (self::$retrying[$post_id] ?? 0);
        $attempts = $before + 1;
        unset($queue[$post_id]);

        if ($attempts > self::MAX_ATTEMPTS) {
            update_option(self::RETRY_OPTION, $queue, false);
            error_log('[SearchJet] Gave up syncing post ' . $post_id . ' after ' . self::MAX_ATTEMPTS . ' attempts; the next full reindex will catch it.');
            return;
        }

        $queue[$post_id] = ['action' => $action, 'attempts' => $attempts];
        if (count($queue) > self::MAX_QUEUE) {
            $queue = array_slice($queue, -self::MAX_QUEUE, null, true);
        }
        update_option(self::RETRY_OPTION, $queue, false);

        if (!wp_next_scheduled(self::RETRY_HOOK)) {
            $delay = self::retryDelay($attempts, isset($result['retry_after']) ? (int) $result['retry_after'] : 0);
            wp_schedule_single_event(time() + $delay, self::RETRY_HOOK);
        }
    }

    /**
     * Drop a post from the retry queue.
     *
     * @param int $post_id Post ID.
     */
    private static function dequeue($post_id) {
        $queue = get_option(self::RETRY_OPTION, []);
        if (is_array($queue) && isset($queue[$post_id])) {
            unset($queue[$post_id]);
            update_option(self::RETRY_OPTION, $queue, false);
        }
    }

    /**
     * WP-Cron: retry queued posts, 20 at a time. Each one is taken off the queue and goes back on only if it fails
     * again (with its attempt count carried over). An 'index' entry is looked at again: a post that should no
     * longer be searchable is removed instead; one that is skipped on purpose just leaves the queue.
     */
    public static function processRetryQueue() {
        $queue = get_option(self::RETRY_OPTION, []);
        if (!is_array($queue) || empty($queue)) return;

        foreach (array_slice($queue, 0, 20, true) as $post_id => $item) {
            self::$retrying[$post_id] = (int) ($item['attempts'] ?? 1);
            self::dequeue($post_id);
            if (($item['action'] ?? '') === 'index') {
                $what = self::decide(get_post($post_id));
                if ($what === 'skip' && get_post($post_id)) continue;
                self::queue($post_id, $what === 'index' ? 'index' : 'delete');
            } else {
                self::queue($post_id, 'delete');
            }
        }
        self::flush();
        self::$retrying = [];

        $left = get_option(self::RETRY_OPTION, []);
        if (is_array($left) && !empty($left) && !wp_next_scheduled(self::RETRY_HOOK)) {
            $max_attempts = max(array_map(function ($i) { return (int) ($i['attempts'] ?? 1); }, $left));
            wp_schedule_single_event(time() + self::retryDelay($max_attempts), self::RETRY_HOOK);
        }
    }
}
