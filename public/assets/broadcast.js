/* Admin · envío de un aviso por lotes: mientras la página está abierta va pidiendo el siguiente lote. */
(function () {
  'use strict';
  var box = document.querySelector('[data-broadcast]');
  if (!box || !box.getAttribute('data-broadcast')) { return; }
  var url = box.getAttribute('data-broadcast');
  var q = function (s) { return box.querySelector(s); };
  var errors = 0;
  var next = function () {
    window.RD.post(url, {}).then(function (j) {
      errors = 0;
      q('[data-bc-sent]').textContent = j.sent;
      q('[data-bc-bar]').style.width = (j.total ? Math.round((j.sent + j.failed) / j.total * 100) : 100) + '%';
      if (j.failed) { q('[data-bc-failed]').hidden = false; q('[data-bc-failed-n]').textContent = j.failed; }
      if (j.status === 'sending') { setTimeout(next, 400); } else { location.reload(); }
    }).catch(function () {
      errors++;
      q('[data-bc-state]').textContent = errors > 5 ? 'Se ha cortado la conexión. Recarga la página para seguir: lo ya enviado no se repite.' : 'Reintentando…';
      if (errors <= 5) { setTimeout(next, 3000); }
    });
  };
  next();
})();
