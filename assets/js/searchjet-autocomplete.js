document.addEventListener('DOMContentLoaded', function () {
    const input = document.querySelector('input.search-field, input[type="search"][name="s"]');

    if (!input || typeof SearchJetSettings === 'undefined' || typeof SearchJet === 'undefined') {
        return;
    }

    // Check if helpers are available
    if (typeof SearchJetHelpers === 'undefined') {
        console.error('SearchJetHelpers not loaded');
        return;
    }

    // Use shared helpers
    const { handleSearchAnalytics, renderProductHit, renderPageHit, groupItems, escapeHtml, formatCurrency } = SearchJetHelpers;

    // Create SearchJet Connect instance
    const searchJet = new SearchJet({
        apiKey: SearchJetSettings.key,
        baseUrl: SearchJetSettings.searchApiBaseUrl.replace('/api/v1/search', '/api')
    });

    // Setup containers
    const wrapper = document.createElement('div');
    wrapper.id = 'searchjet-wrapper';
    input.parentNode.insertBefore(wrapper, input);
    wrapper.appendChild(input);

    const resultsContainer = document.createElement('div');
    resultsContainer.id = 'searchjet-results';
    resultsContainer.style.display = 'none'; // Initially hidden
    wrapper.appendChild(resultsContainer);

    // Create InstantSearch instance
    const search = searchJet.instantSearch();

    // Add custom search widget that uses existing input
    search.addWidget({
        init({ helper }) {
            let debounceTimer;
            let isFirstSearch = true;
            
            input.addEventListener('input', function() {
                const query = this.value.trim();
                clearTimeout(debounceTimer);
                
                if (!query) {
                    resultsContainer.style.display = 'none';
                    isFirstSearch = true;
                    return;
                }
                
                // First search is instant, subsequent searches are debounced
                if (isFirstSearch) {
                    isFirstSearch = false;
                    helper.setQuery(query).search();
                } else {
                    debounceTimer = setTimeout(() => {
                        helper.setQuery(query).search();
                    }, 100);
                }
            });
        },
        render({ results }) {
            // Show/hide results container based on query
            const hasQuery = results && results.query && results.query.trim();
            resultsContainer.style.display = hasQuery ? 'block' : 'none';
        }
    });

    // Add hits widget
    search.addWidget(
        SearchJet.widgets.hits({
            container: '#searchjet-results',
            templates: {
                item: (hit) => {
                    const isProduct = hit.type === 'product' || (hit.url && hit.url.includes('/product/'));
                    return isProduct ? renderProductHit(hit) : renderPageHit(hit);
                },
                empty: () => `<div class="searchjet-no-results"><em>No results found.</em></div>`,
                footer: (results) => {
                    if (!results.hits || results.hits.length === 0) return '';
                    return `
                        <div class="searchjet-footer">
                            Press <strong>enter</strong> to select, <strong>↑↓</strong> to navigate, <strong>esc</strong> to dismiss
                        </div>
                    `;
                }
            },
            transformItems: (items) => {
                const query = search.helper.state.query;
                handleSearchAnalytics(query, items);
                return groupItems(items);
            }
        })
    );

    // Start the search
    search.start();
});