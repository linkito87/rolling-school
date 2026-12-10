/* Admin · buscador de la barra lateral: sugerencias mientras escribes. Tecla «/» para ir al buscador. */
(function () {
  'use strict';
  var form = document.querySelector('[data-search]');
  if (!form) { return; }
  var input = form.querySelector('input'), box = form.querySelector('[data-search-out]');
  var timer = null, seq = 0, active = -1;
  var links = function () { return Array.prototype.slice.call(box.querySelectorAll('a')); };
  var close = function () { box.hidden = true; active = -1; input.setAttribute('aria-expanded', 'false'); };
  var el = function (tag, cls, text) { var n = document.createElement(tag); if (cls) { n.className = cls; } if (text != null) { n.textContent = text; } return n; };

  var render = function (data) {
    box.textContent = '';
    if (!data.groups.length) { box.appendChild(el('p', 'sbox__empty', 'Nada con «' + data.q + '».')); }
    data.groups.forEach(function (g) {
      box.appendChild(el('p', 'sbox__group', g.title));
      g.items.forEach(function (r) {
        var a = el('a'); a.href = r.url; a.appendChild(el('strong', '', r.title)); a.appendChild(el('small', '', r.sub));
        box.appendChild(a);
      });
    });
    var all = el('a', 'sbox__all', 'Ver todos los resultados'); all.href = '/admin/buscar?q=' + encodeURIComponent(data.q);
    box.appendChild(all);
    box.hidden = false; active = -1; input.setAttribute('aria-expanded', 'true');
  };

  input.addEventListener('input', function () {
    clearTimeout(timer);
    var q = input.value.trim();
    if (q.length < 2) { close(); return; }
    timer = setTimeout(function () {
      var mine = ++seq;
      fetch('/admin/buscar?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) { if (mine === seq) { render(j); } })
        .catch(function () {});
    }, 180);
  });
  input.addEventListener('keydown', function (e) {
    var l = links();
    if (e.key === 'Escape') { close(); input.blur(); return; }
    if (box.hidden || !l.length || (e.key !== 'ArrowDown' && e.key !== 'ArrowUp' && e.key !== 'Enter')) { return; }
    if (e.key === 'Enter') { if (active >= 0) { e.preventDefault(); location.href = l[active].href; } return; }
    e.preventDefault();
    active = (active + (e.key === 'ArrowDown' ? 1 : -1) + l.length) % l.length;
    l.forEach(function (a, i) { a.classList.toggle('is-active', i === active); });
    l[active].scrollIntoView({ block: 'nearest' });
  });
  document.addEventListener('click', function (e) { if (!form.contains(e.target)) { close(); } });
  document.addEventListener('keydown', function (e) {
    if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) { return; }
    var t = e.target; if (t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName))) { return; }
    if (document.querySelector('dialog[open]')) { return; }
    e.preventDefault(); input.focus(); input.select();
  });
})();
