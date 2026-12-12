// Selectie en bulkacties in de voorraadlijst (module Artikelen): meerdere artikelen tegelijk archiveren of etiketten printen.
// De lijst zelf staat in artikelen.js; dit bestand tekent het vinkje per rij en de balk, en praat met bestaande routes
// (PUT stock/items/:id voor archiveren, ItemLabels.print voor etiketten).
(function () {
  const selected = new Set();
  let context = null;
  let visibleItems = [];
  let templatesReady = false;
  /** Hoeveel artikelen in één keer gearchiveerd mogen worden (elk een eigen verzoek). */
  const MAX_ARCHIVE = 100;

  /**
   * Zoekt een element op id binnen de pagina.
   * @param {string} id Het id zonder #.
   * @returns {HTMLElement|null} Het element.
   */
  const byId = (id) => document.getElementById(id);

  /**
   * Maakt tekst veilig voor HTML.
   * @param {*} text De tekst.
   * @returns {string} De tekst met &, <, > en " als entiteit.
   */
  const escapeHtml = (text) => String(text).replace(/[&<>"]/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[character]));

  /**
   * Zet een artikel in of uit de selectie. Een artikelgroep neemt al zijn subartikelen mee; een subartikel zet zijn groep aan als alle
   * subartikelen aan staan en anders uit.
   * @param {Set<string>} chosen De selectie (wordt aangepast).
   * @param {object} item Het artikel waarvan het vinkje is omgezet.
   * @param {boolean} checked De nieuwe stand van het vinkje.
   * @param {object[]} allItems Alle artikelen (ook ingeklapte subartikelen).
   * @returns {void}
   */
  function applyToggle(chosen, item, checked, allItems) {
    /**
     * Zet één id aan of uit.
     * @param {string} id Het id.
     * @returns {void}
     */
    const mark = (id) => { if (checked) chosen.add(id); else chosen.delete(id); };
    mark(item.id);
    if (item.isGroup) {
      for (const subItem of allItems) if (subItem.groupId === item.id) mark(subItem.id);
    } else if (item.groupId) {
      const siblings = allItems.filter((candidate) => candidate.groupId === item.groupId);
      if (siblings.every((sibling) => chosen.has(sibling.id))) chosen.add(item.groupId); else chosen.delete(item.groupId);
    }
  }

  /**
   * Geeft de subartikelen van een artikelgroep (ook als de groep is ingeklapt en ze niet getekend zijn).
   * @param {string} groupId Het id van de artikelgroep.
   * @returns {object[]} De subartikelen.
   */
  const subItemsOf = (groupId) => context.items().filter((item) => item.groupId === groupId);

  /**
   * Geeft de artikelen waarop een selectie kan staan: de zichtbare rijen plus de subartikelen van zichtbare artikelgroepen.
   * @returns {Map<string, object>} De artikelen per id.
   */
  const shownItems = () => {
    const shown = new Map(visibleItems.map((item) => [item.id, item]));
    // Subartikelen van een zichtbare artikelgroep tellen mee, ook als de groep is ingeklapt.
    for (const item of visibleItems) if (item.isGroup) for (const subItem of subItemsOf(item.id)) shown.set(subItem.id, subItem);
    return shown;
  };

  /**
   * Geeft de geselecteerde artikelen (zichtbaar, of subartikel van een zichtbare artikelgroep).
   * @returns {object[]} De geselecteerde artikelen.
   */
  const chosenItems = () => [...shownItems().values()].filter((item) => selected.has(item.id));

  /**
   * Of een artikel gearchiveerd kan worden (een echt artikel dat nog niet gearchiveerd is; een artikelgroep telt nooit mee).
   * @param {object} item Het artikel.
   * @returns {boolean} true als archiveren zin heeft.
   */
  const archivable = (item) => !item.archived && !item.isGroup;

  /**
   * Geeft de artikelgroepen die na het archiveren van de gegeven subartikelen geen actief subartikel meer hebben.
   * @param {object[]} allItems Alle artikelen (ook ingeklapte subartikelen).
   * @param {Set<string>} archivedIds De id's van de zojuist gearchiveerde artikelen.
   * @returns {object[]} De artikelgroepen die ook gearchiveerd moeten worden.
   */
  function groupsToArchive(allItems, archivedIds) {
    const touched = new Set(allItems.filter((item) => archivedIds.has(item.id) && item.groupId).map((item) => item.groupId));
    return allItems.filter((group) => group.isGroup && !group.archived && touched.has(group.id)
      && allItems.filter((item) => item.groupId === group.id).every((item) => item.archived || archivedIds.has(item.id)));
  }

  /**
   * Of er etiketten voor een artikel kunnen worden afgedrukt (geen artikelgroep en niet gearchiveerd).
   * @param {object} item Het artikel.
   * @returns {boolean} true als het artikel een eigen etiket kan krijgen.
   */
  const labelable = (item) => !item.isGroup && !item.archived;

  /**
   * Geeft de koppcel van de selectiekolom (alles selecteren voor de zichtbare rijen).
   * @param {object[]} rows De zichtbare rijen ({ item }).
   * @returns {string} De HTML van de kopcel.
   */
  function headerCell(rows) {
    const items = rows.map((row) => row.item);
    const allChecked = items.length > 0 && items.every((item) => selected.has(item.id));
    return `<th class="c-select"><input type="checkbox" data-select-all aria-label="Alle zichtbare artikelen selecteren"${allChecked ? ' checked' : ''}></th>`;
  }

  /**
   * Geeft de cel met het vinkje van één artikel.
   * @param {object} item Het artikel.
   * @returns {string} De HTML van de cel.
   */
  function cell(item) {
    return `<td class="c-select"><input type="checkbox" data-select aria-label="Artikel ${escapeHtml(item.code)} selecteren"${selected.has(item.id) ? ' checked' : ''}></td>`;
  }

  /**
   * Toont of verbergt de balk en werkt de tellers bij; selecties die niet meer zichtbaar zijn vallen weg.
   * @returns {void}
   */
  function renderBar() {
    const shown = shownItems();
    for (const id of [...selected]) if (!shown.has(id)) selected.delete(id);
    const chosen = chosenItems();
    byId('s-bulk').hidden = !chosen.length;
    byId('s-bulk-count').textContent = `${chosen.length} geselecteerd`;
    byId('s-bulk-all').textContent = `Alles binnen filter (${visibleItems.filter((item) => !item.isGroup).length})`;
    if (!chosen.length) byId('s-bulk-main').dataset.filled = '';
    else if (!byId('s-bulk-main').dataset.filled || byId('s-bulk-main').options.length < 2) { fillCategorySelects(); byId('s-bulk-main').dataset.filled = '1'; }
    byId('s-bulk-assign').disabled = !chosen.length || !byId('s-bulk-sub').value;
    const toArchive = chosen.filter(archivable);
    const toLabel = chosen.filter(labelable);
    byId('s-bulk-archive').disabled = !toArchive.length;
    byId('s-bulk-archive').textContent = `Archiveren (${toArchive.length})`;
    byId('s-bulk-labels').disabled = !toLabel.length || !templatesReady;
    byId('s-bulk-labels').textContent = `Etiketten printen (${toLabel.length})`;
  }

  /**
   * Zet vinkjes, rijmarkering en het halfvolle vinkje van artikelgroepen gelijk aan de selectie, zonder de tabel opnieuw te tekenen (de focus blijft staan).
   * @param {HTMLElement} table De tabel.
   * @returns {void}
   */
  function syncRows(table) {
    table.querySelectorAll('input[data-select]').forEach((box) => {
      const row = box.closest('tr');
      const picked = selected.has(row.dataset.id);
      box.checked = picked;
      row.classList.toggle('picked', picked);
      if (!row.classList.contains('articleGroup')) { box.indeterminate = false; return; }
      const subItems = subItemsOf(row.dataset.id);
      const chosen = subItems.filter((subItem) => selected.has(subItem.id)).length;
      box.indeterminate = chosen > 0 && chosen < subItems.length;
    });
    const allBox = table.querySelector('input[data-select-all]');
    if (allBox) allBox.checked = visibleItems.length > 0 && visibleItems.every((item) => selected.has(item.id));
  }

  /**
   * Koppelt de vinkjes in de zojuist getekende tabel en toont de balk.
   * @param {HTMLElement} table De tabel.
   * @param {object[]} rows De zichtbare rijen ({ item }).
   * @returns {void}
   */
  function bind(table, rows) {
    visibleItems = rows.map((row) => row.item);
    table.querySelectorAll('input[data-select]').forEach((box) => {
      /**
       * Voorkomt dat een klik op het vinkje het artikel opent.
       * @param {MouseEvent} event De klik.
       * @returns {void}
       */
      box.onclick = (event) => { event.stopPropagation(); };
      /**
       * Zet het artikel in of uit de selectie.
       * @returns {void}
       */
      box.onchange = () => {
        const row = box.closest('tr');
        const item = visibleItems.find((candidate) => candidate.id === row.dataset.id);
        if (item) applyToggle(selected, item, box.checked, context.items());
        else if (box.checked) selected.add(row.dataset.id); else selected.delete(row.dataset.id);
        syncRows(table);
        renderBar();
      };
    });
    syncRows(table);
    const all = table.querySelector('input[data-select-all]');
    if (all) {
      /**
       * Voorkomt dat een klik op het vinkje iets anders doet.
       * @param {MouseEvent} event De klik.
       * @returns {void}
       */
      all.onclick = (event) => { event.stopPropagation(); };
      /**
       * Selecteert alle zichtbare artikelen of heft de selectie op.
       * @returns {void}
       */
      all.onchange = () => {
        for (const item of visibleItems) applyToggle(selected, item, all.checked, context.items());
        syncRows(table);
        renderBar();
      };
    }
    renderBar();
  }

  /**
   * Maakt de selectie leeg en tekent het overzicht opnieuw.
   * @returns {void}
   */
  function clear() {
    selected.clear();
    context.rerender();
  }

  /**
   * Archiveert de geselecteerde artikelen na één bevestiging; een artikel dat nog op een open bestelling of werkorder staat blijft staan en wordt gemeld.
   * @returns {Promise<void>}
   */
  async function archiveSelected() {
    const items = chosenItems().filter(archivable);
    if (!items.length) return;
    if (items.length > MAX_ARCHIVE) { context.toast(`Hoogstens ${MAX_ARCHIVE} artikelen per keer archiveren; je hebt er ${items.length} gekozen.`, true); return; }
    const allItems = context.items();
    const groupCount = groupsToArchive(allItems, new Set(items.map((item) => item.id))).length;
    const groupText = groupCount ? ` Een artikelgroep zonder actieve subartikelen wordt ook gearchiveerd (${groupCount}).` : '';
    if (!confirm(`${items.length} ${items.length === 1 ? 'artikel' : 'artikelen'} archiveren?${groupText} Het logboek blijft bewaard en je kunt een artikel per stuk weer terugzetten. Een artikel op een open bestelling of werkorder blijft staan.`)) return;
    const button = byId('s-bulk-archive');
    button.disabled = true;
    const skipped = [];
    const archivedIds = new Set();
    let done = 0;
    try {
      for (const item of items) {
        try {
          await context.api(`stock/items/${encodeURIComponent(item.id)}`, { method: 'PUT', body: { archived: true } });
          selected.delete(item.id);
          archivedIds.add(item.id);
          done += 1;
        } catch (error) {
          skipped.push(`${item.code}: ${error.message}`);
        }
      }
      for (const group of groupsToArchive(allItems, archivedIds)) {
        try {
          await context.api(`stock/items/${encodeURIComponent(group.id)}`, { method: 'PUT', body: { archived: true } });
          selected.delete(group.id);
        } catch (error) {
          skipped.push(`${group.code}: ${error.message}`);
        }
      }
      try { await context.reload(); } catch (error) { skipped.push(`overzicht verversen mislukt: ${error.message}`); }
      context.toast(`${done} ${done === 1 ? 'artikel' : 'artikelen'} gearchiveerd${skipped.length ? `; niet gelukt: ${skipped.join('; ')}` : ''}`, skipped.length > 0);
    } catch (error) {
      context.toast(error.message, true);
      renderBar();
    }
  }

  /** Hoeveel artikelen in één keer een categorie krijgen (gelijk aan de server). */
  const MAX_ASSIGN = 500;

  /** Vult de keuzelijsten voor een categorie (alleen niet-uitgezette categorieën); de gekozen hoofdcategorie bepaalt de tweede lijst. */
  function fillCategorySelects() {
    const all = context.categories();
    const mainSelect = byId('s-bulk-main');
    const subSelect = byId('s-bulk-sub');
    const chosen = mainSelect.value;
    mainSelect.innerHTML = `<option value="">Hoofdcategorie…</option>${all.filter((category) => !category.parentId && !category.archived).map((root) => `<option value="${escapeHtml(root.id)}">${escapeHtml(root.name)}</option>`).join('')}`;
    mainSelect.value = [...mainSelect.options].some((option) => option.value === chosen) ? chosen : '';
    const chosenSub = subSelect.value;
    subSelect.innerHTML = `<option value="">${mainSelect.value ? 'Tweede categorie…' : 'Kies eerst een hoofdcategorie'}</option>${all.filter((category) => category.parentId === mainSelect.value && category.selectable).map((child) => `<option value="${escapeHtml(child.id)}">${escapeHtml(child.name)}</option>`).join('')}`;
    subSelect.value = [...subSelect.options].some((option) => option.value === chosenSub) ? chosenSub : '';
    // De derde categorie is optioneel en alleen te kiezen onder de gekozen tweede categorie.
    const thirdSelect = byId('s-bulk-third');
    const thirds = all.filter((category) => category.parentId === subSelect.value && category.selectable);
    thirdSelect.innerHTML = `<option value="">Derde categorie (optioneel)…</option>${thirds.map((third) => `<option value="${escapeHtml(third.id)}">${escapeHtml(third.name)}</option>`).join('')}`;
    thirdSelect.hidden = !subSelect.value || !thirds.length;
  }

  /**
   * Geeft de geselecteerde artikelen één categorie (een subartikel volgt zijn artikelgroep).
   * @returns {Promise<void>}
   */
  async function assignSelected() {
    const items = chosenItems();
    const categoryId = byId('s-bulk-third').value || byId('s-bulk-sub').value;
    if (!items.length || !categoryId) { context.toast('Kies een hoofdcategorie en een tweede categorie.', true); return; }
    if (items.length > MAX_ASSIGN) { context.toast(`Hoogstens ${MAX_ASSIGN} artikelen per keer; je hebt er ${items.length} gekozen.`, true); return; }
    const button = byId('s-bulk-assign');
    button.disabled = true;
    try {
      const result = await context.api('stock/categories/assign', { method: 'POST', body: { ids: items.map((item) => item.id), categoryId } });
      selected.clear();
      await context.reload();
      context.toast(`${result.updated} ${result.updated === 1 ? 'artikel' : 'artikelen'} ingedeeld`);
    } catch (error) {
      context.toast(error.message, true);
    } finally {
      renderBar();
    }
  }

  /**
   * Drukt etiketten voor de geselecteerde artikelen (het gekozen aantal per artikel, gekozen sjabloon).
   * @returns {Promise<void>}
   */
  async function printSelected() {
    const items = chosenItems().filter(labelable);
    if (!items.length) return;
    const qty = Math.floor(Number(byId('s-bulk-qty').value));
    if (!(qty >= 1 && qty <= 500)) { context.toast('Kies een aantal van 1 tot 500 per artikel.', true); return; }
    if (qty * items.length > 500) { context.toast(`Hoogstens 500 etiketten per keer; je vraagt er ${qty * items.length}.`, true); return; }
    const button = byId('s-bulk-labels');
    button.disabled = true;
    try {
      await window.ItemLabels.print(items.map((item) => ({ id: item.id, qty })), byId('s-bulk-template').value);
    } catch (error) {
      context.toast(error.message, true);
    } finally {
      renderBar();
    }
  }

  /**
   * Vult de keuzelijst met etiketsjablonen; zonder sjablonen blijft de knop voor etiketten uit en staat de fout in de keuzelijst.
   * @returns {Promise<void>}
   */
  async function loadTemplates() {
    const select = byId('s-bulk-template');
    try {
      const config = await window.ItemLabels.templates();
      select.innerHTML = config.templates.map((template) => `<option value="${escapeHtml(template.key)}">${escapeHtml(template.name)}</option>`).join('');
      select.value = config.defaultKey;
      templatesReady = config.templates.length > 0;
    } catch (error) {
      templatesReady = false;
      select.innerHTML = `<option value="">${escapeHtml(error.message)}</option>`;
    }
    renderBar();
  }

  /**
   * Koppelt de knoppen van de balk.
   * @param {{ api: Function, toast: Function, reload: Function, rerender: Function, items: Function }} given De hulpfuncties van de pagina.
   * @returns {void}
   */
  function init(given) {
    context = given;
    byId('s-bulk-archive').onclick = archiveSelected;
    byId('s-bulk-labels').onclick = printSelected;
    byId('s-bulk-assign').onclick = assignSelected;
    /** Een andere hoofdcategorie: de tweede lijst wordt opnieuw gevuld. */
    byId('s-bulk-main').onchange = () => { fillCategorySelects(); renderBar(); };
    /** Een andere tweede categorie: de lijst met derde categorieën wordt opnieuw gevuld. */
    byId('s-bulk-sub').onchange = () => { fillCategorySelects(); renderBar(); };
    byId('s-bulk-clear').onclick = clear;
    /** Selecteert alle artikelen binnen het huidige filter (alle pagina's). */
    byId('s-bulk-all').onclick = () => {
      for (const item of visibleItems) applyToggle(selected, item, true, context.items());
      context.rerender();
    };
    loadTemplates();
  }

  /**
   * Geeft de geselecteerde artikelen voor het scherm Bulk bewerken.
   * @returns {object[]} De geselecteerde artikelen.
   */
  const chosen = () => chosenItems();

  window.StockBulk = { init, headerCell, cell, bind, selected, applyToggle, archivable, groupsToArchive, chosen, clear };
}());
