=== SearchJetEngine – Instant Search for WordPress & WooCommerce ===
Contributors: maidulcu
Tags: search, ajax-search, instant-search, woocommerce-search, product-search
Requires at least: 5.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.11.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Live instant search for WooCommerce and WordPress. Results as you type with photos, prices and stock. Search by SKU. Works on activation.

== Description ==

Install SearchJet and your site's search box starts showing matching products and pages while visitors type, with photos, prices and stock. There is nothing to set up: it works the moment you activate it.

**Instant search as you type**

A live dropdown appears under your search box with the best matches: product photo, title, price, category and stock status. Visitors find what they want without waiting for a results page.

**WooCommerce product search**

Shoppers can find products by name, SKU, variation SKU, category, tag and product attribute (size, colour, material). Exact title and SKU matches come first, and star ratings show next to products that have reviews. Your own taxonomies (a Brand or Collection) are searchable by name too. Out-of-stock and hidden products are handled the way your store is set up.

**Search by SKU and product code**

Type a product code and the matching product comes first, including variations. Useful for stores whose customers search by part number.

**Fast on big catalogs**

On MySQL and MariaDB, SearchJet keeps its own small search table in your database, built in the background after you install or update. Searches need every word you type, match the start of each word, and answer in about a third of the time on a 12,000-product shop. The Overview page shows the table's status and has a Rebuild link.

**A better search results page**

Turn on one switch and SearchJet also powers the page visitors see after pressing Enter, with the same photos and prices. Leave it off and your theme's results page stays as it is.

**Works with your theme**

SearchJet attaches to your theme's existing search boxes by itself, on desktop and on phones. You can also place a box anywhere with the `[searchjet_form]` shortcode.

**Synonyms and ranking you control**

Tell the search that "sofa" and "couch" mean the same thing, and choose how much a match in the title, the SKU, the categories or the description counts when results are ordered. Found in SearchJet > Settings. They apply to the search that runs on your own site: WordPress Mode, and Cloud Mode while it is using your site because the service cannot answer.

**Your words, highlighted**

The words a visitor typed are marked in the titles and descriptions of the results, so it is easy to see why each result matched. In SearchJet > Search UI you can turn it off, choose a coloured background or bold text, and set how many letters are typed before the search starts.

**Find it faster**

While someone types, matching categories, brands and tags show above the results as links ("Hoodies" while typing "hood"). When they click the empty box, their own recent searches appear, kept only in their browser. Both can be switched off in SearchJet > Search UI.

**Easy to use on phones and with a keyboard**

On a phone, tapping the search box opens it full screen. With a keyboard, the arrow keys move through the results, Enter opens one and Escape closes the list. Screen readers are told how many results there are.

**Know it works**

A short getting-started checklist on the SearchJet page shows what is left: search on, search list ready, a search box on your home page, a search that found something. When a search finds nothing, visitors see what they searched for, a few of your categories to browse, and a link to search the whole site. Optional basic statistics (SearchJet > Analytics, off until you turn them on) list the top searches and the searches that found nothing, each with an "Add synonym" button, so a missed word is one click to fix.

**Put the search box anywhere**

Add the same instant search box with the "SearchJet search" block (works in block themes and the Site Editor), the "SearchJet search" widget, a menu item (Appearance > Menus > SearchJet), or the shortcode [searchjet_form]. Optionally, SearchJet > Search UI can print SearchJet's box wherever your theme prints its own search form. It is off by default, and switching it off puts your theme's form back.

**You choose what can be found**

Pick which content types are searchable (posts, pages, products and more). Only published, public content that is not password-protected is ever returned.

**Your design, your colours**

Set colours, font size and borders, and choose what each result shows (thumbnail, price, category, excerpt, stock). The preview uses your own products.

**Works in every language**

Text is matched in any language. On multilingual shops (WPML, Polylang) visitors only see results in the language they are browsing.

**Search keeps working**

If the optional cloud search cannot answer, for example because the free plan's monthly searches are used up, search continues from the table on your own site. Without that table, visitors see your theme's own search results. Either way, nobody sees an error.

**Light on your site**

Answers are cached and searches are rate-limited per visitor.

**Typo-tolerant search (Cloud Mode)**

Connect a free SearchJetEngine account and "hoddie" still finds the hoodies: small spelling mistakes no longer mean "no results".

**Search statistics (Cloud Mode)**

See what visitors search for, which searches found nothing, and which results nobody clicked, with a weekly email of the top missed searches.

**Search off your server (Cloud Mode)**

With Cloud Mode the search engine runs on SearchJetEngine's servers, so large catalogs add no load to your site.

**Search by meaning (Cloud Mode, paid plans)**

Find products by what shoppers mean, not only the exact words they type.

Cloud Mode is optional and has a free plan. SearchJet works fully without it, and you can switch it on or off any time under SearchJet > Settings.

**Getting started**

1. Activate the plugin.
2. Open SearchJet > Overview and type a product name in the "Try it" box.
3. Visit your site and use the search box. That's it.

Watch the 79-second demo: a shopper's typo ("hoddie") finds the right products, SKU search, and a product edit that updates search when you save.

https://www.youtube.com/watch?v=nHsRvo6a6aI

**Learn more**

