// Blok PDF's bij een artikel: productinformatie van de leverancier uploaden, laten tonen als download op de productpagina of verbergen, en weghalen.
(function () {
  /**
   * Zoekt het eerste element dat bij de selector past.
   * @param {string} selector De CSS-selector.
   * @returns {Element|null} Het element.
   */
  const $ = (selector) => document.querySelector(selector);
  const context = {};
  const state = { item: null, documents: [], pending: null };
  const MAX_BYTES = 10 * 1024 * 1024;
  const MAX_DOCUMENTS = 5;

  /**
   * Maakt van een aantal bytes een leesbare grootte.
   * @param {number} bytes Aantal bytes.
   * @returns {string} Bijvoorbeeld "340 kB" of "1,2 MB".
   */
  function sizeText(bytes) {
    return bytes >= 1024 * 1024 ? `${(bytes / 1024 / 1024).toFixed(1).replace('.', ',')} MB` : `${Math.max(1, Math.round(bytes / 1024))} kB`;
  }

  /**
   * Roept de API aan en geeft de JSON terug.
   * @param {string} path Pad na `api/`.
   * @param {RequestInit} [init] Opties voor fetch.
   * @returns {Promise<object>} Het antwoord; gooit een fout met de melding van de server.
   */
  async function call(path, init = {}) {
    const response = await fetch(`../api/${path}`, { cache: 'no-store', ...init });
    const result = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(result.message || AquatechCommon.statusMessage(response.status));
    return result;
  }

  /** Tekent de lijst met gekozen PDF's van een nieuw artikel (ze worden pas bij het opslaan geüpload). */
  function renderPending() {
    const { esc } = context;
    $('#d-doc-table').innerHTML = state.pending.length ? `<thead><tr><th>Bestand</th><th class="num">Grootte</th><th>Op de productpagina</th><th></th></tr></thead>
      <tbody>${state.pending.map((entry, index) => `<tr>
        <td class="wrap">${esc(entry.file.name)}</td><td class="num">${esc(sizeText(entry.file.size))}</td>
        <td><label><input type="checkbox" data-pending-public="${index}" ${entry.public ? 'checked' : ''} aria-label="Tonen als download op de productpagina"> Downloaden</label></td>
        <td class="num"><button class="btn small danger" type="button" data-pending-drop="${index}">Weghalen</button></td></tr>`).join('')}</tbody>`
      : '<tbody><tr><td class="muted">Nog geen PDF gekozen; ze worden toegevoegd zodra je het artikel opslaat.</td></tr></tbody>';
    $('#d-doc-add').hidden = state.pending.length >= MAX_DOCUMENTS;
    $('#d-doc-specs').hidden = true;
  }

  /** Toont het blok voor een nieuw artikel: lege lijst van gekozen PDF's. */
  function showNew() {
    state.item = null;
    state.documents = [];
    state.pending = [];
    $('#d-documents').hidden = false;
    $('#d-documents .err').textContent = '';
    renderPending();
  }

  /** Verlaat het nieuwe artikel: de gekozen PDF's vervallen. */
  function leaveNew() {
    state.pending = null;
  }

  /**
   * Uploadt de gekozen PDF's naar het zojuist aangemaakte artikel.
   * @param {string} itemId Id van het nieuwe artikel.
   * @returns {Promise<string[]>} Wat niet gelukt is, per bestand (leeg als alles gelukt is).
   */
  async function uploadPending(itemId) {
    const problems = [];
    for (const entry of state.pending || []) {
      try {
        const result = await call(`stock/items/${encodeURIComponent(itemId)}/documents`, { method: 'POST', headers: { 'Content-Type': 'application/pdf', 'X-Bestandsnaam': encodeURIComponent(entry.file.name) }, body: entry.file });
        if (entry.public) await call(`stock/documents/${encodeURIComponent(result.id)}`, { method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ public: true }) });
      } catch (error) {
        problems.push(`PDF ${entry.file.name} (${error.message})`);
      }
    }
    state.pending = null;
    return problems;
  }

  /** Tekent de lijst met PDF's van het artikel. */
  function render() {
    const { esc } = context;
    const archived = Boolean(state.item && state.item.archived);
    $('#d-doc-table').innerHTML = state.documents.length ? `<thead><tr><th>Bestand</th><th class="num">Pagina's</th><th class="num">Grootte</th><th>Op de productpagina</th><th></th></tr></thead>
      <tbody>${state.documents.map((document_) => `<tr>
        <td class="wrap"><a href="../api/stock/documents/${encodeURIComponent(document_.id)}" target="_blank" rel="noopener">${esc(document_.name)}</a></td>
        <td class="num">${esc(document_.pages)}</td><td class="num">${esc(sizeText(document_.size))}</td>
        <td><label><input type="checkbox" data-public="${esc(document_.id)}" ${document_.public ? 'checked' : ''} ${archived ? 'disabled' : ''} aria-label="Tonen als download op de productpagina"> Downloaden</label></td>
        <td class="num"><button class="btn small danger" type="button" data-drop="${esc(document_.id)}" ${archived ? 'disabled' : ''}>Weghalen</button></td></tr>`).join('')}</tbody>`
      : '<tbody><tr><td class="muted">Nog geen PDF bij dit artikel.</td></tr></tbody>';
    $('#d-doc-add').hidden = archived || state.documents.length >= MAX_DOCUMENTS;
    $('#d-doc-specs').hidden = archived || !state.documents.length;
  }

  /**
   * Laadt de PDF's van een artikel en toont het blok (niet bij een subartikel: die toont de PDF's van zijn artikelgroep).
   * @param {object} item Het artikel.
   * @returns {Promise<void>}
   */
  async function showItem(item) {
    const section = $('#d-documents');
    state.item = item;
    state.documents = [];
    state.pending = null;
    $('#d-doc-table').innerHTML = '';
    $('.err', section).textContent = '';
    section.hidden = Boolean(item.articleGroup);
    if (item.articleGroup) return;
    let result;
    try {
      result = await call(`stock/items/${encodeURIComponent(item.id)}/documents`);
    } catch (error) {
      if (state.item && state.item.id === item.id) $('.err', section).textContent = error.message;
      return;
    }
    if (!state.item || state.item.id !== item.id) return;
    state.documents = result.documents;
    render();
  }

  /**
   * Uploadt de gekozen PDF.
   * @param {File} file Het gekozen bestand.
   * @returns {Promise<void>}
   */
  async function upload(file) {
    const errorBox = $('#d-documents .err');
    errorBox.textContent = '';
    if (!file) return;
    if (file.size > MAX_BYTES) { errorBox.textContent = 'De PDF is te groot (hoogstens 10 MB).'; return; }
    if (state.pending) {
      if (state.pending.length < MAX_DOCUMENTS) state.pending.push({ file, public: false });
      renderPending();
      return;
    }
    const item = state.item;
    try {
      await call(`stock/items/${encodeURIComponent(item.id)}/documents`, { method: 'POST', headers: { 'Content-Type': 'application/pdf', 'X-Bestandsnaam': encodeURIComponent(file.name) }, body: file });
      context.toast('PDF toegevoegd');
    } catch (error) {
      errorBox.textContent = error.message;
    }
    if (state.item && state.item.id === item.id) await showItem(item);
  }

  /**
   * Koppelt de knoppen.
   * @param {{ toast: Function, esc: Function, reload: Function }} options Hulpfuncties van de pagina (reload = het artikel opnieuw openen).
   */
  function setup(options) {
    Object.assign(context, options);
    /**
     * Uploadt het gekozen bestand en maakt de keuze weer leeg.
     * @param {Event} event De wijziging van het bestandsveld.
     */
    $('#d-doc-file').onchange = (event) => {
      const file = event.target.files[0];
      event.target.value = '';
      upload(file);
    };
    /**
     * Zet een PDF aan of uit voor de productpagina, of haalt hem weg.
     * @param {Event} event De wijziging of klik.
     * @returns {Promise<void>}
     */
    const act = async (event) => {
      const errorBox = $('#d-documents .err');
      if (state.pending) {
        const pendingToggle = event.target.closest('[data-pending-public]');
        const pendingDrop = event.target.closest('[data-pending-drop]');
        if (pendingToggle && event.type === 'change') state.pending[Number(pendingToggle.dataset.pendingPublic)].public = pendingToggle.checked;
        if (pendingDrop && event.type === 'click') { state.pending.splice(Number(pendingDrop.dataset.pendingDrop), 1); renderPending(); }
        return;
      }
      const toggle = event.target.closest('[data-public]');
      const drop = event.target.closest('[data-drop]');
      if (!toggle && !drop) return;
      if (drop && event.type !== 'click') return;
      if (toggle && event.type !== 'change') return;
      errorBox.textContent = '';
      try {
        if (toggle) await call(`stock/documents/${encodeURIComponent(toggle.dataset.public)}`, { method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ public: toggle.checked }) });
        else await call(`stock/documents/${encodeURIComponent(drop.dataset.drop)}`, { method: 'DELETE' });
      } catch (error) {
        errorBox.textContent = error.message;
      }
      if (state.item) await showItem(state.item);
    };
    /** Laat de AI de PDF's lezen en zet de kenmerken als specificaties bij het artikel. */
    $('#d-doc-specs').onclick = async () => {
      const errorBox = $('#d-documents .err');
      const button = $('#d-doc-specs');
      errorBox.textContent = '';
      button.disabled = true;
      try {
        const result = await call(`stock/items/${encodeURIComponent(state.item.id)}/documents/specs`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' });
        context.toast(result.status === 'gevonden' ? `${result.features} kenmerken gelezen, ${result.added} nieuw bij de specificaties gezet` : 'Geen bruikbare kenmerken in de PDF gevonden');
        if (result.added > 0) await context.reload(state.item.id);
      } catch (error) {
        errorBox.textContent = error.message;
      } finally {
        button.disabled = false;
      }
    };
    $('#d-doc-table').addEventListener('change', act);
    $('#d-doc-table').addEventListener('click', act);
  }

  window.ArtikelenDocuments = { setup, showItem, showNew, leaveNew, uploadPending };
})();
