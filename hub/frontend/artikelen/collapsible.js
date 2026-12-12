// In- en uitklapbare blokken op het artikelscherm en het formulier voor een nieuw artikel: een klik op de kop klapt dat ene
// blok open of dicht. Een ingeklapte kop toont waar zinvol een korte samenvatting. Bij het openen van een artikel staan alle
// blokken dicht (de keuze wordt niet onthouden); een blok met een foutmelding, of na een mislukt opslaan met een leeg
// verplicht veld, klapt vanzelf open. Een nieuw blok krijgt dit gedrag door `data-block` (of de klasse `item-group`) mee
// te geven, of door een `section.card-form` met een `h3` in het artikelscherm te zijn.
(function () {
  /** Keuzes van de gebruiker voor het artikel dat nu open staat (blok-id naar 'open' of 'closed'). */
  const choices = new Map();
  /** Volgnummer voor blokken zonder id. */
  let counter = 0;

  /**
   * Telt de rijen in de tabel van een blok.
   * @param {Element} section Het blok.
   * @param {string} tableSelector Selector van de tabel.
   * @returns {number} Het aantal rijen.
   */
  function rowCount(section, tableSelector) {
    return section.querySelectorAll(`${tableSelector} tbody tr`).length;
  }

  /**
   * Leest de waarde van een veld in het artikelformulier.
   * @param {string} name Naam van het veld.
   * @returns {string} De ingevulde waarde, leeg als het veld ontbreekt.
   */
  function fieldValue(name) {
    const field = document.querySelector(`#edit-form [name="${name}"]`);
    return field ? String(field.value || '').trim() : '';
  }

  /**
   * Maakt een samenvatting van een tabel met rijen.
   * @param {string} tableSelector Selector van de tabel.
   * @param {string} singular Tekst bij precies één rij.
   * @param {string} plural Tekst bij een ander aantal.
   * @returns {(section: HTMLElement) => string} De samenvattingsfunctie.
   */
  const countOf = (tableSelector, singular, plural) => (section) => {
    const count = rowCount(section, tableSelector);
    return `${count} ${count === 1 ? singular : plural}`;
  };

  /** Samenvattingen per blok-id (waar zinvol); een blok zonder samenvatting toont alleen zijn kop. */
  const SUMMARIES = {
    /**
    * Samenvatting van de producttekst: ingevuld of leeg.
    * @param {HTMLElement} section Het blok.
    * @returns {string} De samenvatting.
    */
    'tx-detail': (section) => { const live = section.querySelector('#tx-live-description'); return live && live.value.trim() ? 'tekst ingevuld' : 'tekst leeg'; },
    /**
    * Samenvatting van de PDF's: het aantal.
    * @param {HTMLElement} section Het blok.
    * @returns {string} De samenvatting.
    */
    'd-documents': (section) => {
      // Bij een nieuw artikel staan de gekozen PDF's nog niet in de database.
      const creating = Boolean(section.closest('.is-new'));
      return `${creating ? section.querySelectorAll('[data-pending-drop]').length : rowCount(section, '#d-doc-table')} PDF's`;
    },
    'd-sub-items': countOf('#d-var-table', 'subartikel', 'subartikelen'),
    /**
    * Samenvatting van de leveranciers: één blok per leverancier (elk met twee regels).
    * @param {HTMLElement} section Het blok.
    * @returns {string} De samenvatting.
    */
    'd-suppliers': (section) => {
      const count = section.querySelectorAll('#d-sup-table tbody.sup-block').length;
      return `${count} ${count === 1 ? 'leverancier' : 'leveranciers'}`;
    },
    'd-packagings': countOf('#d-pk-table', 'verpakking', 'verpakkingen'),
    'd-res-card': countOf('#d-res', 'reservering', 'reserveringen'),
    'd-moves-card': countOf('#d-moves', 'mutatie', 'mutaties'),
    /**
    * Samenvatting van de inkoopprijs.
    * @returns {string} De samenvatting.
    */
    'd-costs': () => (fieldValue('costPrice') ? `inkoopprijs € ${fieldValue('costPrice')}` : 'geen inkoopprijs'),
    /**
    * Samenvatting van de basisgegevens: code en omschrijving.
    * @returns {string} De samenvatting.
    */
    'b-basis': () => [fieldValue('code'), fieldValue('name')].filter(Boolean).join(' – ') || 'leeg',
    /**
    * Samenvatting van de verkoopprijs.
    * @returns {string} De samenvatting.
    */
    'b-prijzen': () => (fieldValue('salePrice') ? `verkoopprijs € ${fieldValue('salePrice')}` : 'geen verkoopprijs'),
  };

  /**
   * Zoekt de kop van een blok: de h3 van een kaart of de legend van een groep velden.
   * @param {HTMLElement} section Het blok.
   * @returns {HTMLElement|null} De kop, of null als het blok er geen heeft.
   */
  function headingOf(section) {
    if (section.tagName === 'FIELDSET') return section.querySelector(':scope > legend');
    return section.querySelector(':scope > h3, :scope > .tx-detail-head > h3');
  }

  /**
   * Bepaalt of een blok open moet staan om een melding of een leeg verplicht veld te tonen.
   * @param {HTMLElement} section Het blok.
   * @returns {boolean} True als er iets te zien moet zijn.
   */
  function needsAttention(section) {
    if (section.querySelector('.err:not(:empty), #tx-warnings:not(:empty)')) return true;
    const form = section.closest('form');
    const formFailed = form && form.querySelector(':scope > .err:not(:empty)');
    if (!formFailed) return false;
    return Array.from(section.querySelectorAll('[required]')).some((field) => !String(field.value || '').trim());
  }

  /**
   * Maakt van de kop van een blok een knop die het blok in- en uitklapt.
   * @param {HTMLElement} section Het blok.
   * @param {(section: HTMLElement) => string} [summarize] Geeft de samenvatting voor de ingeklapte kop.
   */
  function attach(section, summarize) {
    const heading = headingOf(section);
    if (!heading || section.dataset.collapsible) return;
    section.dataset.collapsible = '1';
    if (!section.dataset.blockId) section.dataset.blockId = section.id || `blok-${++counter}`;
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
      const choice = choices.get(section.dataset.blockId);
      const open = choice ? choice === 'open' : needsAttention(section);
      section.classList.toggle('is-collapsed', !open);
      heading.setAttribute('aria-expanded', String(open));
      const text = summarize ? summarize(section) : '';
      const label = text ? ` – ${text}` : '';
      if (note.textContent !== label) note.textContent = label;
    };
    /** Klapt het blok om en onthoudt de keuze zolang dit artikel open staat. */
    const toggle = () => {
      choices.set(section.dataset.blockId, section.classList.contains('is-collapsed') ? 'open' : 'closed');
      refresh();
    };
    heading.addEventListener('click', toggle);
    heading.addEventListener('keydown', (event) => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); toggle(); } });
    // Een veld waarvan de waarde met script wordt gezet geeft geen DOM-wijziging; het tonen van het blok (hidden) wel.
    new MutationObserver(refresh).observe(section, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['hidden'] });
    section.addEventListener('input', refresh);
    section.addEventListener('change', refresh);
    section.addEventListener('collapsible:refresh', refresh);
    refresh();
  }

  /** Zet alle blokken van het artikelscherm op. */
  function setup() {
    const view = document.getElementById('v-item');
    if (!view) return;
    // Vaste ids voor de groepen bovenaan, zodat ze een samenvatting krijgen.
    const groups = Array.from(view.querySelectorAll('#edit-form fieldset.item-group'));
    const groupIds = { Basis: 'b-basis', 'Prijzen en prijsbepaling': 'b-prijzen' };
    for (const group of groups) {
      const legend = group.querySelector(':scope > legend');
      const id = legend && groupIds[legend.textContent.trim()];
      if (id) group.dataset.blockId = id;
    }
    const blocks = [...groups, ...view.querySelectorAll(':scope > section.card-form, :scope [data-block]')];
    for (const block of blocks) attach(block, SUMMARIES[block.dataset.blockId || block.id]);
    // Een ander of nieuw artikel begint weer dichtgeklapt.
    new MutationObserver(() => {
      choices.clear();
      for (const block of view.querySelectorAll('.collapsible')) block.dispatchEvent(new Event('collapsible:refresh'));
    }).observe(view, { attributes: true, attributeFilter: ['hidden', 'class'] });
  }

  setup();
  window.ArtikelenCollapsible = { attach };
})();
