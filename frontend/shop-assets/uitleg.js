// The explanation behind the "?" of a specification (Melding: TAK-0632) or a lead time (Melding: TAK-0633). Opening, closing with Escape and closing with a click
// elsewhere are the browser's own popover. This script puts the text at its "?", opens it for a mouse that hovers and closes it on
// scrolling. Without this script the text opens in the middle of the screen.
(function () {
  'use strict';

  /** Space between the text and the edge of the screen. */
  var MARGIN = 16;
  /** Time to move the mouse from the "?" to the text. */
  var LEAVE_MS = 150;

  /**
   * Puts the text under its button, or above it without room below, and always within the screen.
   * @param {HTMLElement} button The "?".
   * @param {HTMLElement} text The open text.
   * @returns {void}
   */
  function place(button, text) {
    text.classList.add('placed');
    var icon = button.getBoundingClientRect();
    var above = icon.top - 4 - text.offsetHeight;
    var below = icon.bottom + 4;
    var top = below + text.offsetHeight > window.innerHeight - MARGIN && above >= MARGIN ? above : below;
    var left = Math.min(icon.left, document.documentElement.clientWidth - MARGIN - text.offsetWidth);
    text.style.top = Math.round(top) + 'px';
    text.style.left = Math.round(Math.max(MARGIN, left)) + 'px';
  }

  /**
   * Adds the place and the mouse to one "?".
   * @param {HTMLElement} button The "?".
   * @returns {void}
   */
  function enhance(button) {
    var text = document.getElementById(button.getAttribute('popovertarget') || '');
    if (!text || typeof text.showPopover !== 'function') return;
    var open = false;
    /** Opened by the mouse alone: then it closes when the mouse leaves, and a click keeps it open. */
    var hovering = false;
    var leaving;

    function hide() {
      if (open) text.hidePopover();
    }

    function onScroll(event) {
      if (event.target !== text) hide();
    }

    text.addEventListener('beforetoggle', function (event) {
      open = event.newState === 'open';
      if (open) {
        document.addEventListener('scroll', onScroll, true);
        window.addEventListener('resize', hide);
        return;
      }
      hovering = false;
      document.removeEventListener('scroll', onScroll, true);
      window.removeEventListener('resize', hide);
    });
    // Fires after the text is shown and before the next picture on the screen.
    text.addEventListener('toggle', function () {
      if (open) place(button, text);
    });

    function enter(event) {
      if (event.pointerType !== 'mouse') return;
      clearTimeout(leaving);
      if (open) return;
      hovering = true;
      text.showPopover();
      place(button, text);
    }

    function leave(event) {
      if (event.pointerType !== 'mouse' || !hovering) return;
      clearTimeout(leaving);
      leaving = setTimeout(function () {
        if (hovering) hide();
      }, LEAVE_MS);
    }

    [button, text].forEach(function (element) {
      element.addEventListener('pointerenter', enter);
      element.addEventListener('pointerleave', leave);
    });
    button.addEventListener('click', function (event) {
      if (!open || !hovering) return;
      event.preventDefault();
      hovering = false;
    });
  }

  /** The buttons that have the mouse and the place already. */
  var done = new WeakSet();

  function enhanceAll() {
    document.querySelectorAll('.spec-help').forEach(function (button) {
      if (done.has(button)) return;
      done.add(button);
      enhance(button);
    });
  }

  enhanceAll();
  // Another script replaced a part of the page (the shipping methods at the checkout, the prices with or without VAT).
  document.addEventListener('shop:updated', enhanceAll);
})();
