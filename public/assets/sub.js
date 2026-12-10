/* Ficha del alumno · Editar suscripción: la cuota se enseña mientras se elige, no se escribe. El servidor la calcula siempre. */
(function () {
  'use strict';
  var form = document.querySelector('[data-sub]');
  if (!form) { return; }
  var cfg = JSON.parse(form.getAttribute('data-sub'));
  var submit = form.querySelector('[type="submit"]');
  function field(n) { return form.querySelector('select[name="' + n + '"]'); }
  function out(k, v) { var el = form.querySelector('[data-sub-out="' + k + '"]'); if (el) { el.textContent = v; } }
  function money(c) { return window.RD ? RD.money(c) : (c / 100).toFixed(2).replace('.', ',') + ' €'; }

  function refresh() {
    var w = field('weekly').value, p = field('period').value;
    var list = (cfg.prices[w] || {})[p];
    var changed = Number(w) !== cfg.weekly || p !== cfg.period;
    var box = form.querySelector('[data-sub-reprice]');
    var tick = box ? box.querySelector('[type="checkbox"]') : null;
    // Con otro plan manda siempre la tarifa de ahora: la casilla solo tiene sentido si el plan no cambia.
    if (box) { box.hidden = changed; }
    var base = changed || (tick && tick.checked) ? list : cfg.base;
    var noPrice = changed && !list;
    if (submit) { submit.disabled = noPrice; }
    if (noPrice) {
      out('fee', '—');
      out('unit', '');
      out('how', 'No hay tarifa para ' + w + (w === '1' ? ' clase' : ' clases') + ' a la semana con pago ' + (cfg.plans[p] || p).toLowerCase() + '. Créala en Tarifas y condiciones.');
      return;
    }
    var d = cfg.discounts[field('discount_id').value] || null;
    var fee = d ? Math.max(0, base - (d.percent !== null ? Math.round(base * d.percent / 100) : d.amount)) : base;
    var plan = w + (w === '1' ? ' clase' : ' clases') + ' a la semana, pago ' + (cfg.plans[p] || p).toLowerCase();
    out('fee', money(fee));
    out('unit', cfg.units[p] || '');
    out('how', d
      ? 'Tarifa de ' + plan + ': ' + money(base) + '. Con el descuento ' + d.label + (d.once ? ', solo en el próximo cobro; después, ' + money(base) + '.' : ', en todas las cuotas.')
      : 'Es la tarifa de ' + plan + (base !== list && list ? ' que tenía al darse de alta (ahora es ' + money(list) + ').' : '.'));
  }
  form.addEventListener('change', refresh);
  refresh();
})();
