/* App del monitor: pase de lista con un toque y búsqueda de alumnos de otras clases.
   Si no hay conexión, los cambios se guardan y se envían al volver. */
(function () {
  'use strict';
  var root = document.querySelector('[data-roster]');
  if (!root) { return; }
  var sessionId = root.getAttribute('data-roster');
  var QKEY = 'rs-queue';
  var counter = document.querySelector('[data-count]');
  var kinds = { regular: 'Fijo', recovery: 'Recupera', trial: 'Prueba', extra: 'Extra' };

  function queue() { try { return JSON.parse(localStorage.getItem(QKEY) || '[]'); } catch (e) { return []; } }
  function saveQueue(q) { try { localStorage.setItem(QKEY, JSON.stringify(q)); } catch (e) {} }
  function flush() {
    var q = queue();
    if (!q.length || !navigator.onLine) { return; }
    var item = q[0];
    RD.post('/monitor/api/check', item).then(function () { saveQueue(queue().slice(1)); flush(); }).catch(function (e) { if (e.status && e.status < 500) { saveQueue(queue().slice(1)); flush(); } });
    updateOffline();
  }
  function updateOffline() {
    var el = document.querySelector('[data-offline]');
    if (el) { var n = queue().length; el.hidden = navigator.onLine && !n; el.textContent = navigator.onLine ? 'Enviando ' + n + ' cambios…' : 'Sin conexión: guardamos los cambios y se enviarán al volver.'; }
  }
  window.addEventListener('online', flush);
  window.addEventListener('offline', updateOffline);

  function recount() {
    var rows = root.querySelectorAll('.att');
    var on = root.querySelectorAll('.att.is-on').length;
    if (counter) { counter.textContent = on + ' / ' + rows.length; }
    var bar = document.querySelector('[data-rollbar]');
    if (bar) { bar.style.width = (rows.length ? Math.round(on * 100 / rows.length) : 0) + '%'; }
  }

  function toggle(row) {
    var present = !row.classList.contains('is-on');
    row.classList.toggle('is-on', present);
    row.setAttribute('aria-pressed', present ? 'true' : 'false');
    if (navigator.vibrate) { navigator.vibrate(present ? 12 : 6); }
    recount();
    var payload = { session: Number(sessionId), student: Number(row.getAttribute('data-student')), present: present };
    if (!navigator.onLine) { var q = queue(); q.push(payload); saveQueue(q); updateOffline(); return; }
    RD.post('/monitor/api/check', payload).then(function (j) {
      if (j.kind && present) {
        var tag = row.querySelector('[data-kind]');
        if (tag && j.kind !== 'regular') { tag.textContent = kinds[j.kind]; tag.className = 'tag tag--' + j.kind; tag.hidden = false; }
      }
    }).catch(function (e) {
      if (!e.status) { var q = queue(); q.push(payload); saveQueue(q); updateOffline(); return; }
      row.classList.toggle('is-on', !present); recount(); alert(e.message);
    });
  }

  root.addEventListener('click', function (ev) {
    var row = ev.target.closest('.att');
    if (row) { toggle(row); }
  });

  /* Búsqueda */
  var input = document.querySelector('[data-search]');
  var results = document.querySelector('[data-results]');
  var timer;
  if (input) {
    input.addEventListener('input', function () {
      clearTimeout(timer);
      var q = input.value.trim();
      if (q.length < 2) { results.innerHTML = ''; return; }
      timer = setTimeout(function () {
        fetch('/monitor/api/buscar?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (j) {
            results.innerHTML = '';
            if (!j.results.length) { results.innerHTML = '<p class="muted small">Sin resultados.</p>'; return; }
            j.results.forEach(function (s) {
              var b = document.createElement('button');
              b.type = 'button';
              b.className = 'result';
              b.innerHTML = '<span><strong></strong><small></small></span><span class="result__add">Añadir</span>';
              b.querySelector('strong').textContent = s.name;
              b.querySelector('small').textContent = s.modality + ' · ' + s.level + (s.groups ? ' · ' + s.groups : '') + (s.credits ? ' · ' + s.credits + ' por recuperar' : '');
              b.addEventListener('click', function () { addStudent(s); });
              results.appendChild(b);
            });
          });
      }, 220);
    });
  }

  function addStudent(s) {
    var existing = root.querySelector('.att[data-student="' + s.id + '"]');
    if (existing) { if (!existing.classList.contains('is-on')) { toggle(existing); } existing.scrollIntoView({ block: 'center' }); return; }
    var row = document.createElement('button');
    row.type = 'button';
    row.className = 'att';
    row.setAttribute('data-student', s.id);
    row.setAttribute('aria-pressed', 'false');
    row.innerHTML = '<span class="att__avatar"></span><span class="att__main"><strong></strong><small></small></span><span class="tag tag--extra" data-kind>' + (s.credits ? 'Recupera' : 'Extra') + '</span><span class="att__check" aria-hidden="true"></span>';
    row.querySelector('.att__avatar').textContent = s.name.split(/\s+/).map(function (p) { return p[0]; }).slice(0, 2).join('').toUpperCase();
    row.querySelector('strong').textContent = s.name;
    row.querySelector('small').textContent = s.level + ' · ' + s.modality;
    var extra = document.querySelector('[data-extra-list]');
    (extra || root).appendChild(row);
    var head = document.querySelector('[data-extra-head]');
    if (head) { head.hidden = false; }
    toggle(row);
    input.value = '';
    results.innerHTML = '';
    var dlg = document.querySelector('[data-search-panel]');
    if (dlg && dlg.close) { dlg.close(); }
  }

  var openSearch = document.querySelector('[data-open-search]');
  var panel = document.querySelector('[data-search-panel]');
  if (openSearch && panel) {
    openSearch.addEventListener('click', function () { panel.showModal ? panel.showModal() : (panel.hidden = false); setTimeout(function () { input.focus(); }, 50); });
    var close = panel.querySelector('[data-close]');
    if (close) { close.addEventListener('click', function () { panel.close(); }); }
  }

  recount();
  updateOffline();
  flush();
})();
