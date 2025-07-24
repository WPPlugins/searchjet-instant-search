<?php
use SearchJet\Frontend\SearchOverride;

get_header();

$search_term = get_search_query();
$results = \SearchJet\Frontend\SearchOverride::querySearchJetAPI($search_term);
?>

<div class="searchjet-results-wrapper" style="max-width: 800px; margin: 2rem auto; padding: 1rem;">
    <h1>Search Results for: "<?php echo esc_html($search_term); ?>"</h1>

    <?php if (!empty($results)) : ?>
        <ul style="list-style: none; padding: 0;">
            <?php foreach ($results as $result) : ?>
                <li style="margin-bottom: 1.5rem;">
                    <h2 style="margin-bottom: 0.25rem;">
                        <a href="<?php echo esc_url($result['url']); ?>">
                            <?php echo esc_html($result['title']); ?>
                        </a>
                    </h2>
                    <p><?php echo esc_html($result['excerpt'] ?? ''); ?></p>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php else : ?>
        <p>No results found. Please try a different search.</p>
    <?php endif; ?>
</div>

<?php get_footer(); ?>