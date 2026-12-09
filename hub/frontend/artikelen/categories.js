// Categorieën (module Artikelen): het tabblad Categorieën met de hoofdcategorieën en hun tweede categorieën waarin elk artikel wordt ingedeeld.
// Praat met /api/stock/categories (recht 'voorraad'): toevoegen, hernoemen, verplaatsen, uitzetten, verwijderen en de eenmalige startinrichting.
(function () {
  const context = { api: null, toast: null, esc: null };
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

  /** Tekent de tabel, de samenvatting en de keuzelijst met hoofdcategorieën. */
  function render() {
    const esc = context.esc;
    const roots = state.categories.filter((category) => !category.parentId);
    $('#ic-table').innerHTML = state.categories.length ? `<thead><tr><th>Categorie</th><th class="num">Artikelen</th><th></th></tr></thead>
      <tbody>${state.categories.map((category) => `<tr class="${category.archived ? 'arch' : ''}">
        <td class="wrap">${category.parentId ? '<span class="muted">└ </span>' : '<b>'}${esc(category.name)}${category.parentId ? '' : '</b>'}${category.archived ? ' <span class="pill">Uitgezet</span>' : ''}</td>
        <td class="num">${category.itemCount}</td>
        <td class="num"><button class="btn small" type="button" data-edit-category="${esc(category.id)}">Wijzigen</button></td></tr>`).join('')}</tbody>`
      : '<tbody><tr><td class="muted">Nog geen categorieën. Neem ze over uit het webshopmenu of voeg ze zelf toe.</td></tr></tbody>';
    $('#ic-summary').textContent = `${state.withoutCategory} ${state.withoutCategory === 1 ? 'artikel heeft' : 'artikelen hebben'} nog geen categorie.`;
    $('#ic-seed').hidden = state.categories.length > 0;
    const form = $('#ic-form');
    const selected = form.parentId.value;
    form.parentId.innerHTML = `<option value="">Nieuwe hoofdcategorie</option>${roots.map((root) => `<option value="${esc(root.id)}">${esc(root.name)}</option>`).join('')}`;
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
      if (editing) await context.api(`stock/categories/${encodeURIComponent(editing.id)}`, { method: 'PATCH', body });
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
   * Vult de twee keuzelijsten (hoofdcategorie en tweede categorie) van het artikelformulier. Uitgezette categorieën staan er alleen in als het artikel er al in zit.
   * Een subartikel erft de categorie van zijn artikelgroep: dan blijven de lijsten verborgen.
   * @param {HTMLFormElement} formElement Het artikelformulier (velden mainCategory en categoryId).
   * @param {string|null} categoryId De tweede categorie van het artikel, of leeg.
   * @param {boolean} inherits true bij een subartikel.
   * @returns {Promise<void>}
   */
  async function fillForm(formElement, categoryId, inherits) {
    const hidden = Boolean(inherits);
    $('#d-category-main').hidden = hidden;
    $('#d-category-sub').hidden = hidden;
    if (hidden) return;
    fillCounter += 1;
    const requestId = fillCounter;
    const result = await context.api('stock/categories');
    if (requestId !== fillCounter) return;
    const all = result.categories;
    const current = all.find((category) => category.id === categoryId) || null;
    const roots = all.filter((category) => !category.parentId && (!category.archived || (current && current.parentId === category.id)));
    const mainSelect = formElement.mainCategory;
    const subSelect = formElement.categoryId;
    const esc = context.esc;
    mainSelect.innerHTML = `<option value="">Kies een hoofdcategorie</option>${roots.map((root) => `<option value="${esc(root.id)}">${esc(root.name)}</option>`).join('')}`;
    /** Vult de tweede categorieën bij de gekozen hoofdcategorie. */
    const fillSub = () => {
      const children = all.filter((category) => category.parentId === mainSelect.value && (category.selectable || category.id === categoryId));
      subSelect.innerHTML = `<option value="">${mainSelect.value ? 'Kies een tweede categorie' : 'Kies eerst een hoofdcategorie'}</option>${children.map((child) => `<option value="${esc(child.id)}">${esc(child.name)}</option>`).join('')}`;
    };
    mainSelect.value = current ? current.parentId : '';
    fillSub();
    subSelect.value = current ? current.id : '';
    /** Wisselt de hoofdcategorie: de tweede categorie moet opnieuw gekozen worden. */
    mainSelect.onchange = () => { fillSub(); };
  }

  /**
   * Koppelt de formulieren en knoppen van het tabblad.
   * @param {{ api: Function, toast: Function, esc: Function }} options De hulpfuncties van de pagina.
   * @returns {void}
   */
  function setup(options) {
    Object.assign(context, options);
    /**
     * Bewaart het formulier.
     * @param {SubmitEvent} event het verzenden
     */
    $('#ic-form').onsubmit = (event) => { submit(event); };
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

  window.ArtikelenCategories = { setup, load, fillForm };
}());
