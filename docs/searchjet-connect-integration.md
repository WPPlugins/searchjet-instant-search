# SearchJet Connect Integration Guide

## Overview

SearchJet Connect is a universal JavaScript library that provides instant search functionality. It offers two main APIs:

1. **Simple API** - Quick setup with auto-generated UI
2. **InstantSearch API** - Advanced customization with widgets

## Architecture

```
SearchJet Connect
├── SearchJet (Main Class)
│   ├── client (SearchJetClient)
│   ├── instantSearch() → InstantSearch
│   └── init() → Simple setup
├── InstantSearch (Widget orchestrator)
│   ├── helper (SearchHelper)
│   ├── widgets[]
│   └── start()
└── Widgets
    ├── searchBox
    ├── hits
    └── pagination
```

## API Reference

### SearchJet Class

```javascript
const searchJet = new SearchJet({
  apiKey: 'your-api-key',
  baseUrl: 'https://app.searchjetengine.com/api'
});
```

#### Methods

- `init(container)` - Simple setup with auto-generated UI
- `instantSearch(config)` - Returns InstantSearch instance for advanced usage
- `client` - Direct access to SearchJetClient for raw API calls

### SearchJetClient

The underlying client that handles API communication:

```javascript
// Direct client usage
const result = await searchJet.client.search('query', {
  hitsPerPage: 10,
  page: 0,
  attributesToRetrieve: ['id', 'title', 'url', 'thumbnail']
});

// Result format:
{
  hits: [...],
  nbHits: 100,
  page: 0,
  nbPages: 10,
  hitsPerPage: 10,
  processingTimeMS: 5,
  query: 'search term'
}
```

### InstantSearch API

For advanced implementations with custom widgets:

```javascript
const search = searchJet.instantSearch();

// Add widgets
search.addWidget(SearchJet.widgets.searchBox({
  container: '#searchbox',
  placeholder: 'Search...'
}));

search.addWidget(SearchJet.widgets.hits({
  container: '#hits',
  templates: {
    item: (hit) => `<div>${hit.title}</div>`
  }
}));

// Start the search
search.start();
```

## Widget Reference

### searchBox Widget

```javascript
SearchJet.widgets.searchBox({
  container: '#searchbox',           // Required: CSS selector
  placeholder: 'Search...',          // Placeholder text
  autofocus: false,                  // Auto-focus on load
  searchAsYouType: true,             // Search on every keystroke
  showReset: true,                   // Show reset button
  showSubmit: false,                 // Show submit button
  debounce: 300                      // Debounce delay in ms
})
```

### hits Widget

```javascript
SearchJet.widgets.hits({
  container: '#hits',                // Required: CSS selector
  templates: {
    item: (hit) => `                 // Hit template function
      <div class="hit">
        <h3>${hit.title}</h3>
        <p>${hit.excerpt}</p>
      </div>
    `,
    empty: () => `<div>No results</div>` // Empty state template
  },
  transformItems: (items) => {       // Transform hits before rendering
    return items.map(item => ({
      ...item,
      title: item.title.toUpperCase()
    }));
  }
})
```

### pagination Widget

```javascript
SearchJet.widgets.pagination({
  container: '#pagination',          // Required: CSS selector
  maxPages: 10,                      // Max pages to show
  showFirst: true,                   // Show first page button
  showLast: true,                    // Show last page button
  showPrevious: true,                // Show previous button
  showNext: true                     // Show next button
})
```

## WordPress Plugin Integration

### Current Implementation Issues

The WordPress plugin was trying to use a non-existent `instantSearch()` method incorrectly:

```javascript
// ❌ WRONG - This doesn't exist
const search = searchJet.instantSearch();
search.addWidget(SearchJet.widgets.searchBox(...));

// ✅ CORRECT - Use client directly
const result = await searchJet.client.search(query, options);
```

### Correct Integration Patterns

#### Pattern 1: Direct Client Usage (Recommended for WordPress)

