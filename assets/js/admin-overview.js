/* SearchJet > Overview: the "try it" box. Asks this site's own search route (WordPress Mode); nothing leaves the site. */
(function () {
	'use strict';
	var input = document.getElementById('sj-try-input');
	var list = document.getElementById('sj-try-results');
	if (!input || !list || typeof SearchJetOverview === 'undefined') { return; }

	var timer = null;
	var latest = '';

	function item(text, meta, cls, thumb) {
		var li = document.createElement('li');
		if (cls) { li.className = cls; }
		if (thumb) {
			var img = document.createElement('span');
			img.className = 'sj-try-thumb';
			// Only an http(s) address becomes a background: the thumbnail comes from the database.
			if (/^https?:\/\//i.test(thumb)) { img.style.backgroundImage = 'url("' + thumb.replace(/["\\\n\r]/g, '') + '")'; }
			li.appendChild(img);
		}
		var a = document.createElement('span');
		a.className = 'sj-try-text';
		a.textContent = text; // textContent: titles come from the database
		li.appendChild(a);
		if (meta) {
			var m = document.createElement('span');
			m.className = 'sj-try-meta';
			m.textContent = meta;
			li.appendChild(m);
		}
		return li;
	}

	function show(q, data) {
		if (q !== latest) { return; } // a newer search is on its way
		list.textContent = '';
		var rows = (data && data.results) || [];
		if (!rows.length) {
			list.appendChild(item(SearchJetOverview.noMatch, '', 'sj-try-empty'));
			return;
		}
		rows.forEach(function (r) {
			var meta = [];
			if (r.sku) { meta.push(r.sku); }
			if (r.price !== undefined && r.price !== null && r.price !== '') { meta.push(String(r.price)); }
			list.appendChild(item(r.title || '', meta.join(' · '), '', r.thumbnail || ''));
		});
	}

	input.addEventListener('input', function () {
		var q = input.value.trim();
		clearTimeout(timer);
		latest = q;
		if (q.length < 2) { list.textContent = ''; return; }
		timer = setTimeout(function () {
			var url = SearchJetOverview.url + (SearchJetOverview.url.indexOf('?') === -1 ? '?' : '&') + 'limit=5&q=' + encodeURIComponent(q);
			var opts = SearchJetOverview.key
				? { headers: { 'Authorization': 'Bearer ' + SearchJetOverview.key } } // Cloud Mode: the storefront's public key
				: { credentials: 'same-origin' };
			fetch(url, opts)
				.then(function (r) { if (!r.ok) { throw new Error('HTTP ' + r.status); } return r.json(); })
				.then(function (d) { show(q, d); })
				.catch(function () {
					if (q !== latest) { return; }
					list.textContent = '';
					list.appendChild(item(SearchJetOverview.failed, '', 'sj-try-empty'));
				});
		}, 250);
	});
})();
