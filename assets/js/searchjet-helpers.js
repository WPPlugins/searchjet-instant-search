/**
 * SearchJet Common Helper Functions
 * Shared utilities for analytics, logging, and rendering
 */
window.SearchJetHelpers = (function() {
    'use strict';

    // Logging and analytics setup
    const BATCH_LOG_KEY = 'searchjet_log_batch';
    let logQueue = JSON.parse(sessionStorage.getItem(BATCH_LOG_KEY) || '[]');
    let logTimer;

    function shouldLogSearch(query) {
        const normalized = query.toLowerCase().trim();
        const logged = logQueue.map(item => item.query);
        return !logged.includes(normalized);
    }

    function queueLog(query, resultCount) {
        const normalized = query.toLowerCase().trim();
        logQueue.push({
            query: normalized,
            results: resultCount,
            ts: Date.now(),
            filters: SearchJetSettings.filters || null,
            referer: document.referrer || null,
            user_agent: navigator.userAgent || null,
            session_id: SearchJetSettings.session_id || null,
            ip: SearchJetSettings.ip || null
        });
        if (logQueue.length > 50) {
            logQueue = logQueue.slice(-50);
        }
        sessionStorage.setItem(BATCH_LOG_KEY, JSON.stringify(logQueue));
    }

    function scheduleLog(query, resultCount) {
        clearTimeout(logTimer);
        logTimer = setTimeout(() => {
            if (query && shouldLogSearch(query)) {
                queueLog(query, resultCount);
            }
        }, 1000);
    }

    function reportZeroResult(q, total) {
        try {
            const url = (window.SearchJetSettings && SearchJetSettings.eventsEndpoint) || '';
            if (!url) return;

            const headers = { 'Content-Type': 'application/json' };
            if (SearchJetSettings && SearchJetSettings.requireEventNonce === 1 && SearchJetSettings.restNonce) {
                headers['X-WP-Nonce'] = SearchJetSettings.restNonce;
            }

            fetch(url, {
                method: 'POST',
                headers,
                body: JSON.stringify({ type: 'zero_result', q, total: Number(total) || 0 }),
                keepalive: true
            }).catch(() => {});
        } catch (_) {
            // no-op
        }
    }

    function trackGA4Search(query, resultCount) {
        if (SearchJetSettings?.integrations?.ga4 && typeof gtag === 'function') {
            gtag('event', 'search_performed', {
                search_term: query,
                results_count: resultCount
            });
        }
    }

    function trackClick(documentId, position, query = null, searchId = null) {
        try {
            const url = (window.SearchJetSettings && SearchJetSettings.clickAnalyticsEndpoint) || '';
            if (!url) return;

            const payload = {
                document_id: documentId,
                position: position,
                query: query || sessionStorage.getItem('searchjet_last_query') || null,
                session_id: SearchJetSettings.session_id || null,
            };
            // Ties the click to the search that showed the result ("found results, nobody clicked").
            if (searchId) payload.search_id = searchId;

            fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload),
                keepalive: true
            }).catch(() => {});
        } catch (_) {
            // no-op
        }
    }

    function attachClickTracking(container, query) {
        if (!container) return;

        const links = container.querySelectorAll('a.searchjet-hit');
        links.forEach((link, index) => {
            link.addEventListener('click', function(e) {
                const documentId = this.dataset.documentId || this.href;
                const position = parseInt(this.dataset.position) || (index + 1);
                const reply = replyFor(query);
                trackClick(documentId, position, query, reply ? reply.searchId : null);
            });
        });
    }

    function handleSearchAnalytics(query, items) {
        if (!query) return;

        // Store last query for click tracking
        sessionStorage.setItem('searchjet_last_query', query);

        scheduleLog(query, items.length);
        trackGA4Search(query, items.length);

        if (items.length === 0) {
            reportZeroResult(query, 0);
        }
    }

    // Safe for element text and for quoted attribute values (also escapes " and ').
    function escapeHtml(text) {
        if (text === null || text === undefined) return '';
        return String(text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    // WordPress stores term names HTML-encoded ("Jackets &amp; Coats"). Decode once, then escape,
    // so the name shows as written and still cannot inject markup. DOMParser documents are inert.
    function decodeEntities(text) {
        if (text === null || text === undefined) return '';
        if (typeof DOMParser === 'undefined') return String(text);
        return new DOMParser().parseFromString(String(text), 'text/html').documentElement.textContent;
    }

    function sanitizeUrl(url) {
        if (!url) return '#';
        // Only allow http, https, and relative URLs
        const trimmed = String(url).trim();
        if (/^(https?:\/\/|\/|#)/i.test(trimmed)) {
            return escapeHtml(trimmed);
        }
        return '#';
    }

    function formatCurrency(amount, currency) {
        const symbols = {
            BDT: '৳', USD: '$', EUR: '€', GBP: '£', INR: '₹', AUD: 'A$',
            CAD: 'C$', JPY: '¥', CNY: '¥', AED: 'د.إ', SAR: '﷼', CHF: 'CHF',
            SEK: 'kr', NOK: 'kr', DKK: 'kr', PLN: 'zł', RUB: '₽', ZAR: 'R',
            TRY: '₺', MXN: 'MX$', BRL: 'R$', NZD: 'NZ$', HKD: 'HK$',
            SGD: 'S$', MYR: 'RM', THB: '฿', KRW: '₩', VND: '₫', NGN: '₦',
            PKR: '₨', EGP: 'E£'
        };
        const symbol = symbols[currency] || currency || '';
        return symbol + amount;
    }

    // WooCommerce stock statuses we know: fixed CSS class + translated label (from PHP).
    const STOCK_STATUSES = {
        instock: 'inStock',
        outofstock: 'outOfStock',
        onbackorder: 'onBackorder'
    };

    function renderStock(status) {
        const key = STOCK_STATUSES[status];
        if (key) {
            const label = SearchJetSettings?.i18n?.[key] || status;
            return `<div class="hit-stock ${status}">${escapeHtml(label)}</div>`;
        }
        return `<div class="hit-stock">${escapeHtml(status)}</div>`;
    }

    // Keyword highlighting (2.6.0): the words the visitor typed, wrapped in <mark> inside titles and descriptions.
    let highlightQueryText = '';
    function setHighlightQuery(q) {
        highlightQueryText = String(q || '');
    }
    function highlightWords() {
        let q = highlightQueryText;
        if (!q) {
            try { q = new URLSearchParams(window.location.search).get('s') || ''; } catch (e) { q = ''; }
        }
        const seen = {};
        return q.toLowerCase().split(/[\s,.;:!?"'()\[\]{}<>\/\\|+*=_-]+/).filter(function (w) {
            if (w.length < 2 || seen[w]) return false;
            seen[w] = true;
            return true;
        }).slice(0, 6);
    }
    // Letters before the dropdown searches (Search UI setting, 1 to 5).
    function minChars() {
        const n = parseInt(SearchJetSettings?.ui?.minChars, 10);
        return n >= 1 && n <= 5 ? n : 1; // before 2.6.0 the dropdown searched from the first letter
    }
    // Escaped HTML of `text` with the typed words marked. Escapes every piece itself, so it is safe to place in markup.
    function highlight(text) {
        const plain = String(text == null ? '' : text);
        if (SearchJetSettings?.ui?.highlightTerms === false) return escapeHtml(plain);
        const words = highlightWords();
        if (!words.length) return escapeHtml(plain);
        const pattern = words.sort(function (a, b) { return b.length - a.length; })
            .map(function (w) { return w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); }).join('|');
        let parts;
        try { parts = plain.split(new RegExp('(' + pattern + ')', 'gi')); } catch (e) { return escapeHtml(plain); }
        return parts.map(function (piece, i) {
            return i % 2 === 1 ? '<mark class="searchjet-highlight' + (SearchJetSettings?.ui?.highlightStyle === 'bold' ? ' searchjet-highlight--bold' : '') + '">' + escapeHtml(piece) + '</mark>' : escapeHtml(piece);
        }).join('');
    }

    function renderProductHit(hit, position = 0) {
        if (hit.type === 'section-header') {
            return `<h2 class="searchjet-group-title">${escapeHtml(hit.title)} (${escapeHtml(hit.count)})</h2>`;
        }

        const showThumb = SearchJetSettings?.ui?.showThumbnail ?? true;
        const showPrice = SearchJetSettings?.ui?.showPrice ?? true;
        const showExcerpts = SearchJetSettings?.ui?.showExcerpts ?? true;
        const showRating = SearchJetSettings?.ui?.showRating ?? true;
        const showStock = SearchJetSettings?.ui?.showStock ?? true;
        const showCategory = SearchJetSettings?.ui?.showCategory ?? true;

        const price = hit.sale_price !== undefined ? hit.sale_price : hit.price;
        const hasSale = typeof hit.sale_price !== 'undefined' && hit.sale_price !== null;
        // Documents written by the save hook before 2.0.9 have no currency: use the store's.
        const currency = hit.currency || SearchJetSettings?.currency || '';

        // Default product image if no thumbnail
        const defaultImage = 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iNDgiIGhlaWdodD0iNDgiIHZpZXdCb3g9IjAgMCA0OCA0OCIgZmlsbD0ibm9uZSIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj4KPHJlY3Qgd2lkdGg9IjQ4IiBoZWlnaHQ9IjQ4IiBmaWxsPSIjRjVGNUY3Ii8+CjxwYXRoIGQ9Ik0yNCAzNkMzMC42Mjc0IDM2IDM2IDMwLjYyNzQgMzYgMjRDMzYgMTcuMzcyNiAzMC42Mjc0IDEyIDI0IDEyQzE3LjM3MjYgMTIgMTIgMTcuMzcyNiAxMiAyNEMxMiAzMC42Mjc0IDE3LjM3MjYgMzYgMjQgMzYiIGZpbGw9IiNEMUQxRDYiLz4KPC9zdmc+';
        // Before 2.0.9 the save hook stored only `image`, not `thumbnail`.
        const rawImage = hit.thumbnail || hit.image;
        const imageUrl = rawImage ? sanitizeUrl(String(rawImage)) : defaultImage;
        // Before 2.0.9 the save hook stored `stock`, not `stock_status`.
        const stockStatus = hit.stock_status || hit.stock || '';

        const documentId = hit.id || hit.url || '';

        return `
            <a href="${sanitizeUrl(hit.url)}" class="searchjet-hit product-hit" data-document-id="${escapeHtml(documentId)}" data-position="${position}">
                ${showThumb ? `<img src="${imageUrl}" alt="${escapeHtml(hit.title || '')}" class="product-image" loading="lazy">` : ''}
                <div class="hit-content">
                    <div class="hit-title">${highlight(hit.title || 'Untitled')}</div>
                    ${showExcerpts && hit.excerpt ? `<div class="hit-description">${highlight(hit.excerpt)}</div>` : ''}
                    <div class="hit-meta">
                        ${showCategory && hit.categories && hit.categories.length ? `<div class="hit-category">${[].concat(hit.categories).map(c => escapeHtml(decodeEntities(c))).join(', ')}</div>` : ''}
                        ${showRating && hit.rating ? `<div class="hit-rating">★ ${escapeHtml(hit.rating)}${hit.rating_count ? ` (${escapeHtml(hit.rating_count)})` : ''}</div>` : ''}
                        ${showStock && stockStatus ? renderStock(String(stockStatus)) : ''}
                        ${showPrice && price ? `<div class="hit-price">${hasSale ? `<span class="sale-price">${escapeHtml(formatCurrency(price, currency))}</span> <span class="regular-price">${escapeHtml(formatCurrency(hit.regular_price || '', currency))}</span>` : `${escapeHtml(formatCurrency(price, currency))}`}</div>` : ''}
                    </div>
                </div>

            </a>
        `;
    }
    
    function renderPageHit(hit, position = 0) {
        if (hit.type === 'section-header') {
            return `<h2 class="searchjet-group-title">${escapeHtml(hit.title)} (${escapeHtml(hit.count)})</h2>`;
        }

        const showExcerpts = SearchJetSettings?.ui?.showExcerpts ?? true;
        const documentId = hit.id || hit.url || '';

        return `
            <a href="${sanitizeUrl(hit.url)}" class="searchjet-hit page-hit" data-document-id="${escapeHtml(documentId)}" data-position="${position}">
                <div class="page-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6zM16 18H8v-2h8v2zm0-4H8v-2h8v2zm-3-5V3.5L18.5 9H13z"/>
                    </svg>
                </div>
                <div class="hit-content">
                    <div class="hit-title">${highlight(hit.title || 'Untitled')}</div>
                    ${showExcerpts && hit.excerpt ? `<div class="hit-description">${highlight(hit.excerpt)}</div>` : ''}
                </div>
            </a>
        `;
    }

    function groupItems(items) {
        // Add position to each item
        const itemsWithPosition = items.map((item, index) => ({
            ...item,
            _position: index + 1
        }));

        const products = itemsWithPosition.filter(item => item.type === 'product' || (item.url && item.url.includes('/product/')));
        const pages = itemsWithPosition.filter(item => item.type !== 'product' && !(item.url && item.url.includes('/product/')));

        let grouped = [];
        if (products.length > 0) {
            grouped.push({ type: 'section-header', title: 'Products', count: products.length });
            grouped = grouped.concat(products);
        }
        if (pages.length > 0) {
            grouped.push({ type: 'section-header', title: 'Pages', count: pages.length });
            grouped = grouped.concat(pages);
        }

        return grouped;
    }

    // ---------- Semantic (hybrid) search, Pro plan and higher (since 2.2.3) ----------
    // SearchJetSettings.semantic = { enabled, ratio } comes from PlanManager::semantic_search_settings().
    // A 403 (plan without semantic search, or turned off for the site) is retried at once as a keyword
    // search, and semantic search is not asked for again in this browser session.
    const SEMANTIC_OFF_KEY = 'searchjet_semantic_off';
    let semanticRefused = false;
    try { semanticRefused = sessionStorage.getItem(SEMANTIC_OFF_KEY) === '1'; } catch (e) { /* storage blocked */ }

    function semanticParams() {
        const s = (typeof SearchJetSettings !== 'undefined' && SearchJetSettings.semantic) || null;
        if (!s || !s.enabled || semanticRefused) return null;
        const ratio = Number(s.ratio);
        return { semantic: 'true', semanticRatio: String(isFinite(ratio) ? Math.min(1, Math.max(0, ratio)) : 0.5) };
    }

    function markSemanticRefused() {
        semanticRefused = true;
        try { sessionStorage.setItem(SEMANTIC_OFF_KEY, '1'); } catch (e) { /* storage blocked */ }
    }

    // The first semantic request of the page. Requests made while it is pending (typing) wait for its answer,
    // so a site SearchJet refuses gets one 403, not one per keystroke.
    let semanticFirst = null;

    // Add the semantic parameters to a URL of the search API and fetch it; on a 403 fetch it again without them.
    async function fetchSearch(url, options) {
        if (semanticFirst) { try { await semanticFirst; } catch (e) { /* network error: decided below */ } }
        const extra = semanticParams();
        if (!extra) return fetch(url, options);
        const u = new URL(url, window.location.href);
        Object.keys(extra).forEach(k => u.searchParams.set(k, extra[k]));
        const pending = fetch(u.toString(), options);
        if (!semanticFirst) semanticFirst = pending;
        const r = await pending;
        if (r.status !== 403) return r;
        markSemanticRefused();
        return fetch(url, options);
    }

    // Cloud Mode fallback (2.5.0): when the service cannot answer (monthly limit reached, rate limit, outage), searches
    // go to this site's own search table instead. The site only offers it when the table is built; without it the
    // scripts fall back to the theme's own search as before. After one failure, the next minute goes straight to the table.
    const DOWN_KEY = 'searchjetCloudDownUntil';
    function localFallbackUrl() {
        return (typeof SearchJetSettings !== 'undefined' && SearchJetSettings.mode === 'cloud' && SearchJetSettings.localFallbackUrl) || '';
    }
    function cloudIsDown() {
        try { return Number(sessionStorage.getItem(DOWN_KEY)) > Date.now(); } catch (e) { return false; }
    }
    function markCloudDown() {
        try { sessionStorage.setItem(DOWN_KEY, String(Date.now() + 60000)); } catch (e) { /* no storage */ }
    }
    function enableLocalFallback(client) {
        if (!client || typeof client.search !== 'function' || client.__searchjetFallback || !localFallbackUrl()) return client;
        const original = client.search.bind(client);
        client.__searchjetFallback = true;
        const viaLocal = async (query, state = {}) => {
            const perPage = state.hitsPerPage || 10;
            const params = new URLSearchParams({ q: query, limit: perPage, offset: state.page ? state.page * perPage : 0 });
            if (state.filters) params.set('filters', state.filters);
            const base = localFallbackUrl();
            const r = await fetch(base + (base.indexOf('?') === -1 ? '?' : '&') + params.toString()); // plain permalinks: the address has a ? already
            if (!r.ok) throw new Error(`Search failed: ${r.status}`);
            const n = await r.json();
            const limit = n.limit || perPage;
            return {
                hits: n.results || [], nbHits: n.total || 0,
                page: Math.floor((n.offset || 0) / limit), nbPages: Math.ceil((n.total || 0) / limit),
                hitsPerPage: limit, processingTimeMS: n.processingTimeMS || 0,
                query, params: params.toString(), searchId: null, recovery: null, didYouMean: null
            };
        };
        client.search = async function (query, state = {}) {
            if (cloudIsDown()) return viaLocal(query, state);
            try {
                return await original(query, state);
            } catch (e) {
                markCloudDown();
                return viaLocal(query, state);
            }
        };
        return client;
    }

    // The language the visitor is browsing in ("" on a single-language site): the page's ?lang= or the site's
    // current language. Only a plain code is accepted, because it is placed inside a filter expression.
    function currentLanguage() {
        let lang = '';
        try { lang = new URLSearchParams(window.location.search).get('lang') || ''; } catch (e) { /* no URL API */ }
        if (!lang && typeof SearchJetSettings !== 'undefined') lang = SearchJetSettings.language || '';
        return /^[A-Za-z]{2,3}([-_][A-Za-z0-9]{2,8})?$/.test(lang) ? lang.toLowerCase() : '';
    }

    // The bundled client ignores instantSearch({ searchParameters }), so the language filter was never sent from
    // the dropdown. This wraps client.search() to add `language = "xx"` to every request that has no filter of its own.
    function enableLanguageFilter(client) {
        if (!client || typeof client.search !== 'function' || client.__searchjetLanguage) return client;
        const lang = currentLanguage();
        if (!lang) return client;
        const original = client.search.bind(client);
        client.__searchjetLanguage = true;
        client.search = function (query, state = {}) {
            return original(query, Object.assign({}, state, { filters: state.filters || `language = "${lang}"` }));
        };
        return client;
    }

    // Make a SearchJet Connect client (searchjet-connect.min.js) send the semantic parameters. The bundled
    // client only sends q, limit, offset and filters, so its search() is replaced by one that sends the same
    // request plus semantic/semanticRatio and returns the same result shape. Off: the client is left as is.
    function enableSemanticSearch(client) {
        if (!client || typeof client.search !== 'function' || client.__searchjetSemantic) return client;
        const original = client.search.bind(client);
        const cache = new Map();
        client.__searchjetSemantic = true;
        client.search = async function (query, state = {}) {
            if (!semanticParams()) return original(query, state);
            const perPage = state.hitsPerPage || 10;
            const params = new URLSearchParams({ q: query, limit: perPage, offset: state.page ? state.page * perPage : 0 });
            if (state.filters) params.set('filters', state.filters);
            const key = params.toString();
            if (cache.has(key)) return cache.get(key);
            const r = await fetchSearch(`${client.baseUrl}/v1/search?${key}`, {
                headers: { Authorization: `Bearer ${client.apiKey}`, 'Content-Type': 'application/json' }
            });
            if (!r.ok) throw new Error(`Search failed: ${r.status}`);
            const n = await r.json();
            const limit = n.limit || perPage;
            const out = {
                hits: n.results || [], nbHits: n.total || 0,
                page: Math.floor((n.offset || 0) / limit), nbPages: Math.ceil((n.total || 0) / limit),
                hitsPerPage: limit, processingTimeMS: n.processingTimeMS || n.processing_time_ms || 0,
                query, params: key,
                searchId: n.search_id || null, recovery: n.recovery || null, didYouMean: n.did_you_mean || null
            };
            if (cache.size >= 50) cache.delete(cache.keys().next().value);
            cache.set(key, out);
            return out;
        };
        return trackReplies(client);
    }

    // The newest reply for each query typed (search id, and how a no-result search was recovered). Clicks send the
    // id back, and the "showing results for" note is drawn from it. The bundled client keeps these fields on
    // every reply (searchId, recovery, didYouMean); a reply without them is remembered with nulls.
    const replies = new Map();

    function replyKey(query) {
        return String(query || '').trim().toLowerCase();
    }

    function replyFor(query) {
        return replies.get(replyKey(query)) || null;
    }

    function trackReplies(client) {
        if (!client || typeof client.search !== 'function' || client.__searchjetReplies) return client;
        const inner = client.search.bind(client);
        client.__searchjetReplies = true;
        client.search = async function (query, state) {
            const reply = await inner(query, state);
            if (reply && typeof reply === 'object') {
                const key = replyKey(query);
                replies.delete(key);
                replies.set(key, { searchId: reply.searchId || null, recovery: reply.recovery || null, didYouMean: reply.didYouMean || null });
                if (replies.size > 50) replies.delete(replies.keys().next().value);
            }
            return reply;
        };
        return client;
    }

    // When nothing matched exactly and the API found something close, say so above the hits: the shopper
    // must not take "kraft" results for an exact match. Removes an earlier note when there is nothing to say.
    function showRecoveryNote(container, query) {
        if (!container) return;
        const old = container.querySelector('.searchjet-recovery');
        if (old) old.remove();
        const reply = replyFor(query);
        const rec = reply && reply.recovery;
        if (!rec || !rec.strategy || !container.querySelector('a.searchjet-hit')) return;
        const i18n = (window.SearchJetSettings && SearchJetSettings.i18n) || {};
        const shown = String(rec.query || '').trim();
        const asked = String(query || '').trim();
        let text;
        if (rec.strategy === 'did_you_mean' && shown) {
            text = (i18n.recoveryDidYouMean || 'No results for "%1$s". Showing results for "%2$s".');
        } else if (rec.strategy === 'relaxed' && shown) {
            text = (i18n.recoveryRelaxed || 'No exact match for "%1$s". Showing results for "%2$s".');
        } else if (rec.strategy === 'semantic') {
            text = (i18n.recoveryClosest || 'No exact match for "%1$s". Closest matches:');
        } else {
            return;
        }
        const note = document.createElement('div');
        note.className = 'searchjet-recovery';
        note.setAttribute('role', 'status');
        // textContent, never innerHTML: the query is whatever the visitor typed.
        note.textContent = text.replace(/%([12])\$s/g, (m, n) => (n === '1' ? asked : shown));
        container.insertBefore(note, container.firstChild);
    }

    // Initialize periodic log flushing
    function initLogFlushing() {
        setInterval(() => {
            if (logQueue.length && SearchJetSettings.logApiUrl) {
                const payload = new Blob([JSON.stringify(logQueue)], { type: 'application/json' });
                navigator.sendBeacon(SearchJetSettings.logApiUrl, payload);
                sessionStorage.removeItem(BATCH_LOG_KEY);
                logQueue = [];
            }
        }, 15000);

        window.addEventListener('beforeunload', () => {
            if (logQueue.length && SearchJetSettings.logApiUrl) {
                const payload = new Blob([JSON.stringify(logQueue)], { type: 'application/json' });
                navigator.sendBeacon(SearchJetSettings.logApiUrl, payload);
                sessionStorage.removeItem(BATCH_LOG_KEY);
                logQueue = [];
            }
        });
    }

    // Auto-initialize log flushing
    if (typeof SearchJetSettings !== 'undefined') {
        initLogFlushing();
    }

    // Public API
    // When nothing matched: say so plainly and offer the next step (since 2.8.0), instead of a dead end.
    function renderEmptyState(query) {
        const st = window.SearchJetSettings || {};
        const i18n = st.i18n || {};
        const q = String(query || '').trim();
        const fmt = (t, v) => String(t).replace('%s', v);
        const cats = Array.isArray(st.emptyCategories) ? st.emptyCategories.filter(c => c && c.url && c.name) : [];
        const all = (st.homeUrl || '/').replace(/\/?$/, '/') + '?s=' + encodeURIComponent(q);
        let html = '<div class="searchjet-no-results">';
        html += '<p class="searchjet-empty-title"><strong>' + escapeHtml(q ? fmt(i18n.emptyTitle || 'No results for "%s"', q) : (i18n.emptyNone || 'No results found.')) + '</strong></p>';
        html += '<p class="searchjet-empty-tip">' + escapeHtml(i18n.emptyTip || 'Check the spelling, or try a shorter or different word.') + '</p>';
        if (cats.length) {
            html += '<p class="searchjet-empty-lead">' + escapeHtml(i18n.emptyBrowse || 'Or browse:') + '</p><ul class="searchjet-empty-cats">';
            cats.slice(0, 5).forEach(c => { html += '<li><a href="' + escapeHtml(c.url) + '">' + escapeHtml(c.name) + '</a></li>'; });
            html += '</ul>';
        }
        if (q) {
            html += '<p class="searchjet-empty-all"><a href="' + escapeHtml(all) + '">' + escapeHtml(fmt(i18n.emptyAll || 'Search the whole site for "%s"', q)) + '</a></p>';
        }
        return html + '</div>';
    }

    return {
        scheduleLog,
        reportZeroResult,
        trackGA4Search,
        trackClick,
        attachClickTracking,
        handleSearchAnalytics,
        escapeHtml,
        decodeEntities,
        sanitizeUrl,
        formatCurrency,
        renderProductHit,
        renderPageHit,
        setHighlightQuery,
        renderEmptyState,
        highlight,
        minChars,
        groupItems,
        semanticParams,
        fetchSearch,
        enableSemanticSearch,
        enableLanguageFilter,
        enableLocalFallback,
        localFallbackUrl,
        cloudIsDown,
        markCloudDown,
        currentLanguage,
        trackReplies,
        showRecoveryNote
    };
})();
