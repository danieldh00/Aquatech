// Prijslijst van een leverancier inlezen (module Artikelen, TAK-0015): Excel kiezen, kolommen aanwijzen (de keuze wordt per leverancier onthouden),
// ingangsdatum en inkoopkorting invullen, en een controleoverzicht in groepen (gewijzigd, handmatig aangepast, onbekend, vervallen) met per regel aan/uit
// vinken. Praat met POST /api/stock/price-lists/:leverancier (controle zonder opslaan, daarna met apply).
(function (root) {
  const FIELD_LABELS = [['supplierSku', 'Fabrikantcode'], ['name', 'Omschrijving'], ['grossPrice', 'Brutoprijs'], ['costPrice', 'Inkoopprijs (netto)'], ['ean', 'EAN'], ['code', 'Eigen artikelcode'], ['orderQty', 'Bestelhoeveelheid'], ['leadDays', 'Levertijd (dagen)']];
  const MAX_SHOWN = 400;
  const money = new Intl.NumberFormat('nl-NL', { minimumFractionDigits: 2, maximumFractionDigits: 4 });

  /**
   * Maakt tekst veilig voor in HTML.
   * @param {*} value De waarde.
   * @returns {string} De veilige tekst.
   */
  const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));

  /**
   * Een bedrag voor in de tabel (leeg als er geen is).
   * @param {?number} value Het bedrag.
   * @returns {string} De tekst.
   */
  const euro = (value) => (value === null || value === undefined || value === '' ? '–' : money.format(Number(value)));

  /**
   * Vandaag als YYYY-MM-DD (lokale tijd).
   * @returns {string} De datum.
   */
  function today() {
    const now = new Date();
    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
  }

  /**
   * Opent het venster voor de prijslijst van een leverancier.
   * @param {{ supplier: object, api: Function, toast: Function, onDone?: Function }} options De leverancier, de api-functie van de pagina (pad, { method, body }), de melding en wat er na verwerken moet gebeuren.
   * @returns {void}
   */
  function open(options) {
    const { supplier, api } = options;
    const overlay = document.createElement('div');
    overlay.className = 'xi-overlay';
    overlay.innerHTML = `<div class="xi-panel pl-panel" role="dialog" aria-modal="true" aria-label="Prijslijst importeren">
      <h2>Prijslijst importeren: ${esc(supplier.name)}</h2>
      <p class="xi-intro">Kies een Excel-bestand met de prijzen van de leverancier. Inkoop = bruto x (1 - korting); de verkoopprijs volgt via de prijsfactor van het artikel. Je ziet eerst wat er verandert; er wordt pas iets opgeslagen als je bevestigt.</p>
      <div class="form-grid pl-settings">
        <label class="field span-2">Excel-bestand (.xlsx)<input type="file" data-pl="file" accept=".xlsx"></label>
        <label class="field">Ingangsdatum<input type="date" data-pl="date" required></label>
        <label class="field">Inkoopkorting voor deze lijst (%)<input type="number" data-pl="discount" min="0" max="99.99" step="0.01" inputmode="decimal"></label>
      </div>
      <p class="xi-note" data-pl="discount-note"></p>
      <div data-pl="status" class="xi-note"></div>
      <div data-pl="mapping" hidden></div>
      <div data-pl="review" hidden></div>
      <div class="xi-actions">
        <span class="spacer"></span>
        <button type="button" class="btn primary" data-pl="apply" disabled>Bevestigen en doorvoeren</button>
        <button type="button" class="btn" data-pl="close">Sluiten</button>
      </div>
      <p data-pl="result" class="xi-result" hidden></p>
    </div>`;
    document.body.appendChild(overlay);
    /**
     * Zoekt een onderdeel van het venster op zijn data-pl-naam.
     * @param {string} name De naam.
     * @returns {Element|null} Het element.
     */
    const $ = (name) => overlay.querySelector(`[data-pl="${name}"]`);
    const state = { table: null, fileName: '', mapping: {}, preview: null, done: false };
    $('date').value = today();
    $('discount').value = supplier.defaultDiscountPct ?? '';
    $('discount-note').textContent = supplier.discountNote ? `Notitie bij de leverancier: ${supplier.discountNote}` : 'Uitzonderingen per artikel of categorie stel je in bij het wijzigen van de leverancier; die gaan voor op deze korting.';

    /**
     * Sluit het venster en ververst de pagina als er iets is verwerkt.
     * @returns {void}
     */
    const close = () => { document.removeEventListener('keydown', onKey); overlay.remove(); if (state.done && options.onDone) options.onDone(); };
    /**
     * Sluit het venster met Escape.
     * @param {KeyboardEvent} event De toets.
     * @returns {void}
     */
    function onKey(event) { if (event.key === 'Escape') close(); }
    document.addEventListener('keydown', onKey);
    $('close').onclick = close;

    /**
     * Toont een melding bij de stap.
     * @param {string} text De melding.
     * @param {boolean} [warn] Als waarschuwing.
     * @returns {void}
     */
    const say = (text, warn = false) => { const box = $('status'); box.textContent = text; box.className = `xi-note${warn ? ' warn' : ''}`; };

    /**
     * Het verzoek voor de controle of het doorvoeren, met de huidige instellingen.
     * @param {object} [extra] Extra velden (mode, apply, keuzes).
     * @returns {object} De body.
     */
    function requestBody(extra = {}) {
      const discount = $('discount').value;
      return { headers: state.table.headers, rows: state.table.rows, mapping: state.mapping, effectiveOn: $('date').value, discountPct: discount === '' ? undefined : Number(discount), fileName: state.fileName, ...extra };
    }

    /**
     * Tekent de kolomkeuze: per veld een lijst met de koppen uit het bestand.
     * @returns {void}
     */
    function renderMapping() {
      const box = $('mapping');
      box.hidden = false;
      /**
       * De keuzelijst met de koppen uit het bestand.
       * @param {string} selected De gekozen kop.
       * @returns {string} HTML van de opties.
       */
      const headerOptions = (selected) => `<option value="">(niet gebruiken)</option>${state.table.headers.map((header) => `<option value="${esc(header)}"${header === selected ? ' selected' : ''}>${esc(header || '(zonder kop)')}</option>`).join('')}`;
      box.innerHTML = `<fieldset class="form-block"><legend>Kolommen</legend>
        <p class="xi-note">Wijs aan welke kolom wat bevat. Kies de fabrikantcode en de brutoprijs (of de netto inkoopprijs). Je keuze wordt voor deze leverancier onthouden.</p>
        <div class="form-grid">${FIELD_LABELS.map(([key, label]) => `<label class="field">${label}<select data-pl-field="${key}">${headerOptions(state.mapping[key])}</select></label>`).join('')}</div></fieldset>`;
      box.querySelectorAll('[data-pl-field]').forEach((select) => {
        /**
         * Neemt de kolomkeuze over en controleert de lijst opnieuw.
         * @returns {void}
         */
        select.onchange = () => {
          state.mapping = {};
          box.querySelectorAll('[data-pl-field]').forEach((other) => { if (other.value) state.mapping[other.dataset.plField] = other.value; });
          check().catch((error) => say(error.message, true));
        };
      });
    }

    /**
     * Vraagt de controle op en toont die; een kolomkeuze die nog niet af is geeft een melding.
     * @returns {Promise<void>}
     */
    async function check() {
      state.preview = null;
      $('review').hidden = true;
      $('apply').disabled = true;
      say('Prijslijst wordt gecontroleerd…');
      try {
        state.preview = await api(`stock/price-lists/${encodeURIComponent(supplier.id)}`, { method: 'POST', body: requestBody() });
      } catch (error) {
        say(error.message, true);
        return;
      }
      say(`${state.fileName}: ${state.table.rows.length} regels gelezen. Er is nog niets opgeslagen.`);
      renderReview();
    }

    /**
     * Kleine tabel met de kolomkoppen en de regels van een groep.
     * @param {string[]} heads De koppen.
     * @param {string[]} bodyRows De regels (HTML van <tr>).
     * @returns {string} HTML.
     */
    function tableOf(heads, bodyRows) {
      const shown = bodyRows.slice(0, MAX_SHOWN).join('');
      const more = bodyRows.length > MAX_SHOWN ? `<p class="xi-note">Eerste ${MAX_SHOWN} van ${bodyRows.length} regels getoond; de rest wordt wel meegenomen.</p>` : '';
      return `<div class="xi-table-wrap"><table class="xi-table"><thead><tr>${heads.map((head) => `<th>${head}</th>`).join('')}</tr></thead><tbody>${shown}</tbody></table></div>${more}`;
    }

    /**
     * De cellen van een prijsregel: herkenning, bruto, korting en oude en nieuwe prijzen.
     * @param {object} row De regel uit de controle.
     * @returns {string} HTML van de cellen.
     */
    function priceCells(row) {
      const sale = row.newSalePrice !== null && row.newSalePrice !== undefined ? `<s>${euro(row.oldSalePrice)}</s> → <b>${euro(row.newSalePrice)}</b>` : euro(row.oldSalePrice);
      return `<td>${esc(row.code)}<div class="xi-note">${esc(row.name)}</div></td><td class="num">${euro(row.grossPrice)}</td><td class="num">${row.discountPct === null ? '–' : `${money.format(row.discountPct)}%`}</td>
        <td class="num"><s>${euro(row.oldCostPrice)}</s> → <b>${euro(row.price)}</b></td><td class="num">${sale}</td>`;
    }

    /**
     * Tekent het controleoverzicht in groepen.
     * @returns {void}
     */
    function renderReview() {
      const { preview } = state;
      const box = $('review');
      box.hidden = false;
      const rows = preview.rows;
      const changed = rows.filter((row) => ['nieuw', 'wijzigt'].includes(row.status) && !row.manual);
      const manual = rows.filter((row) => ['nieuw', 'wijzigt'].includes(row.status) && row.manual);
      const unknown = rows.filter((row) => row.status === 'onbekend');
      const errors = rows.filter((row) => row.status === 'fout');
      const priceHeads = ['Herkenning', 'Bruto', 'Korting', 'Inkoop (oud → nieuw)', 'Verkoop (oud → nieuw)'];
      const when = preview.deferred ? `De prijzen gaan in op ${esc(preview.effectiveOn)} (klaargezet tot die dag).` : 'De prijzen gaan meteen in.';
      /**
       * De cel met het vinkje van een regel.
       * @param {number} line Het regelnummer.
       * @param {boolean} checked Of het vinkje aan staat.
       * @returns {string} HTML van de cel.
       */
      const checkCell = (line, checked) => `<td><input type="checkbox" data-pl-line="${line}" ${checked ? 'checked' : ''} aria-label="Regel ${line} doorvoeren"></td>`;
      const groups = [];
      groups.push(`<details open><summary>Gewijzigd (${changed.length})</summary>${changed.length ? tableOf(['Aan'].concat(priceHeads), changed.map((row) => `<tr>${checkCell(row.line, true)}${priceCells(row)}</tr>`)) : '<p class="xi-note">Geen wijzigingen.</p>'}</details>`);
      if (manual.length) groups.push(`<details open><summary>Handmatig aangepast sinds de vorige import (${manual.length})</summary><p class="xi-note warn">De inkoopprijs van deze artikelen is na de vorige prijslijst met de hand gewijzigd. Vink aan welke je wilt overschrijven.</p>${tableOf(['Overschrijven'].concat(priceHeads), manual.map((row) => `<tr>${checkCell(row.line, false)}${priceCells(row)}</tr>`))}</details>`);
      groups.push(`<details ${unknown.length ? 'open' : ''}><summary>Nieuw, code onbekend (${unknown.length})</summary>${unknown.length ? `<p class="xi-note warn">Er wordt nooit automatisch gekoppeld. Kies per regel: overslaan, koppelen aan een bestaand artikel (het voorstel is op omschrijving) of toevoegen als nieuw artikel (staat niet in de webshop en heeft nog geen categorie).</p>${tableOf(['Fabrikantcode', 'Inkoop', 'Keuze'], unknown.map((row) => `<tr><td>${esc(row.code)}<div class="xi-note">${esc(row.name)}</div></td><td class="num">${euro(row.price)}</td><td>${unknownChoice(row)}</td></tr>`))}` : '<p class="xi-note">Alle codes zijn herkend.</p>'}</details>`);
      groups.push(`<details ${preview.vanished.length ? 'open' : ''}><summary>Vervallen (${preview.vanished.length})</summary>${preview.vanished.length ? `<p class="xi-note">Bij deze leverancier gekoppeld en eerder via een prijslijst bijgewerkt, maar niet meer in deze lijst.</p>${tableOf(['Archiveren', 'Artikel', 'Fabrikantcode'], preview.vanished.map((entry) => `<tr><td>${entry.canArchive ? `<input type="checkbox" data-pl-archive="${esc(entry.itemId)}" aria-label="${esc(entry.code)} archiveren">` : '<span class="xi-note">heeft nog een andere leverancier</span>'}</td><td>${esc(entry.code)}<div class="xi-note">${esc(entry.name)}</div></td><td>${esc(entry.supplierSku)}</td></tr>`))}` : '<p class="xi-note">Geen vervallen artikelen.</p>'}</details>`);
      if (errors.length) groups.push(`<details open><summary>Met fouten (${errors.length})</summary>${tableOf(['Regel', 'Herkenning', 'Probleem'], errors.map((row) => `<tr><td>${row.line}</td><td>${esc(row.code)}</td><td class="xi-problem">${esc(row.problems.join(' '))}</td></tr>`))}<label class="xi-note"><input type="checkbox" data-pl="skip"> Regels met fouten overslaan</label></details>`);
      box.innerHTML = `<div class="xi-counts"><div class="xi-count wijzigt"><b>${changed.length + manual.length}</b>Wijzigt</div><div class="xi-count"><b>${preview.counts.ongewijzigd || 0}</b>Ongewijzigd</div><div class="xi-count onbekend"><b>${unknown.length}</b>Onbekend</div><div class="xi-count"><b>${preview.vanished.length}</b>Vervallen</div><div class="xi-count fout"><b>${errors.length}</b>Fouten</div></div>
        <p class="xi-note">${when}</p>${groups.join('')}`;
      box.querySelectorAll('[data-pl-choice]').forEach((select) => {
        /**
         * Toont het veld voor de artikelcode alleen bij de keuze koppelen.
         * @returns {void}
         */
        select.onchange = () => { const target = box.querySelector(`[data-pl-suggest="${select.dataset.plChoice}"]`); if (target) target.hidden = select.value !== 'link'; };
      });
      const skip = box.querySelector('[data-pl="skip"]');
      if (skip) skip.onchange = updateApply;
      updateApply();
    }

    /**
     * De keuze voor een onbekende regel: overslaan, koppelen (met voorstel of een artikelcode) of nieuw artikel.
     * @param {object} row De onbekende regel.
     * @returns {string} HTML.
     */
    function unknownChoice(row) {
      const suggestions = row.suggestions.map((item) => `<option value="${esc(item.code)}">${esc(item.code)} – ${esc(item.name)}</option>`).join('');
      return `<select data-pl-choice="${row.line}" aria-label="Keuze voor regel ${row.line}"><option value="skip">Overslaan</option><option value="link">Koppelen aan bestaand artikel</option><option value="create">Toevoegen als nieuw artikel</option></select>
        <span data-pl-suggest="${row.line}" hidden><input data-pl-code="${row.line}" list="pl-suggest-${row.line}" placeholder="Artikelcode" maxlength="40" value="${esc(row.suggestions[0] ? row.suggestions[0].code : '')}" aria-label="Artikelcode voor regel ${row.line}"><datalist id="pl-suggest-${row.line}">${suggestions}</datalist></span>`;
    }

    /**
     * Zet de knop Bevestigen aan zodra er een controle is en fouten bewust worden overgeslagen.
     * @returns {void}
     */
    function updateApply() {
      const skip = $('review').querySelector('[data-pl="skip"]');
      const hasErrors = state.preview && state.preview.counts.fout > 0;
      $('apply').disabled = state.done || !state.preview || (hasErrors && !(skip && skip.checked));
    }

    /**
     * Leest de keuzes uit het overzicht: uitgevinkte regels, te overschrijven handmatige regels, koppelingen, nieuwe artikelen en te archiveren artikelen.
     * @returns {object} De keuzes voor het verzoek, of een fout als een koppeling geen artikelcode heeft.
     */
    function readChoices() {
      const box = $('review');
      const exclude = [];
      const overwrite = [];
      const manualLines = new Set(state.preview.rows.filter((row) => row.manual).map((row) => row.line));
      box.querySelectorAll('[data-pl-line]').forEach((input) => {
        const line = Number(input.dataset.plLine);
        if (manualLines.has(line)) { if (input.checked) overwrite.push(line); } else if (!input.checked) exclude.push(line);
      });
      const links = [];
      const creates = [];
      for (const select of box.querySelectorAll('[data-pl-choice]')) {
        const line = Number(select.dataset.plChoice);
        if (select.value === 'create') creates.push(line);
        if (select.value === 'link') {
          const code = box.querySelector(`[data-pl-code="${line}"]`).value.trim();
          if (!code) throw new Error(`Regel ${line}: vul de artikelcode in waaraan je wilt koppelen.`);
          links.push({ line, itemCode: code });
        }
      }
      const archive = [...box.querySelectorAll('[data-pl-archive]')].filter((input) => input.checked).map((input) => input.dataset.plArchive);
      return { exclude, overwrite, links, creates, archive };
    }

    /**
     * Voert de prijslijst door en toont het resultaat.
     * @returns {Promise<void>}
     */
    $('apply').onclick = async () => {
      $('apply').disabled = true;
      const result = $('result');
      try {
        const choices = readChoices();
        const skip = $('review').querySelector('[data-pl="skip"]');
        const out = await api(`stock/price-lists/${encodeURIComponent(supplier.id)}`, { method: 'POST', body: requestBody({ ...choices, apply: true, skipErrors: Boolean(skip && skip.checked) }) });
        state.done = true;
        const failed = out.failed && out.failed.length ? ` ${out.failed.length} regel(s) mislukten: ${out.failed.slice(0, 5).map((item) => `${item.line ? `regel ${item.line}: ` : ''}${item.message}`).join('; ')}.` : '';
        const parts = [`${out.updated + out.created} doorgevoerd`, `${out.scheduled} klaargezet voor ${state.preview.effectiveOn}`, `${out.linked} gekoppeld`, `${out.createdItems} nieuw artikel`, `${out.archived} gearchiveerd`, `${out.unchanged} ongewijzigd`];
        result.hidden = false;
        result.className = `xi-result${failed ? ' err' : ''}`;
        result.textContent = `Klaar: ${parts.join(', ')}.${failed}`;
        $('review').hidden = true;
        $('mapping').hidden = true;
        $('file').value = '';
        say('De prijslijst is verwerkt.');
      } catch (error) {
        result.hidden = false;
        result.className = 'xi-result err';
        result.textContent = error.message;
        updateApply();
      }
    };

    /**
     * Controleert de lijst opnieuw als de ingangsdatum of de korting wijzigt.
     * @returns {void}
     */
    const recheck = () => { if (state.table) check().catch((error) => say(error.message, true)); };
    $('date').onchange = recheck;
    $('discount').onchange = recheck;

    /**
     * Leest het gekozen bestand, haalt de voorgestelde of onthouden kolomkeuze op en controleert de lijst als de kolommen compleet zijn.
     * @returns {Promise<void>}
     */
    $('file').onchange = async () => {
      const file = $('file').files[0];
      if (!file) return;
      $('result').hidden = true;
      state.preview = null;
      state.done = false;
      $('review').hidden = true;
      say('Bestand wordt gelezen…');
      try {
        state.table = await root.AquatechExcelImport.readFile(file);
        state.fileName = file.name;
        const columns = await api(`stock/price-lists/${encodeURIComponent(supplier.id)}`, { method: 'POST', body: { headers: state.table.headers, rows: state.table.rows, mode: 'columns' } });
        state.mapping = columns.mapping || {};
        renderMapping();
        if (columns.ready) await check(); else say(columns.message || 'Kies de kolommen.', true);
      } catch (error) {
        $('mapping').hidden = true;
        say(error.message, true);
      }
    };
  }

  root.AquatechPriceList = { open };
})(window);
