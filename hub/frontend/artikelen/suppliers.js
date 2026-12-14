// Leveranciers (module Artikelen): het tabblad Leveranciers (lijst, aanmaken, wijzigen, archiveren)
// en per artikel het blok Leveranciers (welke leverancier levert dit artikel, met artikelnummer van de
// leverancier, eigen inkoopprijs, bestellen per, productnaam en notitie voor de fabrikant, optionele inkoopverpakkingen, voorraadstatus en de volgorde: voorkeur, backup 1, backup 2). Praat met /api/suppliers en
// /api/stock/items/:id/suppliers (recht 'voorraad').
(function () {
  const context = { api: null, toast: null, esc: null, nl: null, eur: null };
  const STOCK_STATUSES = [['', 'Onbekend'], ['in_stock', 'Leverbaar'], ['out', 'Niet leverbaar']];
  const state = { suppliers: [], choices: [], editing: null, item: null, lines: [], loaded: false, contacts: [], rules: [], categories: [], vat: null };
  const TEXT_FIELDS = ['code', 'name', 'website', 'street', 'postalCode', 'city', 'country', 'pickupAddress', 'email', 'orderEmail', 'phone', 'language', 'chamberNo', 'vatNo', 'creditorNo', 'bank', 'iban', 'bic', 'currency', 'incoterm', 'customerNo', 'notes', 'discountNote'];
  const NUMBER_FIELDS = ['paymentDays', 'depositPct', 'minOrderAmount', 'productionDays', 'transportDays', 'francoAmount', 'defaultDiscountPct'];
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
        <td class="num"><button class="btn small" type="button" data-pricelist="${esc(supplier.id)}" title="Een prijslijst van deze leverancier uit Excel inlezen: inkoop en verkoop bijwerken"${supplier.archived ? ' disabled' : ''}>Prijslijst importeren</button> <button class="btn small" type="button" data-edit="${esc(supplier.id)}">Wijzigen</button></td></tr>`).join('')}</tbody>`
      : '<tbody><tr><td class="muted">Nog geen leveranciers.</td></tr></tbody>';
  }

  /**
   * Opent het importvenster voor de prijslijst van een leverancier; daarna wordt de lijst ververst.
   * @param {object} supplier De leverancier.
   * @returns {void}
   */
  function openPriceList(supplier) {
    window.AquatechPriceList.open({ supplier, api: context.api, toast: context.toast, onDone: () => load().catch((error) => context.toast(error.message, true)) });
  }

  /** Tekent de tabel met kortingsuitzonderingen in het formulier. */
  function renderRules() {
    const esc = context.esc;
    $('#sup-rules').innerHTML = state.rules.length ? `<thead><tr><th>Geldt voor</th><th>Categorie of artikelcode</th><th>Inkoopkorting (%)</th><th></th></tr></thead>
      <tbody>${state.rules.map((rule, index) => `<tr data-rule="${index}">
        <td><select data-field="kind" aria-label="Geldt voor"><option value="category" ${rule.kind === 'category' ? 'selected' : ''}>Categorie</option><option value="item" ${rule.kind === 'item' ? 'selected' : ''}>Artikel</option></select></td>
        <td>${rule.kind === 'category'
    ? `<select data-field="categoryId" aria-label="Categorie"><option value="">Kies een categorie…</option>${state.categories.map((category) => `<option value="${esc(category.id)}" ${rule.categoryId === category.id ? 'selected' : ''}>${esc(category.label)}</option>`).join('')}</select>`
    : `<input data-field="itemCode" maxlength="40" value="${esc(rule.itemCode)}" placeholder="Artikelcode" aria-label="Artikelcode">`}</td>
        <td><input data-field="discountPct" type="number" min="0" max="99.99" step="0.01" value="${esc(rule.discountPct)}" aria-label="Korting" inputmode="decimal"></td>
        <td class="num"><button class="btn small danger" type="button" data-rule-drop="${index}">Weghalen</button></td></tr>`).join('')}</tbody>`
      : '<tbody><tr><td class="muted">Geen uitzonderingen: de standaardkorting geldt voor alles.</td></tr></tbody>';
  }

  /** Neemt de ingevulde uitzonderingen uit de tabel over in de stand. */
  function readRules() {
    document.querySelectorAll('#sup-rules tr[data-rule]').forEach((row) => {
      const rule = state.rules[Number(row.dataset.rule)];
      for (const field of ['kind', 'categoryId', 'itemCode', 'discountPct']) {
        const input = row.querySelector(`[data-field=${field}]`);
        if (input) rule[field] = input.value;
      }
    });
  }

  /**
   * Haalt de categorieën (tweede niveau, met hun hoofdcategorie) en de uitzonderingen van een leverancier op.
   * @param {object|null} supplier De leverancier, of null voor een nieuwe.
   * @returns {Promise<void>}
   */
  async function loadRules(supplier) {
    if (!state.categories.length) {
      const result = await context.api('stock/categories');
      const names = new Map(result.categories.map((category) => [category.id, category.name]));
      state.categories = result.categories.filter((category) => category.parentId).map((category) => ({ id: category.id, label: `${names.get(category.parentId) || ''} > ${category.name}` }));
    }
    const rules = supplier ? (await context.api(`suppliers/${encodeURIComponent(supplier.id)}/discount-rules`)).items : [];
    state.rules = rules.map((rule) => (rule.itemId ? { kind: 'item', categoryId: '', itemCode: rule.itemCode, discountPct: rule.discountPct } : { kind: 'category', categoryId: rule.categoryId, itemCode: '', discountPct: rule.discountPct }));
    renderRules();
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
   * Koppelt het btw-nummer aan de controle bij VIES (shared/vat-check.js): knop Controleren, lege velden (naam, straat, postcode, plaats) vooraf invullen en tonen wat VIES anders noemt.
   * @param {HTMLFormElement} form Het leveranciersformulier.
   * @param {object|null} supplier De leverancier om te wijzigen (met de bewaarde uitslag), of null voor een nieuwe.
   * @returns {void}
   */
  function wireVatCheck(form, supplier) {
    if (!window.AquatechVatCheck) return;
    const saved = supplier && supplier.vatNo ? { status: supplier.vatStatus, checkedAt: supplier.vatCheckedAt } : null;
    if (state.vat) { state.vat.show(saved); return; }
    state.vat = window.AquatechVatCheck.attach({
      input: form.vatNo,
      lookup: (number) => context.api(`suppliers/vat-lookup?vatNumber=${encodeURIComponent(number)}`),
      fields: [{ key: 'name', label: 'Naam', input: form.name }, { key: 'street', label: 'Straat', input: form.street },
        { key: 'postalCode', label: 'Postcode', input: form.postalCode }, { key: 'city', label: 'Plaats', input: form.city }],
      status: saved,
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
    state.rules = [];
    renderRules();
    loadRules(supplier).catch((error) => context.toast(error.message, true));
    $('#sup-remove').hidden = !supplier || supplier.archived;
    $('#sup-restore').hidden = !supplier || !supplier.archived;
    wireVatCheck(form, supplier);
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
      readRules();
      const saved = state.editing ? await context.api(`suppliers/${encodeURIComponent(state.editing.id)}`, { method: 'PATCH', body }) : await context.api('suppliers', { method: 'POST', body });
      const rules = state.rules.filter((rule) => (rule.kind === 'category' ? rule.categoryId : rule.itemCode.trim()) && rule.discountPct !== '')
        .map((rule) => ({ ...(rule.kind === 'category' ? { categoryId: rule.categoryId } : { itemCode: rule.itemCode.trim() }), discountPct: Number(rule.discountPct) }));
      await context.api(`suppliers/${encodeURIComponent(saved.id)}/discount-rules`, { method: 'PUT', body: { rules } });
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
    $('#d-sup-table').innerHTML = state.lines.length ? `<thead><tr><th>Prioriteit</th><th>Leverancier</th><th>Artikelnummer leverancier</th><th class="num">Inkoopprijs (€)</th><th class="num">Levertijd (dagen)</th><th>Voorraad bij leverancier</th><th></th></tr></thead>
      ${state.lines.map((line, index) => `<tbody class="sup-block" data-line="${index}"><tr class="sup-main">
        <td class="nowrap" data-label="Prioriteit"><b>${esc(rankLabel(index))}</b>
          <button class="btn small" type="button" data-move="-1" data-index="${index}" ${index === 0 ? 'disabled' : ''} aria-label="Hogere prioriteit">▲</button>
          <button class="btn small" type="button" data-move="1" data-index="${index}" ${index === state.lines.length - 1 ? 'disabled' : ''} aria-label="Lagere prioriteit">▼</button>
          ${index > 0 ? `<button class="linkbtn" type="button" data-prefer="${index}">Maak voorkeur</button>` : ''}</td>
        <td class="wrap" data-label="Leverancier">${esc(line.supplierName)}${line.supplierArchived ? ' <span class="pill">Gearchiveerd</span>' : ''}</td>
        <td data-label="Artikelnummer leverancier"><input data-field="supplierSku" value="${esc(line.supplierSku)}" maxlength="80" aria-label="Artikelnummer van de leverancier"></td>
        <td class="num" data-label="Inkoopprijs (€)"><input data-field="costPrice" class="short" type="number" min="0" step="0.0001" inputmode="decimal" value="${line.costPrice == null ? '' : line.costPrice}" placeholder="van het artikel" aria-label="Inkoopprijs">${line.grossPrice == null ? '' : `<div class="xi-note">Bruto € ${esc(line.grossPrice)}${line.discountPct == null ? '' : `, korting ${esc(line.discountPct)}%`}${line.priceListAt ? `, ingelezen ${esc(String(line.priceListAt).slice(0, 10))}` : ''}</div>`}</td>
        <td class="num" data-label="Levertijd (dagen)"><input data-field="leadDays" class="short" inputmode="numeric" maxlength="9" pattern="[0-9]{1,3}(\s*[-\u2013]\s*[0-9]{1,3})?" title="Een aantal dagen, of een bereik zoals 50-60" value="${esc(leadText(line))}" placeholder="bijv. 50-60" aria-label="Levertijd van de leverancier in dagen, een getal of een bereik zoals 50-60"></td>
        <td data-label="Voorraad bij leverancier"><select data-field="stockStatus" aria-label="Voorraadstatus bij de leverancier">${STOCK_STATUSES.map(([value, label]) => `<option value="${value}" ${line.stockStatus === value ? 'selected' : ''}>${label}</option>`).join('')}</select></td>
        <td class="num"><button class="btn small danger" type="button" data-drop="${index}">Weghalen</button></td></tr>
        <tr class="sup-detail"><td colspan="7"><div class="sup-detail-grid">
          <label class="field full">Productnaam bij fabrikant (optioneel)<input data-field="supplierProductName" maxlength="200" value="${esc(line.supplierProductName || '')}" placeholder="De omschrijving die de fabrikant gebruikt"></label>
          <div class="field sup-pack-field"><label>Bestellen per (${esc(item.unit)})<input data-field="orderQty" class="short" type="number" min="0" step="any" inputmode="decimal" value="${line.orderQty}"></label>
            <span class="muted small">Er wordt besteld in veelvouden hiervan.</span>
            ${(line.packs || []).length ? `<table class="sup-packs"><thead><tr><th>Naam</th><th class="num">Stuks</th><th>Artikelnummer</th><th class="num">Prijs per verpakking (€)</th><th></th></tr></thead><tbody>${line.packs.map((pack, packIndex) => `<tr data-pack="${packIndex}">
              <td data-label="Naam"><input data-pack-field="name" maxlength="40" value="${esc(pack.name)}" placeholder="zak, doos" aria-label="Naam van de inkoopverpakking"></td>
              <td class="num" data-label="Stuks"><input data-pack-field="qty" class="short" type="number" min="2" step="1" inputmode="numeric" value="${esc(pack.qty)}" aria-label="Stuks in de verpakking"></td>
              <td data-label="Artikelnummer"><input data-pack-field="supplierSku" maxlength="80" value="${esc(pack.supplierSku)}" aria-label="Artikelnummer van de verpakking"></td>
              <td class="num" data-label="Prijs per verpakking (€)"><input data-pack-field="costPrice" class="short" type="number" min="0" step="0.0001" inputmode="decimal" value="${pack.costPrice == null ? '' : pack.costPrice}" aria-label="Prijs per verpakking"></td>
              <td class="num"><button class="btn small danger" type="button" data-pack-drop="${packIndex}" data-index="${index}">Weghalen</button></td></tr>`).join('')}</tbody></table>` : ''}
            <button class="btn small" type="button" data-pack-add="${index}">+ Inkoopverpakking</button></div>
          <label class="field full">Notitie voor fabrikant (optioneel)<textarea data-field="supplierNote" rows="2" maxlength="1000" placeholder="Komt op de inkooporder bij dit artikel">${esc(line.supplierNote || '')}</textarea></label>
        </div></td></tr></tbody>`).join('')}`
      : '<tbody><tr><td class="muted">Nog geen leverancier bij dit artikel.</td></tr></tbody>';
    const used = new Set(state.lines.map((line) => line.supplierId));
    const free = state.choices.filter((supplier) => !used.has(supplier.id));
    $('#sup-add-select').innerHTML = `<option value="">Kies een leverancier…</option>${free.map((supplier) => `<option value="${esc(supplier.id)}">${esc(supplier.name)}</option>`).join('')}`;
    $('#d-suppliers .row').hidden = archivedItem;
  }

  /**
   * Maakt de tekst voor het veld Levertijd: "50" of "50-60"; wat de gebruiker zojuist typte blijft staan.
   * @param {{ leadDays: *, leadDaysMin?: * }} line De leverancierregel.
   * @returns {string} De tekst voor het veld.
   */
  function leadText(line) {
    if (typeof line.leadDays === 'string') return line.leadDays;
    if (line.leadDays == null) return '';
    return line.leadDaysMin != null && line.leadDaysMin < line.leadDays ? `${line.leadDaysMin}-${line.leadDays}` : String(line.leadDays);
  }

  /** Neemt de ingevulde velden uit de tabel over in de regels (voor weghalen of toevoegen). */
  function readLines() {
    document.querySelectorAll('#d-sup-table tbody[data-line]').forEach((block) => {
      const line = state.lines[Number(block.dataset.line)];
      for (const field of ['supplierSku', 'costPrice', 'orderQty', 'leadDays', 'stockStatus', 'supplierProductName', 'supplierNote']) line[field] = block.querySelector(`[data-field=${field}]`).value;
      line.packs = [...block.querySelectorAll('tr[data-pack]')].map((row) => ({
        name: row.querySelector('[data-pack-field=name]').value, qty: row.querySelector('[data-pack-field=qty]').value,
        supplierSku: row.querySelector('[data-pack-field=supplierSku]').value, costPrice: row.querySelector('[data-pack-field=costPrice]').value,
      }));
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
      const body = { suppliers: state.lines.map((line, index) => ({ supplierId: line.supplierId, supplierSku: line.supplierSku, costPrice: line.costPrice, orderQty: line.orderQty, leadDays: line.leadDays, stockStatus: line.stockStatus, supplierProductName: line.supplierProductName || '', supplierNote: line.supplierNote || '', packs: (line.packs || []).map((pack) => ({ name: pack.name, qty: pack.qty === '' ? null : Number(pack.qty), supplierSku: pack.supplierSku, costPrice: pack.costPrice })), preferred: index === 0 })) };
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
    /**
     * Voegt een lege uitzondering toe.
     * @returns {void}
     */
    $('#sup-rule-add').onclick = () => { readRules(); state.rules.push({ kind: 'category', categoryId: '', itemCode: '', discountPct: '' }); renderRules(); };
    /**
     * Haalt een uitzondering weg (pas bewaard met Bewaren).
     * @param {MouseEvent} event de klik
     */
    $('#sup-rules').onclick = (event) => {
      const drop = event.target.closest('[data-rule-drop]');
      if (!drop) return;
      readRules();
      state.rules.splice(Number(drop.dataset.ruleDrop), 1);
      renderRules();
    };
    /**
     * Tekent de uitzondering opnieuw als het soort (categorie of artikel) wijzigt.
     * @param {Event} event de wijziging
     */
    $('#sup-rules').onchange = (event) => {
      if (event.target.dataset.field !== 'kind') return;
      readRules();
      renderRules();
    };
    /**
     * Voegt een lege contactpersoon toe.
     * @returns {void}
     */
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
      const packAdd = event.target.closest('[data-pack-add]');
      if (packAdd) {
        readLines();
        state.lines[Number(packAdd.dataset.packAdd)].packs.push({ name: '', qty: '', supplierSku: '', costPrice: '' });
        renderLines();
        return;
      }
      const packDrop = event.target.closest('[data-pack-drop]');
      if (packDrop) {
        readLines();
        state.lines[Number(packDrop.dataset.index)].packs.splice(Number(packDrop.dataset.packDrop), 1);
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
      state.lines.push({ supplierId: supplier.id, supplierName: supplier.name, supplierArchived: supplier.archived, supplierSku: '', costPrice: '', orderQty: 1, leadDays: '', stockStatus: '', supplierProductName: '', supplierNote: '', packs: [] });
      renderLines();
    };
  }

  window.ArtikelenSuppliers = { setup, load, showItem };
})();
