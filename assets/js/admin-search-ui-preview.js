/**
 * Search UI screen: the Live Preview follows the settings as they are changed, before saving (2.6.0).
 * Touches only the preview box (#searchjet-preview-results); saving still works the usual way.
 */
(function () {
  'use strict';
  var box = document.getElementById('searchjet-preview-results');
  if (!box) { return; }
  var form = box.closest('form');
  if (!form) { return; }

  var sample = box.getAttribute('data-sample') || '';
  var input = document.querySelector('.searchjet-preview-input');
  if (input && sample) { input.value = sample; }

  function field(name) { return form.querySelector('[name="' + name + '"]'); }
  function on(name) {
    var boxes = form.querySelectorAll('input[type="checkbox"][name="' + name + '"]');
    return boxes.length ? boxes[boxes.length - 1].checked : false;
  }
  function show(selector, visible, display) {
    box.querySelectorAll(selector).forEach(function (node) { node.style.display = visible ? display : 'none'; });
  }

  // The typed word, marked in titles and descriptions the way the storefront marks it.
  function marks() {
    var style = field('searchjet_highlight_style');
    var bold = !!style && 'bold' === style.value;
    var enabled = on('searchjet_highlight_terms');
    var pattern = sample ? new RegExp('(' + sample.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + ')', 'gi') : null;
    box.querySelectorAll('.hit-title, .hit-description').forEach(function (node) {
      if (undefined === node.dataset.orig) { node.dataset.orig = node.textContent; }
      var text = node.dataset.orig;
      node.textContent = '';
      if (!enabled || !pattern) { node.textContent = text; return; }
      text.split(pattern).forEach(function (piece, i) {
        if (1 === i % 2) {
          var m = document.createElement('mark');
          m.className = 'searchjet-highlight' + (bold ? ' searchjet-highlight--bold' : '');
          m.textContent = piece;
          node.appendChild(m);
        } else if ('' !== piece) {
          node.appendChild(document.createTextNode(piece));
        }
      });
    });
  }

  // The four storefront themes, with the same values the storefront uses.
  function theme() {
    var el = field('searchjet_theme');
    var name = el ? el.value : 'default';
    var s = box.style;
    ['background', 'color', 'borderColor', 'borderRadius', 'boxShadow'].forEach(function (p) { s[p] = ''; });
    box.classList.remove('is-dark');
    if ('dark' === name) { s.background = '#1c1c1e'; s.color = '#ffffff'; s.borderColor = '#38383a'; box.classList.add('is-dark'); }
    if ('minimal' === name) { s.borderRadius = '0'; s.boxShadow = '0 1px 3px rgba(0,0,0,0.1)'; }
    if ('rounded' === name) { s.borderRadius = '16px'; }
    var color = field('searchjet_primary_color');
    if (color && color.value && 'dark' !== name) { box.style.setProperty('--searchjet-primary-color', color.value); }
    if ('dark' === name) { box.style.setProperty('--searchjet-primary-color', '#ffffff'); }
  }

  function update() {
    show('.product-thumbnail', on('searchjet_show_thumbnails'), '');
    show('.product-hit .hit-price', on('searchjet_show_prices'), 'block');
    show('.product-hit .hit-meta', on('searchjet_show_categories'), 'block');
    show('.hit-description', on('searchjet_show_excerpts'), 'block');
    show('.product-hit .hit-rating', on('searchjet_show_rating'), 'block');
    show('.product-hit .hit-stock', on('searchjet_show_stock'), 'block');
    marks();
    theme();
  }

  form.addEventListener('input', update);
  form.addEventListener('change', update);
  update();
})();
