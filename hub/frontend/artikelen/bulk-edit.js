// Bulk bewerken van artikelen (module Artikelen, Alle artikelen): twee stappen. Stap 1 = per veld een keuze ("Geen verandering",
// "Wijzig naar", "Verhoog met", "Verlaag met"), stap 2 = controle met per artikel de waarde nu en na de wijziging en een waarschuwing
// voor afwijkende factoren. Pas na bevestigen wordt er iets opgeslagen (POST stock/bulk-edit/apply). De berekening gebeurt op de server.
(function () {
  let context = null;
  /** De stand van het scherm: de gekozen artikelen, de wijzigingen, de gekozen afbeelding en het voorbeeld. */
  const state = { items: [], changes: {}, image: null, preview: null, busy: false };

  /**
   * Zoekt een element in het dialoogvenster.
   * @param {string} id Het id zonder #.
   * @returns {HTMLElement} Het element.
   */
  const byId = (id) => /** @type {HTMLElement} */ (document.getElementById(id));

  /**
   * Een prijs als tekst in euro's.
   * @param {?number} value Het bedrag.
   * @returns {string} De tekst, of een streepje.
   */
  const euro = (value) => (value == null ? '–' : new Intl.NumberFormat('nl-NL', { style: 'currency', currency: 'EUR' }).format(value));

  /**
   * Een getal als tekst met hoogstens vier decimalen.
   * @param {?number} value Het getal.
   * @returns {string} De tekst, of een streepje.
   */
  const plain = (value) => (value == null ? '–' : new Intl.NumberFormat('nl-NL', { maximumFractionDigits: 4 }).format(value));

  /**
   * De keuzelijst "Geen verandering / Wijzig naar / Verhoog met / Verlaag met" met bedrag of percentage.
   * @param {string} key De veldnaam (salePrice, costPrice of factor).
   * @param {string} label De naam in het scherm.
   * @param {{ units?: boolean, date?: boolean }} options Of er een keuze euro/procent is en een ingangsdatum.
   * @returns {string} De HTML van het veld.
   */
  function adjustField(key, label, { units = true, date = false } = {}) {
    return `<div class="be-field" data-key="${key}"><label for="be-${key}-mode">${label}</label>
      <div class="be-adjust">
        <select id="be-${key}-mode" data-mode><option value="">— Geen verandering —</option><option value="set">Wijzig naar</option><option value="raise">Verhoog met</option><option value="lower">Verlaag met</option></select>
        <input type="number" step="any" min="0" data-value aria-label="${label} waarde" hidden>
        ${units ? '<select data-unit aria-label="Eenheid van de wijziging" hidden><option value="pct">%</option><option value="amount">€</option></select>' : ''}
        ${date ? '<label class="inline" data-date hidden>per <input type="date" data-effective aria-label="Ingangsdatum"></label>' : ''}
      </div></div>`;
  }

  /**
   * Bouwt het dialoogvenster één keer.
   * @returns {void}
   */
  function build() {
    if (byId('be-dialog')) return;
    const dialog = document.createElement('dialog');
    dialog.id = 'be-dialog';
    dialog.className = 'card-form be-dialog';
    dialog.innerHTML = `<h3>Bulk bewerken</h3>
      <p id="be-count" class="small muted"></p>
      <div id="be-step1">
        <p class="small muted">Alleen velden die je wijzigt worden aangepast; alles op "Geen verandering" blijft zoals het is.</p>
        <div class="be-grid">
          <fieldset><legend>Prijzen</legend>
            ${adjustField('salePrice', 'Verkoopprijs (excl. btw)')}
            ${adjustField('costPrice', 'Inkoopprijs', { date: true })}
            ${adjustField('factor', 'Factor', { units: true })}
            <p class="small muted">Artikelen op inkoopprijs × factor rekenen hun verkoopprijs automatisch mee. Een verkoopprijs wijzigen zet de prijsbepaling op Vast.</p>
          </fieldset>
          <fieldset><legend>Aanbieding</legend>
            <div class="be-field"><label for="be-promo-pct">Aanbieding (korting in %)</label>
              <div class="be-adjust"><input id="be-promo-pct" type="number" step="any" min="0" max="99" placeholder="Geen verandering"> <label class="inline">van <input id="be-promo-from" type="date"></label> <label class="inline">t/m <input id="be-promo-until" type="date"></label></div></div>
            <label class="chk"><input type="checkbox" id="be-promo-clear"> Aanbieding weghalen</label>
          </fieldset>
          <fieldset><legend>Indeling</legend>
            <div class="be-field"><label for="be-unit">Eenheid</label><select id="be-unit"></select></div>
            <div class="be-field"><label for="be-brand">Merk</label><input id="be-brand" type="text" maxlength="80" placeholder="Geen verandering"></div>
            <div class="be-field"><label for="be-main">Hoofdcategorie</label><select id="be-main"></select></div>
            <div class="be-field"><label for="be-sub">Tweede categorie</label><select id="be-sub"></select></div>
          </fieldset>
          <fieldset><legend>Webshop</legend>
            <div class="be-field"><label for="be-display">Voorraadstatus</label><select id="be-display"></select></div>
            <div class="be-field" id="be-days-field" hidden><label for="be-days">Levertijd bij nalevering (dagen)</label><input id="be-days" type="number" min="0" max="365" step="1"></div>
            <div class="be-field"><label for="be-image">Afbeelding plaatsen</label><input id="be-image" type="file" accept="image/jpeg,image/png,image/webp"></div>
            <label class="chk"><input type="checkbox" id="be-archive"> Archiveren (van de webshop af, historie blijft bewaard)</label>
          </fieldset>
        </div>
      </div>
      <div id="be-step2" hidden></div>
      <p id="be-error" class="error" role="alert" hidden></p>
      <div class="row actions"><button class="btn" id="be-back" type="button" hidden>Terug</button><button class="btn primary" id="be-next" type="button">Controleren</button><button class="btn" id="be-close" type="button">Annuleren</button></div>`;
    document.body.appendChild(dialog);
    dialog.querySelectorAll('.be-field[data-key]').forEach((field) => syncAdjust(field));
    dialog.querySelectorAll('.be-field[data-key] [data-mode], .be-field[data-key] [data-unit]').forEach((element) => element.addEventListener('change', () => syncAdjust(/** @type {HTMLElement} */ (element.closest('.be-field')))));
    byId('be-main').addEventListener('change', fillCategories);
    byId('be-display').addEventListener('change', () => { byId('be-days-field').hidden = byId('be-display').value !== 'nalevering'; });
    byId('be-close').addEventListener('click', () => dialog.close());
    byId('be-back').addEventListener('click', () => showStep(1));
    byId('be-next').addEventListener('click', () => { if (!state.busy) onNext().catch((error) => showError(error.message)); });
  }

  /**
   * Toont of verbergt het bedrag, de eenheid en de ingangsdatum van een veld volgens de gekozen wijze.
   * @param {HTMLElement} field Het veld (.be-field).
   * @returns {void}
   */
  function syncAdjust(field) {
    const mode = /** @type {HTMLSelectElement} */ (field.querySelector('[data-mode]')).value;
    const unit = /** @type {HTMLSelectElement|null} */ (field.querySelector('[data-unit]'));
    /** @type {HTMLElement} */ (field.querySelector('[data-value]')).hidden = !mode;
    if (unit) {
      unit.hidden = !mode;
      // Wijzig naar is altijd een bedrag (of een factor); alleen verhogen en verlagen kennen procenten.
      Array.from(unit.options).forEach((option) => { option.disabled = mode === 'set' && option.value === 'pct'; });
      if (mode === 'set') unit.value = 'amount';
    }
    const date = /** @type {HTMLElement|null} */ (field.querySelector('[data-date]'));
    if (date) date.hidden = !(mode === 'raise' && unit && unit.value === 'pct');
  }

  /** Vult de tweede categorie volgens de gekozen hoofdcategorie. */
  function fillCategories() {
    const all = context.categories();
    const main = /** @type {HTMLSelectElement} */ (byId('be-main'));
    const sub = /** @type {HTMLSelectElement} */ (byId('be-sub'));
    const chosen = main.value;
    main.innerHTML = `<option value="">— Geen verandering —</option>${all.filter((category) => !category.parentId && !category.archived).map((root) => `<option value="${context.esc(root.id)}">${context.esc(root.name)}</option>`).join('')}`;
    main.value = [...main.options].some((option) => option.value === chosen) ? chosen : '';
    const subs = all.filter((category) => category.parentId === main.value && category.selectable);
    sub.innerHTML = `<option value="">${main.value ? '— Kies de tweede categorie —' : '— Geen verandering —'}</option>${subs.map((child) => `<option value="${context.esc(child.id)}">${context.esc(child.name)}</option>`).join('')}`;
    sub.disabled = !main.value;
  }

  /**
   * Toont stap 1 of 2.
   * @param {number} step 1 (wijzigingen) of 2 (controle).
   * @returns {void}
   */
  function showStep(step) {
    byId('be-step1').hidden = step !== 1;
    byId('be-step2').hidden = step !== 2;
    byId('be-back').hidden = step !== 2;
    byId('be-next').textContent = step === 1 ? 'Controleren' : `Doorvoeren (${state.preview ? state.preview.count : 0})`;
    byId('be-next').dataset.step = String(step);
    byId('be-error').hidden = true;
  }

  /**
   * Toont een foutmelding in het scherm.
   * @param {string} message De melding.
   * @returns {void}
   */
  function showError(message) {
    state.busy = false;
    byId('be-next').removeAttribute('disabled');
    const box = byId('be-error');
    box.textContent = message;
    box.hidden = false;
  }

  /**
   * Leest de keuze van één getalveld.
   * @param {string} key De veldnaam.
   * @returns {?object} { mode, unit, value, effectiveOn } of null bij "Geen verandering".
   */
  function readAdjust(key) {
    const field = /** @type {HTMLElement} */ (document.querySelector(`.be-field[data-key="${key}"]`));
    const mode = /** @type {HTMLSelectElement} */ (field.querySelector('[data-mode]')).value;
    if (!mode) return null;
    const unit = /** @type {HTMLSelectElement|null} */ (field.querySelector('[data-unit]'));
    const effective = /** @type {HTMLInputElement|null} */ (field.querySelector('[data-effective]'));
    return { mode, unit: unit ? unit.value : 'amount', value: /** @type {HTMLInputElement} */ (field.querySelector('[data-value]')).value, effectiveOn: effective && !/** @type {HTMLElement} */ (field.querySelector('[data-date]')).hidden ? effective.value : '' };
  }

  /**
   * Verzamelt de wijzigingen uit het scherm; velden op "Geen verandering" ontbreken.
   * @returns {object} De wijzigingen voor de server.
   */
  function readChanges() {
    const changes = {};
    for (const key of ['salePrice', 'costPrice', 'factor']) { const spec = readAdjust(key); if (spec) changes[key] = spec; }
    /**
     * De ingevulde waarde van een veld, zonder spaties.
     * @param {string} id Het id van het veld.
     * @returns {string} De waarde.
     */
    const value = (id) => /** @type {HTMLInputElement} */ (byId(id)).value.trim();
    if (/** @type {HTMLInputElement} */ (byId('be-promo-clear')).checked) changes.promo = { clear: true };
    else if (value('be-promo-pct')) changes.promo = { pct: value('be-promo-pct'), from: value('be-promo-from'), until: value('be-promo-until') };
    if (value('be-unit')) changes.unit = value('be-unit');
    if (value('be-brand')) changes.brand = value('be-brand');
    const categoryId = value('be-sub');
    if (categoryId) changes.categoryId = categoryId;
    if (value('be-display')) { changes.stockDisplay = value('be-display'); if (changes.stockDisplay === 'nalevering') changes.stockDisplayDays = value('be-days'); }
    if (/** @type {HTMLInputElement} */ (byId('be-archive')).checked) changes.archive = true;
    return changes;
  }

  /**
   * Eén cel met oud en nieuw.
   * @param {{ from: ?number, to: ?number, changed: boolean, on?: ?string }} pair De waarden.
   * @param {(value: ?number) => string} format Hoe een waarde getoond wordt.
   * @returns {string} De HTML van de cel.
   */
  function pairCell(pair, format) {
    if (!pair.changed) return `<td class="num muted">${format(pair.from)}</td>`;
    return `<td class="num">${format(pair.from)} → <b>${format(pair.to)}</b>${pair.on ? `<br><small class="muted">per ${context.esc(new Date(`${pair.on}T00:00:00`).toLocaleDateString('nl-NL'))}</small>` : ''}</td>`;
  }

  /**
   * Tekent de controle: het aantal, de waarschuwing voor afwijkende factoren en per artikel oud en nieuw.
   * @param {object} preview Het voorbeeld van de server.
   * @param {boolean} imageOnly Of alleen een afbeelding is gekozen (dan is er geen voorbeeld).
   * @returns {void}
   */
  function renderPreview(preview, imageOnly) {
    const esc = context.esc;
    if (imageOnly) {
      byId('be-step2').innerHTML = `<p><b>${state.items.filter((item) => !item.isGroup && !item.archived).length} artikelen</b> krijgen de gekozen afbeelding.</p>`;
      return;
    }
    const lines = [`<p class="be-summary"><b>${preview.count} ${preview.count === 1 ? 'artikel wordt' : 'artikelen worden'} aangepast</b>${preview.unchanged ? `, ${preview.unchanged} blijven ongewijzigd` : ''}.${preview.scheduled ? ` Voor ${preview.scheduled} artikelen wordt de inkoopprijs klaargezet voor de ingangsdatum.` : ''}${state.image ? ' De afbeelding wordt daarna op alle gekozen artikelen geplaatst.' : ''}</p>`];
    if (preview.deviating.count) {
      lines.push(`<div class="be-warning" role="alert"><b>Let op: ${preview.deviating.count} ${preview.deviating.count === 1 ? 'artikel heeft' : 'artikelen hebben'} een afwijkende factor</b> ten opzichte van de meest voorkomende (${plain(preview.deviating.common)}). Controleer dat die niet per ongeluk worden gelijkgetrokken.
        <ul>${preview.deviating.items.map((entry) => `<li>${esc(entry.code)} ${esc(entry.name)}: factor ${plain(entry.factor)}</li>`).join('')}</ul>${preview.deviating.count > preview.deviating.items.length ? '<small>De lijst toont de eerste 100.</small>' : ''}</div>`);
    }
    if (preview.unknown) lines.push(`<p class="small muted">${preview.unknown} geselecteerde artikelen bestaan niet meer en worden overgeslagen.</p>`);
    const rows = preview.rows.map((row) => `<tr><td>${esc(row.code)}<br><small class="muted">${esc(row.name)}</small></td>${pairCell(row.costPrice, euro)}${pairCell(row.factor, plain)}${pairCell(row.salePrice, euro)}<td class="small">${row.archive ? 'Wordt gearchiveerd. ' : ''}${row.other.length ? 'Ook: ' + esc(row.other.join(', ')) + '. ' : ''}${row.notes.map((note) => esc(note)).join(' ')}</td></tr>`);
    lines.push(`<div class="table-scroll"><table class="grid"><thead><tr><th>Artikel</th><th class="num">Inkoopprijs</th><th class="num">Factor</th><th class="num">Verkoopprijs</th><th>Opmerking</th></tr></thead><tbody>${rows.join('')}</tbody></table></div>${preview.rowsTruncated ? `<p class="small muted">Het voorbeeld toont de eerste ${preview.rows.length} regels; de wijziging geldt voor alle ${preview.count} artikelen.</p>` : ''}`);
    byId('be-step2').innerHTML = lines.join('');
  }

  /**
   * Stap 1 → controleren, of stap 2 → doorvoeren.
   * @returns {Promise<void>}
   */
  async function onNext() {
    const step = byId('be-next').dataset.step;
    if (step === '2') { await applyAll(); return; }
    const changes = readChanges();
    const file = /** @type {HTMLInputElement} */ (byId('be-image')).files && /** @type {HTMLInputElement} */ (byId('be-image')).files[0];
    state.image = file ? await window.ItemImages.prepare(file) : null;
    const imageOnly = !Object.keys(changes).length && Boolean(state.image);
    if (!Object.keys(changes).length && !state.image) throw new Error('Kies minstens één veld om te wijzigen.');
    state.changes = changes;
    state.busy = true;
    byId('be-next').setAttribute('disabled', '');
    try {
      state.preview = imageOnly ? { count: state.items.filter((item) => !item.isGroup && !item.archived).length } : await context.api('stock/bulk-edit/preview', { method: 'POST', body: { ids: state.items.map((item) => item.id), changes } });
      renderPreview(state.preview, imageOnly);
      showStep(2);
      if (!imageOnly && !state.preview.count) { byId('be-next').setAttribute('disabled', ''); byId('be-step2').insertAdjacentHTML('afterbegin', '<p class="be-warning">Er verandert niets: de gekozen waarden zijn al zo ingesteld of niet toepasbaar.</p>'); }
    } finally {
      state.busy = false;
      if (state.preview && (state.preview.count || state.image)) byId('be-next').removeAttribute('disabled');
    }
  }

  /**
   * Voert de wijzigingen door en plaatst daarna de afbeelding.
   * @returns {Promise<void>}
   */
  async function applyAll() {
    state.busy = true;
    byId('be-next').setAttribute('disabled', '');
    const failed = [];
    let applied = 0;
    let scheduled = 0;
    let imagesDone = 0;
    let targetIds = state.items.filter((item) => !item.isGroup && !item.archived).map((item) => item.id);
    if (Object.keys(state.changes).length) {
      const result = await context.api('stock/bulk-edit/apply', { method: 'POST', body: { ids: state.items.map((item) => item.id), changes: state.changes, expectedCount: state.preview.count } });
      applied = result.applied;
      scheduled = result.scheduled;
      failed.push(...result.failed);
      if (state.changes.archive) targetIds = [];
    }
    if (state.image) {
      for (const id of targetIds) {
        try { await window.ItemImages.upload(id, state.image); imagesDone += 1; } catch (error) { failed.push({ code: id, message: `Afbeelding: ${error.message}` }); }
      }
    }
    const parts = [];
    if (Object.keys(state.changes).length) parts.push(`${applied} ${applied === 1 ? 'artikel' : 'artikelen'} aangepast${scheduled ? ` (${scheduled} klaargezet voor de ingangsdatum)` : ''}`);
    if (state.image) parts.push(`afbeelding op ${imagesDone} artikelen`);
    context.toast(`${parts.join(', ')}${failed.length ? `; ${failed.length} mislukt: ${failed.slice(0, 3).map((entry) => `${entry.code} (${entry.message})`).join('; ')}` : '.'}`, failed.length > 0);
    state.busy = false;
    /** @type {HTMLDialogElement} */ (byId('be-dialog')).close();
    context.afterApply();
    await context.reload();
  }

  /**
   * Opent het scherm voor de geselecteerde artikelen.
   * @returns {void}
   */
  function open() {
    const items = context.chosen();
    if (!items.length) { context.toast('Selecteer eerst artikelen.', true); return; }
    build();
    state.items = items;
    state.preview = null;
    state.image = null;
    const dialog = /** @type {HTMLDialogElement} */ (byId('be-dialog'));
    dialog.querySelectorAll('select[data-mode]').forEach((select) => { /** @type {HTMLSelectElement} */ (select).value = ''; });
    dialog.querySelectorAll('input').forEach((input) => { if (input.type === 'checkbox') input.checked = false; else input.value = ''; });
    dialog.querySelectorAll('.be-field[data-key]').forEach((field) => syncAdjust(/** @type {HTMLElement} */ (field)));
    const display = /** @type {HTMLSelectElement} */ (byId('be-display'));
    display.innerHTML = '<option value="">— Geen verandering —</option><option value="auto">Automatisch (volgt de voorraad)</option><option value="voorraad">Op voorraad</option><option value="aantal">Op voorraad met aantal</option><option value="nalevering">In nalevering</option><option value="niet_leverbaar">Niet leverbaar</option><option value="samengesteld">Wordt samengesteld</option>';
    byId('be-days-field').hidden = true;
    byId('be-unit').innerHTML = `<option value="">— Geen verandering —</option>${context.units().map((unit) => `<option value="${context.esc(unit.name)}">${context.esc(unit.name)}</option>`).join('')}`;
    fillCategories();
    byId('be-count').textContent = `${items.length} ${items.length === 1 ? 'artikel' : 'artikelen'} geselecteerd`;
    byId('be-next').removeAttribute('disabled');
    showStep(1);
    dialog.showModal();
  }

  /**
   * Koppelt de knop in de bulkbalk.
   * @param {{ api: Function, toast: Function, esc: Function, reload: Function, items: Function, categories: Function, units: Function, suppliers: Function, chosen: Function, afterApply: Function }} given De hulpfuncties van de pagina.
   * @returns {void}
   */
  function init(given) {
    context = given;
    byId('s-bulk-edit').onclick = open;
  }

  window.ArtikelenBulkEdit = { init };
}());
