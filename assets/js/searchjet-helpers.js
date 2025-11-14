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
            if (shouldLogSearch(query)) {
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

    function handleSearchAnalytics(query, items) {
        if (!query) return;
        
        scheduleLog(query, items.length);
        trackGA4Search(query, items.length);
        
        if (items.length === 0) {
            reportZeroResult(query, 0);
        }
    }

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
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

    function renderProductHit(hit) {
        if (hit.type === 'section-header') {
            return `<h2 class="searchjet-group-title">${hit.title} (${hit.count})</h2>`;
        }
        
        const showThumb = SearchJetSettings?.ui?.showThumbnail ?? true;
        const showPrice = SearchJetSettings?.ui?.showPrice ?? true;
        const showExcerpts = SearchJetSettings?.ui?.showExcerpts ?? true;
        const showRating = SearchJetSettings?.ui?.showRating ?? true;
        const showStock = SearchJetSettings?.ui?.showStock ?? true;
        const showCategory = SearchJetSettings?.ui?.showCategory ?? true;
        
        const price = hit.sale_price !== undefined ? hit.sale_price : hit.price;
        const hasSale = typeof hit.sale_price !== 'undefined' && hit.sale_price !== null;
        const currency = hit.currency || '';
        
        // Default product image if no thumbnail
        const defaultImage = 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iNDgiIGhlaWdodD0iNDgiIHZpZXdCb3g9IjAgMCA0OCA0OCIgZmlsbD0ibm9uZSIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj4KPHJlY3Qgd2lkdGg9IjQ4IiBoZWlnaHQ9IjQ4IiBmaWxsPSIjRjVGNUY3Ii8+CjxwYXRoIGQ9Ik0yNCAzNkMzMC42Mjc0IDM2IDM2IDMwLjYyNzQgMzYgMjRDMzYgMTcuMzcyNiAzMC42Mjc0IDEyIDI0IDEyQzE3LjM3MjYgMTIgMTIgMTcuMzcyNiAxMiAyNEMxMiAzMC42Mjc0IDE3LjM3MjYgMzYgMjQgMzYiIGZpbGw9IiNEMUQxRDYiLz4KPC9zdmc+';
        const imageUrl = hit.thumbnail || defaultImage;
        
        return `
            <a href="${hit.url || '#'}" class="searchjet-hit product-hit">
                ${showThumb ? `<img src="${imageUrl}" alt="${hit.title || ''}" class="product-image" loading="lazy">` : ''}
                <div class="hit-content">
                    <div class="hit-title">${escapeHtml(hit.title || 'Untitled')}</div>
                    ${showExcerpts && hit.excerpt ? `<div class="hit-description">${escapeHtml(hit.excerpt)}</div>` : ''}
                    <div class="hit-meta">
                        ${showCategory && hit.categories && hit.categories.length ? `<div class="hit-category">${hit.categories.join(', ')}</div>` : ''}
                        ${showRating && hit.rating ? `<div class="hit-rating">★ ${hit.rating}</div>` : ''}
                        ${showStock && hit.stock_status ? `<div class="hit-stock ${hit.stock_status}">${hit.stock_status}</div>` : ''}
                        ${showPrice && price ? `<div class="hit-price">${hasSale ? `<span class="sale-price">${formatCurrency(price, currency)}</span> <span class="regular-price">${formatCurrency(hit.regular_price || '', currency)}</span>` : `${formatCurrency(price, currency)}`}</div>` : ''}
                    </div>
                </div>
                
            </a>
        `;
    }
    
    function renderPageHit(hit) {
        if (hit.type === 'section-header') {
            return `<h2 class="searchjet-group-title">${hit.title} (${hit.count})</h2>`;
        }
        
        const showExcerpts = SearchJetSettings?.ui?.showExcerpts ?? true;
        
        return `
            <a href="${hit.url || '#'}" class="searchjet-hit page-hit">
                <div class="page-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6zM16 18H8v-2h8v2zm0-4H8v-2h8v2zm-3-5V3.5L18.5 9H13z"/>
                    </svg>
                </div>
                <div class="hit-content">
                    <div class="hit-title">${escapeHtml(hit.title || 'Untitled')}</div>
                    ${showExcerpts && hit.excerpt ? `<div class="hit-description">${escapeHtml(hit.excerpt)}</div>` : ''}
                </div>
            </a>
        `;
    }

    function groupItems(items) {
        const products = items.filter(item => item.type === 'product' || (item.url && item.url.includes('/product/')));
        const pages = items.filter(item => item.type !== 'product' && !(item.url && item.url.includes('/product/')));
        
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

    // Initialize periodic log flushing
    function initLogFlushing() {
        setInterval(() => {
            if (logQueue.length && SearchJetSettings.logApiUrl) {
                navigator.sendBeacon(SearchJetSettings.logApiUrl, JSON.stringify(logQueue));
                sessionStorage.removeItem(BATCH_LOG_KEY);
                logQueue = [];
            }
        }, 15000);

        window.addEventListener('beforeunload', () => {
            if (logQueue.length && SearchJetSettings.logApiUrl) {
                navigator.sendBeacon(SearchJetSettings.logApiUrl, JSON.stringify(logQueue));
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
    return {
        scheduleLog,
        reportZeroResult,
        trackGA4Search,
        handleSearchAnalytics,
        escapeHtml,
        formatCurrency,
        renderProductHit,
        renderPageHit,
        groupItems
    };
})();