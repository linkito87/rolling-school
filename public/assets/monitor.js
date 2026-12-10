/* App del monitor: pase de lista con un toque y búsqueda de alumnos de otras clases.
   Si no hay conexión, los cambios se guardan y se envían al volver. */
(function () {
  'use strict';
  var root = document.querySelector('[data-roster]');
  if (!root) { return; }
  var groupId = Number(root.getAttribute('data-group'));
  var date = root.getAttribute('data-date');
  var QKEY = 'rs-queue';
  var counter = document.querySelector('[data-count]');
  var total = document.querySelector('[data-total]');
  var tally = document.querySelector('[data-tally]');
  var errBox = document.querySelector('[data-rollerr]');
  var kinds = { regular: 'Fijo', recovery: 'Recupera', trial: 'Prueba', extra: 'Extra' };
  var errTimer;

  function queue() { try { return JSON.parse(localStorage.getItem(QKEY) || '[]'); } catch (e) { return []; } }
  function saveQueue(q) { try { localStorage.setItem(QKEY, JSON.stringify(q)); } catch (e) {} }
  function flush() {
    var q = queue();
    if (!q.length || !navigator.onLine) { updateOffline(); return; }
    var item = q[0];
    RD.post('/monitor/api/check', item).then(function () { saveQueue(queue().slice(1)); flush(); }).catch(function (e) { if (e.status && e.status < 500) { saveQueue(queue().slice(1)); flush(); } });
    updateOffline();
  }
  function updateOffline() {
    var el = document.querySelector('[data-offline]');
    if (!el) { return; }
    var n = queue().length;
    el.hidden = navigator.onLine && !n;
    el.textContent = navigator.onLine
      ? (n === 1 ? 'Enviando 1 cambio…' : 'Enviando ' + n + ' cambios…')
      : 'Sin conexión. Sigue pasando lista: lo guardamos aquí y se envía al volver la cobertura.';
  }
  window.addEventListener('online', flush);
  window.addEventListener('offline', updateOffline);

  // Un fallo al guardar se dice en la propia pantalla, no con un diálogo del navegador.
  function fail(text) {
    if (!errBox) { return; }
    errBox.textContent = text;
    errBox.hidden = false;
    clearTimeout(errTimer);
    errTimer = setTimeout(function () { errBox.hidden = true; }, 8000);
  }

  function recount() {
    var rows = root.querySelectorAll('.pupil');
    var on = root.querySelectorAll('.pupil.is-on').length;
    if (counter) { counter.textContent = on; }
    if (total) { total.textContent = rows.length; }
    var bar = document.querySelector('[data-rollbar]');
    if (bar) { bar.style.width = (rows.length ? Math.round(on * 100 / rows.length) : 0) + '%'; }
    if (tally) { tally.classList.toggle('is-full', rows.length > 0 && on === rows.length); }
  }

  function mark(row, present) {
    row.classList.toggle('is-on', present);
    row.setAttribute('aria-pressed', present ? 'true' : 'false');
    recount();
  }

  function toggle(row) {
    var present = !row.classList.contains('is-on');
    mark(row, present);
    if (navigator.vibrate) { navigator.vibrate(present ? 12 : 6); }
    var payload = { group: groupId, date: date, student: Number(row.getAttribute('data-student')), present: present };
    if (!navigator.onLine) { var q = queue(); q.push(payload); saveQueue(q); updateOffline(); return; }
    RD.post('/monitor/api/check', payload).then(function (j) {
      if (errBox) { errBox.hidden = true; }
      if (j.kind && present) {
        var tag = row.querySelector('[data-kind]');
        if (tag && j.kind !== 'regular') { tag.textContent = kinds[j.kind]; tag.className = 'tag tag--' + j.kind; tag.hidden = false; }
      }
    }).catch(function (e) {
      if (!e.status) { var q = queue(); q.push(payload); saveQueue(q); updateOffline(); return; }
      mark(row, !present);
      fail('No se ha guardado la marca de ' + (row.getAttribute('data-name') || 'ese alumno') + '. ' + e.message);
    });
  }

  root.addEventListener('click', function (ev) {
    var row = ev.target.closest('.pupil');
    if (row) { toggle(row); }
  });

  /* Búsqueda */
  var input = document.querySelector('[data-search]');
  var results = document.querySelector('[data-results]');
  var timer;
  function note(text) {
    results.innerHTML = '';
    var p = document.createElement('p');
    p.className = 'muted small';
    p.textContent = text;
    results.appendChild(p);
  }
  if (input) {
    input.addEventListener('input', function () {
      clearTimeout(timer);
      var q = input.value.trim();
      if (q.length < 2) { note('Escribe al menos dos letras.'); return; }
      timer = setTimeout(function () {
        fetch('/monitor/api/buscar?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
          .then(function (r) { if (!r.ok) { throw new Error(); } return r.json(); })
          .then(function (j) {
            if (!j.results.length) { note('No hay ningún alumno en alta con ese nombre.'); return; }
            results.innerHTML = '';
            j.results.forEach(function (s) {
              var b = document.createElement('button');
              b.type = 'button';
              b.className = 'found';
              b.innerHTML = '<span><strong></strong><small></small></span><span class="found__add">Añadir</span>';
              b.querySelector('strong').textContent = s.name;
              b.querySelector('small').textContent = s.modality + ' · ' + s.level + (s.groups ? ' · ' + s.groups : '') + (s.credits ? ' · ' + s.credits + ' por recuperar' : '');
              b.addEventListener('click', function () { addStudent(s); });
              results.appendChild(b);
            });
          })
          .catch(function () { note('No se ha podido buscar. Comprueba la conexión y vuelve a escribir.'); });
      }, 220);
    });
  }

  function addStudent(s) {
    var panel = document.querySelector('[data-search-panel]');
    var existing = root.querySelector('.pupil[data-student="' + s.id + '"]');
    if (!existing) {
      existing = document.createElement('button');
      existing.type = 'button';
      existing.className = 'pupil';
      existing.setAttribute('data-student', s.id);
      existing.setAttribute('data-name', s.name.split(/\s+/)[0]);
      existing.setAttribute('aria-pressed', 'false');
      existing.innerHTML = '<span class="wheel" aria-hidden="true"></span><span class="pupil__main"><strong></strong><small></small></span><span class="tag tag--extra" data-kind></span><span class="pupil__check" aria-hidden="true"></span>';
      existing.querySelector('.wheel').textContent = s.name.split(/\s+/).map(function (p) { return p[0]; }).slice(0, 2).join('').toUpperCase();
      existing.querySelector('strong').textContent = s.name;
      existing.querySelector('small').textContent = s.level + ' · ' + s.modality;
      existing.querySelector('[data-kind]').textContent = s.credits ? 'Recupera' : 'Extra';
      (document.querySelector('[data-extra-list]') || root).appendChild(existing);
      var head = document.querySelector('[data-extra-head]');
      if (head) { head.hidden = false; }
    }
    if (!existing.classList.contains('is-on')) { toggle(existing); }
    input.value = '';
    note('Escribe al menos dos letras.');
    if (panel && panel.close) { panel.close(); }
    existing.scrollIntoView({ block: 'center' });
  }

  var openSearch = document.querySelector('[data-open-search]');
  var panel = document.querySelector('[data-search-panel]');
  if (openSearch && panel) {
    openSearch.addEventListener('click', function () { panel.showModal(); setTimeout(function () { input.focus(); }, 50); });
    var close = panel.querySelector('[data-close]');
    if (close) { close.addEventListener('click', function () { panel.close(); }); }
    panel.addEventListener('click', function (ev) { if (ev.target === panel) { panel.close(); } });
  }

  recount();
  updateOffline();
  flush();
})();