```javascript
const client = new SearchJet({
  apiKey: SearchJetSettings.key,
  baseUrl: SearchJetSettings.searchApiBaseUrl.replace('/api/v1/search', '/api')
});

// Perform search
const result = await client.client.search(query, {
  hitsPerPage: 20,
  attributesToRetrieve: ['id', 'title', 'url', 'type', 'thumbnail', 'price']
});

// Use result.hits for rendering
```

#### Pattern 2: InstantSearch Widgets (If needed)

```javascript
const searchJet = new SearchJet({ apiKey: 'key' });
const search = searchJet.instantSearch();

// Add widgets
search.addWidget(SearchJet.widgets.hits({
  container: '#hits',
  templates: {
    item: (hit) => renderHit(hit)
  }
}));

search.start();
```

### WordPress-Specific Considerations

1. **API Endpoint Mapping**
   - WordPress uses: `/api/v1/search`
   - SearchJet Connect expects: `/api`
   - Solution: Replace endpoint in baseUrl

2. **Authentication**
   - Use Bearer token authentication
   - Pass API key from WordPress settings

3. **Result Format**
   - WordPress API returns `{ results: [...], total: N }`
   - SearchJet Connect expects `{ hits: [...], nbHits: N }`
   - Handle format differences in integration

## Implementation Examples

### Basic Search Page

```javascript
document.addEventListener('DOMContentLoaded', function() {
  const client = new SearchJet({
    apiKey: SearchJetSettings.key,
    baseUrl: SearchJetSettings.searchApiBaseUrl.replace('/api/v1/search', '/api')
  });

  async function performSearch(query) {
    try {
      const result = await client.client.search(query, {
        hitsPerPage: 20,
        attributesToRetrieve: ['id', 'title', 'url', 'thumbnail', 'price']
      });
      
      renderResults(result.hits);
    } catch (error) {
      console.error('Search failed:', error);
      fallbackToOriginalAPI(query);
    }
  }
});
```

### Widget-Based Implementation

```javascript
const searchJet = new SearchJet({ apiKey: 'key' });
const search = searchJet.instantSearch();

search.addWidget(SearchJet.widgets.searchBox({
  container: '#searchbox'
}));

search.addWidget(SearchJet.widgets.hits({
  container: '#hits',
  templates: {
    item: (hit) => `
      <article class="search-hit">
        <h3><a href="${hit.url}">${hit.title}</a></h3>
        ${hit.thumbnail ? `<img src="${hit.thumbnail}" alt="${hit.title}">` : ''}
        <p>${hit.excerpt}</p>
      </article>
    `
  }
}));

search.start();
```

## Error Handling & Fallbacks

Always implement fallbacks for SearchJet Connect failures:

```javascript
function initSearchJetConnect(query) {
  try {
    const client = new SearchJet({ apiKey: key });
    
    // Check if client is properly initialized
    if (!client.client || !client.client.search) {
      throw new Error('SearchJet Connect not properly initialized');
    }
    
    performConnectSearch(client, query);
  } catch (error) {
    console.error('SearchJet Connect failed:', error);
    fallbackToOriginalSearch(query);
  }
}
```

## Best Practices

1. **Always check for SearchJet availability** before using
2. **Implement fallbacks** to original WordPress search API
3. **Use direct client calls** for simple search implementations
4. **Use InstantSearch widgets** only for complex UI requirements
5. **Handle API endpoint differences** between WordPress and SearchJet Connect
6. **Cache results** when possible to improve performance
7. **Implement proper error handling** with user-friendly messages

## Debugging

Enable debugging to understand SearchJet Connect behavior:

```javascript
// Check if SearchJet is loaded
console.log('SearchJet available:', typeof SearchJet !== 'undefined');

// Check client initialization
const client = new SearchJet({ apiKey: 'key' });
console.log('Client created:', !!client);
console.log('Client.client available:', !!client.client);
console.log('Search method available:', !!client.client?.search);

// Test search
client.client.search('test').then(result => {
  console.log('Search result:', result);
}).catch(error => {
  console.error('Search error:', error);
});
```