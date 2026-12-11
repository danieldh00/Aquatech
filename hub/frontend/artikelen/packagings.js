// Blok Verpakkingen bij een artikel: grotere verkoopeenheden (doos, pallet) met aantal, eigen prijs, EAN en doelgroep.
(function () {
  /**
   * Zoekt het eerste element dat bij de selector past.
   * @param {string} selector De CSS-selector.
   * @param {ParentNode} [root] Waarin gezocht wordt.
   * @returns {Element|null} Het element.
   */
  const $ = (selector, root = document) => root.querySelector(selector);
  const context = {};
  const state = { item: null, lines: [], loaded: false, onHand: 0, breakdown: { parts: [], rest: 0 } };
  const AUDIENCES = [['iedereen', 'Iedereen'], ['zakelijk', 'Zakelijk'], ['groothandel', 'Groothandel']];

  /**
   * Zet Bewaren en Toevoegen uit zolang de verpakkingen nog laden.
   * @param {boolean} busy true tijdens het laden
   */
  function setBusy(busy) {
    $('#d-packagings button[data-save]').disabled = busy;
    $('#pk-add').disabled = busy;
  }

  /**
   * Toont het blok bij een artikel (niet bij een artikelgroep met subartikelen).
   * @param {object} item Het artikel.
   * @returns {Promise<void>}
   */
  async function showItem(item) {
    const section = $('#d-packagings');
    state.item = item;
    state.lines = [];
    state.loaded = false;
    $('#d-pk-table').innerHTML = '';
    setBusy(true);
    section.hidden = Boolean(item.isGroup);
    $('.err', section).textContent = '';
    if (item.isGroup) return;
    let result;
    try {
      result = await context.api(`stock/items/${encodeURIComponent(item.id)}/packagings`);
    } catch (error) {
      // Bewaren blijft uit: er is niets geladen om te bewaren.
      if (state.item && state.item.id === item.id) $('.err', section).textContent = error.message;
      return;
    }
    if (!state.item || state.item.id !== item.id) return;
    takeResult(result);
    state.loaded = true;
    setBusy(Boolean(item.archived));
    render();
  }

  /**
   * Neemt het antwoord van de server over: regels, voorraad van het artikel en de uitsplitsing.
   * @param {{ items: object[], onHand: number, breakdown: object }} result Het antwoord.
   */
  function takeResult(result) {
    state.lines = result.items;
    state.onHand = result.onHand;
    state.breakdown = result.breakdown || { parts: [], rest: 0 };
  }

  /**
   * Het aantal basiseenheden van een regel: eigen aantal, of het aantal van de onderliggende verpakking × aantal.
   * @param {object} line De regel.
   * @param {number} [depth] Teller tegen een kring.
   * @returns {number} Het aantal, of 0 zolang het niet te berekenen is.
   */
  function factorOf(line, depth = 0) {
    if (!line.parentCode) return Number(line.factor) || 0;
    const parent = state.lines.find((other) => other !== line && String(other.code).toUpperCase() === String(line.parentCode).toUpperCase());
    return parent && depth < 5 ? factorOf(parent, depth + 1) * (Number(line.parentQty) || 0) : 0;
  }

  /**
   * Tekst voor de voorraad van het artikel in verpakkingen: "12 × Doos + 4 × Zak + 3 st".
   * @returns {string} De uitsplitsing, leeg zonder verpakkingen.
   */
  function breakdownText() {
    const { esc } = context;
    if (!state.lines.length) return '';
    const parts = state.breakdown.parts.map((part) => `${part.count} × ${esc(part.name)}`);
    if (state.breakdown.rest > 0 || !parts.length) parts.push(`${state.breakdown.rest} ${esc(state.item.unit)}`);
    return `Voorraad ${state.onHand} ${esc(state.item.unit)} = ${parts.join(' + ')}`;
  }

  /**
   * Keuzelijst "bestaat uit": de basiseenheid of een andere verpakking van dit artikel.
   * @param {object} line De regel.
   * @returns {string} HTML van de select en het aantal.
   */
  function parentCell(line) {
    const { esc } = context;
    const options = state.lines.filter((other) => other !== line && String(other.code).trim()).map((other) => `<option value="${esc(other.code)}"${String(line.parentCode || '').toUpperCase() === String(other.code).toUpperCase() ? ' selected' : ''}>${esc(other.code)}</option>`).join('');
    return `<div class="pk-parent"><select data-field="parentCode" aria-label="Bestaat uit"><option value="">${esc(state.item.unit)} (basis)</option>${options}</select>
      <input data-field="parentQty" type="number" min="2" step="1" inputmode="numeric" value="${esc(line.parentQty || '')}" aria-label="Aantal van de onderliggende verpakking"${line.parentCode ? '' : ' hidden'}></div>`;
  }

  /** Tekent de verpakkingsregels. */
  function render() {
    const { esc } = context;
    const item = state.item;
    $('#d-pk-table').innerHTML = state.lines.length ? `<thead><tr><th>Code</th><th>Naam</th><th>Bestaat uit</th><th class="num">Aantal (${esc(item.unit)})</th><th class="num">Voorraad</th><th class="num">Kostprijs (€)</th><th class="num">Prijs (€ excl.)</th><th class="num">Zakelijk (€ excl.)</th><th>EAN</th><th>Zichtbaar voor</th><th>Actief</th><th></th></tr></thead>
      <tbody>${state.lines.map((line, index) => `<tr data-line="${index}">
        <td><input data-field="code" value="${esc(line.code)}" maxlength="40" aria-label="Code"></td>
        <td><input data-field="name" value="${esc(line.name)}" maxlength="40" aria-label="Naam"></td>
        <td>${parentCell(line)}</td>
        <td class="num"><input data-field="factor" type="number" min="2" step="1" inputmode="numeric" value="${esc(line.parentCode ? factorOf(line) || '' : line.factor)}" aria-label="Aantal per verpakking"${line.parentCode ? ' readonly' : ''}></td>
        <td class="num" data-derived="stock">${line.stock == null ? '' : esc(line.stock)}</td>
        <td class="num" data-derived="cost">${line.costPrice == null ? '' : esc(line.costPrice.toFixed(2).replace('.', ','))}</td>
        <td class="num"><input data-field="salePrice" type="number" min="0" step="0.01" inputmode="decimal" value="${line.salePrice == null ? '' : line.salePrice}" placeholder="aantal × stukprijs" aria-label="Prijs"></td>
        <td class="num"><input data-field="businessPrice" type="number" min="0" step="0.01" inputmode="decimal" value="${line.businessPrice == null ? '' : line.businessPrice}" placeholder="zoals prijs" aria-label="Zakelijke prijs"></td>
        <td><input data-field="ean" value="${esc(line.ean || '')}" maxlength="14" inputmode="numeric" aria-label="EAN"></td>
        <td><select data-field="audience" aria-label="Zichtbaar voor">${AUDIENCES.map(([key, label]) => `<option value="${key}"${line.audience === key ? ' selected' : ''}>${label}</option>`).join('')}</select></td>
        <td><input type="checkbox" data-field="active" ${line.active ? 'checked' : ''} aria-label="Actief"></td>
        <td class="num"><button class="btn small danger" type="button" data-drop="${index}">Weghalen</button></td></tr>`).join('')}</tbody>`
      : '<tbody><tr><td class="muted">Nog geen verpakkingen bij dit artikel.</td></tr></tbody>';
    $('#pk-breakdown').innerHTML = breakdownText();
    $('#d-packagings .row').hidden = Boolean(item.archived);
  }

  /** Neemt de ingevulde velden over in de regels (voor weghalen of toevoegen). */
  function readLines() {
    document.querySelectorAll('#d-pk-table tr[data-line]').forEach((row) => {
      const line = state.lines[Number(row.dataset.line)];
      for (const field of ['code', 'name', 'factor', 'parentCode', 'parentQty', 'salePrice', 'businessPrice', 'ean', 'audience']) line[field] = row.querySelector(`[data-field=${field}]`).value;
      line.active = row.querySelector('[data-field=active]').checked;
    });
  }

  /**
   * Bewaart de verpakkingen van het artikel.
   * @returns {Promise<void>}
   */
  async function save() {
    if (!state.loaded) return;
    const errorBox = $('#d-packagings .err');
    errorBox.textContent = '';
    readLines();
    try {
      const result = await context.api(`stock/items/${encodeURIComponent(state.item.id)}/packagings`, { method: 'PUT', body: { packagings: state.lines } });
      takeResult(result);
      render();
      context.toast('Verpakkingen bewaard');
    } catch (error) {
      errorBox.textContent = error.message;
    }
  }

  /**
   * Koppelt de knoppen.
   * @param {{ api: Function, toast: Function, esc: Function }} options Hulpfuncties van de pagina.
   */
  function setup(options) {
    Object.assign(context, options);
    /** Bewaart de verpakkingen. */
    $('#d-packagings button[data-save]').onclick = () => { save(); };
    /** Zet een lege regel bij (pas bewaard met Bewaren). */
    $('#pk-add').onclick = () => {
      readLines();
      state.lines.push({ code: '', name: '', factor: '', parentCode: '', parentQty: '', salePrice: null, businessPrice: null, ean: '', audience: 'iedereen', active: true });
      render();
    };
    /**
     * Een andere onderliggende verpakking kiezen toont of verbergt het aantal en rekent het totaal opnieuw uit.
     * @param {Event} event de wijziging
     */
    $('#d-pk-table').onchange = (event) => {
      if (!event.target.matches('[data-field=parentCode], [data-field=parentQty]')) return;
      readLines();
      render();
    };
    /**
     * Haalt een regel weg (pas bewaard met Bewaren).
     * @param {MouseEvent} event de klik
     */
    $('#d-pk-table').onclick = (event) => {
      const button = event.target.closest('[data-drop]');
      if (!button) return;
      readLines();
      state.lines.splice(Number(button.dataset.drop), 1);
      render();
    };
  }

  window.ArtikelenPackagings = { setup, showItem };
})();
