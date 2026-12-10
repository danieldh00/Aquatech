// Klanten: de klantenlijst (zoeken, filter, pagina's, Excel), een nieuwe klant aanmaken en de klantkaart met
// gegevens, zakelijke instellingen, toegang (uitnodiging) en de offertes, werkorders en facturen van de klant.
// Gegevens uit /api/customers; alleen voor medewerkers met het recht klanten. Indeling: shared/layout.css.
(function () {
  /**
   * Zoekt het eerste element bij een CSS-selector.
   * @param {string} selector CSS-selector.
   * @param {ParentNode} [root] Waarbinnen gezocht wordt (standaard de pagina).
   * @returns {Element|null} Het element.
   */
  const $ = (selector, root = document) => root.querySelector(selector);
  /**
   * Maakt tekst veilig voor HTML.
   * @param {*} value De tekst (null/undefined = leeg).
   * @returns {string} De tekst met &, <, >, " en ' als entiteit.
   */
  const esc = (value) => String(value == null ? '' : value).replace(/[&<>"']/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[character]));
  /**
   * Bedrag in euro's.
   * @param {*} value Het bedrag.
   * @returns {string} Bijv. "€ 1.234,50".
   */
  const eur = (value) => (Number(value) || 0).toLocaleString('nl-NL', { style: 'currency', currency: 'EUR' });
  /**
   * Datum kort in het Nederlands.
   * @param {string} iso Datum (JJJJ-MM-DD) of tijdstip.
   * @returns {string} Bijv. "22-10-2026" (leeg zonder datum).
   */
  const shortDate = (iso) => (iso ? new Date(iso.length === 10 ? `${iso}T12:00:00` : iso).toLocaleDateString('nl-NL') : '');

  const PAGE_SIZE = 50;
  const QUOTE_STATUS = { concept: 'Concept', verzonden: 'Verzonden', akkoord: 'Akkoord', afgewezen: 'Afgewezen', verlopen: 'Verlopen', omgezet: 'Omgezet' };
  const WORK_ORDER_STATUS = { open: 'Open', gepland: 'Gepland', bezig: 'Bezig', gereed: 'Gereed', geannuleerd: 'Geannuleerd' };
  const INVOICE_STATUS = { concept: 'Concept', definitief: 'Definitief', betaald: 'Betaald' };

  const state = { items: [], total: 0, offset: 0, search: '', group: '', archive: '', selected: new Map(), mayDelete: false, customer: null, detail: null };
  const BULK_MAX = 100;
  // Telt elke lijstopvraging; een antwoord dat na een nieuwere vraag terugkomt wordt genegeerd.
  let listVersion = 0;
  let searchTimer = null;

  /**
   * Toont een melding onderin beeld (3,5 s).
   * @param {string} message De melding.
   * @param {boolean} [isError] true = foutmelding.
   */
  function toast(message, isError = false) {
    const element = $('#toast');
    element.textContent = message;
    element.className = `toast show${isError ? ' err' : ''}`;
    clearTimeout(toast.timer);
    toast.timer = setTimeout(() => { element.className = 'toast'; }, 3500);
  }

  /**
   * Doet een verzoek aan de API (relatief vanaf klanten/).
   * @param {string} path Pad onder api/.
   * @param {{ method?: string, body?: object }} [options] Methode en JSON-body.
   * @returns {Promise<object>} Het antwoord (fout = Error met de melding van de server en eventueel het veld).
   */
  async function api(path, { method = 'GET', body } = {}) {
    const response = await fetch(`../api/${path}`, {
      method, cache: 'no-store',
      headers: body === undefined ? {} : { 'Content-Type': 'application/json' },
      body: body === undefined ? undefined : JSON.stringify(body),
    });
    const out = await response.json().catch(() => ({}));
    if (!response.ok) throw Object.assign(new Error(out.message || window.AquatechCommon.statusMessage(response.status)), { field: out.field || null });
    return out;
  }

  /**
   * Toont één van de drie weergaves.
   * @param {'list'|'new'|'detail'} view De weergave.
   * @returns {void}
   */
  function show(view) {
    $('#list-view').hidden = view !== 'list';
    $('#new-view').hidden = view !== 'new';
    $('#detail-view').hidden = view !== 'detail';
  }

  /**
   * Gaat naar een andere weergave zonder de pagina te herladen.
   * @param {string} query Zoekparameters, bijv. "id=…" of "nieuw" (leeg = lijst).
   * @returns {void}
   */
  function navigate(query) {
    history.pushState(null, '', query ? `?${query}` : './');
    route();
  }

  // ---------- Lijst ----------
  /**
   * De pillen bij een klant: groep, groothandel, open aanvraag en of er een inlog is.
   * @param {object} customer De klant.
   * @returns {string} HTML met de pillen.
   */
  function pillsOf(customer) {
    return [
      customer.customerGroup === 'zakelijk' ? '<span class="pill zakelijk">Zakelijk</span>' : '<span class="pill">Particulier</span>',
      customer.wholesale ? '<span class="pill groothandel">Groothandel</span>' : '',
      customer.businessRequest === 'aangevraagd' ? '<span class="pill aanvraag">Aanvraag zakelijk</span>' : '',
      customer.hasLogin ? '<span class="pill inlog">Inlog</span>' : '',
      customer.disabled ? '<span class="pill">Uitgeschakeld</span>' : '',
      customer.archivedAt ? '<span class="pill">Gearchiveerd</span>' : '',
    ].filter(Boolean).join(' ');
  }

  /**
   * Haalt een pagina klanten op met het huidige zoekwoord en filter en tekent de tabel.
   * @returns {Promise<void>}
   */
  async function loadList() {
    const version = ++listVersion;
    const query = new URLSearchParams({ limit: String(PAGE_SIZE), offset: String(state.offset) });
    if (state.search) query.set('q', state.search);
    if (state.group) query.set('group', state.group);
    if (state.archive) query.set('archief', state.archive);
    try {
      const out = await api(`customers?${query}`);
      if (version !== listVersion) return;
      state.items = out.items;
      state.total = out.total;
      renderList();
    } catch (error) {
      if (version !== listVersion) return;
      $('#k-table').innerHTML = `<tbody><tr><td class="empty">Kan de klanten niet laden (${esc(error.message)}).</td></tr></tbody>`;
    }
  }

  /** Tekent de tabel met klanten en de knoppen onder de tabel. */
  function renderList() {
    const rows = state.items.map((customer) => `<tr class="row-link${customer.disabled || customer.archivedAt ? ' off' : ''}" data-id="${esc(customer.id)}">
      <td class="pick"><input type="checkbox" data-pick="${esc(customer.id)}" aria-label="Selecteer ${esc(customer.displayName)}"${state.selected.has(customer.id) ? ' checked' : ''}></td>
      <td><a href="?id=${encodeURIComponent(customer.id)}"><b>${esc(customer.displayName)}</b></a></td>
      <td class="wrap">${esc(customer.companyName || '')}</td>
      <td class="wrap">${esc((customer.address || '').replace(/\n/g, ', '))}</td>
      <td>${esc(customer.email)}</td>
      <td>${esc(customer.phone)}</td>
      <td>${pillsOf(customer)}</td>
    </tr>`).join('');
    const empty = state.search || state.group ? 'Geen klanten gevonden met dit zoekwoord of filter.' : 'Nog geen klanten. Maak de eerste aan met Nieuwe klant.';
    $('#k-table').innerHTML = `<thead><tr><th class="pick"><input type="checkbox" id="k-pick-all" aria-label="Selecteer alle klanten op deze pagina"${state.items.length && state.items.every((customer) => state.selected.has(customer.id)) ? ' checked' : ''}></th><th>Naam</th><th>Bedrijf</th><th>Adres</th><th>E-mail</th><th>Telefoon</th><th>Groep</th></tr></thead>
      <tbody>${rows || `<tr><td class="empty" colspan="7">${empty}</td></tr>`}</tbody>`;
    const from = state.total ? state.offset + 1 : 0;
    const to = Math.min(state.total, state.offset + state.items.length);
    $('#k-count').textContent = `${from}–${to} van ${state.total} klanten`;
    $('#k-prev').disabled = state.offset <= 0;
    $('#k-next').disabled = state.offset + PAGE_SIZE >= state.total;
    renderBulk();
  }

  /** Toont of verbergt de actiebalk voor de aangevinkte klanten en past de knoppen aan de weergave (actief of archief) aan. */
  function renderBulk() {
    const count = state.selected.size;
    $('#k-bulk').hidden = !count;
    $('#k-bulk-count').textContent = `${count} ${count === 1 ? 'klant' : 'klanten'} geselecteerd`;
    const inArchive = state.archive === 'alleen';
    $('#k-archive').hidden = inArchive;
    $('#k-restore').hidden = state.archive === '';
    $('#k-delete').hidden = !state.mayDelete;
    if (!count) $('#k-delete-form').hidden = true;
  }

  /**
   * Toont het resultaat van een bulkactie, met per overgeslagen klant de reden.
   * @param {string} summary Samenvatting.
   * @param {{ name: string, reason: string }[]} blocked De overgeslagen klanten.
   * @param {boolean} offerArchive True = noem archiveren als alternatief voor wat niet verwijderd kon worden.
   * @returns {void}
   */
  function showBulkResult(summary, blocked, offerArchive) {
    const box = $('#k-bulk-result');
    box.hidden = false;
    box.innerHTML = `${esc(summary)}${blocked.length ? `<ul>${blocked.map((item) => `<li><b>${esc(item.name || 'Onbekende klant')}</b>: ${esc(item.reason)}</li>`).join('')}</ul>${offerArchive ? '<p class="muted small">Klanten met stukken blijven bewaard (bewaarplicht). Gebruik Archiveren om ze uit de lijst te halen.</p>' : ''}` : ''}`;
  }

  /**
   * Voert een bulkactie uit op de aangevinkte klanten en ververst de lijst.
   * @param {'archiveren'|'terughalen'|'verwijderen'} action De actie.
   * @param {object} [extra] Extra velden (wachtwoord en code bij verwijderen).
   * @returns {Promise<object>} Het antwoord van de server.
   */
  async function runBulk(action, extra = {}) {
    const names = new Map(state.selected);
    const out = await api('customers/bulk', { method: 'POST', body: { action, ids: [...state.selected.keys()], ...extra } });
    const verb = { archiveren: 'gearchiveerd', terughalen: 'teruggehaald', verwijderen: 'verwijderd' }[action];
    state.selected.clear();
    showBulkResult(`${out.done} ${out.done === 1 ? 'klant' : 'klanten'} ${verb}${out.blocked.length ? `, ${out.blocked.length} overgeslagen:` : '.'}`, out.blocked.map((item) => ({ name: item.name || names.get(item.id) || '', reason: item.reason })), action === 'verwijderen');
    await loadList();
    return out;
  }

  /**
   * Exporteert alle klanten met het huidige zoekwoord en filter naar Excel.
   * @returns {Promise<void>}
   */
  async function exportExcel() {
    const button = $('#k-export');
    button.disabled = true;
    try {
      const customers = [];
      for (let offset = 0; ; offset += 200) {
        const query = new URLSearchParams({ limit: '200', offset: String(offset) });
        if (state.search) query.set('q', state.search);
        if (state.group) query.set('group', state.group);
        const out = await api(`customers?${query}`);
        customers.push(...out.items);
        if (!out.items.length || customers.length >= out.total) break;
      }
      const ExcelJS = window.ExcelJS || (window.AquatechCommon && await window.AquatechCommon.excel());
      if (!ExcelJS) throw new Error('Excel-export niet beschikbaar.');
      const workbook = new ExcelJS.Workbook();
      const sheet = workbook.addWorksheet('Klanten');
      sheet.columns = [
        { header: 'Naam', key: 'displayName', width: 28 }, { header: 'Bedrijf', key: 'companyName', width: 28 }, { header: 'KvK', key: 'kvkNumber', width: 12 },
        { header: 'Btw-nummer', key: 'vatNumber', width: 18 }, { header: 'Adres', key: 'address', width: 40 }, { header: 'E-mail', key: 'email', width: 30 },
        { header: 'Telefoon', key: 'phone', width: 16 }, { header: 'Groep', key: 'group', width: 14 }, { header: 'Groothandelskorting %', key: 'discount', width: 20 }, { header: 'Inlog', key: 'login', width: 8 },
      ];
      for (const customer of customers) {
        sheet.addRow({ displayName: customer.displayName, companyName: customer.companyName, kvkNumber: customer.kvkNumber, vatNumber: customer.vatNumber,
          address: (customer.address || '').replace(/\n/g, ', '), email: customer.email, phone: customer.phone,
          group: customer.wholesale ? 'Groothandel' : customer.customerGroup === 'zakelijk' ? 'Zakelijk' : 'Particulier', discount: customer.wholesale ? customer.wholesaleDiscount : '', login: customer.hasLogin ? 'ja' : 'nee' });
      }
      sheet.getRow(1).font = { bold: true };
      sheet.views = [{ state: 'frozen', ySplit: 1 }];
      const buffer = await workbook.xlsx.writeBuffer();
      const link = document.createElement('a');
      link.href = URL.createObjectURL(new Blob([buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }));
      link.download = 'klanten.xlsx';
      link.click();
      setTimeout(() => URL.revokeObjectURL(link.href), 10000);
    } catch (error) {
      toast(error.message, true);
    } finally {
      button.disabled = false;
    }
  }

  // ---------- Nieuwe klant ----------
  /**
   * Toont of verbergt de bedrijfsvelden in het formulier, naar de gekozen soort klant.
   * @param {HTMLFormElement} form Het formulier.
   * @returns {void}
   */
  function syncBusinessFields(form) {
    const business = form.customerGroup.value === 'zakelijk';
    form.querySelectorAll('[data-business]').forEach((field) => { field.hidden = !business; });
  }

  /**
   * Zet het adresveld op vrij typen bij een btw-nummer uit een ander land dan Nederland (het adres ligt dan buiten PDOK); de server controleert het nummer bij VIES.
   * @param {HTMLTextAreaElement} addressField Het adresveld.
   * @param {string} vatNumber Het ingevulde btw-nummer.
   * @returns {void}
   */
  function syncManualAddress(addressField, vatNumber) {
    const number = String(vatNumber || '').replace(/[\s.\-]/g, '').toUpperCase();
    if (/^[A-Z]{2}/.test(number) && !number.startsWith('NL')) addressField.dataset.addressManual = '1';
    else delete addressField.dataset.addressManual;
  }

  /**
   * Controleert een ingevuld btw-nummer bij VIES (zodra het veld verlaten wordt) en vult een leeg bedrijfsnaamveld met de naam die VIES kent.
   * Een al ingevulde bedrijfsnaam blijft staan: wijkt VIES af, dan staat de naam in de hulptekst.
   * @param {HTMLFormElement} form Het formulier met de velden vatNumber en companyName.
   * @returns {void}
   */
  function wireVatLookup(form) {
    const input = form.vatNumber;
    if (!input || input.dataset.vatWatched) return;
    input.dataset.vatWatched = '1';
    const hint = document.createElement('span');
    hint.className = 'hint';
    hint.setAttribute('aria-live', 'polite');
    input.after(hint);
    input.addEventListener('change', async () => {
      hint.textContent = '';
      const number = input.value.replace(/[\s.\-]/g, '');
      if (!number) return;
      try {
        const out = await api(`customers/vat-lookup?vatNumber=${encodeURIComponent(number)}`);
        if (out.status === 'ongeldig') { hint.textContent = 'VIES kent dit btw-nummer niet.'; return; }
        if (out.status !== 'geldig') { hint.textContent = 'VIES is nu niet bereikbaar: het btw-nummer is niet gecontroleerd.'; return; }
        const name = out.name.slice(0, form.companyName.maxLength);
        if (!name) hint.textContent = 'Btw-nummer geldig bij VIES.';
        else if (!form.companyName.value.trim()) { form.companyName.value = name; hint.textContent = 'Btw-nummer geldig. Bedrijfsnaam ingevuld uit VIES.'; }
        else if (form.companyName.value.trim().toLowerCase() === name.toLowerCase()) hint.textContent = 'Btw-nummer geldig bij VIES.';
        else {
          hint.textContent = `Btw-nummer geldig. VIES noemt dit bedrijf: ${name}. `;
          const adopt = document.createElement('button');
          adopt.type = 'button';
          adopt.className = 'btn small';
          adopt.textContent = 'Voorgestelde bedrijfsnaam gebruiken';
          adopt.addEventListener('click', () => { form.companyName.value = name; hint.textContent = 'Bedrijfsnaam overgenomen uit VIES.'; });
          hint.append(adopt);
        }
      } catch (error) {
        hint.textContent = error.message;
      }
    });
  }

  /** Maakt het formulier voor een nieuwe klant leeg. */
  function openNew() {
    const form = $('#n-form');
    form.reset();
    $('#n-err').textContent = '';
    syncBusinessFields(form);
    syncManualAddress(form.address, '');
    if (!form.vatNumber.dataset.manualWatched) { form.vatNumber.dataset.manualWatched = '1'; form.vatNumber.addEventListener('input', () => syncManualAddress(form.address, form.vatNumber.value)); }
    wireVatLookup(form);
    form.querySelectorAll('.addr-lookup').forEach((group) => group.remove());
    delete form.address.dataset.addressEnhanced;
    if (window.AddressLookup) window.AddressLookup.enhance(form.address);
    if (!form.address.dataset.textWatched) { form.address.dataset.textWatched = '1'; state.refreshAddress = window.AddressLookup.mirror(form.address, form.querySelector('[data-addr-text]')); } else state.refreshAddress();
    show('new');
    form.displayName.focus();
  }

  /**
   * Bewaart een nieuwe klant en opent zijn klantkaart.
   * @param {SubmitEvent} event Het verzenden.
   * @returns {Promise<void>}
   */
  async function saveNew(event) {
    event.preventDefault();
    const form = event.currentTarget;
    const button = form.querySelector('button[type="submit"]');
    $('#n-err').textContent = '';
    const body = { displayName: form.displayName.value, email: form.email.value, phone: form.phone.value, address: form.address.value, customerGroup: form.customerGroup.value, invite: form.invite.checked };
    if (body.customerGroup === 'zakelijk') Object.assign(body, { companyName: form.companyName.value, kvkNumber: form.kvkNumber.value, vatNumber: form.vatNumber.value });
    button.disabled = true;
    try {
      const out = await api('customers', { method: 'POST', body });
      if (out.invite && !out.invite.sent) toast(`Klant opgeslagen. Uitnodiging niet verstuurd: ${out.invite.problem}`, true);
      else toast(out.invite ? 'Klant opgeslagen en uitnodiging verstuurd' : 'Klant opgeslagen');
      navigate(`id=${encodeURIComponent(out.customer.id)}`);
    } catch (error) {
      $('#n-err').textContent = error.message;
      if (error.field && form[error.field]) form[error.field].focus();
    } finally {
      button.disabled = false;
    }
  }

  // ---------- Klantkaart ----------
  /**
   * Een kleine tabel met documenten van de klant, elk een directe link.
   * @param {string} title Titel van de kaart.
   * @param {object[]|null} rows De regels; null = geen recht om dit te zien.
   * @param {Function} rowHtml Maakt de cellen van een regel.
   * @param {string} headHtml De kopcellen.
   * @param {string} emptyText Tekst als er niets is.
   * @returns {string} HTML van de kaart (leeg als de aanvrager dit niet mag zien).
   */
  function documentsCard(title, rows, rowHtml, headHtml, emptyText) {
    if (rows === null) return '';
    const body = rows.length ? `<table class="mini"><thead><tr>${headHtml}</tr></thead><tbody>${rows.map((row) => `<tr>${rowHtml(row)}</tr>`).join('')}</tbody></table>` : `<p class="empty">${emptyText}</p>`;
    return `<section class="card"><h3>${esc(title)}${rows.length ? ` (${rows.length})` : ''}</h3>${body}</section>`;
  }

  /**
   * De kaart met de contactgegevens van de klant.
   * @param {object} customer De klant.
   * @param {number} defaultPaymentDays De standaard betaaltermijn in dagen (voor de hulptekst).
   * @returns {string} HTML van de kaart.
   */
  function contactCard(customer, defaultPaymentDays) {
    return `<form class="card" id="c-contact" autocomplete="off"><h3>Gegevens</h3>
      <div class="form-grid">
        <label class="field full">Naam<input name="displayName" required maxlength="80" value="${esc(customer.displayName)}"></label>
        <label class="field">E-mailadres<input name="email" type="email" maxlength="200" value="${esc(customer.email)}"></label>
        <label class="field">Telefoon<input name="phone" type="tel" maxlength="25" value="${esc(customer.phone)}"></label>
        <label class="field">Betaaltermijn (dagen)<input name="paymentDays" type="number" min="0" max="365" step="1" inputmode="numeric" placeholder="Standaard" value="${customer.paymentDays == null ? '' : esc(String(customer.paymentDays))}"><span class="hint">Leeg: de standaard van ${esc(String(defaultPaymentDays))} dagen. Komt op de offerte en de factuur.</span></label>
        <label class="field">Documenttaal<select name="documentLanguage">${Object.entries(window.DocText.LANGUAGES).map(([key, label]) => `<option value="${key}"${customer.documentLanguage === key ? ' selected' : ''}>${esc(label)}</option>`).join('')}</select><span class="hint">Taal van offertes, facturen en de mails daarover.</span></label>
        <label class="field full chk"><input type="checkbox" name="remindersOff"${customer.remindersOff ? ' checked' : ''}> Geen automatische betalingsherinneringen of aanmaningen sturen<span class="hint">Voor deze klant gaan er geen mails uit voor vervallen facturen; je volgt ze zelf op.</span></label>
        <label class="field full addr-result">Adres<span class="addr-text" data-addr-text></span><textarea name="address" data-address-lookup hidden maxlength="400">${esc(customer.address)}</textarea></label>
      </div>
      <div class="err" id="c-contact-err" role="alert"></div>
      <div class="form-actions"><button class="btn primary" type="submit">Gegevens opslaan</button></div>
    </form>`;
  }

  /**
   * De kaart met klantgroep, bedrijfsgegevens en groothandel. Wie geen prijzen mag wijzigen ziet de groep en de groothandel alleen.
   * @param {object} customer De klant.
   * @param {boolean} mayPrice Of de aanvrager de klantgroep en groothandel mag wijzigen.
   * @returns {string} HTML van de kaart.
   */
  function businessCard(customer, mayPrice) {
    const business = customer.customerGroup === 'zakelijk';
    const request = customer.businessRequest === 'aangevraagd'
      ? `<div class="request-banner"><span class="pill aanvraag">Aanvraag zakelijk</span><span>De klant vroeg een zakelijk account aan.</span><span class="spacer"></span>${mayPrice ? '<button type="button" class="btn small" data-approve>Goedkeuren</button> <button type="button" class="btn small" data-reject>Afwijzen</button>' : ''}</div>` : '';
    const group = mayPrice
      ? `<label class="field">Klantgroep<select name="customerGroup"><option value="">Particulier</option><option value="zakelijk"${business ? ' selected' : ''}>Zakelijk</option></select><span class="hint">Zakelijk: prijzen excl. btw in de webshop.</span></label>`
      : `<div class="field">Klantgroep<b>${business ? 'Zakelijk' : 'Particulier'}</b><span class="hint">Alleen een beheerder wijzigt de klantgroep.</span></div>`;
    const wholesale = mayPrice
      ? `<label class="field chk" data-business><input type="checkbox" name="wholesale"${customer.wholesale ? ' checked' : ''}> Groothandelsklant (groothandelsvenster in de webshop)</label>
         <label class="field" data-wholesale><span>Vaste korting (%)</span><input name="wholesaleDiscount" type="number" min="0" max="50" step="0.5" value="${esc(String(customer.wholesaleDiscount || 0))}"><span class="hint">Naast de staffelkorting geldt de hoogste van de twee.</span></label>`
      : customer.wholesale ? `<div class="field" data-business>Groothandel<b>Ja, vaste korting ${esc(String(customer.wholesaleDiscount || 0))}%</b></div>` : '';
    return `<form class="card" id="c-business" autocomplete="off"><h3>Zakelijk en prijzen</h3>${request}
      <div class="form-grid">
        ${group}
        <label class="field full" data-business>Bedrijfsnaam<input name="companyName" maxlength="80" value="${esc(customer.companyName)}"></label>
        <label class="field" data-business>KvK-nummer<input name="kvkNumber" inputmode="numeric" maxlength="12" value="${esc(customer.kvkNumber)}"><span class="hint">Leeg laten bij een buitenlands bedrijf.</span></label>
        <label class="field" data-business>Btw-nummer<input name="vatNumber" maxlength="20" value="${esc(customer.vatNumber)}"><span class="hint">Optioneel. Bij het verlaten van het veld controleert het systeem het nummer bij VIES.</span></label>
        ${wholesale}
      </div>
      <div class="err" id="c-business-err" role="alert"></div>
      <div class="form-actions"><button class="btn primary" type="submit">Opslaan</button></div>
    </form>`;
  }

  /**
   * De kaart over toegang: of de klant kan inloggen, en een uitnodiging sturen.
   * @param {object} customer De klant.
   * @param {string} inviteProblem Waarom uitnodigen nu niet kan (leeg = kan).
   * @returns {string} HTML van de kaart.
   */
  function accessCard(customer, inviteProblem) {
    return `<section class="card"><h3>Toegang</h3>
      <dl class="fact-list">
        <dt>Inlog</dt><dd>${customer.hasLogin ? `Ja${customer.emailVerified ? ' (e-mailadres bevestigd)' : ''}` : 'Nee, nog geen wachtwoord gekozen'}</dd>
        <dt>Gebruikersnaam</dt><dd>${esc(customer.username)}</dd>
        ${customer.disabled ? '<dt>Status</dt><dd>Uitgeschakeld</dd>' : ''}
      </dl>
      <p class="muted small">${customer.hasLogin ? 'De klant kan al inloggen en wijzigt het wachtwoord zelf via Wachtwoord vergeten.' : 'Stuur een uitnodiging per e-mail; de klant kiest zelf een wachtwoord (de link werkt zeven dagen).'}
        Wachtwoord, uitschakelen en verwijderen doe je in <a href="../beheer/#users">Beheer &gt; Gebruikers</a> (kies bij Rol: Klantaccounts).</p>
      <div class="err" id="c-access-err" role="alert"></div>
      <div class="form-actions"><button type="button" class="btn" data-invite${inviteProblem || customer.disabled ? ' disabled' : ''}>Uitnodiging sturen</button>
        ${inviteProblem ? `<span class="muted small">${esc(inviteProblem)}</span>` : ''}</div>
    </section>`;
  }

  /**
   * De kaart Privacy (AVG): inzage-export in Excel en wissen met bevestiging.
   * @param {object} customer De klant.
   * @returns {string} HTML van de kaart.
   */
  function privacyCard(customer) {
    const erased = customer.username.startsWith('verwijderd-');
    return `<section class="card" id="c-privacy"><h3>Privacy (AVG)</h3>
      <p class="muted small">Inzage: een Excel met alle persoonsgegevens van deze klant. Wissen: de gegevens worden geanonimiseerd; definitieve facturen en de stukken waarop ze rusten blijven zeven jaar bewaard (bewaarplicht).</p>
      <div class="err" id="c-privacy-err" role="alert"></div>
      <div class="form-actions"><a class="btn" href="../api/customers/${encodeURIComponent(customer.id)}/privacy-export" download>Inzage downloaden (Excel)</a></div>
      ${erased ? '<p class="muted small">Deze klant is gewist.</p>' : `<label class="field">Typ de naam van de klant om te wissen
        <input type="text" id="c-erase-confirm" autocomplete="off" placeholder="${esc(customer.displayName)}"></label>
      <label class="field">Je wachtwoord (opnieuw)<input type="password" id="c-erase-password" autocomplete="current-password"></label>
      <label class="field" id="c-erase-totp-row" hidden>Code uit je authenticator-app<input type="text" id="c-erase-totp" inputmode="numeric" autocomplete="one-time-code"></label>
      <p class="muted small" id="c-erase-weak" role="status"></p>
      <div class="form-actions"><button type="button" class="btn danger" data-erase disabled>Persoonsgegevens wissen</button></div>`}
    </section>`;
  }

  /**
   * Haalt de klantkaart op en tekent hem.
   * @param {string} id Id van de klant.
   * @returns {Promise<void>}
   */
  async function loadDetail(id) {
    show('detail');
    $('#d-body').innerHTML = '<p class="muted">Laden…</p>';
    try {
      state.detail = await api(`customers/${encodeURIComponent(id)}`);
    } catch (error) {
      $('#d-body').innerHTML = `<div class="notice">${esc(error.message)} <a href="./">Terug naar de klanten</a></div>`;
      return;
    }
    renderDetail();
  }

  /** Tekent de klantkaart uit state.detail. */
  function renderDetail() {
    const { customer, quotes, workOrders, invoices, mayPrice, mayDossier, dossierKey, inviteProblem, defaultPaymentDays } = state.detail;
    document.title = `${customer.displayName} – Klanten – AquaTech Hub`;
    $('#d-body').innerHTML = `
      <div class="klant-title"><h1>${esc(customer.displayName)}</h1>${pillsOf(customer)}<span class="spacer"></span>
        ${mayDossier ? `<a class="btn" href="../klantdossier/?klant=${encodeURIComponent(dossierKey)}">Klantdossier</a>` : ''}</div>
      <div class="card-grid">${contactCard(customer, defaultPaymentDays)}${businessCard(customer, mayPrice)}${accessCard(customer, inviteProblem)}${mayPrice ? privacyCard(customer) : ''}</div>
      <div class="docs-grid">
        ${documentsCard('Offertes', quotes, (quote) => `<td><a href="../offertes/?id=${encodeURIComponent(quote.id)}">${esc(quote.number)}</a></td><td>${esc(quote.title)}</td><td>${esc(QUOTE_STATUS[quote.status] || quote.status)}</td><td class="num">${eur(quote.total)}</td>`,
          '<th>Nummer</th><th>Titel</th><th>Status</th><th class="num">Totaal</th>', 'Nog geen offertes voor deze klant.')}
        ${documentsCard('Werkorders', workOrders, (workOrder) => `<td><a href="../werkorders/?id=${encodeURIComponent(workOrder.id)}">${esc(workOrder.number)}</a></td><td>${esc(workOrder.title)}</td><td>${esc(WORK_ORDER_STATUS[workOrder.status] || workOrder.status)}</td><td class="num">${esc(shortDate(workOrder.plannedDate))}</td>`,
          '<th>Nummer</th><th>Omschrijving</th><th>Status</th><th class="num">Gepland</th>', 'Nog geen werkorders voor deze klant.')}
        ${documentsCard('Facturen', invoices, (invoice) => `<td><a href="../facturen/?id=${encodeURIComponent(invoice.id)}">${esc(invoice.number || 'Concept')}</a></td><td>${esc(INVOICE_STATUS[invoice.status] || invoice.status)}${invoice.kind === 'credit' ? ' (credit)' : ''}</td><td>${esc(shortDate(invoice.invoiceDate))}</td><td class="num">${eur(invoice.total)}</td>`,
          '<th>Nummer</th><th>Status</th><th>Datum</th><th class="num">Totaal</th>', 'Nog geen facturen voor deze klant.')}
      </div>`;
    wireDetail();
  }

  /**
   * Zet de wijziging van een klant door en tekent de kaart opnieuw.
   * @param {object} body De te wijzigen velden.
   * @param {string} errorSelector Waar een foutmelding komt.
   * @param {string} message Melding na het opslaan.
   * @returns {Promise<void>}
   */
  async function patchCustomer(body, errorSelector, message) {
    const errorElement = $(errorSelector);
    if (errorElement) errorElement.textContent = '';
    try {
      const out = await api(`customers/${encodeURIComponent(state.detail.customer.id)}`, { method: 'PATCH', body });
      state.detail.customer = { ...state.detail.customer, ...out.customer };
      toast(message);
      renderDetail();
    } catch (error) {
      if (errorElement) errorElement.textContent = error.message; else toast(error.message, true);
    }
  }

  /** Koppelt de formulieren en knoppen van de klantkaart. */
  function wireDetail() {
    const contact = $('#c-contact');
    const businessForm = $('#c-business');
    if (businessForm && businessForm.vatNumber) {
      wireVatLookup(businessForm);
      syncManualAddress(contact.address, businessForm.vatNumber.value);
      businessForm.vatNumber.addEventListener('input', () => syncManualAddress(contact.address, businessForm.vatNumber.value));
    }
    if (window.AddressLookup) window.AddressLookup.enhance(contact.address);
    window.AddressLookup.mirror(contact.address, contact.querySelector('[data-addr-text]'));
    /**
     * Slaat naam, e-mail, telefoon en adres op.
     * @param {SubmitEvent} event Het verzenden.
     * @returns {void}
     */
    contact.onsubmit = (event) => {
      event.preventDefault();
      patchCustomer({ displayName: contact.displayName.value, email: contact.email.value, phone: contact.phone.value, address: contact.address.value, paymentDays: contact.paymentDays.value, documentLanguage: contact.documentLanguage.value, remindersOff: contact.remindersOff.checked }, '#c-contact-err', 'Gegevens opgeslagen');
    };
    const business = $('#c-business');
    /** Toont de bedrijfsvelden alleen voor een zakelijke klant. */
    const syncBusiness = () => {
      const isBusiness = business.customerGroup ? business.customerGroup.value === 'zakelijk' : state.detail.customer.customerGroup === 'zakelijk';
      business.querySelectorAll('[data-business]').forEach((field) => { field.hidden = !isBusiness; });
      business.querySelectorAll('[data-wholesale]').forEach((field) => { field.hidden = !isBusiness || !(business.wholesale && business.wholesale.checked); });
    };
    syncBusiness();
    if (business.customerGroup) business.customerGroup.onchange = syncBusiness;
    if (business.wholesale) business.wholesale.onchange = syncBusiness;
    /**
     * Slaat klantgroep, bedrijfsgegevens en groothandel op.
     * @param {SubmitEvent} event Het verzenden.
     * @returns {void}
     */
    business.onsubmit = (event) => {
      event.preventDefault();
      const mayPrice = Boolean(business.customerGroup);
      const isBusiness = mayPrice ? business.customerGroup.value === 'zakelijk' : state.detail.customer.customerGroup === 'zakelijk';
      const body = {};
      if (mayPrice) body.customerGroup = business.customerGroup.value;
      if (isBusiness) Object.assign(body, { companyName: business.companyName.value, kvkNumber: business.kvkNumber.value, vatNumber: business.vatNumber.value });
      if (mayPrice && isBusiness) Object.assign(body, { wholesale: business.wholesale.checked, ...(business.wholesale.checked ? { wholesaleDiscount: Number(business.wholesaleDiscount.value) || 0 } : {}) });
      if (!Object.keys(body).length) return;
      patchCustomer(body, '#c-business-err', 'Opgeslagen');
    };
    const approve = $('[data-approve]');
    const reject = $('[data-reject]');
    if (approve) {
      /** Keurt de aanvraag voor een zakelijk account goed. */
      approve.onclick = () => { patchCustomer({ customerGroup: 'zakelijk' }, '#c-business-err', 'Zakelijk account goedgekeurd: prijzen excl. btw'); };
    }
    if (reject) {
      /** Wijst de aanvraag af; de klant blijft particulier. */
      reject.onclick = () => { patchCustomer({ customerGroup: '' }, '#c-business-err', 'Aanvraag afgewezen: de klant blijft particulier'); };
    }
    const erase = $('[data-erase]');
    if (erase) {
      const confirmField = $('#c-erase-confirm');
      /** Het wisknop werkt pas als de naam klopt. */
      const passwordField = $('#c-erase-password');
      /** De wisknop werkt pas als de naam klopt en een wachtwoord is ingevuld. */
      const refresh = () => { erase.disabled = confirmField.value.trim() !== state.detail.customer.displayName || !passwordField.value; };
      confirmField.oninput = refresh;
      passwordField.oninput = refresh;
      api(`customers/${encodeURIComponent(state.detail.customer.id)}/anonymize-preview`).then((preview) => {
        const weak = preview.weakLinks;
        if (weak && weak.count) $('#c-erase-weak').textContent = `Let op: ${weak.count} werkorder(s) hangen alleen via het klantrecord aan deze klant (mogelijk automatisch op gelijke naam gekoppeld: ${weak.numbers.join(', ')}${weak.count > weak.numbers.length ? ', …' : ''}). Die worden ook gewist. Controleer ze eerst.`;
      }).catch(() => {});
      /**
       * Wist de persoonsgegevens en tekent de kaart opnieuw.
       * @returns {Promise<void>}
       */
      erase.onclick = async () => {
        $('#c-privacy-err').textContent = '';
        erase.disabled = true;
        try {
          await api(`customers/${encodeURIComponent(state.detail.customer.id)}/anonymize`, { method: 'POST', body: { confirm: confirmField.value.trim(), password: passwordField.value, totp: $('#c-erase-totp').value.trim() } });
          toast('Persoonsgegevens gewist');
          await loadDetail(state.detail.customer.id);
        } catch (error) {
          $('#c-privacy-err').textContent = error.message;
          if (error.code === 'totp_required') $('#c-erase-totp-row').hidden = false;
          erase.disabled = false;
        }
      };
    }
    const invite = $('[data-invite]');
    if (invite) {
      /**
       * Stuurt de uitnodiging.
       * @returns {Promise<void>}
       */
      invite.onclick = async () => {
        $('#c-access-err').textContent = '';
        invite.disabled = true;
        try {
          await api(`customers/${encodeURIComponent(state.detail.customer.id)}/invite`, { method: 'POST', body: {} });
          toast('Uitnodiging verstuurd');
        } catch (error) {
          $('#c-access-err').textContent = error.message;
        }
        invite.disabled = false;
      };
    }
  }

  // ---------- Routing en opstarten ----------
  /**
   * Kiest de weergave bij het adres: ?id=… (klantkaart), ?nieuw of de lijst.
   * @returns {void}
   */
  function route() {
    const params = new URLSearchParams(location.search);
    document.title = 'Klanten – AquaTech Hub';
    if (params.get('id')) loadDetail(params.get('id'));
    else if (params.has('nieuw')) openNew();
    else { show('list'); loadList(); }
  }

  /** Koppelt de bediening van de lijst en start de pagina. */
  function init() {
    /** Zoekt na een korte pauze in het typen. */
    $('#k-search').oninput = () => {
      clearTimeout(searchTimer);
      searchTimer = setTimeout(() => { state.search = $('#k-search').value.trim(); state.offset = 0; loadList(); }, 300);
    };
    /**
     * Past het groepsfilter toe.
     * @returns {void}
     */
    $('#k-group').onchange = () => { state.group = $('#k-group').value; state.offset = 0; loadList(); };
    /** Past het archieffilter toe (actief, gearchiveerd of alles); de selectie begint opnieuw. */
    $('#k-archive-filter').onchange = () => { state.archive = $('#k-archive-filter').value; state.offset = 0; state.selected.clear(); $('#k-bulk-result').hidden = true; loadList(); };
    /**
     * Vinkt een klant of de hele pagina aan of uit (hoogstens 100 tegelijk).
     * @param {Event} event De wijziging.
     * @returns {void}
     */
    $('#k-table').onchange = (event) => {
      const box = event.target;
      if (box.id === 'k-pick-all') {
        for (const customer of state.items) {
          if (box.checked && state.selected.size < BULK_MAX) state.selected.set(customer.id, customer.displayName);
          else if (!box.checked) state.selected.delete(customer.id);
        }
        if (box.checked && state.selected.size >= BULK_MAX) toast(`Hoogstens ${BULK_MAX} klanten tegelijk.`, true);
        renderList();
      } else if (box.dataset.pick) {
        if (box.checked && state.selected.size >= BULK_MAX) { box.checked = false; toast(`Hoogstens ${BULK_MAX} klanten tegelijk.`, true); return; }
        const customer = state.items.find((item) => item.id === box.dataset.pick);
        if (box.checked) state.selected.set(box.dataset.pick, customer ? customer.displayName : ''); else state.selected.delete(box.dataset.pick);
        renderBulk();
        const all = $('#k-pick-all');
        if (all) all.checked = state.items.every((item) => state.selected.has(item.id));
      }
    };
    /** Wist de selectie. */
    $('#k-clear').onclick = () => { state.selected.clear(); renderList(); };
    /**
     * Voert een bulkactie uit zonder wachtwoord (archiveren of terughalen).
     * @param {string} action De actie.
     * @returns {Function} De klikafhandelaar.
     */
    const simpleBulk = (action) => async () => {
      try { await runBulk(action); } catch (error) { toast(error.message, true); }
    };
    $('#k-archive').onclick = simpleBulk('archiveren');
    $('#k-restore').onclick = simpleBulk('terughalen');
    /** Opent het bevestigingsformulier voor definitief verwijderen. */
    $('#k-delete').onclick = () => {
      const count = state.selected.size;
      $('#k-delete-text').textContent = `${count} ${count === 1 ? 'klant' : 'klanten'} definitief verwijderen? Dat kan niet ongedaan worden gemaakt. Klanten met offertes, werkorders, facturen of bestellingen worden overgeslagen (bewaarplicht), net als klanten met een actieve inlog.`;
      $('#k-delete-err').textContent = '';
      $('#k-delete-form').hidden = false;
      $('#k-delete-password').focus();
    };
    /** Sluit het verwijderformulier. */
    $('#k-delete-cancel').onclick = () => { $('#k-delete-form').hidden = true; };
    /**
     * Verwijdert de selectie na het opnieuw invullen van het wachtwoord.
     * @param {Event} event Het verzenden van het formulier.
     * @returns {Promise<void>}
     */
    $('#k-delete-form').onsubmit = async (event) => {
      event.preventDefault();
      const button = event.target.querySelector('button[type="submit"]');
      button.disabled = true;
      try {
        await runBulk('verwijderen', { password: $('#k-delete-password').value, totp: $('#k-delete-totp').value.trim() });
        $('#k-delete-form').hidden = true;
        $('#k-delete-password').value = '';
        $('#k-delete-totp').value = '';
      } catch (error) {
        $('#k-delete-err').textContent = error.message;
        if (/authenticator/i.test(error.message)) $('#k-delete-totp-row').hidden = false;
      } finally {
        button.disabled = false;
      }
    };
    /** Opent het formulier voor een nieuwe klant. */
    $('#k-new').onclick = () => { navigate('nieuw'); };
    $('#k-export').onclick = exportExcel;
    /**
     * Opent het importvenster: Excel kiezen, controleren en verwerken.
     * @returns {void}
     */
    $('#k-import').onclick = () => window.AquatechExcelImport.open({
      title: 'Klanten importeren uit Excel', subject: 'De klanten', keyLabel: 'Naam', templateName: 'klanten-importeren-voorbeeld.xlsx', api,
      intro: 'Een klant wordt herkend op e-mailadres, anders op naam. Lege cellen laten een bestaande klant ongemoeid. Eerst volgt een controle; er wordt pas iets opgeslagen als je op Verwerken drukt.',
      fieldsPath: 'customers/import/fields', importPath: 'customers/import', onDone: () => { state.offset = 0; loadList(); },
    });
    /** Vorige pagina. */
    $('#k-prev').onclick = () => { state.offset = Math.max(0, state.offset - PAGE_SIZE); loadList(); };
    /** Volgende pagina. */
    $('#k-next').onclick = () => { state.offset += PAGE_SIZE; loadList(); };
    /**
     * Opent een klant met een klik op de regel (Ctrl/Cmd/Shift-klik op de naam opent een nieuw tabblad).
     * @param {MouseEvent} event De klik.
     * @returns {void}
     */
    $('#k-table').onclick = (event) => {
      if (event.target.closest('td.pick, th.pick')) return;
      const link = event.target.closest('a[href^="?id="]');
      if (link && (event.ctrlKey || event.metaKey || event.shiftKey)) return;
      const row = event.target.closest('tr[data-id]');
      if (!row) return;
      event.preventDefault();
      navigate(`id=${encodeURIComponent(row.dataset.id)}`);
    };
    $('#n-form').onsubmit = saveNew;
    /**
     * Toont de bedrijfsvelden bij een zakelijke klant.
     * @returns {void}
     */
    $('#n-form').customerGroup.onchange = () => syncBusinessFields($('#n-form'));
    /** Terug naar de lijst. */
    const backToList = () => { navigate(''); };
    $('#n-back').onclick = backToList;
    $('#n-cancel').onclick = backToList;
    $('#d-back').onclick = backToList;
    window.addEventListener('popstate', route);
    if (window.AquatechCommon) window.AquatechCommon.onReturn(route);
    // Een zakelijke klant (prijzen excl. btw) maakt alleen een beheerder aan: voor anderen verdwijnt die keuze.
    if (window.AquatechCommon) {
      window.AquatechCommon.getJson('api/me').then((me) => {
        const rights = (me && me.rights) || [];
        if (!rights.includes('beheer')) $('#n-form').customerGroup.querySelector('option[value="zakelijk"]').remove();
        // BV-11: een uitnodiging stuurt een wachtwoordlink naar het ingevulde adres; dat doet alleen een beheerder.
        if (!rights.includes('beheer')) $('#n-form').invite.closest('label').remove();
        state.mayDelete = rights.includes('beheer');
        renderBulk();
      }).catch(() => {});
    }
    route();
  }

  init();
})();
