// "Toon alle specificaties" below the first rows of a long table on the product page (Melding: TAK-0638). Without script the
// table shows every row and no button (winkel.css).
(function () {
  'use strict';

  var button = document.querySelector('.product-specs-more');
  var table = button && document.getElementById(button.getAttribute('aria-controls'));
  if (!table) return;

  button.addEventListener('click', function () {
    var top = button.getBoundingClientRect().top;
    var short = table.classList.toggle('product-specs-short');
    button.setAttribute('aria-expanded', String(!short));
    button.textContent = short ? 'Toon alle specificaties' : 'Toon minder';
    // The rows above the button are gone: keep it where the visitor clicked.
    if (short) window.scrollBy({ top: button.getBoundingClientRect().top - top, behavior: 'instant' });
  });
})();
