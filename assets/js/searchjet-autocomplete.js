document.addEventListener('DOMContentLoaded', function () {
    const SELECTOR = `
        input.search-field, 
        input[type="search"][name="s"],
        .elementor-search-form__input,
        .elementor-widget-search-form input[type="search"],
        .astra-search-box input[type="search"],
        .ast-search-box input[type="search"],
        .oceanwp-mobile-search input[type="search"],
        .site-search input[type="search"],
        .header-search input[type="search"],
        .search-form input[type="search"],
        .wp-block-search__input,
        .kadence-search input[type="search"],
        .generatepress-search input[type="search"],
        .neve-search input[type="search"],
        .hestia-search input[type="search"],
        .storefront-search input[type="search"],
        .divi-search input[type="search"],
        .avada-search input[type="search"],
        .enfold-search input[type="search"],
        .betheme-search input[type="search"],
        .flatsome-search input[type="search"],
        .woodmart-search input[type="search"],
        .porto-search input[type="search"],
        .the7-search input[type="search"],
        .salient-search input[type="search"],
        .bridge-search input[type="search"],
        .jupiter-search input[type="search"],
        .uncode-search input[type="search"],
        .total-search input[type="search"]
    `.replace(/\s+/g, ' ').trim();
    // Every matching search box gets the dropdown, not only the first one: many themes have a second box for
    // phones (Storefront's bottom bar, for example) and hide the first one there. The first box keeps the
    // dropdown exactly as before. Of the others, a WooCommerce product search always gets it; any other search
    // box in a sidebar or widget area (usually a blog search) is left alone.
    const NOT_IN = 'aside, .widget-area, #secondary, .sidebar, .wp-block-widget-area';
    const PRODUCT_SEARCH = 'form.woocommerce-product-search, .widget_product_search';
    const found = Array.prototype.filter.call(document.querySelectorAll(SELECTOR), el => el.tagName === 'INPUT');
    const input = found[0];

    if (!input || typeof SearchJetSettings === 'undefined' || typeof SearchJet === 'undefined') {
        return;
    }
    const inputs = [input].concat(found.slice(1).filter(el => el.closest(PRODUCT_SEARCH) || !el.closest(NOT_IN)));

    // Check if helpers are available
    if (typeof SearchJetHelpers === 'undefined') {
        console.error('SearchJetHelpers not loaded');
        return;
    }

    // Use shared helpers
    const { handleSearchAnalytics, renderProductHit, renderPageHit, groupItems, escapeHtml, formatCurrency, attachClickTracking } = SearchJetHelpers;

    // Create SearchJet Connect instance
    const searchJet = new SearchJet({
        apiKey: SearchJetSettings.key,
        baseUrl: SearchJetSettings.searchApiBaseUrl.replace('/api/v1/search', '/api')
    });
    // Pro and higher: semantic (hybrid) search, keyword search after a 403.
    if (SearchJetHelpers.enableSemanticSearch) SearchJetHelpers.enableSemanticSearch(searchJet.client);
    if (SearchJetHelpers.enableLocalFallback) SearchJetHelpers.enableLocalFallback(searchJet.client);
    if (SearchJetHelpers.enableLanguageFilter) SearchJetHelpers.enableLanguageFilter(searchJet.client);

    // Remember which query failed and how, so a failure can be told apart from a slower reply for newer text.
    const sendSearch = searchJet.client.search.bind(searchJet.client);
    searchJet.client.search = async function (query, state) {
        try {
            return await sendSearch(query, state);
        } catch (err) {
            const m = /Search failed: (\d+)/.exec((err && err.message) || '');
            const e = err instanceof Error ? err : new Error(String(err));
            e.searchjetQuery = String(query || '').trim();
            e.searchjetStatus = m ? parseInt(m[1], 10) : 0;
            throw e;
        }
    };

    // Setup containers
    const wrapper = document.createElement('div');
    wrapper.id = 'searchjet-wrapper';
    input.parentNode.insertBefore(wrapper, input);
    wrapper.appendChild(input);

    const resultsContainer = document.createElement('div');
    resultsContainer.id = 'searchjet-results';
    resultsContainer.style.display = 'none'; // Initially hidden
    wrapper.appendChild(resultsContainer);

    // The other boxes share the one dropdown: it moves under the box the shopper is typing in.
    const wrappers = new Map([[input, wrapper]]);
    inputs.slice(1).forEach(el => {
        const w = document.createElement('div');
        w.className = 'searchjet-extra-wrapper';
        w.style.position = 'relative';
        el.parentNode.insertBefore(w, el);
        w.appendChild(el);
        wrappers.set(el, w);
    });
    let activeInput = input;
    const useInput = el => {
        if (el === activeInput) return;
        activeInput = el;
        resultsContainer.style.display = 'none';
        wrappers.get(el).appendChild(resultsContainer);
    };

    // A box near the right edge of the page (a header search, for example) would open the dropdown off the screen.
    // Keep it inside the window: line it up with the box's right edge when it would overflow.
    const fitDropdown = () => {
        if (resultsContainer.style.display === 'none') return;
        resultsContainer.style.left = '';
        resultsContainer.style.right = '';
        const r = resultsContainer.getBoundingClientRect();
        if (r.right > document.documentElement.clientWidth - 8) {
            resultsContainer.style.left = 'auto';
            resultsContainer.style.right = '0';
        }
        fitObserver.takeRecords();
    };
    const fitObserver = new MutationObserver(fitDropdown);
    fitObserver.observe(resultsContainer, { attributes: true, attributeFilter: ['style'], childList: true });
    window.addEventListener('resize', fitDropdown);

    // ---- Matching categories, brands and tags (2.9.0) -------------------------------------------------------------
    // The reply may carry "suggestions" (WordPress Mode): terms whose name matches what was typed. They show above the
    // results as links to the archive page, and are part of the keyboard list.
    const esc = SearchJetHelpers.escapeHtml || (t => String(t).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])));
    const kindLabel = (kind) => {
        const l = (SearchJetSettings.i18n || {});
        return kind === 'brand' ? (l.suggestBrand || 'Brand') : kind === 'tag' ? (l.suggestTag || 'Tag') : (l.suggestCategory || 'Category');
    };
    function renderSuggestions(results) {
        const old = resultsContainer.querySelector('.searchjet-suggest');
        if (old) old.remove();
        const list = results && Array.isArray(results.suggestions) ? results.suggestions.filter(x => x && x.url && x.name) : [];
        if (!list.length) return;
        const l = (SearchJetSettings.i18n || {});
        let html = '<div class="searchjet-suggest" role="presentation"><div class="searchjet-suggest-title" role="presentation">' + esc(l.suggestBrowse || 'Browse') + '</div>';
        list.slice(0, 4).forEach(x => {
            html += '<a class="searchjet-suggest-hit" href="' + esc(x.url) + '"><span class="searchjet-suggest-name">' + esc(x.name) + '</span><span class="searchjet-suggest-kind">' + esc(kindLabel(x.type)) + '</span></a>';
        });
        html += '</div>';
        resultsContainer.insertAdjacentHTML('afterbegin', html);
    }

    // ---- Recent searches (2.9.0) ------------------------------------------------------------------------------
    // Kept only in this visitor's own browser (localStorage); nothing is sent to the site or anywhere else. Shown when the
    // empty box is focused. Owners can turn it off in SearchJet > Search UI.
    const RECENT_KEY = 'searchjet_recent';
    const RECENT_MAX = 6;
    const recentOn = () => (SearchJetSettings.ui || {}).recentSearches !== false;
    const readRecent = () => {
        try {
            const v = JSON.parse(window.localStorage.getItem(RECENT_KEY) || '[]');
            return Array.isArray(v) ? v.filter(x => typeof x === 'string' && x).slice(0, RECENT_MAX) : [];
        } catch (e) { return []; }
    };
    const writeRecent = (list) => { try { window.localStorage.setItem(RECENT_KEY, JSON.stringify(list.slice(0, RECENT_MAX))); } catch (e) { /* private mode: no recent searches, no harm */ } };
    const rememberQuery = (q) => {
        q = String(q || '').replace(/\s+/g, ' ').trim().slice(0, 80);
        if (!recentOn() || q.length < (SearchJetHelpers.minChars ? SearchJetHelpers.minChars() : 2)) return;
        const low = q.toLowerCase();
        writeRecent([q].concat(readRecent().filter(x => x.toLowerCase() !== low)));
    };
    const clearRecent = () => { try { window.localStorage.removeItem(RECENT_KEY); } catch (e) { /* nothing to clear */ } };
    function showRecent(el) {
        if (!recentOn() || el.value.trim() !== '') return false;
        const list = readRecent();
        if (!list.length) return false;
        useInput(el);
        clearRecentView();
        const l = (SearchJetSettings.i18n || {});
        let html = '<div class="searchjet-recent" role="presentation"><div class="searchjet-recent-head" role="presentation"><span class="searchjet-recent-title">' + esc(l.recentTitle || 'Recent searches') + '</span><button type="button" class="searchjet-recent-clear">' + esc(l.recentClear || 'Clear') + '</button></div>';
        list.forEach(q => { html += '<button type="button" class="searchjet-recent-hit" data-q="' + esc(q) + '">' + esc(q) + '</button>'; });
        html += '</div>';
        // Added next to the hits list, never in place of it: the results widget keeps drawing into its own list.
        resultsContainer.classList.add('is-showing-recent');
        resultsContainer.insertAdjacentHTML('afterbegin', html);
        resultsContainer.style.display = 'block';
        return true;
    }
    function clearRecentView() {
        const old = resultsContainer.querySelector('.searchjet-recent');
        if (old) old.remove();
        resultsContainer.classList.remove('is-showing-recent');
    }
    resultsContainer.addEventListener('click', (e) => {
        const clear = e.target.closest && e.target.closest('.searchjet-recent-clear');
        if (clear) { e.preventDefault(); clearRecent(); resultsContainer.style.display = 'none'; clearRecentView(); try { activeInput.focus({ preventScroll: true }); } catch (err) { /* ignore */ } return; }
        const pick = e.target.closest && e.target.closest('.searchjet-recent-hit');
        if (pick) {
            e.preventDefault();
            activeInput.value = pick.getAttribute('data-q') || '';
            activeInput.dispatchEvent(new Event('input', { bubbles: true }));
            try { activeInput.focus({ preventScroll: true }); } catch (err) { /* ignore */ }
            return;
        }
        const hit = e.target.closest && e.target.closest('a.searchjet-hit, a.searchjet-suggest-hit');
        if (hit) rememberQuery(activeInput.value);
    });
    inputs.forEach(el => {
        el.addEventListener('focus', () => { if (suppressOverlay) return; setTimeout(() => showRecent(el), 0); });
        el.addEventListener('input', () => { if (el.value.trim() === '') setTimeout(() => showRecent(el), 0); });
        if (el.form) el.form.addEventListener('submit', () => rememberQuery(el.value));
    });

    // ---- Keyboard and screen readers (2.8.0) --------------------------------------------------------------------
    // The dropdown is a combobox with a listbox: arrow keys move through the results, Enter opens the chosen one, Escape
    // closes, and a hidden status line tells screen-reader users how many results there are.
    const i18nA = (SearchJetSettings.i18n) || {};
    const uiA = SearchJetSettings.ui || {};
    resultsContainer.setAttribute('role', 'listbox');
    resultsContainer.setAttribute('aria-label', i18nA.resultsLabel || 'Search results');
    inputs.forEach(el => {
        el.setAttribute('role', 'combobox');
        el.setAttribute('aria-autocomplete', 'list');
        el.setAttribute('aria-haspopup', 'listbox');
        el.setAttribute('aria-controls', 'searchjet-results');
        el.setAttribute('aria-expanded', 'false');
    });
    const liveRegion = document.createElement('div');
    liveRegion.id = 'searchjet-live';
    liveRegion.className = 'searchjet-sr-only';
    liveRegion.setAttribute('role', 'status');
    liveRegion.setAttribute('aria-live', 'polite');
    wrapper.appendChild(liveRegion);

    let activeIdx = -1;
    const optionEls = () => Array.prototype.slice.call(resultsContainer.querySelectorAll('a.searchjet-hit, a.searchjet-suggest-hit, button.searchjet-recent-hit'));
    const isOpen = () => resultsContainer.style.display !== 'none' && optionEls().length > 0;
    const setActive = (i) => {
        const opts = optionEls();
        opts.forEach(o => { o.classList.remove('is-active'); o.setAttribute('aria-selected', 'false'); });
        activeIdx = i;
        if (i >= 0 && opts[i]) {
            opts[i].classList.add('is-active');
            opts[i].setAttribute('aria-selected', 'true');
            activeInput.setAttribute('aria-activedescendant', opts[i].id);
            if (opts[i].scrollIntoView) opts[i].scrollIntoView({ block: 'nearest' });
        } else {
            activeInput.removeAttribute('aria-activedescendant');
        }
    };
    const decorate = () => {
        optionEls().forEach((o, n) => {
            o.id = 'searchjet-option-' + (n + 1);
            o.setAttribute('role', 'option');
            o.setAttribute('aria-selected', 'false');
        });
        Array.prototype.forEach.call(resultsContainer.querySelectorAll('.searchjet-group-title'), h => h.setAttribute('role', 'presentation'));
        activeIdx = -1;
        activeInput.removeAttribute('aria-activedescendant');
        const n = optionEls().length;
        const none = resultsContainer.querySelector('.searchjet-no-results');
        if (resultsContainer.style.display === 'none') {
            liveRegion.textContent = '';
        } else if (n) {
            liveRegion.textContent = String(i18nA.liveCount || '%d results. Use the up and down arrow keys, then Enter.').replace('%d', n);
        } else if (none) {
            liveRegion.textContent = i18nA.liveNone || 'No results.';
        }
    };
    const syncExpanded = () => {
        const open = resultsContainer.style.display !== 'none';
        inputs.forEach(el => el.setAttribute('aria-expanded', open && el === activeInput ? 'true' : 'false'));
        if (!open) { setActive(-1); }
    };
    let wasOpen = false;
    new MutationObserver((records) => {
        const open = resultsContainer.style.display !== 'none';
        if (records.some(r => r.type === 'childList') || (open && !wasOpen)) decorate();
        wasOpen = open;
        syncExpanded();
    }).observe(resultsContainer, { childList: true, subtree: true, attributes: true, attributeFilter: ['style'] });

    const hideDropdown = () => { resultsContainer.style.display = 'none'; };
    inputs.forEach(el => el.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            if (!isOpen()) {
                if (e.key === 'ArrowDown' && optionEls().length && el.value.trim()) { useInput(el); resultsContainer.style.display = 'block'; } else { return; }
            }
            e.preventDefault();
            const n = optionEls().length;
            if (!n) return;
            if (e.key === 'ArrowDown') { setActive(activeIdx + 1 >= n ? 0 : activeIdx + 1); }
            else { setActive(activeIdx === 0 ? -1 : (activeIdx < 0 ? n - 1 : activeIdx - 1)); }
        } else if (e.key === 'Enter') {
            const opts = optionEls();
            if (isOpen() && activeIdx >= 0 && opts[activeIdx]) { e.preventDefault(); opts[activeIdx].click(); }
        } else if (e.key === 'Escape') {
            if (isOpen() || overlayEl) { e.preventDefault(); hideDropdown(); closeOverlay(); }
        }
    }));
    document.addEventListener('click', (e) => {
        if (resultsContainer.style.display === 'none') return;
        for (const w of wrappers.values()) { if (w.contains(e.target)) return; }
        hideDropdown();
    });

    // ---- Full-screen search on phones (2.8.0) -----------------------------------------------------------------
    // On a narrow screen, focusing the box opens it full screen: big input, a close button, results below, the page behind
    // does not scroll. Desktop is unchanged. Owners can turn it off or change the width in SearchJet > Search UI.
    const overlayWidth = Math.max(320, Math.min(1200, parseInt(uiA.overlayBreakpoint, 10) || 782));
    const overlayWanted = () => uiA.mobileOverlay !== false && window.matchMedia && window.matchMedia('(max-width: ' + overlayWidth + 'px)').matches;
    let overlayEl = null;
    let suppressOverlay = false;
    const closeButtons = new Map();
    wrappers.forEach((w, el) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'searchjet-overlay-close';
        b.setAttribute('aria-label', i18nA.closeSearch || 'Close search');
        b.innerHTML = '<span aria-hidden="true">&times;</span>';
        b.addEventListener('click', (ev) => { ev.preventDefault(); hideDropdown(); closeOverlay(); });
        w.appendChild(b);
        closeButtons.set(el, b);
    });
    function closeOverlay() {
        if (!overlayEl) return;
        overlayEl.classList.remove('is-overlay');
        document.documentElement.classList.remove('searchjet-overlay-open');
        overlayEl = null;
        suppressOverlay = true;
        try { activeInput.focus({ preventScroll: true }); } catch (err) { /* old browser */ }
        suppressOverlay = false;
    }
    function openOverlay(el) {
        if (suppressOverlay || overlayEl || !overlayWanted()) return;
        useInput(el);
        overlayEl = wrappers.get(el);
        overlayEl.classList.add('is-overlay');
        document.documentElement.classList.add('searchjet-overlay-open');
    }
    inputs.forEach(el => el.addEventListener('focus', () => openOverlay(el)));
    window.addEventListener('resize', () => { if (overlayEl && !overlayWanted()) closeOverlay(); });

    const lang = new URLSearchParams(window.location.search).get('lang') || SearchJetSettings.language || '';

    // Create InstantSearch instance
    const search = searchJet.instantSearch({
        searchParameters: lang ? { filters: `language = "${lang}"` } : {}
    });

    // Typing timings. A reply can come back with 0 hits for a half-typed word ("hoddi") just before the
    // full word ("hoddie") matches, so "No results found" waits until typing has paused.
    // 300 ms: at a normal typing speed (about 200 ms a key) one word is one request, not one per key, which
    // kept the dropdown under the API rate limit (with 150 ms, ~35% of requests got a 429 in tests).
    const DEBOUNCE_MS = 300;
    const EMPTY_STATE_DELAY_MS = 300;
    let lastInputAt = 0;
    let emptyTimer = null;
    let retriedQuery = '';

    // Add custom search widget that uses existing input
    search.addWidget({
        init({ helper }) {
            let debounceTimer;
            let isFirstSearch = true;
            
            const onInput = function() {
                useInput(this);
                const query = this.value.trim();
                retriedQuery = '';
                if (SearchJetHelpers.setHighlightQuery) SearchJetHelpers.setHighlightQuery(query);
                clearTimeout(debounceTimer);
                clearTimeout(emptyTimer);
                lastInputAt = Date.now();
                
                if (!query || (SearchJetHelpers.minChars && query.length < SearchJetHelpers.minChars())) {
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
                    }, DEBOUNCE_MS);
                }
            };
            inputs.forEach(el => el.addEventListener('input', onInput));
        }
    });

    // Only draw a reply that is for what is in the box now. Replies can arrive out of order, and a late
    // reply must not reopen the dropdown after the box was cleared. An empty reply is drawn only once
    // typing has paused; until then the last results stay on screen.
    function withReplyGuard(hitsWidget) {
        const renderHits = hitsWidget.render.bind(hitsWidget);
        hitsWidget.render = function (args) {
            const results = args && args.results;
            const query = results && typeof results.query === 'string' ? results.query.trim() : '';
            if (!query || query !== activeInput.value.trim()) {
                return;
            }
            clearTimeout(emptyTimer);

            const show = () => {
                clearRecentView();
                renderHits(args);
                renderSuggestions(results);
                resultsContainer.style.display = 'block';
            };
            if (results.hits && results.hits.length) {
                show();
                return;
            }
            const wait = lastInputAt + EMPTY_STATE_DELAY_MS - Date.now();
            if (wait <= 0) {
                show();
                return;
            }
            emptyTimer = setTimeout(() => {
                if (query === activeInput.value.trim()) {
                    show();
                }
            }, wait);
        };
        return hitsWidget;
    }

    // Add hits widget
    search.addWidget(
        withReplyGuard(SearchJet.widgets.hits({
            container: '#searchjet-results',
            templates: {
                item: (hit) => {
                    const isProduct = hit.type === 'product' || (hit.url && hit.url.includes('/product/'));
                    const position = hit._position || 0;
                    return isProduct ? renderProductHit(hit, position) : renderPageHit(hit, position);
                },
                empty: () => SearchJetHelpers.renderEmptyState ? SearchJetHelpers.renderEmptyState(search.helper.state.query) : `<div class="searchjet-no-results"><em>No results found.</em></div>`,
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
                const grouped = groupItems(items);

                // Attach click tracking after render
                setTimeout(() => {
                    attachClickTracking(resultsContainer, query);
                    if (SearchJetHelpers.showRecoveryNote) SearchJetHelpers.showRecoveryNote(resultsContainer, query);
                }, 100);

                return grouped;
            }
        }))
    );

    // Start the search
    search.start();

    // A failed search (rate limit, server error, network) must not leave old results under the box.
    // A failure for text that is no longer in the box is ignored: a newer search is on its way.
    // A 429 is the API's rate limit for this visitor (30 searches a minute), not an outage: what is on screen
    // stays, and the search is tried once more a moment later. Anything else (server error, network): the
    // dropdown closes and clears; pressing Enter still reaches the results page, which has its own fallback.
    if (search.helper && typeof search.helper.on === 'function') {
        search.helper.on('error', function (err) {
            const failed = err && typeof err.searchjetQuery === 'string' ? err.searchjetQuery : String(search.helper.state.query || '').trim();
            const status = (err && err.searchjetStatus) || 0;
            const current = activeInput.value.trim();
            if (!current || failed !== current) {
                return;
            }
            if (status === 429) {
                if (retriedQuery !== current) {
                    retriedQuery = current;
                    setTimeout(() => {
                        if (activeInput.value.trim() === current) {
                            search.helper.setQuery(current).search();
                        }
                    }, 1500);
                }
                return;
            }
            console.error('SearchJet: search failed' + (status ? ' (' + status + ')' : ''), err);
            clearTimeout(emptyTimer);
            resultsContainer.style.display = 'none';
            const list = resultsContainer.querySelector('.searchjet-hits');
            if (list) {
                list.innerHTML = '';
            }
        });
    }

    // Apply the configured "Max Results" setting to the dropdown
    const maxResults = parseInt(SearchJetSettings.ui && SearchJetSettings.ui.maxResults, 10);
    if (search.helper && maxResults > 0) {
        search.helper.state.hitsPerPage = maxResults;
    }
});