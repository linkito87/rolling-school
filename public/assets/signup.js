/* Inscripción: alumnos dinámicos y resumen de importes en vivo (el servidor recalcula siempre). */
(function () {
  'use strict';
  var form = document.querySelector('[data-signup]');
  if (!form) { return; }
  var cfg = JSON.parse(form.getAttribute('data-signup'));
  var list = form.querySelector('[data-students]');
  var tpl = document.getElementById('student-tpl');
  var summary = document.querySelector('[data-summary]');
  var counter = list.children.length;
  var periodTxt = { mensual: 'al mes', trimestral: 'al trimestre', anual: 'al año' };
  // Código de descuento ya comprobado en el servidor (null si no hay). Solo sirve para el resumen: el servidor recalcula.
  var disc = null;
  var codeIn = form.querySelector('[data-code]');
  var codeMsg = form.querySelector('[data-code-msg]');

  function off(price) {
    return Math.max(0, price - (disc.percent !== null ? Math.round(price * disc.percent / 100) : disc.amount));
  }

  function say(text, bad) {
    if (!codeMsg) { return; }
    codeMsg.hidden = !text;
    codeMsg.textContent = text || '';
    codeMsg.classList.toggle('is-bad', !!bad);
  }

  function checkCode() {
    var code = codeIn ? codeIn.value.replace(/\s+/g, '').toUpperCase() : '';
    if (codeIn) { codeIn.value = code; }
    if (!code) { disc = null; say(''); update(); return; }
    say('Comprobando…');
    fetch('/api/descuento?codigo=' + encodeURIComponent(code), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { if (!r.ok) { throw new Error(); } return r.json(); })
      .then(function (j) {
        disc = j.ok ? j : null;
        if (!j.ok) { say(j.error || 'Ese código no existe o ya no se puede usar.', true); }
        update();
      })
      .catch(function () { disc = null; say('No hemos podido comprobar el código. Si es correcto, se aplicará al continuar.', true); update(); });
  }

  function add() {
    var html = tpl.innerHTML.replace(/__i__/g, String(counter)).replace(/__n__/g, String(list.children.length + 1));
    var wrap = document.createElement('div');
    wrap.innerHTML = html.trim();
    var card = wrap.firstElementChild;
    // Si ya hay un «yo», el nuevo es un menor a cargo.
    if (list.querySelector('[data-self-radio][value="1"]:checked')) {
      var minor = card.querySelector('[data-self-radio][value="0"]');
      if (minor) { minor.checked = true; }
    }
    list.appendChild(card);
    counter++;
    renumber();
    update();
    var first = card.querySelector('input[type=text]');
    if (first && list.children.length > 1) { first.focus(); }
  }

  function renumber() {
    Array.prototype.forEach.call(list.children, function (card, i) {
      var n = card.querySelector('[data-num]');
      if (n) { n.textContent = String(i + 1); }
      var rm = card.querySelector('[data-remove]');
      if (rm) { rm.hidden = list.children.length < 2; }
    });
  }

  function val(card, name) {
    var el = card.querySelector('[name$="[' + name + ']"]:checked') || card.querySelector('select[name$="[' + name + ']"], input[type=text][name$="[' + name + ']"], input[type=date][name$="[' + name + ']"]');
    return el ? el.value : '';
  }

  function update() {
    var payerName = (form.querySelector('[name=name]') || {}).value || '';
    var lines = [];
    var today = 0;
    var selfUsed = false;
    Array.prototype.forEach.call(list.children, function (card, i) {
      var isSelf = val(card, 'self') === '1';
      // Solo un «yo»
      var selfRadio = card.querySelector('[data-self-radio][value="1"]');
      if (selfRadio) { selfRadio.disabled = selfUsed && !isSelf; }
      if (isSelf) {
        selfUsed = true;
        var parts = payerName.trim().split(/\s+/);
        var fn = card.querySelector('[name$="[first_name]"]'), ln = card.querySelector('[name$="[last_name]"]');
        if (fn && !fn.dataset.touched) { fn.value = parts.shift() || ''; }
        if (ln && !ln.dataset.touched) { ln.value = parts.join(' '); }
      }
      card.classList.toggle('is-self', isSelf);
      var m = val(card, 'modality'), w = val(card, 'weekly'), p = val(card, 'period');
      // precios en las opciones de periodo
      ['mensual', 'trimestral', 'anual'].forEach(function (per) {
        var tag = card.querySelector('[data-price-for="' + per + '"]');
        var c = (((cfg.prices[m] || {})[w] || {})[per]);
        if (tag) { tag.textContent = c ? RD.money(c) : '—'; }
      });
      var price = (((cfg.prices[m] || {})[w] || {})[p]) || 0;
      var pr = cfg.prorata[p] || cfg.prorata.mensual;
      var prorata = Math.round(price * pr.remaining / pr.weeks);
      // El código llega hasta donde le queden usos: a los primeros alumnos de la lista.
      var has = !!disc && price > 0 && (disc.left === null || i < disc.left);
      var next = price;
      if (has) {
        prorata = disc.once && disc.percent === null ? Math.max(0, prorata - disc.amount) : Math.round(off(price) * pr.remaining / pr.weeks);
        next = disc.once ? price : off(price);
      }
      var name = (val(card, 'first_name') || 'Alumno ' + (i + 1));
      today += prorata + cfg.fee;
      lines.push({ name: name, prorata: prorata, price: next, p: p, w: w, m: m, pr: pr, has: has });
    });
    if (!summary) { return; }
    var html = '';
    lines.forEach(function (l) {
      html += '<div class="sum__kid"><strong>' + escapeHtml(l.name) + '</strong><small>' + escapeHtml(cfg.modalities[l.m] || '') + ' · ' + l.w + (l.w === '1' ? ' clase' : ' clases') + '/semana</small></div>';
      if (cfg.fee) { html += '<div class="sum__row"><span>Matrícula</span><span>' + RD.money(cfg.fee) + '</span></div>'; }
      html += '<div class="sum__row"><span>Cuota ' + escapeHtml(l.pr.label) + '</span><span>' + RD.money(l.prorata) + '</span></div>';
      if (l.has) { html += '<div class="sum__row sum__row--off"><span>Con el descuento ' + escapeHtml(disc.label) + ', ' + escapeHtml(disc.hint) + '</span><span></span></div>'; }
      html += '<div class="sum__row sum__row--muted"><span>Desde el ' + escapeHtml(l.pr.next) + ': ' + RD.money(l.price) + ' ' + (periodTxt[l.p] || '') + '</span><span></span></div>';
    });
    summary.querySelector('[data-lines]').innerHTML = html;
    summary.querySelector('[data-total]').textContent = RD.money(today);
    if (disc) {
      var got = lines.filter(function (l) { return l.has; }).length;
      say('Código ' + disc.code + ' aplicado' + (got < lines.length && disc.left !== null
        ? ': solo le ' + (disc.left === 1 ? 'queda 1 uso, así que vale para el primer alumno.' : 'quedan ' + disc.left + ' usos, así que vale para los ' + disc.left + ' primeros alumnos.')
        : '.'));
    }
  }

  function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
  }

  form.addEventListener('input', function (ev) {
    if (ev.target === codeIn) { return; }
    if (/\[(first|last)_name\]$/.test(ev.target.name || '')) { ev.target.dataset.touched = '1'; }
    update();
  });
  form.addEventListener('change', function (ev) { if (ev.target === codeIn) { checkCode(); } else { update(); } });
  if (codeIn) {
    // Intro en el código lo comprueba; no envía la inscripción a medias.
    codeIn.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); checkCode(); } });
  }
  form.addEventListener('click', function (ev) {
    var rm = ev.target.closest('[data-remove]');
    if (rm) { rm.closest('.kid').remove(); renumber(); update(); }
    if (ev.target.closest('[data-add]')) { add(); }
    if (ev.target.closest('[data-code-apply]')) { checkCode(); }
  });
  form.addEventListener('submit', function () {
    var b = form.querySelector('button[type=submit]');
    if (b) { b.classList.add('is-busy'); }
  });

  if (!list.children.length) { add(); } else { renumber(); update(); }
  if (codeIn && codeIn.value) { checkCode(); }
})();
