/* Admin · marcar varias filas y actuar sobre ellas (data-bulk) y buscar dentro de una lista (data-filter). */
(function () {
  'use strict';
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  $$('[data-bulk]').forEach(function (form) {
    var items = $$('[data-bulk-item]', form);
    var page = form.querySelector('[data-bulk-page]');
    var bar = form.querySelector('[data-bulk-bar]');
    var all = form.querySelector('[data-bulk-all]');
    var everything = form.querySelector('[data-bulk-everything]');
    var total = parseInt(form.getAttribute('data-bulk-total'), 10) || items.length;

    var sync = function () {
      var n = items.filter(function (i) { return i.checked; }).length;
      var whole = all && all.value === '1';
      var shown = whole ? total : n;
      if (bar) { bar.hidden = shown === 0; }
      $$('[data-bulk-count]', form).forEach(function (el) { el.textContent = shown; });
      $$('[data-bulk-noun]', form).forEach(function (el) { el.textContent = shown === 1 ? (el.getAttribute('data-one') || 'alumno marcado') : (el.getAttribute('data-many') || 'alumnos marcados'); });
      if (page) { page.checked = items.length > 0 && n === items.length; page.indeterminate = n > 0 && n < items.length; }
      if (everything) { everything.hidden = whole || n < items.length; }
      items.forEach(function (i) { var tr = i.closest('tr'); if (tr) { tr.classList.toggle('is-picked', i.checked); } });
    };
    var setAll = function (on) { if (all) { all.value = on ? '1' : '0'; } };

    items.forEach(function (i) { i.addEventListener('change', function () { setAll(false); sync(); }); });
    if (page) { page.addEventListener('change', function () { items.forEach(function (i) { i.checked = page.checked; }); setAll(false); sync(); }); }
    if (everything) { everything.addEventListener('click', function () { items.forEach(function (i) { i.checked = true; }); setAll(true); sync(); }); }
    var none = form.querySelector('[data-bulk-none]');
    if (none) { none.addEventListener('click', function () { items.forEach(function (i) { i.checked = false; }); setAll(false); sync(); }); }
    // Intro dentro de un diálogo envía ese diálogo, no el primer botón del formulario.
    $$('dialog', form).forEach(function (d) {
      d.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' || !e.target.matches('input:not([type=checkbox]):not([type=radio])')) { return; }
        e.preventDefault();
        var go = d.querySelector('button[type=submit]'); if (go) { go.click(); }
      });
    });
    sync();
  });

  /* Buscar dentro de una lista: <input data-filter="#lista"> oculta los hijos que no coinciden. */
  var norm = function (t) { return (t || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); };
  $$('[data-filter]').forEach(function (input) {
    var list = document.querySelector(input.getAttribute('data-filter'));
    if (!list) { return; }
    var rows = Array.prototype.slice.call(list.children);
    var empty = list.parentNode.querySelector('[data-filter-empty]');
    input.addEventListener('input', function () {
      var q = norm(input.value), shown = 0;
      rows.forEach(function (r) { var ok = norm(r.textContent).indexOf(q) !== -1; r.hidden = !ok; if (ok) { shown++; } });
      if (empty) { empty.hidden = shown > 0; }
    });
  });
  $$('[data-pick-count]').forEach(function (out) {
    var box = document.querySelector(out.getAttribute('data-pick-count'));
    if (!box) { return; }
    var upd = function () { out.textContent = box.querySelectorAll('input[type=checkbox]:checked').length; };
    box.addEventListener('change', upd); upd();
  });
})();
