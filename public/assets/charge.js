/* Admin · «Nuevo cobro»: el botón dice lo que va a pasar y cobrar en tarjeta solo se ofrece a quien la tiene guardada. */
(function () {
  'use strict';
  var form = document.querySelector('[data-charge]');
  if (!form) { return; }
  function out(k, v) { var el = form.querySelector('[data-charge-out="' + k + '"]'); if (el) { el.textContent = v; } }
  var cardBox = form.querySelector('[data-charge-card]');
  var noCard = form.querySelector('[data-charge-nocard]');

  function refresh() {
    var who = form.querySelector('input[type="radio"][name="student_id"]:checked');
    if (who && cardBox) {
      var card = who.getAttribute('data-card');
      var radio = cardBox.querySelector('input');
      cardBox.hidden = !card;
      radio.disabled = !card;
      if (!card && radio.checked) { form.querySelector('[name="how"][value="link"]').checked = true; }
      if (noCard) { noCard.hidden = !!card; }
      out('card', card);
      out('to', 'a ' + who.getAttribute('data-email'));
    }
    var how = form.querySelector('[name="how"]:checked');
    if (how) { out('ok', how.getAttribute('data-charge-ok')); }
  }
  form.addEventListener('change', refresh);
  refresh();
})();
