// "Toon alle specificaties" below the first rows of a long table on the product page (Melding: TAK-0638). Without script the
// table shows every row and no button (winkel.css).
(function () {
  'use strict';

  var button = document.querySelector('.product-specs-more');
  var table = button && document.getElementById(button.getAttribute('aria-controls'));
  if (!table) return;

  var open = false;

  function show() {
    table.classList.toggle('product-specs-short', !open);
    button.setAttribute('aria-expanded', String(open));
    button.textContent = open ? 'Toon minder' : 'Toon alle specificaties';
  }

  button.addEventListener('click', function () {
    var top = button.getBoundingClientRect().top;
    open = !open;
    show();
    // The rows above the button are gone: keep it where the visitor clicked.
    if (!open) window.scrollBy({ top: button.getBoundingClientRect().top - top, behavior: 'instant' });
  });
  // btw-wissel.js puts the state of the fresh page back.
  document.addEventListener('shop:updated', show);
})();
