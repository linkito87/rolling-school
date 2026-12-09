/* Rolling School — barra para instalar la app (PWA) y tutorial según el móvil.
   Cookies (sin cifrar, solo preferencias): rs_install_<app> = installed | hidden. */
(function () {
  'use strict';
  var root = document.querySelector('[data-inst]');
  if (!root) return;
  var app = root.getAttribute('data-inst');
  var KEY = 'rs_install_' + app;
  var bar = root.querySelector('.inst__bar');
  var sheet = root.querySelector('.inst__sheet');
  var ua = navigator.userAgent || '';
  var ios = /iphone|ipad|ipod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  var android = /android/i.test(ua);
  var inApp = /FBAN|FBAV|Instagram|Line\/|WhatsApp|Twitter|TikTok|; wv\)/i.test(ua);
  var standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
  var deferred = null;

  function setCookie(v) {
    document.cookie = KEY + '=' + v + '; Max-Age=' + (60 * 60 * 24 * 400) + '; Path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
  }
  function later() { try { sessionStorage.setItem(KEY, 'later'); } catch (e) {} }
  function laterSet() { try { return sessionStorage.getItem(KEY) === 'later'; } catch (e) { return false; } }
  function hideBar() { if (bar) { bar.remove(); bar = null; } }
  function installed() { setCookie('installed'); hideBar(); document.querySelectorAll('[data-inst-open]').forEach(function (a) { a.hidden = true; }); }

  // Abierta como app: ya está instalada. No se vuelve a mostrar nada.
  if (standalone) { installed(); return; }

  // Android/Chrome: ¿ya está instalada esta misma app?
  if (navigator.getInstalledRelatedApps) {
    navigator.getInstalledRelatedApps().then(function (list) { if (list && list.length) installed(); }).catch(function () {});
  }
  window.addEventListener('appinstalled', installed);

  /* ---- Tutorial ---- */
  function showOs(os) {
    root.querySelectorAll('[data-inst-os]').forEach(function (b) { b.setAttribute('aria-selected', String(b.getAttribute('data-inst-os') === os)); });
    root.querySelectorAll('[data-inst-for]').forEach(function (s) { s.hidden = s.getAttribute('data-inst-for') !== os; });
  }
  root.querySelectorAll('[data-inst-os]').forEach(function (b) {
    b.addEventListener('click', function () { showOs(b.getAttribute('data-inst-os')); });
  });
  if (inApp) root.querySelectorAll('[data-inst-inapp]').forEach(function (p) { p.hidden = false; });
  showOs(ios ? 'ios' : 'android');
  // Si el sistema ya sabe qué móvil es, no hace falta elegir.
  if (ios || android) root.querySelector('.inst__os').hidden = true;

  function open() {
    if (deferred && !ios && !inApp) { prompt(); return; }
    if (sheet.showModal) sheet.showModal(); else sheet.setAttribute('open', '');
  }
  function close() { if (sheet.close) sheet.close(); else sheet.removeAttribute('open'); }
  function prompt() {
    deferred.prompt();
    deferred.userChoice.then(function (r) { if (r && r.outcome === 'accepted') installed(); deferred = null; refreshButtons(); });
  }
  function refreshButtons() {
    var go = root.querySelector('[data-inst-go]');
    if (go) go.textContent = deferred && !ios && !inApp ? 'Instalar' : 'Cómo instalarla';
    var now = root.querySelector('[data-inst-prompt]');
    if (now) now.hidden = !deferred;
  }

  // Chrome/Edge/Samsung: instalación con un toque.
  window.addEventListener('beforeinstallprompt', function (ev) {
    ev.preventDefault();
    deferred = ev;
    refreshButtons();
    if (!ios && !android) showBar(); // en el ordenador solo si se puede instalar
  });

  sheet.addEventListener('click', function (ev) { if (ev.target === sheet) close(); }); // tocar fuera cierra
  root.querySelector('[data-inst-close]').addEventListener('click', close);
  root.querySelector('[data-inst-prompt]').addEventListener('click', function () { close(); if (deferred) prompt(); });
  document.querySelectorAll('[data-inst-open]').forEach(function (a) {
    a.hidden = false;
    a.addEventListener('click', function (ev) { ev.preventDefault(); root.hidden = false; open(); });
  });

  /* ---- Barra ---- */
  function showBar() {
    if (!bar || laterSet()) return;
    root.hidden = false;
    requestAnimationFrame(function () { bar.classList.add('is-in'); });
  }
  if (bar) {
    bar.querySelector('[data-inst-go]').addEventListener('click', open);
    bar.querySelector('[data-inst-later]').addEventListener('click', function () { later(); hideBar(); });
    bar.querySelector('[data-inst-never]').addEventListener('click', function () { setCookie('hidden'); hideBar(); });
    if (ios || android) setTimeout(showBar, 900);
  }
})();
