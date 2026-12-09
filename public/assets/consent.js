/* Analítica con consentimiento. Sin scripts en línea (CSP): los IDs llegan en data-*. */
(function () {
  var me = document.currentScript || document.querySelector('script[data-analytics]');
  if (!me) return;
  var cfg = { gtm: me.dataset.gtm || '', ga4: me.dataset.ga4 || '', pixel: me.dataset.pixel || '', ask: me.dataset.consent === '1', policy: me.dataset.policy || '' };
  if (!cfg.gtm && !cfg.ga4 && !cfg.pixel) return;
  var KEY = 'rd_consent_v1', loaded = false;

  window.dataLayer = window.dataLayer || [];
  function gtag() { window.dataLayer.push(arguments); }
  window.gtag = window.gtag || gtag;

  function get() { try { return localStorage.getItem(KEY); } catch (e) { return null; } }
  function set(v) { try { localStorage.setItem(KEY, v); } catch (e) {} }
  function add(src) { var s = document.createElement('script'); s.async = true; s.src = src; document.head.appendChild(s); }

  function load() {
    if (loaded) return; loaded = true;
    gtag('consent', 'default', { ad_storage: 'granted', analytics_storage: 'granted', ad_user_data: 'granted', ad_personalization: 'granted' });
    if (cfg.gtm) {
      window.dataLayer.push({ 'gtm.start': Date.now(), event: 'gtm.js' });
      add('https://www.googletagmanager.com/gtm.js?id=' + encodeURIComponent(cfg.gtm));
    }
    if (cfg.ga4) {
      gtag('js', new Date());
      gtag('config', cfg.ga4);
      add('https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(cfg.ga4));
    }
    if (cfg.pixel) {
      var f = window.fbq = function () { f.callMethod ? f.callMethod.apply(f, arguments) : f.queue.push(arguments); };
      if (!window._fbq) window._fbq = f;
      f.push = f; f.loaded = true; f.version = '2.0'; f.queue = [];
      add('https://connect.facebook.net/en_US/fbevents.js');
      window.fbq('init', cfg.pixel);
      window.fbq('track', 'PageView');
    }
    track();
  }

  /* Eventos marcados en la página: <div data-track="purchase" data-track-id="…" data-track-value="40.00"> */
  function track() {
    document.querySelectorAll('[data-track]').forEach(function (el) {
      var ev = el.dataset.track, id = el.dataset.trackId || '', value = parseFloat(el.dataset.trackValue || '0');
      if (id) { var k = 'rd_tracked_' + id; try { if (localStorage.getItem(k)) return; localStorage.setItem(k, '1'); } catch (e) {} }
      var p = { currency: 'EUR', value: value };
      if (id) p.transaction_id = id;
      window.dataLayer.push(Object.assign({ event: ev }, p));
      if (cfg.ga4) gtag('event', ev, p);
      if (cfg.pixel && window.fbq) {
        var fb = { purchase: 'Purchase', sign_up: 'CompleteRegistration', begin_checkout: 'InitiateCheckout' }[ev];
        if (fb) window.fbq('track', fb, p);
      }
    });
  }

  function banner() {
    if (document.querySelector('.cookies')) return;
    var b = document.createElement('div');
    b.className = 'cookies'; b.setAttribute('role', 'dialog'); b.setAttribute('aria-label', 'Cookies');
    var p = document.createElement('p');
    p.textContent = 'Usamos cookies de medición para saber cómo se usa la web y mejorarla. Solo si aceptas. ';
    if (cfg.policy) { var a = document.createElement('a'); a.href = cfg.policy; a.textContent = 'Más información'; p.appendChild(a); }
    var row = document.createElement('div'); row.className = 'cookies__btns';
    var no = document.createElement('button'); no.type = 'button'; no.className = 'btn btn--ghost btn--sm'; no.textContent = 'Rechazar';
    var yes = document.createElement('button'); yes.type = 'button'; yes.className = 'btn btn--sm'; yes.textContent = 'Aceptar';
    no.addEventListener('click', function () { set('denied'); b.remove(); if (loaded) location.reload(); });
    yes.addEventListener('click', function () { set('granted'); b.remove(); load(); });
    row.appendChild(no); row.appendChild(yes); b.appendChild(p); b.appendChild(row);
    document.body.appendChild(b);
    requestAnimationFrame(function () { b.classList.add('is-in'); });
  }

  document.querySelectorAll('[data-cookie-prefs]').forEach(function (el) {
    el.hidden = false;
    el.addEventListener('click', function (e) { e.preventDefault(); banner(); });
  });

  var state = get();
  if (!cfg.ask || state === 'granted') load();
  else if (state !== 'denied') {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', banner); else banner();
  }
})();
