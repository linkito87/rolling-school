/* Gráficos del admin: información al pasar el ratón o al enfocar con el teclado.
   Los gráficos se dibujan en el servidor; esto solo añade el detalle de cada marca. */
(function () {
  'use strict';
  var tip = null;
  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text !== undefined) e.textContent = text; return e; }
  function show(target, x, y) {
    if (!tip) { tip = el('div', 'viztip'); tip.setAttribute('role', 'status'); document.body.appendChild(tip); }
    tip.textContent = '';
    tip.appendChild(el('div', 'viztip__t', target.getAttribute('data-tip')));
    var rows = [];
    try { rows = JSON.parse(target.getAttribute('data-tip-rows') || '[]'); } catch (e) { rows = []; }
    rows.forEach(function (r) {
      var row = el('div', 'viztip__r');
      var name = el('span', '', String(r[0]));
      if (r[2]) { name.insertBefore(el('i', 'viz__key viz__key--' + r[2]), name.firstChild); }
      row.appendChild(el('strong', '', String(r[1])));
      row.appendChild(name);
      tip.appendChild(row);
    });
    tip.hidden = false;
    var w = tip.offsetWidth, h = tip.offsetHeight;
    var left = Math.min(Math.max(8, x + 14), window.innerWidth - w - 8);
    var top = y - h - 12 < 8 ? y + 18 : y - h - 12;
    tip.style.left = left + 'px'; tip.style.top = top + 'px';
  }
  function hide() { if (tip) tip.hidden = true; }
  document.querySelectorAll('[data-viz] [data-tip]').forEach(function (m) {
    m.addEventListener('pointermove', function (e) { show(m, e.clientX, e.clientY); });
    m.addEventListener('pointerleave', hide);
    m.addEventListener('focus', function () { var b = m.getBoundingClientRect(); show(m, b.left + b.width / 2, b.top + 10); });
    m.addEventListener('blur', hide);
  });
  window.addEventListener('scroll', hide, { passive: true });
})();
