// The row of small photos below the large one on the product page (Melding: TAK-0634): a click shows that photo large.
// Without this script the link opens the photo itself.
(function () {
  'use strict';

  var photos = document.querySelector('.product-photos');
  var main = photos && photos.querySelector('[data-main-photo]');
  if (!main) return;

  photos.addEventListener('click', function (event) {
    var link = event.target.closest('.product-photos a');
    // Ctrl, Shift or another button: a new tab, as with every link.
    if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    photos.querySelectorAll('a[aria-current]').forEach(function (other) {
      other.removeAttribute('aria-current');
    });
    link.setAttribute('aria-current', 'true');
    main.src = link.href;
  });
})();
