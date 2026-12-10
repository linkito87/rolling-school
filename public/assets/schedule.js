/* Rolling School — calendario de clases del panel: abrir clases, crear clases en un hueco y festivos. */
(function () {
  'use strict';
  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }

  function open(dlg) { if (dlg.showModal) dlg.showModal(); else dlg.setAttribute('open', ''); }
  function close(dlg) { if (dlg.close) dlg.close(); else dlg.removeAttribute('open'); }

  $$('dialog.sheet').forEach(function (dlg) {
    dlg.addEventListener('click', function (ev) { if (ev.target === dlg) close(dlg); });
    $$('[data-close]', dlg).forEach(function (b) { b.addEventListener('click', function () { close(dlg); }); });
  });
  $$('[data-open]').forEach(function (b) {
    b.addEventListener('click', function () { var d = document.getElementById(b.getAttribute('data-open')); if (d) open(d); });
  });

  /* ---- Una clase concreta ---- */
  var evBox = document.getElementById('dlg-ev');
  var STATES = { holiday: 'Festivo', cancelled: 'Cancelada' };
  $$('[data-ev]').forEach(function (el) {
    el.addEventListener('click', function (ev) {
      ev.stopPropagation();
      var d = el.dataset;
      $('[data-f="when"]', evBox).textContent = d.when;
      $('[data-f="title"]', evBox).textContent = d.title;
      $('[data-f="meta"]', evBox).textContent = d.meta || '—';
      $('[data-f="booked"]', evBox).textContent = d.booked;
      var st = $('[data-f="state"]', evBox);
      st.hidden = d.state === 'on';
      st.className = 'sheet__state is-' + d.state;
      st.textContent = d.state === 'on' ? '' : STATES[d.state] + (d.reason ? ': ' + d.reason : '');
      $('[data-f-href="edit"]', evBox).href = d.edit;
      var roll = $('[data-f-href="roll"]', evBox); if (roll) roll.href = d.roll;
      $('[data-f-action="cancel"]', evBox).action = d.cancel;
      $('[data-f-action="restore"]', evBox).action = d.restore;
      $$('[data-show-when]', evBox).forEach(function (x) {
        x.hidden = x.getAttribute('data-show-when') !== d.state || (d.past === '1' && x.getAttribute('data-show-when') === 'on');
      });
      var reason = $('input[name="reason"]', evBox); if (reason) reason.value = '';
      open(evBox);
    });
  });

  /* ---- Crear una clase al pulsar un hueco de la semana ---- */
  var newBox = document.getElementById('dlg-new');
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function hm(min) { return pad(Math.floor(min / 60)) + ':' + pad(min % 60); }
  $$('[data-slot]').forEach(function (col) {
    col.addEventListener('click', function (ev) {
      if (ev.target !== col && !ev.target.classList.contains('wk__line')) return;
      var rect = col.getBoundingClientRect();
      var min = parseInt(col.dataset.min, 10) + (ev.clientY - rect.top) / parseFloat(col.dataset.ppm);
      var start = Math.max(0, Math.floor(min / 15) * 15);
      var radio = $('input[name="weekday"][value="' + col.dataset.weekday + '"]', newBox);
      if (radio) radio.checked = true;
      $('input[name="starts_at"]', newBox).value = hm(start);
      $('input[name="ends_at"]', newBox).value = hm(Math.min(start + 60, 23 * 60 + 55));
      open(newBox);
      setTimeout(function () { var f = $('input[name="starts_at"]', newBox); if (f) f.focus(); }, 50);
    });
  });
  // Al cambiar la hora de inicio, la de fin se mueve para conservar la duración.
  if (newBox) {
    var s = $('input[name="starts_at"]', newBox), e = $('input[name="ends_at"]', newBox), prev = s.value;
    function toMin(v) { var p = (v || '0:0').split(':'); return parseInt(p[0], 10) * 60 + parseInt(p[1], 10); }
    s.addEventListener('focus', function () { prev = s.value; });
    s.addEventListener('change', function () {
      var dur = toMin(e.value) - toMin(prev);
      if (dur > 0) e.value = hm(Math.min(toMin(s.value) + dur, 23 * 60 + 55));
      prev = s.value;
    });
  }

  /* ---- Festivos ---- */
  var holBox = document.getElementById('dlg-holiday');
  if (holBox) {
    var from = $('[data-hol-from]', holBox), to = $('[data-hol-to]', holBox), days = $('[data-hol-days]', holBox);
    var refresh = function () {
      if (from.value) to.min = from.value;
      if (from.value && to.value && to.value < from.value) to.value = from.value;
      var a = from.value ? new Date(from.value) : null, b = to.value ? new Date(to.value) : a;
      if (!a) { days.textContent = ''; return; }
      var n = Math.round((b - a) / 864e5) + 1;
      days.textContent = n <= 1 ? 'Un día sin clase.' : n + ' días sin clase (ambos incluidos).';
    };
    from.addEventListener('change', refresh); to.addEventListener('change', refresh);
    $$('[data-new-holiday]').forEach(function (b) {
      b.addEventListener('click', function () {
        var d = b.getAttribute('data-new-holiday');
        if (d < from.min) { d = from.min; }
        from.value = d; to.value = d; refresh();
        open(holBox);
        setTimeout(function () { $('input[name="name"]', holBox).focus(); }, 50);
      });
    });
  }
  var holInfo = document.getElementById('dlg-hol');
  $$('[data-hol]').forEach(function (b) {
    b.addEventListener('click', function (ev) {
      ev.stopPropagation();
      $('[data-f="hol-name"]', holInfo).textContent = b.dataset.holName;
      $('[data-f="hol-label"]', holInfo).textContent = b.dataset.holLabel;
      $('[data-hol-remove]', holInfo).action = '/admin/calendario/festivos/' + b.dataset.hol + '/borrar';
      open(holInfo);
    });
  });
})();
