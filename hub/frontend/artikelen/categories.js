// Categorieën (module Artikelen): het tabblad Categorieën met de hoofdcategorieën, hun tweede categorieën en daaronder (optioneel) derde categorieën waarin elk artikel wordt ingedeeld.
// Een artikel bewaart de diepste categorie die het kent (de tweede, of een derde).
// Praat met /api/stock/categories (recht 'voorraad'): toevoegen, hernoemen, verplaatsen, uitzetten, verwijderen en de eenmalige startinrichting.
(function () {
  const context = { api: null, toast: null, esc: null, canCreate: false };
  /** Waarde van de keuzelijstoptie "+ Nieuwe…". */
  const NEW = '__new';
  /** De stand van de keuzelijsten op het artikelformulier: alle categorieën, de laatste echte keuze en het niveau dat wordt aangemaakt. */
  let formState = null;
  const state = { categories: [], withoutCategory: 0, editing: null };
  /** Telt de aanroepen van fillForm, zodat een trager antwoord van een eerdere aanroep niet over een nieuwere heen schrijft. */
  let fillCounter = 0;

  /**
   * Zoekt het eerste element dat bij de selector past.
   * @param {string} selector CSS-selector
   * @param {ParentNode} scope waarbinnen gezocht wordt (standaard het document)
   * @returns {Element|null} het gevonden element
   */
  const $ = (selector, scope = document) => scope.querySelector(selector);

  /**
   * Laadt de categorieën en tekent alles opnieuw.
   * @returns {Promise<void>}
   */
  async function load() {
    const result = await context.api('stock/categories');
    state.categories = result.categories;
    state.withoutCategory = result.withoutCategory;
    render();
  }

  /**
   * De opties van de keuzelijst Bovenliggende categorie. Bij een nieuwe categorie (level 0): "Nieuwe hoofdcategorie", de hoofdcategorieën en hun tweede categorieën (ingesprongen).
   * Bij het wijzigen kan een categorie alleen binnen zijn eigen niveau verhuizen: een tweede naar een hoofdcategorie, een derde naar een tweede categorie.
   * @param {number} level Het niveau van de categorie die wordt gewijzigd (0 = nieuwe).
   * @returns {string} De opties als HTML.
   */
  function parentOptions(level) {
    const esc = context.esc;
    const wanted = level === 0 ? [1, 2] : [level - 1];
    const options = state.categories.filter((category) => wanted.includes(category.level))
      .map((category) => `<option value="${esc(category.id)}">${category.level === 2 ? '└ ' : ''}${esc(category.name)}</option>`);
    return `${level === 0 ? '<option value="">Nieuwe hoofdcategorie</option>' : ''}${options.join('')}`;
  }

  /** Tekent de tabel, de samenvatting en de keuzelijst met bovenliggende categorieën. */
  function render() {
    const esc = context.esc;
    $('#ic-table').innerHTML = state.categories.length ? `<thead><tr><th>Categorie</th><th class="num">Artikelen</th><th></th></tr></thead>
      <tbody>${state.categories.map((category) => `<tr class="${category.archived ? 'arch' : ''}">
        <td class="wrap" style="padding-left:${(category.level - 1) * 1.25 + 0.5}rem">${category.parentId ? '<span class="muted">└ </span>' : '<b>'}${esc(category.name)}${category.parentId ? '' : '</b>'}${category.archived ? ' <span class="pill">Uitgezet</span>' : ''}</td>
        <td class="num">${category.itemCount}</td>
        <td class="num"><button class="btn small" type="button" data-edit-category="${esc(category.id)}">Wijzigen</button></td></tr>`).join('')}</tbody>`
      : '<tbody><tr><td class="muted">Nog geen categorieën. Neem ze over uit het webshopmenu of voeg ze zelf toe.</td></tr></tbody>';
    $('#ic-summary').textContent = `${state.withoutCategory} ${state.withoutCategory === 1 ? 'artikel heeft' : 'artikelen hebben'} nog geen categorie.`;
    $('#ic-seed').hidden = state.categories.length > 0;
    const form = $('#ic-form');
    const selected = form.parentId.value;
    form.parentId.innerHTML = parentOptions(state.editing ? state.editing.level : 0);
    form.parentId.value = selected;
  }

  /**
   * Zet het formulier klaar om een categorie te wijzigen of een nieuwe te maken.
   * @param {object|null} category De categorie om te wijzigen, of null voor een nieuwe.
   */
  function openForm(category) {
    const form = $('#ic-form');
    state.editing = category;
    render();
    form.parentId.value = category ? category.parentId || '' : form.parentId.value;
    form.parentId.disabled = Boolean(category && !category.parentId);
    form.name.value = category ? category.name : '';
    form.sort.value = category ? String(category.sort) : '';
    $('[data-cancel]', form).hidden = !category;
    $('#ic-toggle').hidden = !category;
    $('#ic-toggle').textContent = category && category.archived ? 'Weer aanzetten' : 'Uitzetten';
    $('#ic-remove').hidden = !category;
    $('.err', form).textContent = '';
    $('#ic-freight').hidden = !category;
    if (category) window.ArtikelenFreight.showCategory(form, category.id).catch((error) => context.toast(error.message, true));
    form.name.focus();
  }

  /**
   * Bewaart de categorie uit het formulier.
   * @param {SubmitEvent} event het verzenden
   * @returns {Promise<void>}
   */
  async function submit(event) {
    event.preventDefault();
    const form = event.target;
    const errorBox = $('.err', form);
    errorBox.textContent = '';
    const body = { name: form.name.value };
    if (form.sort.value.trim() !== '') body.sort = Number(form.sort.value);
    const editing = state.editing;
    if (!editing || editing.parentId) body.parentId = form.parentId.value || null;
    try {
      if (editing) {
        await context.api(`stock/categories/${encodeURIComponent(editing.id)}`, { method: 'PATCH', body });
        await window.ArtikelenFreight.saveRule(`stock/categories/${encodeURIComponent(editing.id)}/freight`, form);
      }
      else await context.api('stock/categories', { method: 'POST', body });
      await load();
      openForm(null);
      context.toast('Categorie bewaard');
    } catch (error) {
      errorBox.textContent = error.message;
    }
  }

  /**
   * Zet de categorie uit het formulier uit of weer aan, of verwijdert hem.
   * @param {'toggle'|'remove'} action Wat er moet gebeuren.
   * @returns {Promise<void>}
   */
  async function change(action) {
    const form = $('#ic-form');
    const errorBox = $('.err', form);
    errorBox.textContent = '';
    const editing = state.editing;
    const path = `stock/categories/${encodeURIComponent(editing.id)}`;
    try {
      if (action === 'toggle') await context.api(path, { method: 'PATCH', body: { archived: !editing.archived } });
      else await context.api(path, { method: 'DELETE' });
      await load();
      openForm(null);
    } catch (error) {
      errorBox.textContent = error.message;
    }
  }

  /**
   * Tekent de keuzelijsten Hoofd-, Tweede en Derde categorie van het artikelformulier opnieuw. Beheerders krijgen onderaan "+ Nieuwe…".
   * De derde lijst toont alleen de derde categorieën onder de gekozen tweede categorie.
   * @param {string} mainId De gekozen hoofdcategorie, of leeg.
   * @param {string} subId De gekozen tweede categorie, of leeg.
   * @param {string} [thirdId] De gekozen derde categorie, of leeg.
   * @returns {void}
   */
  function renderLists(mainId, subId, thirdId = '') {
    const { formElement, all } = formState;
    const esc = context.esc;
    formState.main = mainId;
    formState.sub = subId;
    formState.third = thirdId;
    const roots = all.filter((category) => category.level === 1 && (!category.archived || category.id === mainId));
    const children = mainId ? all.filter((category) => category.parentId === mainId && (category.selectable || category.id === subId)) : [];
    const thirds = subId ? all.filter((category) => category.parentId === subId && (category.selectable || category.id === thirdId)) : [];
    const newMain = context.canCreate ? `<option value="${NEW}">+ Nieuwe hoofdcategorie…</option>` : '';
    const newSub = context.canCreate ? `<option value="${NEW}"${mainId ? '' : ' disabled'}>+ Nieuwe tweede categorie…</option>` : '';
    const newThird = context.canCreate ? `<option value="${NEW}"${subId ? '' : ' disabled'}>+ Nieuwe derde categorie…</option>` : '';
    formElement.mainCategory.innerHTML = `<option value="">Kies een hoofdcategorie</option>${roots.map((root) => `<option value="${esc(root.id)}">${esc(root.name)}</option>`).join('')}${newMain}`;
    formElement.mainCategory.value = mainId || '';
    formElement.categoryId.innerHTML = `<option value="">${mainId ? 'Kies een tweede categorie' : 'Kies eerst een hoofdcategorie'}</option>${children.map((child) => `<option value="${esc(child.id)}">${esc(child.name)}</option>`).join('')}${newSub}`;
    formElement.categoryId.value = subId || '';
    formElement.thirdCategory.innerHTML = `<option value="">${subId ? (thirds.length || context.canCreate ? 'Geen (optioneel)' : 'Geen derde categorieën') : 'Kies eerst een tweede categorie'}</option>${thirds.map((third) => `<option value="${esc(third.id)}">${esc(third.name)}</option>`).join('')}${newThird}`;
    formElement.thirdCategory.value = thirdId || '';
  }

  /**
   * De categorie die het artikel bewaart: de derde als die gekozen is, anders de tweede.
   * @param {HTMLFormElement} formElement Het artikelformulier.
   * @returns {string} Het id, of leeg.
   */
  function valueOf(formElement) {
    return formElement.thirdCategory.value || formElement.categoryId.value;
  }

  /**
   * Sluit het naamveld voor een nieuwe categorie en zet de keuzelijsten terug op de laatste echte keuze.
   * @returns {void}
   */
  function closeNewBox() {
    $('#d-category-new').hidden = true;
    $('#d-category-new-err').textContent = '';
    $('#d-category-new-name').value = '';
    formState.level = null;
    renderLists(formState.main, formState.sub, formState.third);
  }

  /** De teksten bij het naamveld voor een nieuwe categorie, per niveau. */
  const NEW_LABELS = { main: 'Naam nieuwe hoofdcategorie', sub: 'Naam nieuwe tweede categorie', third: 'Naam nieuwe derde categorie' };

  /**
   * Toont het naamveld voor een nieuwe hoofd-, tweede of derde categorie.
   * @param {'main'|'sub'|'third'} level Welk niveau er wordt aangemaakt.
   * @returns {void}
   */
  function openNewBox(level) {
    formState.level = level;
    // De lijsten gaan terug naar de laatste echte keuze, zodat "+ Nieuwe…" nooit als waarde meegaat bij het opslaan van het artikel.
    renderLists(formState.main, formState.sub, formState.third);
    $('#d-category-new-label').textContent = NEW_LABELS[level];
    $('#d-category-new').hidden = false;
    $('#d-category-new-name').focus();
  }

  /**
   * Maakt de nieuwe categorie aan, kiest hem meteen op het artikel en laat de rest van het formulier ongemoeid.
   * @returns {Promise<void>}
   */
  async function saveNewBox() {
    const errorBox = $('#d-category-new-err');
    errorBox.textContent = '';
    const level = formState.level;
    const parentId = level === 'sub' ? formState.main : level === 'third' ? formState.sub : null;
    try {
      const created = await context.api('stock/categories', { method: 'POST', body: { name: $('#d-category-new-name').value, parentId } });
      formState.all = (await context.api('stock/categories')).categories;
      formState.level = null;
      $('#d-category-new').hidden = true;
      $('#d-category-new-name').value = '';
      if (level === 'main') renderLists(created.id, '', '');
      else if (level === 'sub') renderLists(formState.main, created.id, '');
      else renderLists(formState.main, formState.sub, created.id);
      context.toast('Categorie aangemaakt');
    } catch (error) {
      errorBox.textContent = error.message;
    }
  }

  /**
   * Vult de keuzelijsten (hoofd-, tweede en derde categorie) van het artikelformulier. Uitgezette categorieën staan er alleen in als het artikel er al in zit.
   * Een subartikel erft de categorie van zijn artikelgroep: dan blijven de lijsten verborgen.
   * @param {HTMLFormElement} formElement Het artikelformulier (velden mainCategory en categoryId).
   * @param {string|null} categoryId De categorie van het artikel (tweede of derde), of leeg.
   * @param {boolean} inherits true bij een subartikel.
   * @returns {Promise<void>}
   */
  async function fillForm(formElement, categoryId, inherits) {
    const hidden = Boolean(inherits);
    $('#d-category-main').hidden = hidden;
    $('#d-category-sub').hidden = hidden;
    $('#d-category-third').hidden = hidden;
    $('#d-category-new').hidden = true;
    if (hidden) return;
    fillCounter += 1;
    const requestId = fillCounter;
    const result = await context.api('stock/categories');
    if (requestId !== fillCounter) return;
    const current = result.categories.find((category) => category.id === categoryId) || null;
    formState = { formElement, all: result.categories, main: '', sub: '', third: '', level: null };
    const parent = current && result.categories.find((category) => category.id === current.parentId);
    // Een artikel in een derde categorie: hoofdcategorie = de ouder van de tweede.
    if (current && current.level === 3) renderLists(parent.parentId, parent.id, current.id);
    else renderLists(current ? current.parentId : '', current ? current.id : '', '');
    /** Wisselt de hoofdcategorie: de tweede categorie moet opnieuw gekozen worden. */
    formElement.mainCategory.onchange = () => {
      if (formElement.mainCategory.value === NEW) { openNewBox('main'); return; }
      $('#d-category-new').hidden = true;
      renderLists(formElement.mainCategory.value, '', '');
    };
    /** Kiest een tweede categorie, of opent het naamveld voor een nieuwe. */
    formElement.categoryId.onchange = () => {
      if (formElement.categoryId.value === NEW) { openNewBox('sub'); return; }
      $('#d-category-new').hidden = true;
      // Een andere tweede categorie maakt de derde categorie leeg: die valt er niet meer onder.
      renderLists(formState.main, formElement.categoryId.value, '');
    };
    /** Kiest een derde categorie (optioneel), of opent het naamveld voor een nieuwe. */
    formElement.thirdCategory.onchange = () => {
      if (formElement.thirdCategory.value === NEW) { openNewBox('third'); return; }
      $('#d-category-new').hidden = true;
      formState.third = formElement.thirdCategory.value;
    };
  }

  /**
   * Koppelt de formulieren en knoppen van het tabblad.
   * @param {{ api: Function, toast: Function, esc: Function, canCreate?: boolean }} options De hulpfuncties van de pagina.
   * @returns {void}
   */
  function setup(options) {
    Object.assign(context, options);
    /**
     * Bewaart het formulier.
     * @param {SubmitEvent} event het verzenden
     */
    $('#ic-form').onsubmit = (event) => { submit(event); };
    $('#ic-form').addEventListener('change', (event) => { if (event.target.name === 'mode') window.ArtikelenFreight.toggleFields($('#ic-form')); });
    /** Stopt met wijzigen. */
    $('#ic-form [data-cancel]').onclick = () => { openForm(null); };
    /** Zet de categorie uit of aan. */
    $('#ic-toggle').onclick = () => { change('toggle'); };
    /** Verwijdert de categorie. */
    $('#ic-remove').onclick = () => { change('remove'); };
    /**
     * Opent de categorie waarop is geklikt.
     * @param {MouseEvent} event de klik
     */
    $('#ic-table').onclick = (event) => {
      const button = event.target.closest('[data-edit-category]');
      if (button) openForm(state.categories.find((category) => category.id === button.dataset.editCategory) || null);
    };
    /** Bewaart de nieuwe categorie van het artikelformulier. */
    $('#d-category-new-save').onclick = () => { saveNewBox(); };
    /** Sluit het naamveld zonder iets aan te maken. */
    $('#d-category-new-cancel').onclick = () => { closeNewBox(); };
    /**
     * Enter bewaart de nieuwe categorie (zonder het artikel te verzenden), Escape annuleert.
     * @param {KeyboardEvent} event de toets
     */
    $('#d-category-new-name').onkeydown = (event) => {
      if (event.key === 'Enter') { event.preventDefault(); saveNewBox(); }
      if (event.key === 'Escape') { event.preventDefault(); closeNewBox(); }
    };
    /** Neemt de bovenste twee niveaus van het webshopmenu over. */
    $('#ic-seed').onclick = async () => {
      try {
        const result = await context.api('stock/categories/seed', { method: 'POST', body: {} });
        context.toast(`${result.main} hoofdcategorieën en ${result.sub} tweede categorieën overgenomen`);
        await load();
      } catch (error) {
        context.toast(error.message, true);
      }
    };
  }

  window.ArtikelenCategories = { setup, load, fillForm, valueOf };
}());
