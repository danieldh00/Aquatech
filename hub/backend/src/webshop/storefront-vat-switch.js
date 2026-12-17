/**
 * Wisselen tussen prijzen incl. en excl. btw zonder de pagina opnieuw te laden (alleen de nieuwe shop).
 * Zonder script blijft de knop een gewone link naar btw/incl/ of btw/excl/. Met script slaat dit de keuze op via diezelfde
 * link (de cookie blijft dus de enige bron), haalt de huidige pagina opnieuw op en past alleen de verschillen toe op de
 * getoonde pagina, zodat de rest (scroll, invoer, menu, scripts) blijft staan. Gaat iets mis, dan volgt gewoon de link.
 */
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

  /**
   * Past een deel van de pagina aan de nieuwe versie aan: gelijke bouw wordt ter plekke bijgewerkt, een andere bouw vervangen.
   * @param {Node} current Het deel op de pagina.
   * @param {Node} next Hetzelfde deel uit de nieuwe pagina.
   * @returns {void}
   */
  function morph(current, next) {
    var index;
    if (current.nodeType === 3 || next.nodeType === 3) {
      if (current.nodeValue !== next.nodeValue) current.nodeValue = next.nodeValue;
      return;
    }
    syncAttributes(current, next);
    if (SKIP_TAGS[current.tagName]) return;
    if (current.childNodes.length !== next.childNodes.length) {
      while (current.firstChild) current.removeChild(current.firstChild);
      while (next.firstChild) current.appendChild(document.adoptNode(next.firstChild));
      return;
    }
    for (index = 0; index < current.childNodes.length; index += 1) {
      var left = current.childNodes[index];
      var right = next.childNodes[index];
      if (left.nodeType === right.nodeType && left.nodeName === right.nodeName) morph(left, right);
      else current.replaceChild(document.adoptNode(right), left);
    }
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
    var link = event.target && event.target.closest ? event.target.closest('.vat-switch a') : null;
    if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    if (link.getAttribute('aria-current') === 'true') { event.preventDefault(); return; }
    if (!window.fetch || !window.DOMParser) return;
    event.preventDefault();
    switchPrices(link.href).catch(function () { window.location.href = link.href; });
  });
}());
