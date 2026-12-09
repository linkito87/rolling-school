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
      .then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error(j.error || j.message || 'Error'); return j; }); });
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

  btns.forEach(function (btn) {
    var box = btn.closest('[data-passkey-box]') || btn.parentNode;
    var err = box.querySelector('[data-passkey-error]');
    if (!supported) { btn.hidden = true; var ns = box.querySelector('[data-passkey-unsupported]'); if (ns) ns.hidden = false; return; }
    btn.hidden = false;
    function fail(e) {
      btn.classList.remove('is-busy'); btn.disabled = false;
      if (e && (e.name === 'NotAllowedError' || e.name === 'AbortError')) return; // el usuario lo ha cancelado
      if (err) { err.textContent = (e && e.message) || 'No se ha podido usar la passkey.'; err.hidden = false; }
    }
    btn.addEventListener('click', function () {
      if (err) err.hidden = true;
      btn.classList.add('is-busy'); btn.disabled = true;
      var mode = btn.dataset.passkey;
      if (mode === 'create') {
        var nameInput = box.querySelector('[name=passkey_name]');
        post('/cuenta/passkeys/opciones').then(function (o) { return navigator.credentials.create(fixCreate(o)); })
          .then(function (c) {
            return post('/cuenta/passkeys', { name: nameInput ? nameInput.value : '', credential: { clientDataJSON: bufToB64url(c.response.clientDataJSON), attestationObject: bufToB64url(c.response.attestationObject) } });
          })
          .then(function () { location.reload(); }).catch(fail);
        return;
      }
      var base = mode === 'login' ? '/entrar/passkey' : '/cuenta/confirmar/passkey';
      post(base + '/opciones').then(function (o) { return navigator.credentials.get(fixGet(o)); })
        .then(function (c) { return post(base, { credential: assertion(c) }); })
        .then(function (j) { location.href = j.redirect || '/'; }).catch(fail);
    });
  });
})();