* [Live search demo](https://searchjetengine.com/vector-search-demo/)
* [SearchJetEngine for WordPress](https://searchjetengine.com/wordpress-search-plugin/) and [for WooCommerce](https://searchjetengine.com/woocommerce-search/)
* [Documentation](https://searchjetengine.com/docs/)

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/searchjet-instant-search` directory, or install the plugin through the WordPress plugins screen directly.
2. Activate the plugin. Search works on the next page load.
3. Open SearchJet > Overview to try it, and SearchJet > Search UI to change colours and what each result shows.

== Frequently Asked Questions ==

= Do I need an account? =
No. SearchJet works as soon as you activate it. The free SearchJetEngine account (Cloud Mode) is optional and adds typo tolerance, search statistics and search off your server.

= Does it work with WooCommerce? =
Yes. Products are found by name, SKU (variation SKUs too), category, tag and attribute, and appear with price, stock and image.

= Will it slow down my site? =
It is built to stay light. Answers are cached for 60 seconds and one visitor is limited to 60 searches a minute. The search table keeps lookups quick on big catalogs, and the optional SearchJetEngine account can move search off your server entirely.

= Which content is searchable? =
Public post types that your site includes in its own search: posts, pages, products and similar. Drafts, private, pending and scheduled items, password-protected posts, WooCommerce coupons and forms, and products hidden from search are never returned. Untick types under SearchJet > Settings.

= Does it replace my theme's search results page? =
Only if you turn it on. The instant dropdown works out of the box; the results page is one switch on SearchJet > Overview.

= What happens if I deactivate it? =
Your theme's search works as before, right away.

= Does it support other languages? =
Text is matched in any language. With WPML or Polylang, the dropdown and results page only show items in the language the visitor is browsing.

= What happens when the free plan's monthly searches run out? =
Only matters if you connected a SearchJetEngine account. When the service says the limit is reached (or cannot answer), search switches to the search table on your own site, so visitors still get instant results, just without typo tolerance and statistics. If the table is not available on your host, visitors get your theme's own search results. Search returns to the cloud automatically when the limit resets or you upgrade.

= What do the basic search statistics keep? =
Only the words searched and how often, on your own site, for 30 days, and only after you turn them on in SearchJet > Analytics. No visitor address, browser details or identity is saved, and nothing is sent anywhere. While someone is still typing, a three-minute marker made from a one-way hash of their address and browser keeps "ho", "hood" and "hoodie" counted as one search; it holds only the last words typed and expires by itself. You can delete the statistics or turn them off at any time. Connected search has the full analytics (trends, clicks, searches nobody clicked).

= How do I add the search box to my site? =
Use the "SearchJet search" block in the editor, the "SearchJet search" widget in Appearance > Widgets, the SearchJet box in Appearance > Menus, or the shortcode [searchjet_form placeholder="Search..." show_button="true" products_only="false"]. Every box is an ordinary WordPress search form, so it still works if JavaScript is off. To use SearchJet's box in place of your theme's own, tick "Use SearchJet's search box in my theme" in SearchJet > Search UI; untick it to go back.

= Where are recent searches kept? =
Only in the visitor's own browser (local storage). Nothing is sent to your site or anywhere else, and the visitor can clear them with the Clear link. You can turn the feature off in SearchJet > Search UI.

= How do synonyms work? =
In SearchJet > Settings, write one group per line, separated by commas: "mobile, smartphone, cell phone". Searching for any word or phrase in a group also finds the others, in both directions. Only whole words match, so "smartph" does not expand until the word is finished. Synonyms work in WordPress Mode, and in Cloud Mode when the site's own search table is answering because the service could not. Cloud Mode's own search is not changed by them.

= What do the "what counts most" numbers do? =
Each result is scored by where the words matched: title, SKU, category or tag, or description. The number is a percentage of the normal score for that place: 100 is the normal order, 200 counts twice as much, 50 half as much, and 0 puts items that match only there at the end of the list. Use "reset" to go back to 100 everywhere.

= What is the search table? =
A small table (wp_searchjet_index) with each item's title, SKUs, category, tag and attribute names and the start of its text. It makes searching a lookup instead of a scan of your content. It needs MySQL or MariaDB, is built in the background (SearchJet > Overview shows the status) and is removed when you delete the plugin with "delete data" ticked.

= How is this different from Relevanssi, FiboSearch or SearchWP? =
SearchJet focuses on the as-you-type experience: a fast dropdown with photos, prices and stock, SKU search, and a results page that matches. It works with no setup, and you can add an optional free account for typo tolerance.

= Can I change the design? =
Yes: colours, font size, borders and what each result shows, under SearchJet > Search UI.

= What does it cost? =
SearchJet is free. The optional SearchJetEngine account has a free plan and paid plans; see searchjetengine.com/pricing.

== External services ==

Only if you choose to connect an optional SearchJetEngine account. By default the plugin makes no request to any external service.

When you click Connect and approve the site (or save an API key), the plugin uses SearchJetEngine (https://app.searchjetengine.com, run by Dynamic Web Lab) to build the search index, answer searches and show statistics. It then sends your site's public content (title, content, URL, author display name, images, categories, tags, language, product SKU, price and stock) when you index and when you publish, update or delete content, and what visitors type in the search box. Search and click statistics (search text, result count, page, browser user agent, session id) are also sent; the plugin does not send visitors' IP addresses. Password-protected and non-public content is never sent. You can disconnect at any time under SearchJet > Settings.

Terms of use: https://searchjetengine.com/terms-of-use/
Privacy policy: https://searchjetengine.com/privacy

== Screenshots ==

1. Instant results as the visitor types: photo, price, stock and category
2. SearchJet > Overview: search is live, the fast search index status, a "try it" box, and two switches
3. Search by SKU: the matching product comes first
4. The search results page, with the same product details
5. Settings: choose which content types visitors can find
6. Optional with a free account: typos still find products ("hoddie")

== Changelog ==

= 2.11.2 =
* Fix: product and page names saved with HTML entities (for example "EverCool&trade; Tee" or "Tom &amp; Jerry" in WooCommerce sample data) showed the entity text in the dropdown. They now show the real characters.
* The live preview on the Search UI page is now as wide as its search box, like the real dropdown.

= 2.11.1 =
* Fix: the Search UI settings page showed its cards side by side in five narrow columns, so the live preview was cut off at the right edge. The settings now sit on the left, with the live preview and the smaller cards stacked on the right (one column on narrow screens).

= 2.11.0 =
* New: **Search extra fields**. Choose custom fields (for example a team member's job title or location from Team Manager, or fields from ACF, Meta Box or Pods) and visitors can find items by them. SearchJet > Settings lists the fields it finds on your content; tick the ones you want, or type a name. The values are only searched, never shown. Items found only through an extra field rank like a category match, below title matches.
* Fields that look like secrets (names with password, token, key, auth, card and similar) cannot be chosen. Drafts, private and password-protected items stay hidden as before.
* Connected (Cloud Mode) sites: the chosen fields are added to each page's text on the next reindex.
* The search index is rebuilt once in the background after this update (a new column holds the extra fields). Search keeps working while it builds.

= 2.10.0 =
* New: for connected (Cloud Mode) sites, "Reindex All Content" now runs in the background in small steps and carries on where it stopped. A host time limit, a closed browser tab or a busy SearchJet service no longer loses the work. The Indexing page shows "Reindexing: 1,200 of 1,968 pages" and has Pause and Cancel; the Overview shows it too.
* New: when SearchJet is busy the reindex waits (using the service's own request) and tries again, and stops with a clear message after five failures in a row. Search is left as it was.
* A reindex is told to SearchJet as finished only after the last page, so a canceled or failed run never removes anything.

= 2.9.2 =
* Fix: during a full reindex of a connected site, every batch of pages now carries the reindex id. In 2.9.1 only the first batch did, so SearchJet could not tell which pages belonged to the run. Update recommended if you use Cloud Mode.

= 2.9.1 =
* Improved: a full reindex now carries one id for the whole run and tells SearchJet when the last page has been sent, so a reindex that stops part way (a time limit on your host, an error) leaves your search as it was instead of shrinking it. Works with the matching SearchJetEngine service update; older service versions simply ignore it.

* Fixed: Bulk Re-Index of one post type, or from a date, no longer asks SearchJet to replace what it has, even when "Force Full Reindex" is ticked. Before, that could leave only the reindexed part of your site searchable.

= 2.9.0 =
* New: matching categories, brands and tags are shown above the results as links (WordPress Mode). Works with WooCommerce product categories, tags and common brand plugins, or post categories without WooCommerce.
* New: recent searches. Clicking the empty search box shows the visitor's own recent searches, kept only in their browser, with a Clear link.
* Both are on by default and can be turned off in SearchJet > Search UI.

= 2.8.0 =
* New: getting-started checklist on the SearchJet page (search on, search list ready, a search box on your home page, a search that found something), with a "Check my home page" button. You can hide it.
* New: when a search finds nothing, the dropdown says what was searched, offers a few categories to browse and a link to search the whole site.
* New: optional basic search statistics in SearchJet > Analytics (off by default): top searches, searches that found nothing with an "Add synonym" button, 30 days, words only, kept on your site. Delete or turn off at any time.

= 2.8.0 (continued) =
* New: keyboard use. In the dropdown, Up and Down move through the results, Enter opens the chosen one, Escape closes. The box is marked up for screen readers (combobox and list of results) and a hidden status line says how many results there are.
* New: full-screen search on phones. Tapping the search box opens a full-screen view with a large box, a close button and easy-to-tap results; the page behind does not scroll. Desktop is unchanged. In SearchJet > Search UI you can turn it off or change the screen width (normally 782 pixels).

= 2.7.0 =
* New: the "SearchJet search" block for the block editor and block themes.
* New: the "SearchJet search" widget, and a "SearchJet" box in Appearance > Menus to put a search box in a menu.
* New: the shortcode [searchjet_form] now accepts products_only="true", and show_button="false" really hides the button.
* New: optional setting "Use SearchJet's search box in my theme" (SearchJet > Search UI). Off by default.
* Checked: password-protected, draft, private, pending, trashed and hidden items are never returned, and names containing markup are shown as text.

= 2.6.1 =
* Fix: search and click statistics that SearchJet's service refuses for good (bad data, bad key, unknown site) are no longer retried forever.
* Fix: statistics are no longer thrown away when the service is busy or down; they are kept and sent again later.

= 2.6.0 =
* New: synonyms. In SearchJet > Settings, list words that mean the same ("sofa, couch") and searching for one also finds the other. Works in WordPress Mode and when Cloud Mode falls back to your site's search table.
* New: "what counts most". Four numbers decide how much a match in the title, SKU, categories or tags, or description counts when results are ordered. 100 is the normal order.
* New: keyword highlighting. The words a visitor typed are marked in result titles and descriptions, in the dropdown and on the results page. In SearchJet > Search UI you can turn it off or choose a coloured background or bold text.
* New: "Minimum characters" in SearchJet > Search UI (1 to 5, normally 2): how many letters a visitor types before the dropdown searches.
* Fix: the Live Preview in SearchJet > Search UI now follows the settings as you change them (thumbnails, price, categories, description, rating, stock, highlight on/off and style, theme), before you save. It used to be drawn once when the page opened.
* Fix (Cloud Mode): a saved key that SearchJetEngine never confirmed (mistyped, revoked, or the service unreachable) no longer shows "Your search is live". The Overview says it could not confirm the key and offers "Check the key again" and "Change the key".
* Fix (Cloud Mode): on plans with unlimited daily reindexes (Growth and Enterprise) the Reindex buttons were always treated as "daily limit reached". They now work.
* Fix: on a site that had never saved SearchJet > Search UI, the Stock, Rating, Categories and Excerpts boxes showed as unticked although search displayed them, so saving the page switched them off without the owner meaning to. The boxes now show what search is really doing.

= 2.5.1 =
* Fix: removed a stray "Woo" line from the plugin header that made WooCommerce show "Undefined array key 1" warnings in the admin when debugging was on.

= 2.5.0 =
* New: faster search for bigger shops. In WordPress Mode the plugin now keeps its own small search table in your database (MySQL and MariaDB), built in the background after you update. Searches need every word you type, match the start of each word, and answer in about a third of the time on a 12,000-product test shop. Until it is built, or on hosts that cannot use it, search works as before.
* New: multilingual shops. With WPML or Polylang, the dropdown, the results page and WordPress Mode now only show items in the language the visitor is browsing. Before, the dropdown ignored the language.
* New: if the SearchJetEngine service cannot answer (monthly limit reached, rate limit, outage), connected sites fall back to the site's own search table for a minute at a time, then to the theme's search when the table is not built.
* Fix: sites with plain permalinks (no pretty URLs) could not use WordPress Mode search at all: the search address broke. Fixed.
* New: WooCommerce star ratings show next to products in the dropdown and results (with the number of reviews).
* New: a custom taxonomy (a "Brand" or "Collection" you added) now finds its products when a visitor types its name, like categories and tags did.
* New: a Rebuild link next to the search table status on SearchJet > Overview.
* Note: with the new table, a word typed in the middle of another word ("roc" inside "microchip") is no longer matched; words are matched from their start.

= 2.4.0 =
* New: WordPress Mode, the new default. Search works the moment you activate the plugin, with no account: instant dropdown with photo, price, SKU, category and stock, matching titles, SKUs (variation SKUs too), categories, tags and attributes on your own site. Nothing is sent to anyone, no statistics are kept, and only published public content is returned. The search results page is yours to switch on. Typo tolerance, statistics and semantic search stay with Cloud Mode (a free SearchJetEngine account), and you can now disconnect at any time to go back to WordPress Mode.
* Fix: before 2.4.0, a site that had not connected still sent each search a visitor typed to the SearchJetEngine service, which refused it. Nothing is sent before you connect any more.
* New: a clearer admin. SearchJet > Overview shows whether search is live and lets you try it; Settings has Connect and Disconnect in one place; Analytics explains what a free account adds instead of showing an empty page; Search UI previews your own products instead of made-up ones; the floating help bubble is gone, and Indexing only appears in Cloud Mode.
* Fix: Cloud Mode analytics showed made-up "sample" searches when there was no data. It now says there are no searches yet.
* Privacy: clicks on search results no longer send the visitor's IP address or the page they were on to the SearchJetEngine service. The service did not use them for clicks. Clicks that an older version left waiting to be sent lose those fields too.
* Removed: the AI Agents page and the AI answers code. The SearchJetEngine service discontinued AI answers, and the AI Agents page never worked. Menu links, dashboard cards and plan text that mentioned them are gone; the plan FAQs in the admin no longer quote AI answer limits.
* Fix: the progress of index-settings tasks now updates. The plugin asked the service at a URL that does not exist, and did not recognise the service's "succeeded" status, so a finished task would have been checked again every 15 seconds for ever.
* Fix: the "index completed" automation (webhook to n8n, Zapier or your own URL) now fires when a reindex finishes. It never fired before. The count is the number of documents sent in that run.
* Fix: searches the plugin makes itself (the semantic-search check) always use the site's public search key; the secret key is refused by the search service.
* Readme: a new section, "Your data, in plain words", answers what is sent, how long it is kept, whether other customers can see it, and how to delete it.

= 2.3.0 =
* New: clicks are tied to the search that showed them. Your SearchJet dashboard can now list searches that found results nobody clicked, next to the zero-result searches. No setting to change.
* New: when a search finds nothing exact, SearchJet now looks for a close match (a spelling fix from your own past searches, the meaningful words, or on Pro and higher the meaning). The dropdown and results page say so above the hits: "No results for ... Showing results for ...".

= 2.2.4 =
* New: a variation's SKU finds its product. Searching "SHIRT-RED-M" shows the shirt it belongs to (up to 100 variation SKUs per product). Run a full reindex once (Indexing > Index Your Content) so existing variable products get them.
* Fix: the instant dropdown now works in every product search box on the page, not only the first one. On themes with a separate search box for phones (Storefront and others), phone shoppers had no dropdown.
* Fix: the dropdown waits for a short pause in typing before searching, so a typed phrase sends a few requests instead of one per key. This keeps shoppers under the search rate limit and uses fewer of your plan's searches.
* Fix: if a dropdown search fails, the dropdown closes instead of showing results for earlier text. A rate-limited search keeps what is shown and tries again.
* Fix: if SearchJet has not answered within 3 seconds, the search results page shows your theme's own results instead of staying blank.
* Removed unused files from the plugin package (a 1.4 MB development cache and two unused PHP files).

= 2.2.3 =
* New: WooCommerce product attributes are searchable: global attributes (Color, Size, ...) and custom attributes set on a product. "red t-shirt" or "nike size 10" now finds products by their attribute values. Attributes hidden from the product page are not indexed, unless they are used for variations. Run a full reindex once (Indexing > Index Your Content) so existing products get their attributes.
* New: semantic (AI) search on Pro, Growth and Enterprise plans: the instant dropdown and the search results page find products by what shoppers mean, not only by the exact words they type. Off by default: turn it on and set the balance on the Search UI page. If SearchJet does not allow it for the site, searches use keywords as before.

= 2.2.2 =
* Fix: on multilingual (WPML/Polylang) sites, posts are now stored with the site's own language code (for example "fr", not "fr_FR" or the admin's language), and the visitor's current language is passed to search. The fallback search and AI answers no longer miss posts because of mismatched codes.
* Polylang sites: run a full reindex once after updating (Indexing > Index Your Content) so stored language codes match.

= 2.2.1 =
* Fix: a product (or post) moved to the trash, unpublished or made private now leaves search right away. Before, it stayed in the results.
* Fix: a product deleted for good is now removed from search, also when it was deleted from the trash or by an import, WP-CLI or the REST API. Products trashed with an older version are removed when they are deleted.
* Fix: WooCommerce changes made outside the product editor now reach search: price or stock changed through the REST API or an import, and a product that sells out through an order (it showed "In stock" until the next full reindex).
* Fix: when SearchJet is busy (rate limit or a short outage), a product save or removal is retried in the background instead of being lost until the next full reindex.
* The SearchJet admin pages ask the SearchJet API for account details far less often, so they no longer use up the site's request limit.

= 2.2.0 =
* Easier first run: after "Connect to SearchJet" (or pasting a key) on a new site, the first index starts by itself and the Settings page says when search is live, with a link to try it.
* Until the site is connected, the Plugins and Dashboard screens show one "Connect to SearchJet" notice (dismissible), and the SearchJet Dashboard, Indexing and Analytics pages lead straight to Connect.
* The setup wizard and the help chat no longer open by themselves; the help chat no longer plays a sound.
* Search UI: the display options (categories, excerpts, ratings, stock) are no longer locked on the free plan. Saving the page no longer turns them off.
* Fix: the Indexing page could say "daily reindex limit reached" before the site was even connected.
* The plugin list's "Settings" link opens Settings.

= 2.1.0 =
* New (beta): "Connect to SearchJet" sets the site up in one click. Sign in or create a free account, approve the site, and you come back connected, with no key to copy. The setup wizard uses it too. Pasting a key still works, under "Have a key already?".
* Reconnecting replaces the site's secret key (like Regenerate in your SearchJet account); the page says so next to the button.

= 2.0.10 =
* Fix: the search dropdown no longer flashes "No results found" while you type (for example on the way to a typo like "hoddie"), and a slow reply for an earlier keystroke can no longer replace newer results or reopen a cleared search box.

= 2.0.9 =
* Fix: a product you edit now keeps its photo, price currency and stock label in search results; before, they were lost until the next full reindex. Every indexing path now sends the same fields.
* Stock in search results reads "In stock", "Out of stock" or "On backorder" (translatable) instead of the raw WooCommerce value.
* **SECURITY** - Search result templates escape every field from the index (titles, categories, rating, stock, prices) and check image and link URLs.

= 2.0.8 =
* Readme: describes how 2.0.7 behaves (theme search before setup and when the service is down, public post types only) and adds links to the documentation and guides.

= 2.0.7 =
* **PRIVACY** - Only public, searchable post types are indexed. Admin-only content such as WooCommerce coupons, forms and reusable blocks is no longer sent to the search service
* **PRIVACY** - Password-protected posts are never indexed, and are removed from the index when a password is added
* **FIX** - The search results page is no longer blank when the plugin is not connected yet: the theme's own results are shown
* **FIX** - If the search service cannot be reached, visitors see the theme's own results instead of an error
* **FIX** - Bulk Re-Index, Index Health and automatic sync now all use the same rules for what is indexed
* **NOTE** - Run Bulk Re-Index once after updating

= 2.0.6 =
* **IMPROVEMENT** - Streamlined the in-plugin Documentation page by removing the Admin Panel Guide, SearchJet Connect, AI Agents, Roadmap, and Troubleshooting cards

= 2.0.5 =
* **IMPROVEMENT** - Code refactoring for improved readability and maintainability
* **IMPROVEMENT** - Added Defaults helper class for centralized option management
* **IMPROVEMENT** - Added NetworkHelper for improved network operations
* **IMPROVEMENT** - Enhanced PlanManager with get_usage_limits() method for better usage tracking
* **IMPROVEMENT** - Fixed text domain inconsistencies across service classes
* **IMPROVEMENT** - Removed unused AI/Router.php and Automations/Schedules.php files
* **IMPROVEMENT** - Added comprehensive test coverage for core functionality

= 2.0.4 =
* **NEW** - Added "Delete Data on Uninstall" option under Advanced Settings. When enabled, deleting the plugin removes all SearchJet data (API key, settings, transients, and cron schedules); by default no data is removed
* **IMPROVEMENT** - Uninstall handler safely cleans up all `searchjet_*` options, transients, and scheduled events to keep your database tidy

= 2.0.3 =
* **FIX** - Output escaping hardening across admin pages (wp_die messages, translation printing, and JS-context echoes)
* **FIX** - Add direct file access protection to autoloader and shortcode class
* **FIX** - Apply WPCS compliance to database queries in Index Health and Task Status tracker

= 2.0.2 =
* **IMPROVEMENT** - Prepared for WordPress 7.1 (tested up to 7.1)

= 2.0.1 =
* **FIX** - Update Demo link to working URL (https://searchjetengine.com/vector-search-demo/)

= 2.0.0 =
* **BREAKING** - Complete admin panel reorganization: new Dashboard, Settings, Search UI, and Indexing pages
* **BREAKING** - EnhancedSettingsPage gutted (2,992→221 lines; settings registration only, all render methods moved)
* **BREAKING** - Old SearchUISettingsPage removed (dead code)
* **NEW** - DashboardPage with System Status Bar, Feature Usage cards, Recent Activity, Search Health, Environment Info
* **NEW** - SettingsPage with 3-step onboarding wizard for new users and "Connected Successfully!" card for connected users
* **NEW** - SearchUIPage with theme dropdown, color picker, max results, display toggles with Pro tags, and live preview
* **NEW** - IndexingPage with reindex button, attributes builder, and sub-navigation
* **NEW** - Quick Access section on Dashboard with 7 SVG icon cards linking to hidden pages
* **NEW** - Floating chatbot on all admin pages with 16 FAQ entries, word-score search, and docs fallback
* **NEW** - Breadcrumb navigation and related links on all hidden sub-pages (Bulk Re-Index, Index Settings, Index Health, Automations, AI Agents, Task History, Documentation)
* **NEW** - Agent category metadata (configuration, content, analysis, merchandising) in AgentRegistry
* **FIX** - Broken admin page URLs fixed: replaced remove_submenu_page() with CSS display:none to keep pages accessible
* **FIX** - Fixed Analytics page missing CSS: added enqueueAssets() to EnhancedSettingsPage
* **FIX** - Fixed BulkReindexPage scope cards using invalid <label> → <div>, replaced emoji with SVG icons
* **FIX** - Fixed orphaned submenu parent slugs (searchjet-instant-search → searchjet)
* **IMPROVEMENT** - Admin menu consolidated: DashboardPage registers all 12 submenu items
* **IMPROVEMENT** - Setup wizard redesigned with gradient header, progress steps, branded benefit cards, localStorage key transfer
* **IMPROVEMENT** - Agents page redesigned with status badges, category tags, toggle switches, SVG icons
* **IMPROVEMENT** - Agent tester with dark-themed JSON textarea, colored result panel, debug badges, copy-to-clipboard
* **IMPROVEMENT** - Restyled remaining admin pages (Automations, AI Agents, Task History, Documentation, Bulk Re-Index, Index Settings, Index Health) to match the new Dashboard design system
* **IMPROVEMENT** - Converted all inline SVG and emoji icons to standalone SVG files in assets/img/ across every admin surface (Dashboard, Bulk Re-Index, Index Settings, Index Health, Automations, AI Agents, Task History, Indexing, Settings, Analytics, Search UI, Dashboard Widget)
* **IMPROVEMENT** - Replaced remaining status glyphs (✓/✕/⚠/📋) and onboarding emoji with SVG icons; added white/checked-state variants for scope cards and primary buttons
* **IMPROVEMENT** - Converted health-check spinner to standalone SVG with CSS rotation; scope-card icons flip to white when selected via CSS filter
* **IMPROVEMENT** - Added imgUrl localization to admin scripts (bulk-reindex, index-settings, index-health, task-history, dashboard widget) for dynamic SVG rendering
* **FIX** - Search UI preview search icon now uses standalone SVG; theme-dynamic page icons kept inline to preserve live primary-color preview


= 1.7.1 =
* **FIX** - Fixed critical bug in BatchDeleteHelper::deleteByPostType() using wrong variable (getApiBaseUrl instead of $type)
* **FIX** - Fixed text domains in 6 admin files (~100+ strings, searchjet -> searchjet-instant-search)
* **FIX** - Fixed public REST endpoints leaking server info (/health, /ping, /ai/usage now require manage_options)
* **FIX** - Added nonce verification and capability check to settings form submission
* **FIX** - Added error logging to empty catch blocks in IndexSync.php
* **FIX** - Replaced alert() in AutomationPage.php with inline WordPress notice
* **IMPROVEMENT** - Agents page redesigned with status badges, category tags, and toggle switches
* **IMPROVEMENT** - Added agent category metadata to AgentRegistry
* **IMPROVEMENT** - Overview tab now shows stat cards and quick start checklist
* **IMPROVEMENT** - Agent tester now has dark-themed JSON textarea and colored result panel
* **IMPROVEMENT** - Debug tab now shows version badges and copy-to-clipboard button
* **IMPROVEMENT** - Replaced emoji icons with SVG icons on Agents page
* **IMPROVEMENT** - Removed empty tool stub files (SearchApiTool, WPContentTool, WooCatalogTool)

= 1.7.0 =
* **FIX** - Fixed Automations n8n/Zapier webhook URLs not being used (dispatch now reads provider-specific URLs)
* **FIX** - Fixed zero-result burst detection calling non-existent method (zeroResultOccurred -> recordZeroResult)
* **FIX** - Fixed daily cron runner calling non-existent indexSummary method (now uses indexCompleted)
* **FIX** - Fixed duplicate cron registration between Runner.php and Schedules.php (Schedules deprecated)
* **FIX** - Fixed Registry.php callback references to use proper method arrays
* **FIX** - Implemented actual data collection for dailyHealthSnapshot (was sending null data)
* **FIX** - Fixed test webhook button to respect selected provider (n8n/Zapier/Custom)
* **FIX** - Fixed text domains in AutomationPage.php (searchjet -> searchjet-instant-search)
* **FIX** - Fixed text domains in DocumentationPage.php (searchjet -> searchjet-instant-search)
* **FIX** - Registered TaskStatusTracker cron hook (searchjet_check_task_status was never handled)
* **FIX** - Fixed Task History tasks staying stuck in pending (synchronous tasks now marked completed)
* **IMPROVEMENT** - Task History page now records tasks for reindex, settings changes, and index sync
* **IMPROVEMENT** - Task History page redesigned with cleaner UI, inline notifications, and better labels
* **IMPROVEMENT** - Documentation tab redesigned with Live Search Journey animation
* **IMPROVEMENT** - Documentation page simplified to hub linking to online docs
* **IMPROVEMENT** - Added Sentient AI cross-promotion in Documentation hub
* **IMPROVEMENT** - Task History labels updated (Neural Event Log -> Activity Log, etc.)

= 1.6.1 =
* **SECURITY** - Removed resetColorToBlack() that was overwriting user color/theme settings on every admin page load
* **SECURITY** - Fixed localStorage.clear() / sessionStorage.clear() in discardChanges() that was wiping all site storage data; now only clears SearchJet-specific keys
* **SECURITY** - Added URL sanitization (sanitizeUrl) to prevent XSS via search result URLs in href attributes
* **SECURITY** - Replaced alert() in API key wizard with inline WordPress notice for better UX
* **FIX** - Removed redundant "SearchJet Setup Required" admin notice that duplicated the in-page Get Started section
* **FIX** - Fixed setup wizard to show manual API key entry directly instead of broken "Connect Automatically" link
* **FIX** - Fixed text domain inconsistency across admin files (searchjet -> searchjet-instant-search) for proper translation support
* **FIX** - Changed version constant from 1.6.0 to 1.6.1

= 1.6.0 =
* Improved UI Customization page with polished Live Preview matching frontend search styles
* Added SVG icons throughout admin panel replacing emoji icons for consistency
* Added connection status badge to API Connection tab showing Connected/Not Connected with plan info
* Redesigned Documentation tab with external docs banner, quick link cards, and full API reference
* Added "Explore All Advanced Features" and "View Full API Documentation" buttons with links
* Improved API Key input field with key icon and eye toggle inside the field
* Improved Recommendations section with horizontal card layout and SVG icons
* Added method badges (GET/POST/JS) to API Reference endpoints
* Updated Live Preview search icon to right side with SVG
* Improved checkbox toggles, select dropdowns, and color picker styling
* Added responsive design improvements for documentation and guidance sections
* General UI/UX refinements and performance improvements

= 1.5.2 =
* **Fix** - Fixed Task History page spacing issues (reduced header padding, removed excessive margins, fixed min-height overflow).


= 1.5.1 =
* **WPML Fix** - Language filter now works correctly with `filters=language = "en"` syntax.
* **WPML Fix** - URLs are now translated to the correct language (e.g., `/cs/`, `/fr/`) instead of always returning English URLs.
* **WPML Fix** - Language field uses WPML's language code when available, falls back to site locale.
* **WPML Fix** - Fixed `indexPost()` method name (was camelCase, now snake_case) causing fatal error on post save.
* **WooCommerce Fix** - Post types now use `show_ui` instead of `public` to include WooCommerce products and other custom post types.
* **Post Types** - Available Post Types list now shows all post types with admin UI (WooCommerce, CPTs, etc.).
* **AI Answers Fix** - Fixed PlanManager method calls (camelCase → snake_case) causing fatal errors.
* **Shortcode Fix** - SearchForm shortcode `[searchjet_form]` now properly registered.
* **Reindex Cache** - Document count and plan config caches are now cleared after successful reindex.

= 1.5.0 =
* **Bug Fix** - Fixed missing index-settings.js, bulk-reindex.js, index-health.js file references (wrong filenames).
* **Bug Fix** - Fixed missing automations.css and automations.js files that caused 404 errors.
* **Bug Fix** - Fixed JS error in admin-enhanced.js when API key input field is missing on page.
* **Bug Fix** - Fixed document count always showing 0 due to stale transient cache (reduced cache TTL from 24h to 5min).
* **Bug Fix** - Fixed document count not updating after reindex completion.
* **Bug Fix** - Fixed wp_remote_patch (non-existent WordPress function) replaced with wp_remote_request.
* **Bug Fix** - Fixed Index Health page not working due to reliance on non-existent /v1/index/stats API endpoint.
* **Improvement** - Added missing getIndexSettings(), updateIndexSettings(), and getIndexStats() methods to SearchJetRemoteClient.
* **Improvement** - Reindex now shows persistent success/error notification instead of disappearing message.
* **Improvement** - Document count now updates live on the page after reindex without requiring page reload.
* **Improvement** - Settings page now forces fresh API call for document count instead of serving stale cache.

= 1.4.3 =
* **Missing CSS Fix** - Added missing admin CSS files: bulk-reindex, index-settings, index-health, task-history.

= 1.4.2 =
* Fix JS error on analytics page

= 1.4.1 =
* **WPML Language Filtering** - Added per-language search filtering so users only see results in their language.
* **Language Detection** - Posts now include a `language` field detected via WPML or site locale.
* **Reindexer Fix** - Changed post type query from `public` to `show_ui` to include custom post types.
* **SearchForm Shortcode** - Added SearchForm shortcode initialization.
* **Debug Cleanup** - Removed all debug error_log statements from production code.

= 1.4.0 =
* **Index Settings Page** - New admin page for configuring searchable/filterable attributes, ranking rules, and sorting options.
* **Task History Page** - Track indexing task history and status updates from the admin.
* **Index Health Page** - Monitor index health, connection status, and document counts.
* **Bulk Reindex Page** - New interface for bulk re-indexing content with batch progress tracking.
* **Batch Delete Helper** - Utilities for bulk deleting documents by post type, category, date, or custom query.
* **Task Status Tracker** - Service for tracking indexing tasks with polling and callback handling.
* **Advanced Search Parameters** - Enhanced search API with semantic search, filtering, sorting, faceting, highlighting, crop, typo tolerance, and matching strategy options.

= 1.3.10 =
* **WPML Multi-Language Support** - Fixed indexing to include posts from ALL WPML languages, not just the default language.
* **Language Field** - Added `language` field to all indexed documents for proper language-based filtering.
* **Reindex Dashboard** - Fixed reindex count showing 0 by always refreshing usage data on admin page visit.
* **Cache Optimization** - Reduced usage data cache from 10min to 5min for faster updates.

= 1.3.9 =
* **Reindex Dashboard** - Fixed reindex count showing 0 by always refreshing usage data on admin page visit.
* **Cache Optimization** - Reduced usage data cache from 10min to 5min for faster updates.
* **Backend Compatibility** - Updated to work with latest SearchJet backend plan limits and API changes.

= 1.3.8 =
* **Attribute Management** - Enhanced preset handling with improved event flow and active-state updates.
* **Analytics Improvements** - Improved search analytics normalization and added local fallback support.
* **Markdown Rendering** - Enhanced heading ID stability and link handling for documentation output.

= 1.3.7 =
* **Indexed Bug Fixed** - Fixed a bug with indexing operations.

= 1.3.6 =
* **Federated Search Demo** - Added new Federated Search layout accessible with `[searchjet_federated]` shortcode. This layout features a modern, segmented view with Products, Pages, and Suggestions.
* **Layout Improvements** - Enhanced layout separation and CSS styling for the federated results view.

= 1.3.5 =
* **Backend API Integration** - Complete alignment with SearchJet backend API documentation
* **Enhanced Indexing** - Fixed document ID format consistency across all indexing methods
* **Quota Management** - Added HTTP 429 quota error handling with detailed user feedback
* **Analytics Improvements** - Added click analytics batch sending via daily cron job
* **New API Methods** - Added AI generation, web scraping, subscription, and utility endpoints
* **Code Quality** - Removed unused properties and cleaned up error logging
* **Performance** - Optimized error propagation throughout the indexing pipeline
* **Developer Experience** - Full API coverage for all SearchJet backend features

= 1.3.4 =
* Bug fixes and performance improvements
* Enhanced error handling for API requests
* Improved admin UI stability

= 1.3.3 =
* **SECURITY FIXES**: Fixed log injection vulnerabilities (CWE-117) by sanitizing external data before logging
* **SECURITY FIXES**: Replaced insecure MD5 hash with SHA-256 for better cryptographic security
* **PERFORMANCE IMPROVEMENTS**: Added caching for document count API calls to prevent repeated requests
* **PERFORMANCE IMPROVEMENTS**: Optimized getAllFeatures() method to eliminate redundant database/API calls
* **PERFORMANCE IMPROVEMENTS**: Fixed memory leaks in Reindexer by adding proper wp_reset_postdata() cleanup
* **BUG FIXES**: Fixed critical indexed_pages quota calculation bug causing incorrect remaining/percentage values
* **BUG FIXES**: Fixed race conditions in usage counter increments with atomic operations and retry logic
* **BUG FIXES**: Added proper null checks to prevent PHP warnings in plan management
* **CODE QUALITY**: Converted all service classes to WordPress coding standards (snake_case, tabs, array() syntax)
* **CODE QUALITY**: Removed manual file includes in favor of PSR-4 autoloading for better performance
* **CODE QUALITY**: Enhanced error handling with consistent return values across all API methods
* **UI IMPROVEMENTS**: API Key description now only shows when key is empty for cleaner interface
* **UI IMPROVEMENTS**: Enhanced "Get Started" card with modern emerald-to-blue gradient design
* **ARCHITECTURE**: Replaced hardcoded feature mappings with backend-derived logic for consistency
* **DEVELOPER**: Added comprehensive input validation and improved method documentation
* Improved API Key card to show description only when API key is empty
* Enhanced "Get Started with SearchJet" card with modern emerald-to-blue gradient design
* Better visual hierarchy and styling for setup experience

= 1.3.2 =
* New search-results dropdown with improved design
* Added product Category, Stock, On-backorder and Price on Dropdown with vibrant UI
* Compatible with Dark background

= 1.3.1 =
* Enhanced search input detection for popular WordPress themes (Astra, OceanWP, Kadence, GeneratePress, Neve, Hestia, Storefront)
* Added support for premium themes (Divi, Avada, Enfold, BeTheme, Flatsome, WoodMart, Porto, The7, Salient, Bridge, Jupiter, Uncode, Total)
* Improved Elementor page builder compatibility with search widget detection
* Enhanced hideDefaultSearch functionality to properly hide theme-specific search results
* Added comprehensive :not() selectors to prevent hiding SearchJet containers
* Improved fetchClientInfo caching with 1-minute cache duration and automatic error recovery
* Fixed cache busting issues that could cause stale client data
* Better theme compatibility across popular WordPress themes and page builders

= 1.3.0 =
* **NEW: SearchJet Connect Integration** - Modern JavaScript SDK for enhanced search performance and reliability
* **NEW: Advanced Search UI Customization** - Complete control over search interface appearance with live preview
* **NEW: Updated Search Results Page** - Enhanced full-page search experience with improved pagination and styling
* Improved autocomplete performance with instant first search (0ms delay) and smart caching
* Updated search form shortcode with modern HTML structure and customizable attributes
* Enhanced search form styling with clean, responsive design
* Added proper accessibility features and ARIA labels to search forms
* Fixed search result rendering to use URL field from API responses
* Improved CSS for search result links with proper hover states and focus indicators
* Enhanced JavaScript architecture with modular helper functions and shared utilities
* Added support for custom CSS variables for advanced theme customization
* Improved mobile responsiveness across all search interfaces

= 1.2.0 =
* Added comprehensive Search UI Customization with live preview
* New theme variants: Default, Dark Mode, Minimal, and Rounded
* Added primary color picker for custom branding
* Enhanced display options: toggle thumbnails, prices, categories, and excerpts
* Implemented live preview that updates in real-time as settings change
* Added keyboard navigation support (arrow keys, enter, escape)
* Improved accessibility with ARIA attributes and screen reader support
* Enhanced loading states with animated indicators
* Added click-outside-to-close functionality
* Improved error handling with user-friendly messages
* Added CSS custom properties for advanced theme customization
* Enhanced mobile responsiveness for search interface
* Improved admin interface with tabbed navigation and modern styling
* Added comprehensive documentation section with troubleshooting guides

= 1.1.9 =
* Hardened the AI Agents REST endpoints to require admin access and return clearer validation errors.
* Sanitized incoming analytics log payloads, capped backlog growth, and stored it without autoload to cut memory usage.
* Versioned frontend assets with the plugin version (while keeping `SCRIPT_DEBUG` support) to restore browser caching.

= 1.1.8 =
* Added support for indexing Gutenberg
* Added support for indexing Seo Plugin
* Added support for indexing WPML
* Added support for indexing ACF Meta

= 1.1.7 =
* Added support for indexing Elementor meta

= 1.1.6 =
* Added support for indexing Astra Theme meta

= 1.1.5 =
* Added support for indexing JetEngine meta

= 1.1.4 =
* Improved `formatCurrency` function with support for 30+ currencies
* Switched to WooCommerce-friendly number formatting using Intl.NumberFormat
* Ensured inline CSS support for styling controls like font size, border radius, and colors
* Added support for dynamic inline styles on frontend load
* Improved responsiveness and spacing when optional UI sections are hidden
* Added fallback behavior for missing SearchJet UI settings

= 1.1.3 =
* Added Lean GA4 Tracker integration with `search_performed` and `search_result_click` events
* Extended GA4 tracking to include product category, price, currency, and variant SKU
* Added new styling options (font size, colors, border radius, image size) to settings
* Inline CSS now generated dynamically based on saved settings for instant styling
* Centralized admin styles for all SearchJet admin pages
* Improved layout fallback behavior for hidden UI sections
* Fixed duplication bug on first search result in some cases
* Improved JavaScript currency formatting for localized price display

= 1.1.2 =
* Enhanced Analytics page design with modern card layout, progress bars, and cleaner tables
* Added visual improvements for top queries and zero-result queries display
* Improved compact table design for "Searches by day"
* Minor CSS enhancements for better admin UI consistency
* Improved price formatting with currency symbols.
* Fixed UI issue where sale and regular prices appeared confusingly together.
* Added CSS for sale price (highlighted in red) and regular price (strikethrough).

= 1.1.1 =

= 1.1.0 =
* Added Automations Core framework with Events, Registry, and REST integration
* Added "Zero-Result Burst" detection automation
* Added "Daily Health Snapshot" and "Index Summary" automation placeholders
* New Automations and AI Agents admin submenu pages under SearchJet
* Integrated webhook support for automation triggers
* Improved admin UI to support automation management
* Back-end structure for future integrations with n8n and Zapier
* General performance improvements and bug fixes

= 1.0.12 =
* Moved Analytics into its own admin submenu page under SearchJet
* Added dedicated render method for Analytics page to improve maintainability
* Updated admin script enqueue logic to work on new Analytics page
* Minor UI adjustments to settings page to remove Analytics tab

= 1.0.11 =
* Added support for saving and passing custom attributes via SearchJetSettings to frontend scripts
* Improved settings localization for both instant search dropdown and search page
* Enhanced bulk indexing logic to skip invalid posts with empty titles
* Expanded indexing to allow all public post types without restrictions
* Improved debugging logs for bulk indexing process
* Fixed issue where Laravel logs were not showing indexing data

= 1.0.10 =
* Added friendly admin notice recommending Lean GA4 Tracker for simple analytics integration
* Improved SearchJet settings page layout for better clarity
* Enhanced plugin compatibility with minimal install setups
* Minor bug fixes and UI refinements

= 1.0.9 =
* Added "Disable Search Rendering Mode override?" option in settings
* Improved dashboard analytics to display top and zero-result queries
* Added helper methods and caching for search mode logic
* Minor UI improvements to filters and onboarding flow

= 1.0.8 =
* Added support for `attributes[]` query param to control returned fields
* Fixed analytics panel to show top queries and zero result queries properly
* Improved error handling and logging on search store process

= 1.0.7 =
* Improved reindexing logic: full index reset now only occurs on first batch
* Prevented stale data retention by ensuring clean index on full reindex
* Added `fullReindex` control to prevent accidental wipes during partial sync
* Optimized admin and JS integration for accurate progress and status updates

= 1.0.6 =
* Integrated external search query override
* Added “Connect to SearchJet” onboarding button in settings

= 1.0.5 =
* Added usage progress bars to admin settings page
* Improved storage model: moved usage limits to transient cache for performance
* Added rate-limiting to client-info endpoint for security
* Enforced proper fallback and error messages for invalid API keys
* Improved real-time display of reindex count and index usage

= 1.0.4 =
* Allowed full index clearing via full_reindex flag
* Automatically flushes cache after full reindex
* Improved usage tracking performance and accuracy

= 1.0.3 =
* Enforced indexing limits based on plan tier (Free, Pro, Growth, Enterprise)
* Added daily reindex restriction logic per plan
* Improved bulk indexing feedback with API messages and error handling
* Dynamic progress messages shown in WordPress admin during reindexing
* Fixed casting issue for last_reindexed_at on the Site model

= 1.0.2 =
* Added new Content Exclusion settings in the admin panel (post types, statuses, MIME types, sticky and protected posts)
* Updated indexing logic to respect exclusion settings in reindexing jobs

= 1.0.1 =
* Update readme

= 1.0.0 =
* Initial release
