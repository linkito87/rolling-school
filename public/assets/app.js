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
  // Los formularios de entrar se envían una sola vez (data-once="Texto del botón mientras carga"): un segundo
  // envío, por el autorrelleno del móvil o por tocar otra vez, cancela el primero y deja al navegador sin la
  // sesión recién creada (o pide dos códigos y el primero deja de valer).
  var once = function (form) {
    if (form.getAttribute('data-sent')) { return false; }
    form.setAttribute('data-sent', '1');
    var label = form.getAttribute('data-once');
    $$('button[type="submit"]', form).forEach(function (btn) {
      btn.disabled = true;
      if (label) { btn.textContent = label; }
    });
    return true;
  };
  $$('form[data-once]').forEach(function (form) {
    form.addEventListener('submit', function (e) { if (!once(form)) { e.preventDefault(); } });
  });
  var otp = $('[data-otp-form] .otp');
  if (otp) {
    otp.addEventListener('input', function () {
      if (otp.form.getAttribute('data-sent')) { return; }
      otp.value = otp.value.replace(/\D/g, '').slice(0, 6);
      if (otp.value.length === 6 && once(otp.form)) { otp.readOnly = true; otp.form.submit(); }
    });
  }
  // Al volver atrás, el navegador puede enseñar la página tal como quedó, con el botón ya gastado.
  window.addEventListener('pageshow', function (e) {
    if (e.persisted && $('form[data-sent]')) { location.reload(); }
  });

  /* ---------- Confirmaciones y autosubmit ---------- */
  // Diálogo propio (no el confirm() del navegador). En el formulario:
  //   data-confirm="Texto"  data-confirm-title="¿Eliminar…?"  data-confirm-ok="Eliminar"  data-confirm-tone="danger|neutral"
  var askBox = null;
  function ask(opts, done) {
    if (!askBox) {
      askBox = document.createElement('dialog');
      askBox.className = 'ask';
      askBox.setAttribute('aria-labelledby', 'ask-t');
      var ico = document.createElement('div'); ico.className = 'ask__ico'; ico.setAttribute('aria-hidden', 'true');
      var t = document.createElement('h2'); t.className = 'ask__t'; t.id = 'ask-t';
      var p = document.createElement('p'); p.className = 'ask__p';
      var btns = document.createElement('div'); btns.className = 'ask__btns';
      var no = document.createElement('button'); no.type = 'button'; no.className = 'btn btn--ghost'; no.textContent = 'Cancelar'; no.setAttribute('data-no', '');
      var yes = document.createElement('button'); yes.type = 'button'; yes.setAttribute('data-yes', '');
      btns.appendChild(no); btns.appendChild(yes);
      [ico, t, p, btns].forEach(function (el) { askBox.appendChild(el); });
      document.body.appendChild(askBox);
      askBox.addEventListener('click', function (ev) { if (ev.target === askBox) askBox.close('no'); });
      no.addEventListener('click', function () { askBox.close('no'); });
      yes.addEventListener('click', function () { askBox.close('yes'); });
    }
    var danger = opts.tone !== 'neutral';
    askBox.classList.toggle('ask--danger', danger);
    $('.ask__ico', askBox).textContent = danger ? '!' : '?';
    $('.ask__t', askBox).textContent = opts.title;
    $('.ask__p', askBox).textContent = opts.text || '';
    $('.ask__p', askBox).hidden = !opts.text;
    var ok = $('[data-yes]', askBox);
    ok.textContent = opts.ok;
    ok.className = 'btn' + (danger ? ' btn--danger' : '');
    askBox.returnValue = '';
    askBox.onclose = function () { if (askBox.returnValue === 'yes') done(); };
    if (askBox.showModal) {
      askBox.showModal();
      setTimeout(function () { $('[data-no]', askBox).focus(); }, 30);
    } else if (window.confirm(opts.title)) {
      done();
    }
  }
  window.rsAsk = ask;
  document.addEventListener('submit', function (ev) {
    var f = ev.target;
    if (!f.matches || !f.matches('form[data-confirm]') || f.dataset.confirmed === '1') return;
    ev.preventDefault();
    var submitter = ev.submitter || null;
    var msg = f.getAttribute('data-confirm');
    var title = f.getAttribute('data-confirm-title');
    ask({
      title: title || msg,
      text: title ? msg : '',
      ok: f.getAttribute('data-confirm-ok') || 'Sí, continuar',
      tone: f.getAttribute('data-confirm-tone') || 'danger'
    }, function () {
      f.dataset.confirmed = '1';
      if (f.requestSubmit) { f.requestSubmit(submitter && submitter.form === f ? submitter : undefined); } else { f.submit(); }
      setTimeout(function () { f.dataset.confirmed = ''; }, 500);
    });
  }, true);
  /* ---------- Condiciones: la casilla se activa al abrir el PDF ---------- */
  $$('[data-terms]').forEach(function (box) {
    var open = box.querySelector('[data-terms-open]');
    if (!open) { return; }
    open.addEventListener('click', function () {
      var check = box.querySelector('[data-terms-check]');
      check.disabled = false;
      box.classList.add('is-open');
      box.querySelector('[data-terms-hint]').hidden = true;
      box.querySelector('[data-terms-state]').textContent = 'Abiertas ✓';
    });
  });

  /* ---------- Diálogos de hoja (admin): cerrar con [data-close] o fuera ---------- */
  $$('dialog.sheet').forEach(function (d) {
    if (d.hasAttribute('data-own-js')) { return; }
    $$('[data-close]', d).forEach(function (b) { b.addEventListener('click', function () { d.close(); }); });
    d.addEventListener('click', function (e) { if (e.target === d) { d.close(); } });
  });

  /* ---------- Registrar pago en mano ---------- */
  var cash = document.getElementById('dlg-cash');
  if (cash) {
    $$('[data-cash]').forEach(function (b) {
      b.addEventListener('click', function () {
        $('[data-cash-form]', cash).action = b.getAttribute('data-cash');
        $('[data-cash-out="amount"]', cash).textContent = b.getAttribute('data-cash-amount');
        $('[data-cash-out="email"]', cash).textContent = b.getAttribute('data-cash-email');
        cash.showModal();
      });
    });
  }

  /* ---------- Abrir un diálogo: data-dialog="id" ---------- */
  $$('[data-dialog]').forEach(function (b) {
    b.addEventListener('click', function () {
      var d = document.getElementById(b.getAttribute('data-dialog'));
      if (!d || d.open) { return; }
      if (d.showModal) { d.showModal(); } else { d.setAttribute('open', ''); }
      var first = d.querySelector('input:not([type=hidden]):not([disabled])'); if (first) { first.focus(); }
    });
  });

  // Un diálogo que debe abrirse al cargar (enlace directo o formulario devuelto con errores).
  $$('dialog[data-autoopen]').forEach(function (d) {
    if (!d.showModal || d.open) { return; }
    d.showModal();
    var first = d.querySelector('select, input:not([type=hidden]):not([type=radio]):not([type=checkbox]):not([disabled])'); if (first) { first.focus(); }
  });

  /* ---------- Copiar al portapapeles ---------- */
  $$('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      // Solo se cambia el texto (el último nodo de texto), para no llevarse el icono del botón.
      var node = b.lastChild && b.lastChild.nodeType === 3 ? b.lastChild : b.appendChild(document.createTextNode(''));
      var label = node.nodeValue;
      var say = function (t) { node.nodeValue = ' ' + t; };
      var done = function () { say('Copiado'); setTimeout(function () { node.nodeValue = label; }, 1600); };
      var text = b.getAttribute('data-copy');
      var legacy = function () {
        var t = document.createElement('textarea'); t.value = text; t.setAttribute('readonly', ''); t.style.position = 'fixed'; t.style.opacity = '0';
        document.body.appendChild(t); t.select();
        try { document.execCommand('copy'); done(); } catch (e) { say('No se ha podido copiar'); }
        t.remove();
      };
      if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done, legacy); } else { legacy(); }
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
