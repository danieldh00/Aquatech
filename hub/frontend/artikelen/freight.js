// Vracht (module Artikelen, tabblad Vracht): de standaard voor het vrachtpercentage en de eenheden (laadmeters) instellen,
// een vrachtfactuur boeken op een of meer ontvangsten met een voorbeeld van de verdeling, en de geboekte facturen bekijken.
// Praat met /api/stock/freight/* (lezen en boeken: recht voorraad; instelling opslaan: recht beheer).
(function () {
  const context = { api: null, toast: null, esc: null, nl: null, eur: null };
  const state = { settings: null, units: [], layers: [], chosen: new Set(), preview: null };
  const SOURCE_LABELS = { geschat: 'Geschat', handmatig: 'Handmatig', factuur: 'Factuur' };

  /**
   * Zoekt het eerste element dat bij de selector past.
   * @param {string} selector CSS-selector
   * @param {ParentNode} scope waarbinnen gezocht wordt (standaard het document)
   * @returns {Element|null} het gevonden element
   */
  const $ = (selector, scope = document) => scope.querySelector(selector);

  /**
   * Een datum (ISO-tijd) als dag-maand-jaar.
   * @param {string} value De tijd, of een datum.
   * @returns {string} De datum in Nederlandse notatie.
   */
  const day = (value) => (value ? String(value).slice(0, 10).split('-').reverse().join('-') : '');

  /**
   * Laadt de instelling, de ontvangsten en de facturen en tekent het tabblad.
   * @returns {Promise<void>}
   */
  async function load() {
    const [settings, layers, invoices] = await Promise.all([
      context.api('stock/freight/settings'),
      context.api(`stock/freight/layers?q=${encodeURIComponent($('#fr-search').value.trim())}${$('#fr-all').checked ? '&all=1' : ''}`),
      context.api('stock/freight/invoices'),
    ]);
    state.settings = settings;
    state.units = settings.units.map((unit) => ({ ...unit }));
    state.layers = layers.items;
    state.chosen = new Set([...state.chosen].filter((id) => state.layers.some((layer) => layer.layerId === id)));
    renderSettings();
    renderLayers();
    renderInvoices(invoices.items);
  }

  /** Tekent het formulier met de instelling. */
  function renderSettings() {
    const form = $('#fr-settings');
    form.defaultPct.value = state.settings.defaultPct;
    $('#fr-units').innerHTML = state.units.map((unit, index) => `<div class="pf-rule">
      <input type="text" value="${context.esc(unit.label)}" maxlength="40" data-unit="${index}" data-field="label" aria-label="Naam van de eenheid">
      <input type="number" min="0.01" max="30" step="0.01" inputmode="decimal" value="${context.esc(unit.ldm)}" data-unit="${index}" data-field="ldm" aria-label="Laadmeters per eenheid">
      <button class="btn small" type="button" data-remove-unit="${index}" aria-label="Eenheid verwijderen">✕</button></div>`).join('');
  }

  /**
   * Bewaart de instelling.
   * @param {SubmitEvent} event het verzenden
   * @returns {Promise<void>}
   */
  async function submitSettings(event) {
    event.preventDefault();
    const form = $('#fr-settings');
    $('.err', form).textContent = '';
    try {
      const units = state.units.map((unit) => ({ key: unit.key, label: unit.label, ldm: Number(unit.ldm) }));
      state.settings = await context.api('stock/freight/settings', { method: 'PUT', body: { defaultPct: Number(form.defaultPct.value), units } });
      state.units = state.settings.units.map((unit) => ({ ...unit }));
      context.toast('Vrachtinstelling opgeslagen');
      renderSettings();
    } catch (error) {
      $('.err', form).textContent = error.message;
    }
  }

  /** Tekent de lijst met ontvangsten waar een vrachtfactuur bij kan horen. */
  function renderLayers() {
    const { esc, nl, eur } = context;
    $('#fr-layers').innerHTML = `<thead><tr><th></th><th>Ontvangen</th><th>Artikel</th><th class="num">Aantal</th><th class="num">Inkoopprijs</th><th class="num">Vracht per stuk</th><th>Bron</th><th>Opmerking</th></tr></thead>`
      + (state.layers.length ? `<tbody>${state.layers.map((layer) => `<tr>
        <td><input type="checkbox" data-layer="${esc(layer.layerId)}" aria-label="Kies ontvangst"${state.chosen.has(layer.layerId) ? ' checked' : ''}></td>
        <td>${esc(day(layer.receivedAt))}</td><td><b>${esc(layer.code)}</b> ${esc(layer.name)}</td><td class="num">${nl(layer.qty)}</td>
        <td class="num">${layer.unitCost == null ? '–' : eur(layer.unitCost)}</td><td class="num">${layer.freightUnitCost == null ? '–' : eur(layer.freightUnitCost)}</td>
        <td>${esc(SOURCE_LABELS[layer.freightSource] || '')}${layer.invoices ? ` ${esc(layer.invoices)}` : ''}</td><td class="muted">${esc(layer.note)}</td></tr>`).join('')}</tbody>`
        : '<tbody><tr><td class="empty" colspan="8">Geen ontvangsten zonder vrachtfactuur gevonden.</td></tr></tbody>');
    $('#fr-chosen').textContent = state.chosen.size ? `${state.chosen.size} ontvangst${state.chosen.size === 1 ? '' : 'en'} gekozen` : 'Kies de ontvangsten waar de factuur bij hoort.';
  }

  /**
   * Tekent de geboekte vrachtfacturen.
   * @param {object[]} items De facturen.
   */
  function renderInvoices(items) {
    const { esc, eur } = context;
    $('#fr-invoices').innerHTML = `<thead><tr><th>Datum</th><th>Vervoerder</th><th>Factuur</th><th class="num">Bedrag excl. btw</th><th class="num">Ontvangsten</th><th>Opmerking</th></tr></thead>`
      + (items.length ? `<tbody>${items.map((invoice) => `<tr><td>${esc(day(invoice.invoiceDate))}</td><td>${esc(invoice.carrier)}</td><td>${esc(invoice.invoiceNumber)}</td>
        <td class="num">${eur(invoice.amount)}</td><td class="num">${esc(invoice.layers ?? '')}</td><td class="muted">${esc(invoice.note)}</td></tr>`).join('')}</tbody>`
        : '<tbody><tr><td class="empty" colspan="6">Nog geen vrachtfacturen geboekt.</td></tr></tbody>');
  }

  /**
   * Leest de factuurvelden uit het formulier.
   * @returns {object} De invoer voor de API.
   */
  function readInvoice() {
    const form = $('#fr-form');
    return {
      amount: Number(String(form.amount.value).replace(',', '.')), carrier: form.carrier.value.trim(), invoiceNumber: form.invoiceNumber.value.trim(),
      invoiceDate: form.invoiceDate.value, note: form.note.value.trim(), layerIds: [...state.chosen],
    };
  }

  /**
   * Toont de verdeling van het bedrag over de gekozen ontvangsten.
   * @param {object} result Het voorbeeld van de server.
   */
  function renderPreview(result) {
    const { esc, nl, eur } = context;
    const basis = result.basis === 'inkoopwaarde' ? 'naar inkoopwaarde' : 'volgens de regels per artikel';
    $('#fr-preview').innerHTML = `<p class="muted small">Verdeling ${basis}.</p>${result.warnings.map((text) => `<p class="warn small">${esc(text)}</p>`).join('')}
      <div class="tablewrap"><table class="grid"><thead><tr><th>Artikel</th><th class="num">Aantal</th><th>Regel</th><th class="num">Vracht</th><th class="num">Per stuk</th></tr></thead><tbody>${result.lines.map((line) => `<tr>
        <td><b>${esc(line.code)}</b> ${esc(line.name)}</td><td class="num">${nl(line.qty)}</td>
        <td>${esc(line.rule.mode === 'percentage' ? `${nl(line.rule.pct)}%` : line.rule.mode === 'per_eenheid' ? `${nl(line.rule.perQty)} per ${line.rule.unit}` : '')}</td>
        <td class="num">${eur(line.amount)}</td><td class="num">${eur(line.perUnit)}</td></tr>`).join('')}</tbody></table></div>`;
  }

  /**
   * Rekent de verdeling uit zonder te boeken.
   * @returns {Promise<void>}
   */
  async function previewInvoice() {
    const form = $('#fr-form');
    $('.err', form).textContent = '';
    try {
      renderPreview(await context.api('stock/freight/preview', { method: 'POST', body: readInvoice() }));
    } catch (error) {
      $('.err', form).textContent = error.message;
    }
  }

  /**
   * Boekt de vrachtfactuur en ververst het tabblad.
   * @param {SubmitEvent} event het verzenden
   * @returns {Promise<void>}
   */
  async function submitInvoice(event) {
    event.preventDefault();
    const form = $('#fr-form');
    $('.err', form).textContent = '';
    try {
      await context.api('stock/freight/invoices', { method: 'POST', body: readInvoice() });
      context.toast('Vrachtfactuur geboekt: de kostprijs van de ontvangsten is bijgewerkt');
      state.chosen.clear();
      form.reset();
      $('#fr-preview').innerHTML = '';
      await load();
    } catch (error) {
      $('.err', form).textContent = error.message;
    }
  }

  const RULE_SOURCES = { artikel: 'het artikel zelf', artikelgroep: 'de artikelgroep', categorie: 'de categorie', hoofdcategorie: 'de hoofdcategorie', standaard: 'het standaardpercentage' };

  /**
   * Tekent de velden van een vrachtregel (bij een artikel of een categorie) en zet de velden die bij de gekozen regel horen aan of uit.
   * @param {HTMLFormElement} form Het formulier met mode, pct, perQty en unit.
   * @param {{ rule: object, resolved: object, settings: object }} view De regel van de server.
   * @param {HTMLElement|null} resolvedBox Plek voor de uitleg welke regel geldt.
   */
  function fillRule(form, view, resolvedBox) {
    form.unit.innerHTML = view.settings.units.map((unit) => `<option value="${context.esc(unit.key)}">${context.esc(unit.label)}</option>`).join('');
    form.mode.value = view.rule.mode || '';
    form.pct.value = view.rule.pct == null ? '' : view.rule.pct;
    form.perQty.value = view.rule.perQty == null ? '' : view.rule.perQty;
    form.unit.value = view.rule.unit || (view.settings.units[0] ? view.settings.units[0].key : '');
    toggleFields(form);
    if (!resolvedBox) return;
    const { resolved } = view;
    const text = resolved.mode === 'per_eenheid' ? `${context.nl(resolved.perQty)} stuks per ${resolved.unit}` : `${context.nl(resolved.pct)}% van de inkoopwaarde`;
    resolvedBox.textContent = `Nu geldt: ${text} (van ${RULE_SOURCES[resolved.source] || 'de standaard'}).${resolved.warning ? ` ${resolved.warning}` : ''}`;
  }

  /**
   * Toont alleen de velden die bij de gekozen regel horen.
   * @param {HTMLFormElement} form Het formulier met de regel.
   */
  function toggleFields(form) {
    form.querySelectorAll('[data-mode]').forEach((field) => { field.hidden = field.dataset.mode !== form.mode.value; });
  }

  /**
   * Leest een vrachtregel uit een formulier.
   * @param {HTMLFormElement} form Het formulier met de regel.
   * @returns {object} De regel voor de API.
   */
  function readRule(form) {
    return { mode: form.mode.value, pct: form.pct.value === '' ? null : Number(form.pct.value), perQty: form.perQty.value === '' ? null : Number(form.perQty.value), unit: form.unit.value };
  }

  /**
   * Toont de vrachtregel bij een artikel (niet bij een artikelgroep: die heeft zelf geen voorraad maar wel een regel voor zijn subartikelen).
   * @param {object} item Het artikel.
   * @returns {Promise<void>}
   */
  async function showItem(item) {
    const section = $('#d-freight');
    state.item = item;
    section.hidden = false;
    $('#d-freight-err').textContent = '';
    const view = await context.api(`stock/items/${encodeURIComponent(item.id)}/freight`);
    if (!state.item || state.item.id !== item.id) return;
    fillRule($('#d-freight-form'), view, $('#d-freight-resolved'));
  }

  /**
   * Toont een vrachtregel in een eigen formulier (gebruikt door het scherm met categorieën).
   * @param {HTMLFormElement} form Het formulier met de regel.
   * @param {string} categoryId Id van de categorie.
   * @returns {Promise<void>}
   */
  async function showCategory(form, categoryId) {
    fillRule(form, await context.api(`stock/categories/${encodeURIComponent(categoryId)}/freight`), null);
  }

  /**
   * Bewaart een vrachtregel.
   * @param {string} path Het adres van de regel (artikel of categorie).
   * @param {HTMLFormElement} form Het formulier met de regel.
   * @returns {Promise<object>} De nieuwe stand van de server.
   */
  async function saveRule(path, form) {
    return context.api(path, { method: 'PUT', body: readRule(form) });
  }

  /**
   * Hangt de gebeurtenissen aan het tabblad.
   * @param {{ api: Function, toast: Function, esc: Function, nl: Function, eur: Function }} options Hulpfuncties van de pagina.
   * @returns {void}
   */
  function setup(options) {
    Object.assign(context, options);
    $('#fr-settings').onsubmit = submitSettings;
    $('#d-freight-form').addEventListener('change', (event) => { if (event.target.name === 'mode') toggleFields($('#d-freight-form')); });
    /**
     * Bewaart de vrachtregel van het artikel.
     * @param {SubmitEvent} event het verzenden
     */
    $('#d-freight-form').onsubmit = async (event) => {
      event.preventDefault();
      $('#d-freight-err').textContent = '';
      try {
        fillRule($('#d-freight-form'), await saveRule(`stock/items/${encodeURIComponent(state.item.id)}/freight`, $('#d-freight-form')), $('#d-freight-resolved'));
        context.toast('Vrachtregel opgeslagen');
      } catch (error) {
        $('#d-freight-err').textContent = error.message;
      }
    };
    $('#fr-form').onsubmit = submitInvoice;
    $('#fr-preview-button').onclick = previewInvoice;
    /** Voegt een lege eenheid toe aan de instelling. */
    $('#fr-add-unit').onclick = () => { state.units.push({ key: '', label: 'Nieuwe eenheid', ldm: 1 }); renderSettings(); };
    $('#fr-settings').addEventListener('input', (event) => {
      const target = event.target;
      if (target.dataset && target.dataset.unit != null && state.units[Number(target.dataset.unit)]) state.units[Number(target.dataset.unit)][target.dataset.field] = target.value;
    });
    $('#fr-settings').addEventListener('click', (event) => {
      const button = event.target.closest('[data-remove-unit]');
      if (!button) return;
      state.units.splice(Number(button.dataset.removeUnit), 1);
      renderSettings();
    });
    $('#fr-layers').addEventListener('change', (event) => {
      const id = event.target.dataset && event.target.dataset.layer;
      if (!id) return;
      if (event.target.checked) state.chosen.add(id); else state.chosen.delete(id);
      $('#fr-chosen').textContent = state.chosen.size ? `${state.chosen.size} ontvangst${state.chosen.size === 1 ? '' : 'en'} gekozen` : 'Kies de ontvangsten waar de factuur bij hoort.';
    });
    /** Zoekt de ontvangsten opnieuw, kort na de laatste toets. */
    $('#fr-search').oninput = () => { clearTimeout(state.timer); state.timer = setTimeout(() => load().catch((error) => context.toast(error.message, true)), 300); };
    /**
     * Toont ook de ontvangsten die al een vrachtfactuur hebben, of juist niet.
     * @returns {Promise<void>}
     */
    $('#fr-all').onchange = () => load().catch((error) => context.toast(error.message, true));
  }

  window.ArtikelenFreight = { setup, load, showItem, showCategory, saveRule, toggleFields };
})();
