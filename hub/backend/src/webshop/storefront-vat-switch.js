/**
 * Wisselen tussen prijzen incl. en excl. btw zonder de pagina opnieuw te laden (alleen de nieuwe shop).
 * Zonder script blijft de knop een gewone link naar btw/incl/ of btw/excl/. Met script slaat dit de keuze op via diezelfde
 * link (de cookie blijft dus de enige bron), haalt de huidige pagina opnieuw op en past alleen de verschillen toe op de
 * getoonde pagina, zodat de rest (scroll, invoer, menu, scripts) blijft staan. Gaat iets mis, dan volgt gewoon de link.
 */
// @ts-check
(function () {
  'use strict';

  /** Attributen die de bezoeker zelf verandert en die dus nooit worden overschreven. */
  var KEEP_ATTRIBUTES = { value: true, checked: true, selected: true, open: true };
  /** Elementen waarvan de inhoud nooit wordt vergeleken. */
  var SKIP_TAGS = { SCRIPT: true, STYLE: true, TEXTAREA: true, INPUT: true };

  /**
   * Zet de attributen van een element gelijk aan die van de nieuwe versie, behalve die de bezoeker zelf wijzigt.
   * @param {Element} current Het element op de pagina.
   * @param {Element} next Hetzelfde element uit de nieuwe pagina.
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

  /** Wat een element dat bij de btw-keuze hoort aan klassen heeft: alleen zulke elementen mogen verdwijnen als de nieuwe pagina ze niet meer heeft. */
  var PRICE_CLASS = /(^|\s)(price-|badge-promo|vat-)/;

  /**
   * De sleutel waarmee een deel van de live pagina aan een deel van de nieuwe pagina wordt gekoppeld: soort, id en de eerste
   * klasse. Alleen de eerste klasse, omdat andere scripts later klassen wisselen (drop-left, fly-left, stock in/out).
   * @param {Node} node Het deel.
   * @returns {string} De sleutel; tekst heeft één gezamenlijke sleutel.
   */
  function keyOf(node) {
    if (node.nodeType !== 1) return '#' + node.nodeType;
    var element = /** @type {Element} */ (node);
    return node.nodeName + '#' + element.id + '.' + (element.getAttribute('class') || '').split(' ')[0];
  }

  /**
   * Mag dit deel van de live pagina verdwijnen als de nieuwe pagina het niet heeft? Alleen leeg tekstdeel en btw-elementen.
   * @param {Node} node Het deel op de pagina.
   * @returns {boolean} True als het weg mag.
   */
  function removable(node) {
    if (node.nodeType === 3) return !node.nodeValue.trim();
    return node.nodeType === 1 && PRICE_CLASS.test(/** @type {Element} */ (node).getAttribute('class') || '');
  }

  /**
   * Koppelt de kinderen van de live pagina aan die van de nieuwe pagina (langste gemeenschappelijke volgorde van sleutels).
   * @param {Node[]} live De kinderen op de pagina.
   * @param {Node[]} fresh De kinderen uit de nieuwe pagina.
   * @returns {number[]} Per nieuw kind de plaats van het gekoppelde live kind, of -1 als er geen is.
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
   * Past een deel van de pagina aan de nieuwe versie aan. Tekst en attributen worden ter plekke bijgewerkt, nieuwe delen worden
   * toegevoegd en btw-delen die vervallen weggehaald. Delen die andere scripts toevoegden (cookiemelding, suggesties, knoppen)
   * blijven staan, net als ieder ander deel dat de nieuwe pagina niet meer heeft.
   * @param {Node} current Het deel op de pagina.
   * @param {Node} next Hetzelfde deel uit de nieuwe pagina.
   * @returns {void}
   */
  function morph(current, next) {
    if (current.nodeType === 3) {
      if (current.nodeValue !== next.nodeValue) current.nodeValue = next.nodeValue;
      return;
    }
    syncAttributes(/** @type {Element} */ (current), /** @type {Element} */ (next));
    if (SKIP_TAGS[/** @type {Element} */ (current).tagName]) return;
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
   * Laat de scripts van de keuzelijsten opnieuw rekenen, omdat de prijs bij de gekozen optie veranderd kan zijn.
   * @returns {void}
   */
  function refreshChoices() {
    var selects = document.querySelectorAll('[data-sub-item-select], [data-pack-select]');
    for (var index = 0; index < selects.length; index += 1) selects[index].dispatchEvent(new Event('change', { bubbles: true }));
  }

  /**
   * Het adres van de huidige pagina zonder #-deel (dat gaat niet naar de server en staat ook niet in het antwoord).
   * @returns {string} Het adres.
   */
  function pageAddress() {
    return window.location.href.split('#')[0];
  }

  /**
   * Slaat de keuze op en laadt de prijzen van de huidige pagina opnieuw, zonder de pagina te vervangen.
   * @param {string} href Het adres van de link (btw/incl/ of btw/excl/).
   * @returns {Promise<void>} Klaar als de pagina is bijgewerkt; mislukt bij een fout.
   */
  function switchPrices(href) {
    return fetch(href, { credentials: 'same-origin', redirect: 'manual', cache: 'no-store' })
      .then(function () { return fetch(pageAddress(), { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'text/html' } }); })
      .then(function (response) {
        if (!response.ok || response.url !== pageAddress()) throw new Error('andere pagina');
        return response.text();
      })
      .then(function (html) {
        var next = new DOMParser().parseFromString(html, 'text/html');
        if (!next.body) throw new Error('geen pagina');
        morph(document.body, next.body);
        refreshChoices();
      });
  }

  document.addEventListener('click', function (event) {
    var target = /** @type {Element | null} */ (event.target);
    var link = /** @type {HTMLAnchorElement | null} */ (target && target.closest ? target.closest('.vat-switch a') : null);
    if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    if (link.getAttribute('aria-current') === 'true') { event.preventDefault(); return; }
    if (!window.fetch || !window.DOMParser) return;
    event.preventDefault();
    switchPrices(link.href).catch(function () { window.location.href = link.href; });
  });
}());
