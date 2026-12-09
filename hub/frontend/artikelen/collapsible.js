// In- en uitklapbare blokken op het artikelscherm: een klik op de kop klapt het blok open of dicht. Een ingeklapte kop
// toont een korte samenvatting. Standaard is een blok ingeklapt; is het leeg of staat er een melding in, dan staat het
// open. De keuze van de gebruiker wordt onthouden (localStorage, per gebruiker en omgeving).
(function () {
  /** Voorvoegsel van de bewaarsleutel. */
  const STORAGE_PREFIX = 'aquatech_artikel_blok:';
  /** Wie is ingelogd (voor de bewaarsleutel); leeg tot bekend. */
  let owner = '';
  /** Keuzes van deze pagina, voor als de browseropslag niet beschikbaar is. */
  const memory = new Map();

  /**
   * Telt de rijen in de tabel van een blok.
   * @param {Element} section Het blok.
   * @param {string} tableSelector Selector van de tabel.
   * @returns {number} Het aantal rijen.
   */
  function rowCount(section, tableSelector) {
    return section.querySelectorAll(`${tableSelector} tbody tr`).length;
  }

  /** Blokken met hun samenvatting; `count` geeft het aantal (0 = leeg). */
  const BLOCKS = [
    { id: 'tx-detail', summary: (section) => { const live = section.querySelector('#tx-live-description'); return live && live.value.trim() ? { empty: false, text: 'tekst ingevuld' } : { empty: true, text: 'tekst leeg' }; } },
    { id: 'd-documents', summary: (section) => {
      // Bij een nieuw artikel blijft het blok open (de gekozen PDF's staan er nog niet in de database).
      const creating = Boolean(section.closest('.is-new'));
      const count = creating ? section.querySelectorAll('[data-pending-drop]').length : rowCount(section, '#d-doc-table');
      return { empty: creating || !count, text: `${count} PDF's` };
    } },
    { id: 'd-sub-items', summary: (section) => { const count = rowCount(section, '#d-var-table'); return { empty: !count, text: `${count} subartikelen` }; } },
  ];

  /**
   * Leest de bewaarde keuze van de gebruiker voor een blok.
   * @param {string} id Het id van het blok.
   * @returns {string|null} 'open', 'closed' of null als er nooit gekozen is.
   */
  function savedChoice(id) {
    try { return localStorage.getItem(`${STORAGE_PREFIX}${owner}:${id}`) || memory.get(id) || null; } catch (error) { return memory.get(id) || null; }
  }

  /**
   * Bewaart de keuze van de gebruiker voor een blok.
   * @param {string} id Het id van het blok.
   * @param {string} choice 'open' of 'closed'.
   */
  function saveChoice(id, choice) {
    memory.set(id, choice);
    try { localStorage.setItem(`${STORAGE_PREFIX}${owner}:${id}`, choice); } catch (error) { /* opslag vol of uit: keuze geldt dan alleen nu */ }
  }

  /**
   * Maakt van de kop van een blok een knop die het blok in- en uitklapt.
   * @param {HTMLElement} section Het blok.
   * @param {(section: HTMLElement) => { empty: boolean, text: string }} summarize Geeft de samenvatting en of het blok leeg is.
   */
  function attach(section, summarize) {
    const heading = section.querySelector('h3');
    if (!heading || section.dataset.collapsible) return;
    section.dataset.collapsible = '1';
    section.classList.add('collapsible');
    const head = heading.parentElement.classList.contains('tx-detail-head') ? heading.parentElement : heading;
    head.classList.add('coll-head');
    heading.tabIndex = 0;
    heading.setAttribute('role', 'button');
    const note = document.createElement('span');
    note.className = 'coll-summary muted small';
    heading.append(note);
    /** Zet het blok open of dicht en werkt de samenvatting bij. */
    const refresh = () => {
      const { empty, text } = summarize(section);
      const hasMessage = Boolean(section.querySelector('.err:not(:empty), #tx-warnings:not(:empty)'));
      const choice = savedChoice(section.id);
      const open = choice ? choice === 'open' : (empty || hasMessage);
      section.classList.toggle('is-collapsed', !open);
      heading.setAttribute('aria-expanded', String(open));
      const label = ` – ${text}`;
      if (note.textContent !== label) note.textContent = label;
    };
    /** Klapt het blok om en onthoudt de keuze. */
    const toggle = () => {
      saveChoice(section.id, section.classList.contains('is-collapsed') ? 'open' : 'closed');
      refresh();
    };
    heading.addEventListener('click', toggle);
    heading.addEventListener('keydown', (event) => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); toggle(); } });
    // Een veld waarvan de waarde met script wordt gezet geeft geen DOM-wijziging; het tonen van het blok (hidden) wel.
    new MutationObserver(refresh).observe(section, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['hidden'] });
    section.addEventListener('input', refresh);
    section.addEventListener('change', refresh);
    refresh();
  }

  /** Zet de drie blokken van het artikelscherm op. */
  function setup() {
    for (const block of BLOCKS) {
      const section = document.getElementById(block.id);
      if (section) attach(section, block.summary);
    }
  }

  /** Wacht op de gebruiker (voor de bewaarsleutel) en zet de blokken op; zonder antwoord geldt de standaard. */
  const start = window.AquatechCommon && window.AquatechCommon.getJson
    ? window.AquatechCommon.getJson('api/me').then((me) => { owner = window.AquatechCommon.ownerOf(me) || ''; }, () => {})
    : Promise.resolve();
  start.then(setup);
  window.ArtikelenCollapsible = { attach };
})();
