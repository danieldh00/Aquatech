// Puts an article in the cart without leaving the page (Melding: TAK-0546): the form is sent in the background, the number
// in the header goes up and "Toegevoegd" with a link to the cart appears at the button. Without this script, or when the shop
// does not answer as expected (cart full, too many requests), the form is sent the ordinary way.
(function () {
  'use strict';

  /** One request at a time: the cart lives in a cookie, two at once would overwrite each other. */
  let queue = Promise.resolve();

  /** How long a click still counts as the second one of a double click. */
  const DOUBLE_CLICK_MS = 500;

  /**
   * The line below the form that a screen reader reads out when its text changes; made once per form.
   * @param {HTMLFormElement} form The cart form.
   * @returns {HTMLElement} The empty line.
   */
  function messageOf(form) {
    let message = form.nextElementSibling;
    if (!message || !message.hasAttribute('data-cart-added')) {
      message = document.createElement('p');
      message.className = 'cart-added';
      message.setAttribute('role', 'status');
      message.setAttribute('data-cart-added', '');
      form.after(message);
    }
    message.textContent = '';
    return message;
  }

  /**
   * Shows the number of articles in the header.
   * @param {number} count The number.
   * @returns {void}
   */
  function showCount(count) {
    const cart = document.querySelector('a.shop-action.cart');
    if (!cart) return;
    cart.setAttribute('aria-label', `Winkelwagen, ${count} ${count === 1 ? 'artikel' : 'artikelen'}`);
    const number = cart.querySelector('b');
    if (number) number.textContent = String(count);
  }

  /**
   * Sends one form and shows the outcome.
   * @param {HTMLFormElement} form The cart form.
   * @param {URLSearchParams} fields Its fields at the moment of the click.
   * @param {HTMLElement} message The line for the outcome.
   * @returns {Promise<void>} Done.
   */
  async function add(form, fields, message) {
    // Not form.action: that is the hidden field with the name "action".
    const address = form.getAttribute('action');
    try {
      const response = await fetch(address, { method: 'POST', body: fields, headers: { Accept: 'application/json' } });
      const answer = response.ok && (response.headers.get('Content-Type') || '').includes('json') ? await response.json() : null;
      if (!answer || typeof answer.count !== 'number') {
        form.submit();
        return;
      }
      showCount(answer.count);
      const link = document.createElement('a');
      link.href = address;
      link.textContent = 'Bekijk winkelwagen';
      // The line can push the button away, so the second click of a double click lands on this link: that one does nothing.
      const shown = Date.now();
      link.addEventListener('click', (event) => {
        if (Date.now() - shown < DOUBLE_CLICK_MS) event.preventDefault();
      });
      message.append('Toegevoegd. ', link);
    } catch {
      form.submit();
    } finally {
      form.removeAttribute('data-sending');
    }
  }

  document.addEventListener('submit', (event) => {
    const form = event.target;
    if (event.defaultPrevented || !form.matches || !form.matches('form.card-order, form.product-order')) return;
    event.preventDefault();
    // A second click while the first is still on its way adds nothing.
    if (form.hasAttribute('data-sending')) return;
    form.setAttribute('data-sending', '');
    const fields = new URLSearchParams(new FormData(form));
    const message = messageOf(form);
    queue = queue.then(() => add(form, fields, message));
  });
})();
