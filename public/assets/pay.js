/* Pago con Stripe (Payment Element). Sirve para el pago de alta/cuota y para cambiar la tarjeta. */
(function () {
  'use strict';
  var box = document.querySelector('[data-stripe]');
  if (!box || !window.Stripe) { return; }
  var mode = box.getAttribute('data-stripe'); // pay · card
  var btn = box.querySelector('[data-submit]');
  var err = box.querySelector('[data-error]');
  var mount = box.querySelector('[data-element]');
  var stripe, elements, data;
  var done = box.getAttribute('data-done') || '/app/perfil?tarjeta=ok'; // adónde ir al guardar la tarjeta

  var showErr = function (m) { err.textContent = m || ''; err.hidden = !m; };
  var busy = function (on) { btn.disabled = on; btn.classList.toggle('is-busy', on); };

  var start = function () {
    busy(true);
    RD.post(box.getAttribute('data-intent')).then(function (j) {
      data = j;
      stripe = window.Stripe(j.publishableKey, { locale: 'es' });
      elements = stripe.elements({
        clientSecret: j.clientSecret,
        appearance: {
          theme: 'stripe',
          variables: { colorPrimary: '#0A0000', colorText: '#292828', borderRadius: '12px', fontFamily: 'Arial, sans-serif', fontSizeBase: '17px' },
          rules: { '.Input': { border: '2px solid #d9cdb9', boxShadow: 'none' }, '.Input:focus': { border: '2px solid #0A0000', boxShadow: '0 0 0 3px rgba(242,169,0,.45)' } }
        }
      });
      var opts = { layout: 'tabs' };
      if (j.email) { opts.defaultValues = { billingDetails: { email: j.email, name: j.name || '' } }; }
      elements.create('payment', opts).mount(mount);
      busy(false);
    }).catch(function (e) {
      // Sin formulario de tarjeta no hay nada que pagar: se quita el hueco y se ofrece reintentar.
      showErr(e.message); btn.hidden = true; mount.hidden = true;
      var retry = box.querySelector('[data-retry]');
      if (retry) { retry.hidden = false; retry.addEventListener('click', function () { location.reload(); }); }
    });
  };

  btn.addEventListener('click', function () {
    if (!elements) { return; }
    showErr('');
    busy(true);
    var p = mode === 'card'
      ? stripe.confirmSetup({ elements: elements, confirmParams: { return_url: data.returnUrl }, redirect: 'if_required' })
      : stripe.confirmPayment({ elements: elements, confirmParams: { return_url: data.returnUrl }, redirect: 'if_required' });
    p.then(function (res) {
      if (res.error) { throw new Error(res.error.message); }
      if (mode === 'card') {
        return RD.post('/app/api/tarjeta/confirmar', { setup_intent: res.setupIntent.id }).then(function () { location.href = done; });
      }
      location.href = data.returnUrl + '?vuelta=1';
    }).catch(function (e) { busy(false); showErr(e.message || 'No se pudo completar el pago.'); });
  });

  // Vuelta desde una verificación 3-D Secure con redirección (cambio de tarjeta)
  var params = new URLSearchParams(location.search);
  if (mode === 'card' && params.get('setup_intent') && params.get('redirect_status') === 'succeeded') {
    RD.post('/app/api/tarjeta/confirmar', { setup_intent: params.get('setup_intent') }).then(function () { location.replace(done); });
    return;
  }
  if (mode === 'card') {
    var open = document.querySelector('[data-card-open]');
    if (open) { open.addEventListener('click', function () { open.hidden = true; box.hidden = false; start(); }); }
    if (box.hasAttribute('data-autostart')) { start(); }
  } else {
    start();
  }
})();
