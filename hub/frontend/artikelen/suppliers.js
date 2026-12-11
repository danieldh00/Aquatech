// Leveranciers (module Artikelen): het tabblad Leveranciers (lijst, aanmaken, wijzigen, archiveren)
// en per artikel het blok Leveranciers (welke leverancier levert dit artikel, met artikelnummer van de
// leverancier, eigen inkoopprijs, bestelhoeveelheid, voorraadstatus en de volgorde: voorkeur, backup 1, backup 2). Praat met /api/suppliers en
// /api/stock/items/:id/suppliers (recht 'voorraad').
(function () {
  const context = { api: null, toast: null, esc: null, nl: null, eur: null };
  const STOCK_STATUSES = [['', 'Onbekend'], ['in_stock', 'Leverbaar'], ['out', 'Niet leverbaar']];
  const state = { suppliers: [], choices: [], editing: null, item: null, lines: [], loaded: false, contacts: [] };
  const TEXT_FIELDS = ['code', 'name', 'website', 'street', 'postalCode', 'city', 'country', 'pickupAddress', 'email', 'orderEmail', 'phone', 'language', 'chamberNo', 'vatNo', 'creditorNo', 'bank', 'iban', 'bic', 'currency', 'incoterm', 'customerNo', 'notes'];
  const NUMBER_FIELDS = ['paymentDays', 'depositPct', 'minOrderAmount', 'productionDays', 'transportDays', 'francoAmount'];
  const CONTACT_ROLES = [['verkoop', 'Verkoop'], ['administratie', 'Administratie'], ['logistiek', 'Logistiek'], ['overig', 'Overig']];

  /**
   * Zoekt het eerste element dat bij de selector past.
   * @param {string} selector CSS-selector
   * @param {ParentNode} scope waarbinnen gezocht wordt (standaard het document)
   * @returns {Element|null} het gevonden element
   */
  const $ = (selector, scope = document) => scope.querySelector(selector);

  /**
   * Laadt de leveranciers (met de gearchiveerde als dat is aangevinkt) en tekent de lijst.
   * @returns {Promise<void>}
   */
  async function load() {
    const result = await context.api(`suppliers${$('#sup-archived').checked ? '?archived=1' : ''}`);
    state.suppliers = result.items;
    renderList();
  }

  /** Tekent de tabel met leveranciers. */
  function renderList() {
    const esc = context.esc;
    $('#sup-table').innerHTML = state.suppliers.length ? `<thead><tr><th>Naam</th><th>Contact</th><th>E-mail</th><th>Telefoon</th><th class="num">Artikelen</th><th></th></tr></thead>
      <tbody>${state.suppliers.map((supplier) => `<tr class="${supplier.archived ? 'arch' : ''}">
        <td class="wrap">${esc(supplier.name)}${supplier.archived ? ' <span class="pill">Gearchiveerd</span>' : ''}</td><td>${esc(supplier.contactName)}</td>
        <td>${supplier.email ? `<a href="mailto:${esc(supplier.email)}">${esc(supplier.email)}</a>` : ''}</td><td>${esc(supplier.phone)}</td><td class="num">${supplier.itemCount}</td>
        <td class="num"><button class="btn small" type="button" data-pricelist="${esc(supplier.id)}" title="Een prijslijst van deze leverancier uit Excel inlezen"${supplier.archived ? ' disabled' : ''}>Prijslijst inlezen</button> <button class="btn small" type="button" data-edit="${esc(supplier.id)}">Wijzigen</button></td></tr>`).join('')}</tbody>`
      : '<tbody><tr><td class="muted">Nog geen leveranciers.</td></tr></tbody>';
  }

  /**
   * Opent het importvenster voor de prijslijst van een leverancier; daarna wordt de lijst ververst.
   * @param {object} supplier De leverancier.
   * @returns {void}
   */
  function openPriceList(supplier) {
    window.AquatechExcelImport.open({
      title: `Prijslijst van ${supplier.name} inlezen`, subject: 'De prijzen', keyLabel: 'Artikel', templateName: 'prijslijst-leverancier-voorbeeld.xlsx', api: context.api,
      intro: 'Artikelen worden herkend op het artikelnummer van de leverancier, anders op EAN, anders op je eigen artikelcode. Artikelen die je niet hebt worden overgeslagen. Bij de voorkeursleverancier wordt het ook de inkoopprijs van het artikel, waarna de verkoopprijs via de prijsfactor volgt; een backup-leverancier verandert de prijs van het artikel niet.',
      fieldsPath: 'stock/price-lists/fields', importPath: `stock/price-lists/${encodeURIComponent(supplier.id)}`,
      cards: [['nieuw', 'Nieuwe koppeling'], ['wijzigt', 'Wijzigt'], ['ongewijzigd', 'Ongewijzigd'], ['onbekend', 'Niet gevonden'], ['fout', 'Met fouten']],
      onDone: () => load().catch((error) => context.toast(error.message, true)),
    });
  }

  /** Tekent de tabel met contactpersonen in het formulier. */
  function renderContacts() {
    const esc = context.esc;
    $('#sup-contacts').innerHTML = state.contacts.length ? `<thead><tr><th>Naam</th><th>Functie</th><th>E-mail</th><th>Direct nummer</th><th>Mobiel</th><th></th></tr></thead>
      <tbody>${state.contacts.map((contact, index) => `<tr data-contact="${index}">
        <td><input data-field="name" maxlength="120" value="${esc(contact.name)}" aria-label="Naam"></td>
        <td><select data-field="role" aria-label="Functie">${CONTACT_ROLES.map(([value, label]) => `<option value="${value}" ${contact.role === value ? 'selected' : ''}>${label}</option>`).join('')}</select></td>
        <td><input data-field="email" type="email" maxlength="200" value="${esc(contact.email)}" aria-label="E-mail"></td>
        <td><input data-field="phone" maxlength="40" value="${esc(contact.phone)}" aria-label="Direct nummer"></td>
        <td><input data-field="mobile" maxlength="40" value="${esc(contact.mobile)}" aria-label="Mobiel"></td>
        <td class="num"><button class="btn small danger" type="button" data-contact-drop="${index}">Weghalen</button></td></tr>`).join('')}</tbody>`
      : '<tbody><tr><td class="muted">Nog geen contactpersonen.</td></tr></tbody>';
  }

  /** Neemt de ingevulde contactpersonen uit de tabel over in de stand. */
  function readContacts() {
    document.querySelectorAll('#sup-contacts tr[data-contact]').forEach((row) => {
      const contact = state.contacts[Number(row.dataset.contact)];
      for (const field of ['name', 'role', 'email', 'phone', 'mobile']) contact[field] = row.querySelector(`[data-field=${field}]`).value;
    });
  }

  /**
   * Opent het formulier voor een nieuwe of bestaande leverancier.
   * @param {object|null} supplier De leverancier om te wijzigen, of null voor een nieuwe.
   */
  function openForm(supplier) {
    const form = $('#supplier-form');
    state.editing = supplier;
    form.reset();
    $('h3', form).textContent = supplier ? `Leverancier ${supplier.name}` : 'Nieuwe leverancier';
    const blank = { country: 'Nederland', currency: 'EUR', language: 'nl' };
    for (const field of TEXT_FIELDS) form[field].value = supplier ? supplier[field] : (blank[field] || '');
    for (const field of NUMBER_FIELDS) form[field].value = supplier && supplier[field] !== null ? supplier[field] : '';
    form.prepayment.value = supplier && supplier.prepayment ? '1' : '';
    state.contacts = supplier ? supplier.contacts.map((contact) => ({ ...contact })) : [];
    renderContacts();
    $('#sup-remove').hidden = !supplier || supplier.archived;
    $('#sup-restore').hidden = !supplier || !supplier.archived;
    $('.err', form).textContent = '';
    form.hidden = false;
    form.name.focus();
  }

  /**
   * Bewaart de leverancier uit het formulier.
   * @param {SubmitEvent} event het verzenden
   * @returns {Promise<void>}
   */
  async function submitForm(event) {
    event.preventDefault();
    const form = event.target;
    const errorBox = $('.err', form);
    errorBox.textContent = '';
    readContacts();
    const body = { prepayment: form.prepayment.value === '1', contacts: state.contacts };
    for (const field of TEXT_FIELDS) body[field] = form[field].value;
    for (const field of NUMBER_FIELDS) body[field] = form[field].value === '' ? null : Number(form[field].value);
    try {
      if (state.editing) await context.api(`suppliers/${encodeURIComponent(state.editing.id)}`, { method: 'PATCH', body });
      else await context.api('suppliers', { method: 'POST', body });
      form.hidden = true;
      await load();
      context.toast('Leverancier bewaard');
    } catch (error) {
      errorBox.textContent = error.message;
    }
  }

  /**
   * Verwijdert (of archiveert) of zet de leverancier uit het formulier terug.
   * @param {boolean} restore true om een gearchiveerde leverancier terug te zetten
   * @returns {Promise<void>}
   */
  async function removeOrRestore(restore) {
    const errorBox = $('#supplier-form .err');
    errorBox.textContent = '';
    try {
      const id = encodeURIComponent(state.editing.id);
      if (restore) await context.api(`suppliers/${id}`, { method: 'PATCH', body: { archived: false } });
      else {
        const result = await context.api(`suppliers/${id}`, { method: 'DELETE' });
        context.toast(result.archived ? 'Leverancier gearchiveerd (hij levert nog artikelen)' : 'Leverancier verwijderd');
      }
      $('#supplier-form').hidden = true;
      await load();
    } catch (error) {
      errorBox.textContent = error.message;
    }
  }

  // ---------- Per artikel ----------

  /**
   * Zet Bewaren en de keuzelijst uit zolang de leveranciers van het artikel nog laden.
   * @param {boolean} busy true tijdens het laden
   */
  function setBusy(busy) {
    $('#d-suppliers button[data-save]').disabled = busy;
    $('#sup-add-select').disabled = busy;
  }

  /**
   * Toont het blok Leveranciers bij een artikel (niet bij een artikelgroep met subartikelen).
   * @param {object} item Het artikel.
   * @returns {Promise<void>}
   */
  async function showItem(item) {
    const section = $('#d-suppliers');
    state.item = item;
    state.lines = [];
    state.loaded = false;
    $('#d-sup-table').innerHTML = '';
    $('#d-sup-delivers').checked = Boolean(item.supplierDelivers);
    $('#d-sup-delivers').disabled = Boolean(item.archived);
    setBusy(true);
    section.hidden = Boolean(item.isGroup);
    $('.err', section).textContent = '';
    if (item.isGroup) return;
    const [lines, suppliers] = await Promise.all([context.api(`stock/items/${encodeURIComponent(item.id)}/suppliers`), context.api('suppliers')]);
    if (!state.item || state.item.id !== item.id) return;
    state.choices = suppliers.items;
    state.lines = lines.items;
    state.loaded = true;
    setBusy(false);
    renderLines();
  }

  /**
   * De naam van een plek in de prioriteit.
   * @param {number} index Plek in de lijst (0 = voorkeur).
   * @returns {string} Voorkeur, Backup 1, Backup 2, ...
   */
  const rankLabel = (index) => (index === 0 ? 'Voorkeur' : `Backup ${index}`);

  /** Toont boven de tabel wie het bestelvoorstel nu kiest als de voorkeur niet leverbaar is (of dat niemand leverbaar is). */
  function renderBackupNotice() {
    const { esc } = context;
    const notice = $('#d-sup-notice');
    const [preferred] = state.lines;
    if (!preferred || preferred.stockStatus !== 'out') { notice.hidden = true; return; }
    const backupIndex = state.lines.findIndex((line, index) => index > 0 && line.stockStatus !== 'out' && !line.supplierArchived);
    notice.hidden = false;
    notice.innerHTML = backupIndex < 0
      ? `<b>${esc(preferred.supplierName)}</b> (voorkeur) is niet leverbaar en er is geen leverbare backup. Het bestelvoorstel blijft bij de voorkeur bestellen.`
      : `<b>${esc(preferred.supplierName)}</b> (voorkeur) is niet leverbaar. Het bestelvoorstel bestelt nu bij <b>${esc(state.lines[backupIndex].supplierName)}</b> (${esc(rankLabel(backupIndex))}).`;
  }

  /** Tekent de leveranciersregels van het artikel en de keuzelijst om er een bij te zetten. */
  function renderLines() {
    const { esc } = context;
    const item = state.item;
    const archivedItem = Boolean(item && item.archived);
    renderBackupNotice();
    $('#d-sup-table').innerHTML = state.lines.length ? `<thead><tr><th>Prioriteit</th><th>Leverancier</th><th>Artikelnummer leverancier</th><th class="num">Inkoopprijs (€)</th><th class="num">Bestelhoeveelheid (${esc(item.unit)})</th><th class="num">Levertijd (dagen)</th><th>Voorraad bij leverancier</th><th></th></tr></thead>
      <tbody>${state.lines.map((line, index) => `<tr data-line="${index}">
        <td class="nowrap"><b>${esc(rankLabel(index))}</b>
          <button class="btn small" type="button" data-move="-1" data-index="${index}" ${index === 0 ? 'disabled' : ''} aria-label="Hogere prioriteit">▲</button>
          <button class="btn small" type="button" data-move="1" data-index="${index}" ${index === state.lines.length - 1 ? 'disabled' : ''} aria-label="Lagere prioriteit">▼</button>
          ${index > 0 ? `<button class="linkbtn" type="button" data-prefer="${index}">Maak voorkeur</button>` : ''}</td>
        <td class="wrap">${esc(line.supplierName)}${line.supplierArchived ? ' <span class="pill">Gearchiveerd</span>' : ''}</td>
        <td><input data-field="supplierSku" value="${esc(line.supplierSku)}" maxlength="80" aria-label="Artikelnummer van de leverancier"></td>
        <td class="num"><input data-field="costPrice" type="number" min="0" step="0.0001" inputmode="decimal" value="${line.costPrice == null ? '' : line.costPrice}" placeholder="van het artikel" aria-label="Inkoopprijs"></td>
        <td class="num"><input data-field="orderQty" type="number" min="0" step="any" inputmode="decimal" value="${line.orderQty}" aria-label="Bestelhoeveelheid"></td>
        <td class="num"><input data-field="leadDays" type="number" min="0" max="365" step="1" inputmode="numeric" value="${line.leadDays == null ? '' : line.leadDays}" placeholder="onbekend" aria-label="Levertijd van de leverancier in dagen"></td>
        <td><select data-field="stockStatus" aria-label="Voorraadstatus bij de leverancier">${STOCK_STATUSES.map(([value, label]) => `<option value="${value}" ${line.stockStatus === value ? 'selected' : ''}>${label}</option>`).join('')}</select></td>
        <td class="num"><button class="btn small danger" type="button" data-drop="${index}">Weghalen</button></td></tr>`).join('')}</tbody>`
      : '<tbody><tr><td class="muted">Nog geen leverancier bij dit artikel.</td></tr></tbody>';
    const used = new Set(state.lines.map((line) => line.supplierId));
    const free = state.choices.filter((supplier) => !used.has(supplier.id));
    $('#sup-add-select').innerHTML = `<option value="">Kies een leverancier…</option>${free.map((supplier) => `<option value="${esc(supplier.id)}">${esc(supplier.name)}</option>`).join('')}`;
    $('#d-suppliers .row').hidden = archivedItem;
  }

  /** Neemt de ingevulde velden uit de tabel over in de regels (voor weghalen of toevoegen). */
  function readLines() {
    document.querySelectorAll('#d-sup-table tr[data-line]').forEach((row) => {
      const line = state.lines[Number(row.dataset.line)];
      line.supplierSku = row.querySelector('[data-field=supplierSku]').value;
      line.costPrice = row.querySelector('[data-field=costPrice]').value;
      line.orderQty = row.querySelector('[data-field=orderQty]').value;
      line.leadDays = row.querySelector('[data-field=leadDays]').value;
      line.stockStatus = row.querySelector('[data-field=stockStatus]').value;
    });
  }

  /**
   * Bewaart de leveranciers van het artikel.
   * @returns {Promise<void>}
   */
  async function saveLines() {
    if (!state.loaded) return;
    const errorBox = $('#d-suppliers .err');
    errorBox.textContent = '';
    readLines();
    try {
      const body = { suppliers: state.lines.map((line, index) => ({ supplierId: line.supplierId, supplierSku: line.supplierSku, costPrice: line.costPrice, orderQty: line.orderQty, leadDays: line.leadDays, stockStatus: line.stockStatus, preferred: index === 0 })) };
      const result = await context.api(`stock/items/${encodeURIComponent(state.item.id)}/suppliers`, { method: 'PUT', body });
      state.lines = result.items;
      renderLines();
      context.toast('Leveranciers bewaard');
    } catch (error) {
      errorBox.textContent = error.message;
    }
  }

  /**
   * Koppelt de knoppen en formulieren.
   * @param {{ api: Function, toast: Function, esc: Function, nl: Function, eur: Function }} options Hulpfuncties van de pagina.
   */
  function setup(options) {
    Object.assign(context, options);
    /** Opent het formulier voor een nieuwe leverancier. */
    $('#b-sup-new').onclick = () => { openForm(null); };
    /** Laadt de lijst opnieuw met of zonder gearchiveerde leveranciers. */
    $('#sup-archived').onchange = () => { load().catch((error) => context.toast(error.message, true)); };
    $('#supplier-form').onsubmit = submitForm;
    /** Voegt een lege contactpersoon toe. */
    $('#sup-contact-add').onclick = () => { readContacts(); state.contacts.push({ name: '', role: 'verkoop', email: '', phone: '', mobile: '' }); renderContacts(); };
    /**
     * Haalt een contactpersoon weg (pas bewaard met Bewaren).
     * @param {MouseEvent} event de klik
     */
    $('#sup-contacts').onclick = (event) => {
      const button = event.target.closest('[data-contact-drop]');
      if (!button) return;
      readContacts();
      state.contacts.splice(Number(button.dataset.contactDrop), 1);
      renderContacts();
    };
    /** Sluit het formulier. */
    $('#supplier-form [data-cancel]').onclick = () => { $('#supplier-form').hidden = true; };
    /** Verwijdert of archiveert de leverancier. */
    $('#sup-remove').onclick = () => { removeOrRestore(false); };
    /** Zet de leverancier terug uit het archief. */
    $('#sup-restore').onclick = () => { removeOrRestore(true); };
    /**
     * Opent het formulier van de leverancier waarop is geklikt.
     * @param {MouseEvent} event de klik
     */
    $('#sup-table').onclick = (event) => {
      const priceListButton = event.target.closest('[data-pricelist]');
      if (priceListButton) {
        const supplier = state.suppliers.find((candidate) => candidate.id === priceListButton.dataset.pricelist);
        if (supplier) openPriceList(supplier);
        return;
      }
      const button = event.target.closest('[data-edit]');
      if (button) openForm(state.suppliers.find((supplier) => supplier.id === button.dataset.edit) || null);
    };
    /** Bewaart de leveranciers van het artikel. */
    $('#d-suppliers button[data-save]').onclick = () => { saveLines(); };
    /**
     * Zet "Laten leveren door leverancier" meteen aan of uit.
     * @returns {Promise<void>}
     */
    $('#d-sup-delivers').onchange = async () => {
      const box = $('#d-sup-delivers');
      try {
        state.item = await context.api(`stock/items/${encodeURIComponent(state.item.id)}/supplier-delivers`, { method: 'PUT', body: { on: box.checked } });
        context.toast(box.checked ? 'Klantorders met dit artikel zetten een bestelling voor de leverancier klaar' : 'Laten leveren door leverancier uitgezet');
      } catch (error) { box.checked = !box.checked; context.toast(error.message, true); }
    };
    /**
     * Ververst de melding als de voorraadstatus van een leverancier wijzigt.
     * @param {Event} event de wijziging
     */
    $('#d-sup-table').onchange = (event) => {
      if (!event.target.matches('[data-field=stockStatus]')) return;
      readLines();
      renderBackupNotice();
    };
    /**
     * Haalt een regel weg (pas bewaard met Bewaren).
     * @param {MouseEvent} event de klik
     */
    $('#d-sup-table').onclick = (event) => {
      const preferButton = event.target.closest('[data-prefer]');
      if (preferButton) {
        readLines();
        state.lines.unshift(state.lines.splice(Number(preferButton.dataset.prefer), 1)[0]);
        renderLines();
        return;
      }
      const moveButton = event.target.closest('[data-move]');
      if (moveButton) {
        readLines();
        const from = Number(moveButton.dataset.index);
        const to = from + Number(moveButton.dataset.move);
        if (to >= 0 && to < state.lines.length) state.lines.splice(to, 0, state.lines.splice(from, 1)[0]);
        renderLines();
        return;
      }
      const button = event.target.closest('[data-drop]');
      if (!button) return;
      readLines();
      state.lines.splice(Number(button.dataset.drop), 1);
      renderLines();
    };
    /** Zet de gekozen leverancier als nieuwe regel bij het artikel (pas bewaard met Bewaren). */
    $('#sup-add-select').onchange = () => {
      const id = $('#sup-add-select').value;
      const supplier = state.choices.find((candidate) => candidate.id === id);
      if (!supplier) return;
      readLines();
      state.lines.push({ supplierId: supplier.id, supplierName: supplier.name, supplierArchived: supplier.archived, supplierSku: '', costPrice: '', orderQty: 1, leadDays: '', stockStatus: '' });
      renderLines();
    };
  }

  window.ArtikelenSuppliers = { setup, load, showItem };
})();
