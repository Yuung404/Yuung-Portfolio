/* Confirmations avant les actions destructrices (aucun script en ligne : la CSP de l'admin l'interdit). */
document.addEventListener('click', function (e) {
  var b = e.target.closest('[data-confirm]');
  if (b && !window.confirm(b.getAttribute('data-confirm'))) { e.preventDefault(); }
});
