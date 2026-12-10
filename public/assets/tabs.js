/* Pestañas: [data-tabs] con enlaces [data-tab] y paneles [data-panel]. La pestaña va en ?tab= para volver a ella tras guardar. */
(function () {
  'use strict';
  document.querySelectorAll('[data-tabs]').forEach(function (box) {
    var links = box.querySelectorAll('[data-tab]');
    function show(name, push) {
      links.forEach(function (a) { a.setAttribute('aria-selected', a.getAttribute('data-tab') === name ? 'true' : 'false'); });
      box.querySelectorAll('[data-panel]').forEach(function (p) { p.hidden = p.getAttribute('data-panel') !== name; });
      if (push) {
        var url = new URL(location.href); url.searchParams.set('tab', name);
        history.replaceState(null, '', url.pathname + url.search);
      }
    }
    links.forEach(function (a) {
      a.addEventListener('click', function (e) { e.preventDefault(); show(a.getAttribute('data-tab'), true); });
    });
    document.querySelectorAll('a[href^="?tab="]').forEach(function (a) {
      if (a.hasAttribute('data-tab')) { return; }
      a.addEventListener('click', function (e) { e.preventDefault(); show(a.getAttribute('href').slice(5), true); window.scrollTo({ top: box.offsetTop - 12, behavior: 'smooth' }); });
    });
  });
})();
