/* Nueva alta (admin): resumen en vivo de cuota y primer pago. El servidor recalcula siempre. */
(function () {
  'use strict';
  var form = document.querySelector('[data-alta]');
  if (!form) { return; }
  var cfg = JSON.parse(form.getAttribute('data-alta'));
  var unit = { mensual: '/mes', trimestral: '/trimestre', anual: '/año' };
  var after = {
    tarjeta: 'Se envía un email a la cuenta para aceptar las condiciones y pagar con tarjeta.',
    tarjetaNo: 'No se envía nada todavía: podrás enviar el enlace de pago desde su ficha.',
    enmano: 'Se marca como cobrado y se envía el recibo.',
    enmanoNo: 'Se marca como cobrado. No se envía el recibo.',
    pendiente: 'Queda pendiente de pago. No se envía nada.'
  };
  function val(n) { var el = form.querySelector('[name="' + n + '"]:checked'); return el ? el.value : null; }
  function out(k, v) { var el = form.querySelector('[data-sum-out="' + k + '"]'); if (el) { el.textContent = v; } }
  function money(c) { return window.RD ? RD.money(c) : (c / 100).toFixed(2).replace('.', ',') + ' €'; }

  function refresh() {
    var m = val('modality'), w = val('weekly'), p = val('period'), cobro = val('cobro') || 'tarjeta';
    var row = (cfg.prices[m] || {})[w] || {};
    form.querySelectorAll('[data-price-for]').forEach(function (b) {
      var c = row[b.getAttribute('data-price-for')]; b.textContent = c ? money(c) : '';
    });
    var name = Array.prototype.map.call(form.querySelectorAll('[data-sum-name]'), function (i) { return i.value.trim(); }).join(' ').trim();
    out('name', name || 'Nuevo alumno');
    out('plan', [cfg.modalities[m], w + (w === '1' ? ' clase' : ' clases') + '/semana', cfg.periods[p]].filter(Boolean).join(' · '));
    var price = row[p], pr = cfg.prorata[p] || cfg.prorata.mensual;
    var sel = form.querySelector('[name="discount_id"]');
    var disc = sel && sel.value ? cfg.discounts[sel.value] : null;
    var discRow = form.querySelector('[data-sum-row="discount"]');
    if (discRow) { discRow.hidden = !disc || !price; }
    var fee = form.querySelector('[data-sum-fee]').checked ? cfg.fee : 0;
    if (!price) {
      ['price', 'prorata', 'total'].forEach(function (k) { out(k, '—'); });
      out('next', 'No hay tarifa para esta combinación (revísalo en Tarifas y condiciones).');
    } else {
      // Igual que en el servidor (Discount::applyToFirst): el recurrente rebaja la cuota y se prorratea con ella;
      // el de una sola vez solo toca el primer pago (en euros se resta entero).
      var off = function (c) { return Math.max(0, c - (disc.percent !== null ? Math.round(c * disc.percent / 100) : disc.amount)); };
      var fee2 = disc && !disc.once ? off(price) : price;
      var prorata = Math.round(price * pr.remaining / pr.weeks);
      if (disc) {
        prorata = disc.once && disc.percent === null ? Math.max(0, prorata - disc.amount) : Math.round(off(price) * pr.remaining / pr.weeks);
        out('disclabel', disc.once ? 'Descuento, solo este pago' : 'Descuento, todas las cuotas');
        out('discount', disc.label);
      }
      out('price', money(fee2) + (unit[p] || '') + (fee2 !== price ? ' (tarifa ' + money(price) + ')' : ''));
      out('prolabel', 'Cuota ' + pr.label);
      out('prorata', money(prorata));
      out('total', money(prorata + fee));
      out('next', 'Siguiente cobro: ' + pr.next + ' (' + money(fee2) + ').');
    }
    out('fee', fee ? money(fee) : 'No');
    var send = form.querySelector('[name="send"]');
    var rec = form.querySelector('[data-sum-receipt]');
    out('after', cobro === 'tarjeta' ? (send && !send.checked ? after.tarjetaNo : after.tarjeta) : (cobro === 'enmano' && rec && !rec.checked ? after.enmanoNo : after[cobro]));
  }
  form.addEventListener('input', refresh);
  form.addEventListener('change', refresh);
  refresh();
})();
