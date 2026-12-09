/* Rolling School — comportamiento común (sin dependencias) */
(function () {
  'use strict';

  var csrf = (document.querySelector('meta[name="csrf"]') || {}).content || '';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  window.RD = {
    csrf: csrf, $: $, $$: $$,
    post: function (url, data) {
      return fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify(data || {})
      }).then(function (r) {
        return r.json().catch(function () { return {}; }).then(function (j) {
          if (!r.ok) { var e = new Error(j.error || j.message || 'Ha ocurrido un error. Inténtalo de nuevo.'); e.status = r.status; throw e; }
          return j;
        });
      });
    },
    money: function (cents) {
      var s = (Math.round(cents) / 100).toFixed(2).replace('.', ',');
      if (s.slice(-3) === ',00') { s = s.slice(0, -3); }
      return s + ' €';
    }
  };

  /* ---------- Código OTP: solo cifras y envío automático ---------- */
  var otp = $('[data-otp-form] .otp');
  if (otp) {
    otp.addEventListener('input', function () {
      otp.value = otp.value.replace(/\D/g, '').slice(0, 6);
      if (otp.value.length === 6) { otp.form.submit(); }
    });
  }

  /* ---------- Confirmaciones y autosubmit ---------- */
  $$('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (ev) {
      if (!window.confirm(f.getAttribute('data-confirm'))) { ev.preventDefault(); }
    });
  });
  $$('[data-autosubmit]').forEach(function (s) {
    s.addEventListener('change', function () { s.form.submit(); });
  });

  /* ---------- Bloques que dependen de un radio (data-switch / data-switch-for) ---------- */
  $$('[data-switch]').forEach(function (box) {
    var name = box.getAttribute('data-switch');
    var syncBox = function () {
      var val = (box.querySelector('input[name="' + name + '"]:checked') || {}).value;
      $$('[data-switch-for]', box).forEach(function (n) { n.hidden = n.getAttribute('data-switch-for') !== val; });
    };
    box.addEventListener('change', syncBox);
    syncBox();
  });

  /* ---------- Pestañas por alumno (titulares con varios alumnos) ---------- */
  $$('[data-kid-tabs]').forEach(function (bar) {
    var buttons = $$('button[data-kid]', bar);
    var show = function (id) {
      buttons.forEach(function (b) { b.setAttribute('aria-selected', b.getAttribute('data-kid') === id ? 'true' : 'false'); });
      $$('[data-kid-panel]').forEach(function (p) { p.hidden = p.getAttribute('data-kid-panel') !== id && id !== 'all'; });
      try { sessionStorage.setItem('rs-kid', id); } catch (e) {}
    };
    buttons.forEach(function (b) { b.addEventListener('click', function () { show(b.getAttribute('data-kid')); }); });
    var saved = null;
    try { saved = sessionStorage.getItem('rs-kid'); } catch (e) {}
    show(saved && buttons.some(function (b) { return b.getAttribute('data-kid') === saved; }) ? saved : buttons[0].getAttribute('data-kid'));
  });

  /* ---------- Tarifas por modalidad (portada) ---------- */
  $$('[data-pricetabs] button').forEach(function (b) {
    b.addEventListener('click', function () {
      $$('[data-pricetabs] button').forEach(function (x) { x.setAttribute('aria-selected', x === b ? 'true' : 'false'); });
      $$('[data-mod-panel]').forEach(function (p) { p.hidden = p.getAttribute('data-mod-panel') !== b.getAttribute('data-mod'); });
    });
  });

  /* ---------- Esperar la confirmación de un pago ---------- */
  var poll = $('[data-pay-poll]');
  if (poll) {
    var tries = 0;
    var tick = function () {
      tries++;
      fetch(poll.getAttribute('data-pay-poll'), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (j.status === 'paid') { location.replace(location.pathname); return; }
          if (tries > 8) { var late = $('[data-poll-late]'); if (late) { late.hidden = false; } }
          if (tries < 40) { setTimeout(tick, tries < 10 ? 1500 : 4000); }
        })
        .catch(function () { if (tries < 40) { setTimeout(tick, 4000); } });
    };
    setTimeout(tick, 1200);
  }

  /* ---------- PWA ---------- */
  // Al cerrar sesión se borran las copias guardadas de la app (dispositivos compartidos).
  $$('form[action="/salir"]').forEach(function (f) {
    f.addEventListener('submit', function () { if (window.caches) { caches.keys().then(function (k) { k.forEach(function (n) { caches.delete(n); }); }); } });
  });
  if ('serviceWorker' in navigator && document.body.classList.contains('pwa')) {
    window.addEventListener('load', function () { navigator.serviceWorker.register('/sw.js').catch(function () {}); });
  }
  var install = $('[data-install]');
  if (install) {
    window.addEventListener('beforeinstallprompt', function (ev) {
      ev.preventDefault();
      install.hidden = false;
      $('button', install).addEventListener('click', function () { ev.prompt(); install.hidden = true; });
    });
  }

  /* ---------- Portada: cabecera sólida al bajar, vídeo y galería ---------- */
  var top = $('.is-home .top');
  if (top) {
    var solid = function () { top.classList.toggle('is-solid', window.scrollY > 40); };
    window.addEventListener('scroll', solid, { passive: true });
    solid();
  }
  var video = $('[data-stage-video]'), vbtn = $('[data-stage-toggle]');
  if (video && vbtn) {
    var setPaused = function (p) {
      if (p) { video.pause(); } else { var pr = video.play(); if (pr && pr.catch) { pr.catch(function () {}); } }
      vbtn.setAttribute('aria-pressed', p ? 'true' : 'false');
      $('.sr', vbtn).textContent = p ? 'Reproducir el vídeo' : 'Pausar el vídeo';
    };
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) { video.removeAttribute('autoplay'); setPaused(true); }
    vbtn.addEventListener('click', function () { setPaused(!video.paused); });
  }
  var track = $('[data-reel-track]');
  if (track) {
    $$('[data-reel]').forEach(function (b) {
      b.addEventListener('click', function () {
        var item = track.querySelector('.reel__item');
        var step = item ? item.getBoundingClientRect().width + 16 : 400;
        track.scrollBy({ left: step * parseInt(b.getAttribute('data-reel'), 10), behavior: 'smooth' });
      });
    });
  }

  /* ---------- Apariciones al hacer scroll y parallax ---------- */
  var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var reveals = $$('[data-reveal]');
  if (reveals.length && 'IntersectionObserver' in window && !reduced) {
    document.documentElement.classList.add('js');
    // Los titulares se revelan con clip-path, que Chrome tiene en cuenta al calcular la intersección:
    // para ellos se observa su contenedor.
    var watch = [];
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) {
        if (!e.isIntersecting) { return; }
        watch.forEach(function (w) { if (w.probe === e.target) { w.el.classList.add('is-in'); } });
        io.unobserve(e.target);
      });
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0 });
    reveals.forEach(function (el) {
      var probe = el.matches('.big, .finale__title') ? el.parentNode : el;
      watch.push({ el: el, probe: probe });
      io.observe(probe);
    });
  }
  var par = $$('[data-parallax]');
  if (par.length && !reduced) {
    var ticking = false;
    var move = function () {
      par.forEach(function (img) {
        var r = img.parentNode.getBoundingClientRect();
        var p = (r.top + r.height / 2 - window.innerHeight / 2) / window.innerHeight;
        img.style.transform = 'translateY(' + Math.max(-16, Math.min(0, -8 - p * 8)).toFixed(2) + '%)';
      });
      ticking = false;
    };
    window.addEventListener('scroll', function () { if (!ticking) { ticking = true; window.requestAnimationFrame(move); } }, { passive: true });
    move();
  }

  /* ---------- Selector de precios de la portada ---------- */
  var planner = $('[data-planner]');
  if (planner) {
    var pc = JSON.parse(planner.getAttribute('data-planner'));
    var priceEl = $('[data-plan-price]', planner), unitEl = $('[data-plan-unit]', planner), noteEl = $('[data-plan-note]', planner);
    var pick = function (n) { return (planner.querySelector('input[name="' + n + '"]:checked') || {}).value; };
    var refresh = function (animate) {
      var row = ((pc.prices[pick('modalidad')] || {})[pick('clases')] || {});
      var per = pick('pago');
      $$('[data-seg-price]', planner).forEach(function (s) { var c = row[s.getAttribute('data-seg-price')]; s.textContent = c ? RD.money(c) : ''; });
      priceEl.textContent = row[per] ? RD.money(row[per]) : '—';
      unitEl.textContent = pc.unit[per] || '';
      noteEl.textContent = pc.note[per] || '';
      if (animate && !reduced) { priceEl.classList.remove('is-flip'); void priceEl.offsetWidth; priceEl.classList.add('is-flip'); }
    };
    planner.addEventListener('change', function () { refresh(true); });
    refresh(false);
  }
})();
