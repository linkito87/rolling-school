/* Passkeys (WebAuthn). Botones con data-passkey="login|confirm|create". */
(function () {
  var btns = document.querySelectorAll('[data-passkey]');
  if (!btns.length) return;
  var supported = !!(window.PublicKeyCredential && navigator.credentials);
  var csrf = (document.querySelector('meta[name=csrf]') || {}).content || '';

  function b64urlToBuf(s) {
    s = s.replace(/-/g, '+').replace(/_/g, '/'); while (s.length % 4) s += '=';
    var bin = atob(s), out = new Uint8Array(bin.length);
    for (var i = 0; i < bin.length; i++) out[i] = bin.charCodeAt(i);
    return out.buffer;
  }
  function bufToB64url(buf) {
    var bytes = new Uint8Array(buf), bin = '';
    for (var i = 0; i < bytes.length; i++) bin += String.fromCharCode(bytes[i]);
    return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  }
  function post(url, body) {
    return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(body || {}) })
      .then(function (r) {
        return r.json().catch(function () { return {}; }).then(function (j) {
          if (!r.ok) { var e = new Error(j.error || j.message || 'No se ha podido completar. Recarga la página y vuelve a intentarlo.'); e.confirm = j.confirm; throw e; }
          return j;
        });
      });
  }
  function fixCreate(o) {
    var pk = o.publicKey;
    pk.challenge = b64urlToBuf(pk.challenge); pk.user.id = b64urlToBuf(pk.user.id);
    (pk.excludeCredentials || []).forEach(function (c) { c.id = b64urlToBuf(c.id); });
    return o;
  }
  function fixGet(o) {
    var pk = o.publicKey;
    pk.challenge = b64urlToBuf(pk.challenge);
    (pk.allowCredentials || []).forEach(function (c) { c.id = b64urlToBuf(c.id); });
    return o;
  }
  function assertion(c) {
    return { id: c.id, clientDataJSON: bufToB64url(c.response.clientDataJSON), authenticatorData: bufToB64url(c.response.authenticatorData), signature: bufToB64url(c.response.signature) };
  }

  /* Safari solo abre la ventana de passkey si se llama justo al pulsar: las opciones se piden antes
     (al cargar y cada 4 minutos) para no tener que esperar al servidor dentro del clic. */
  var cache = {};
  function optionsUrl(mode) { return mode === 'create' ? '/cuenta/passkeys/opciones' : (mode === 'login' ? '/entrar/passkey/opciones' : '/cuenta/confirmar/passkey/opciones'); }
  function prefetch(mode) {
    cache[mode] = { at: Date.now(), p: post(optionsUrl(mode)) };
    cache[mode].p.catch(function () {});
  }
  function options(mode) {
    var c = cache[mode];
    var fresh = c && Date.now() - c.at < 240000;
    delete cache[mode];
    return fresh ? c.p : post(optionsUrl(mode));
  }
  function guessName() {
    var ua = navigator.userAgent;
    if (/iPhone/.test(ua)) return 'iPhone'; if (/iPad/.test(ua)) return 'iPad'; if (/Android/.test(ua)) return 'Android';
    if (/Macintosh/.test(ua)) return 'Mac'; if (/Windows/.test(ua)) return 'Windows'; return 'Este dispositivo';
  }

  btns.forEach(function (btn) {
    var box = btn.closest('[data-passkey-box]') || btn.parentNode;
    var err = box.querySelector('[data-passkey-error]');
    if (!supported) { btn.hidden = true; var ns = box.querySelector('[data-passkey-unsupported]'); if (ns) ns.hidden = false; return; }
    btn.hidden = false;
    var mode0 = btn.dataset.passkey;
    prefetch(mode0);
    setInterval(function () { prefetch(mode0); }, 240000);
    var started = 0;
    function fail(e) {
      btn.classList.remove('is-busy'); btn.disabled = false;
      prefetch(mode0);
      if (e && e.confirm) { location.href = e.confirm + '?next=' + encodeURIComponent(location.pathname); return; }
      var secs = Math.round((Date.now() - started) / 1000);
      var msg = (e && e.message) || 'No se ha podido usar la passkey.';
      if (e && (e.name === 'NotAllowedError' || e.name === 'AbortError')) {
        var ua = navigator.userAgent;
        if (secs < 2) {
          msg = 'El navegador no ha abierto la ventana de la passkey. Prueba desde Safari o Chrome (no desde el navegador de dentro de otra app) y con el dispositivo actualizado.';
        } else if (/iPhone|iPad|Macintosh/.test(ua)) {
          msg = 'No se ha guardado. En el iPhone tiene que estar activado Ajustes → Contraseñas → Autorrelleno de contraseñas (Llavero de iCloud u otro gestor) y el bloqueo con Face ID o código. Actívalo y vuelve a intentarlo.';
        } else if (/Android/.test(ua)) {
          msg = 'No se ha guardado. En Android hace falta bloqueo de pantalla y tener activo el Gestor de contraseñas de Google (u otro). Revísalo y vuelve a intentarlo.';
        } else {
          msg = 'No se ha guardado. Si usas el móvil con el código QR, activa el Bluetooth en el ordenador y en el móvil y tenlos cerca; si usas este ordenador, necesita PIN, huella o cara configurados.';
        }
      } else if (e && e.name === 'InvalidStateError') {
        msg = 'Este dispositivo ya tiene una passkey guardada para tu cuenta.';
      } else if (e && e.name === 'SecurityError') {
        msg = 'El navegador ha bloqueado la passkey para esta dirección. Avísanos para revisarlo.';
      }
      if (e && e.name) {
        fetch('/passkey/error', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify({ mode: mode0, name: e.name, message: String(e.message || ''), seconds: secs }) }).catch(function () {});
      }
      if (err) { err.textContent = msg; err.hidden = false; }
    }
    btn.addEventListener('click', function () {
      started = Date.now();
      if (err) err.hidden = true;
      btn.classList.add('is-busy'); btn.disabled = true;
      var mode = btn.dataset.passkey;
      if (mode === 'create') {
        var nameInput = box.querySelector('[name=passkey_name]');
        options('create').then(function (o) { return navigator.credentials.create(fixCreate(o)); })
          .then(function (c) {
            return post('/cuenta/passkeys', { name: (nameInput && nameInput.value.trim()) || guessName(), credential: { clientDataJSON: bufToB64url(c.response.clientDataJSON), attestationObject: bufToB64url(c.response.attestationObject) } });
          })
          .then(function () { location.reload(); }).catch(fail);
        return;
      }
      var base = mode === 'login' ? '/entrar/passkey' : '/cuenta/confirmar/passkey';
      options(mode).then(function (o) { return navigator.credentials.get(fixGet(o)); })
        .then(function (c) { return post(base, { credential: assertion(c) }); })
        .then(function (j) { location.href = j.redirect || '/'; }).catch(fail);
    });
  });
})();
