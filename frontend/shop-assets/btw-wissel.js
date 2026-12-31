/**
 * Switches prices between incl. and excl. VAT without reloading the page (new shop only).
 * Without script the button stays a plain link to btw/incl/ or btw/excl/. With script the choice is stored through that same
 * link (the cookie stays the only source), the current page is fetched again and only the differences are applied to the
 * shown page, so the rest (scroll, input, menu, scripts) stays. On any problem the plain link is followed.
 * Pages whose content depends on form input (the checkout) are left to the link, because a plain GET cannot rebuild them.
 */
// @ts-check
(function () {
  'use strict';

  /** Attributes the visitor changes himself; they are never overwritten. */
  var KEEP_ATTRIBUTES = { value: true, checked: true, selected: true, open: true };
  /** Elements whose content is never compared. */
  var SKIP_TAGS = { SCRIPT: true, STYLE: true, TEXTAREA: true, INPUT: true };

  /**
   * Makes the attributes of an element equal to the new version, except those the visitor changes himself.
   * @param {Element} current The element on the page.
   * @param {Element} next The same element from the new page.
   * @returns {void}
   */
  function syncAttributes(current, next) {
    var index;
    var name;
    for (index = current.attributes.length - 1; index >= 0; index -= 1) {
      name = current.attributes[index].name;
      if (!KEEP_ATTRIBUTES[name] && !next.hasAttribute(name)) current.removeAttribute(name);
    }
    for (index = 0; index < next.attributes.length; index += 1) {
      name = next.attributes[index].name;
      if (!KEEP_ATTRIBUTES[name] && current.getAttribute(name) !== next.attributes[index].value) current.setAttribute(name, next.attributes[index].value);
    }
  }

  /** Classes of elements that belong to the VAT choice: only such elements may vanish when the new page no longer has them. */
  var PRICE_CLASS = /(^|\s)(price-|badge-promo|vat-)/;

  /**
   * The key that pairs a part of the live page with a part of the new page: kind, id and the first class. Only the first
   * class, because other scripts change classes later (drop-left, fly-left, stock in/out).
   * @param {Node} node The part.
   * @returns {string} The key; all text shares one key.
   */
  function keyOf(node) {
    if (node.nodeType !== 1) return '#' + node.nodeType;
    var element = /** @type {Element} */ (node);
    return node.nodeName + '#' + element.id + '.' + (element.getAttribute('class') || '').split(' ')[0];
  }

  /**
   * May this part of the live page vanish when the new page does not have it? Only blank text and VAT elements.
   * @param {Node} node The part on the page.
   * @returns {boolean} True when it may go.
   */
  function removable(node) {
    if (node.nodeType === 3) return !node.nodeValue.trim();
    return node.nodeType === 1 && PRICE_CLASS.test(/** @type {Element} */ (node).getAttribute('class') || '');
  }

  /**
   * Pairs the children of the live page with those of the new page (longest common sequence of keys).
   * @param {Node[]} live The children on the page.
   * @param {Node[]} fresh The children from the new page.
   * @returns {number[]} For each new child the index of the paired live child, or -1 when there is none.
   */
  function align(live, fresh) {
    var rows = live.length + 1;
    var cols = fresh.length + 1;
    var table = [];
    var left;
    var right;
    for (left = 0; left < rows; left += 1) table.push(new Array(cols).fill(0));
    for (left = live.length - 1; left >= 0; left -= 1) {
      for (right = fresh.length - 1; right >= 0; right -= 1) {
        table[left][right] = keyOf(live[left]) === keyOf(fresh[right]) ? table[left + 1][right + 1] + 1 : Math.max(table[left + 1][right], table[left][right + 1]);
      }
    }
    var pairs = fresh.map(function () { return -1; });
    left = 0;
    right = 0;
    while (left < live.length && right < fresh.length) {
      if (keyOf(live[left]) === keyOf(fresh[right])) { pairs[right] = left; left += 1; right += 1; }
      else if (table[left + 1][right] >= table[left][right + 1]) left += 1;
      else right += 1;
    }
    return pairs;
  }

  /**
   * Brings a part of the page in line with the new version. Text and attributes are updated in place, new parts are added and
   * VAT parts that lapse are removed. Parts other scripts added (cookie notice, suggestions, buttons) stay, as does any other
   * part the new page no longer has.
   * @param {Node} current The part on the page.
   * @param {Node} next The same part from the new page.
   * @returns {void}
   */
  function morph(current, next) {
    if (current.nodeType === 3) {
      if (current.nodeValue !== next.nodeValue) current.nodeValue = next.nodeValue;
      return;
    }
    syncAttributes(/** @type {Element} */ (current), /** @type {Element} */ (next));
    if (SKIP_TAGS[/** @type {Element} */ (current).tagName]) return;
    // The quantity form of a product card holds no price, and kaartaantal.js wraps its field in buttons: leave it alone.
    if (/** @type {Element} */ (current).classList.contains('card-order')) return;
    var live = Array.prototype.slice.call(current.childNodes);
    var fresh = Array.prototype.slice.call(next.childNodes);
    var pairs = align(live, fresh);
    var used = {};
    pairs.forEach(function (place) { if (place >= 0) used[place] = true; });
    live.forEach(function (node, place) {
      if (used[place]) return;
      if (!removable(node)) return;
      current.removeChild(node);
    });
    var after = null;
    fresh.forEach(function (node, index) {
      if (pairs[index] >= 0) {
        after = live[pairs[index]];
        morph(after, node);
      } else {
        var added = document.adoptNode(node);
        current.insertBefore(added, after ? after.nextSibling : current.firstChild);
        after = added;
      }
    });
  }

  /**
   * Lets the choice-list scripts recompute, because the price of the chosen option may have changed.
   * @returns {void}
   */
  function refreshChoices() {
    var selects = document.querySelectorAll('[data-sub-item-select], [data-pack-select]');
    for (var index = 0; index < selects.length; index += 1) selects[index].dispatchEvent(new Event('change', { bubbles: true }));
  }

  /**
   * The address of the current page without the # part (which never goes to the server and is not in the answer).
   * @returns {string} The address.
   */
  function pageAddress() {
    return window.location.href.split('#')[0];
  }

  /**
   * Stores the choice and loads the prices of the current page again, without replacing the page.
   * @param {string} href The address of the link (btw/incl/ or btw/excl/).
   * @returns {Promise<void>} Done when the page is updated; rejects on an error.
   */
  function switchPrices(href) {
    return fetch(href, { credentials: 'same-origin', redirect: 'manual', cache: 'no-store' })
      .then(function () { return fetch(pageAddress(), { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'text/html' } }); })
      .then(function (response) {
        if (!response.ok || response.url !== pageAddress()) throw new Error('other page');
        return response.text();
      })
      .then(function (html) {
        var next = new DOMParser().parseFromString(html, 'text/html');
        if (!next.body) throw new Error('no page');
        morph(document.body, next.body);
        refreshChoices();
        // uitleg.js binds the new "?" buttons.
        document.dispatchEvent(new Event('shop:updated'));
      });
  }

  /** True while a switch is running, so a second click cannot start another one. */
  var busy = false;

  document.addEventListener('click', function (event) {
    var target = /** @type {Element | null} */ (event.target);
    var link = /** @type {HTMLAnchorElement | null} */ (target && target.closest ? target.closest('.vat-switch a') : null);
    if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    if (link.getAttribute('aria-current') === 'true') { event.preventDefault(); return; }
    if (!window.fetch || !window.DOMParser) return;
    // The checkout summary depends on the form input (country, shipping method), which a plain GET cannot repeat: the link reloads.
    if (document.querySelector('.checkout-summary, [data-shipping-options]')) return;
    event.preventDefault();
    if (busy) return;
    busy = true;
    switchPrices(link.href)
      .catch(function () { window.location.href = link.href; })
      .then(function () { busy = false; });
  });
}());
