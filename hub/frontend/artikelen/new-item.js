// Artikelen: nieuw artikel toevoegen (in het formulier van het artikelscherm), artikelen uit de catalogus op voorraad nemen en alles uit de webshop overnemen.
// Staat los van artikelen.js; die geeft via setup() de gedeelde state en hulpfuncties mee.
(function () {
  /**
   * Zoekt het eerste element dat bij de selector past.
   * @param {string} selector CSS-selector
   * @param {ParentNode} root waarbinnen gezocht wordt (standaard het document)
   * @returns {Element|null} het gevonden element
   */
  const $ = (selector, root = document) => root.querySelector(selector);
  /**
   * Maakt tekst veilig om in HTML te plaatsen.
   * @param {*} value tekst of waarde (null/undefined wordt leeg)
   * @returns {string} tekst met HTML-tekens vervangen door entiteiten
   */
  const esc = (value) => String(value == null ? '' : value).replace(/[&<>"']/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[character]));
  const Catalog = window.Catalog || { articles: {} };
  let categoryTouched = false; let state; let api; let toast; let num; let load; let loadUnits; let fillUnits; let fillEditForm; let itemFields; let openItem; let loadKinds;

  /**
   * Geeft de module wat hij van de pagina nodig heeft (gedeelde state en hulpfuncties van artikelen.js).
   * @param {object} context state, api, toast, num, load, loadUnits, fillUnits, fillEditForm, itemFields en openItem uit artikelen.js
   * @returns {void}
   */
  function setup(context) {
    ({ state, api, toast, num, load, loadUnits, fillUnits, fillEditForm, itemFields, openItem } = context);
  }

  // ---------- Webshopcategorie ----------
  /**
   * Vult een keuzelijst met de categorieën van het menu van de webshop (ingesprongen per niveau) en vraagt een voorstel bij de naam.
   * @param {HTMLSelectElement} select De keuzelijst; de eerste optie (leeg) blijft staan.
   * @param {string} [current] De huidige categorie (blijft gekozen).
   * @param {string} [name] De naam van het artikel voor een voorstel.
   * @returns {Promise<string>} De voorgestelde categorie, of leeg.
   */
  async function fillCategories(select, current = '', name = '') {
    const result = await api(`stock/shop-categories?name=${encodeURIComponent(name)}`);
    const first = select.options[0].outerHTML;
    select.innerHTML = first + result.categories.map((category) => `<option value="${esc(category.name)}" title="${esc(category.path)}">${'&nbsp;&nbsp;'.repeat(category.depth)}${esc(category.name)}</option>`).join('');
    select.value = current && result.categories.some((category) => category.name === current) ? current : '';
    select.dataset.loaded = '1';
    return result.suggestion;
  }

  // ---------- Nieuw artikel (hetzelfde formulier als bewerken) en uit de catalogus ----------
  /** Een leeg artikel als beginstand van het formulier. */
  const BLANK_ITEM = { code: '', name: '', unit: 'st', vatRate: 21, revenueGroup: 'producten', shopSync: false, priceMode: 'vast', priceTiers: [], specifications: [], deliveryRules: [] };

  /**
   * Opent het scherm voor een nieuw artikel: dezelfde velden en blokken als bij een bestaand artikel. De afbeelding en
   * PDF's worden vastgehouden en direct na het opslaan meegestuurd.
   * @param {boolean} push true om het adres (?nieuw=1) in de geschiedenis te zetten
   * @returns {void}
   */
  function openNew(push) {
    const formElement = $('#edit-form');
    state.creating = true;
    state.item = null;
    state.newImage = null;
    $('#v-list').hidden = true;
    $('#v-item').hidden = false;
    $('#v-item').classList.add('is-new');
    if (push) history.pushState(null, '', './?nieuw=1');
    formElement.reset();
    fillEditForm(formElement, { ...BLANK_ITEM, unit: state.units.some((unit) => unit.name === 'st') ? 'st' : '' });
    formElement.dataset.itemId = '';
    formElement.dataset.dirty = '';
    $('.err', formElement).textContent = '';
    $('#d-shop').textContent = '';
    $('#d-title').textContent = 'Nieuw artikel';
    document.title = 'Nieuw artikel – Artikelen';
    $('button[type="submit"]', formElement).textContent = 'Toevoegen';
    const have = new Set(state.items.map((item) => item.code));
    $('#catalog-codes').innerHTML = Object.entries(Catalog.articles).filter(([code]) => !have.has(code)).map(([code, article]) => `<option value="${esc(code)}">${esc(article.name)}</option>`).join('');
    formElement.code.setAttribute('list', 'catalog-codes');
    categoryTouched = false;
    $('#n-category-hint').textContent = '';
    $('#n-code-hint').textContent = '';
    loadKinds();
    window.ArtikelenMedia.renderImage();
    $('#d-documents').hidden = false;
    $('.row.actions', formElement).before($('#d-documents'));
    window.ArtikelenDocuments.showNew();
    window.scrollTo(0, 0);
    formElement.code.focus({ preventScroll: true });
  }

  /**
   * Verlaat het scherm voor een nieuw artikel (naar het overzicht of een bestaand artikel): zet de blokken terug op hun plek.
   * @returns {void}
   */
  function leaveNew() {
    if (!state.creating) return;
    state.creating = false;
    state.newImage = null;
    $('#v-item').classList.remove('is-new');
    $('#d-labels').before($('#d-documents'));
    window.ArtikelenDocuments.leaveNew();
  }

  /**
   * Maakt het artikel aan met alle ingevulde velden en stuurt daarna de afbeelding en PDF's mee; blijft daarna in het scherm van het nieuwe artikel.
   * @param {HTMLFormElement} formElement Het formulier.
   * @returns {Promise<void>}
   */
  async function create(formElement) {
    const errorBox = $(':scope > .err', formElement);
    const submitButton = $('button[type="submit"]', formElement);
    errorBox.textContent = '';
    // Meteen uitzetten: tijdens het laden van de categorielijst mag een dubbele klik of Enter geen tweede aanmaak starten.
    submitButton.disabled = true;
    // Een categorielijst die nog laadt geeft een leeg veld: eerst afwachten, anders valt de controle hieronder weg.
    if (!formElement.shopCategory.dataset.loaded) await fillCategories(formElement.shopCategory, formElement.shopCategory.value).catch(() => {});
    if (!formElement.concept.checked && !formElement.shopCategory.value) {
      errorBox.textContent = 'Kies een webshopcategorie, anders komt het artikel onder Overig. Of laat het op Concept staan.';
      formElement.shopCategory.focus();
      submitButton.disabled = false;
      return;
    }
    if (!formElement.categoryId.value) {
      errorBox.textContent = 'Kies een hoofdcategorie en een tweede categorie.';
      (formElement.mainCategory.value ? formElement.categoryId : formElement.mainCategory).focus();
      submitButton.disabled = false;
      return;
    }
    let item;
    try {
      item = await api('stock/items', { method: 'POST', body: { ...itemFields(formElement, null), subGroupId: formElement.subGroupId.value || null, onHand: num(formElement.onHand.value) } });
    } catch (error) {
      errorBox.textContent = error.message;
      if (error.field && formElement[error.field]) formElement[error.field].focus();
      submitButton.disabled = false;
      return;
    }
    // Het artikel bestaat nu. Alles hierna meldt een fout als melding en laat het scherm van het nieuwe artikel staan:
    // opnieuw opslaan zou een tweede aanmaak (409 op de code) geven.
    const problems = [];
    if (state.newImage) await window.ItemImages.upload(item.id, state.newImage).catch((error) => problems.push(`de afbeelding (${error.message})`));
    problems.push(...await window.ArtikelenDocuments.uploadPending(item.id));
    leaveNew();
    submitButton.disabled = false;
    history.pushState(null, '', `./?id=${encodeURIComponent(item.id)}`);
    await openItem(item.id);
    toast(problems.length ? `${item.code} is toegevoegd, maar niet gelukt: ${problems.join(', ')}` : `${item.code} toegevoegd`, problems.length > 0);
    await Promise.all([load(), loadUnits()]).catch((error) => toast(error.message, true));
  }

  /** Koppelt de velden van het artikelformulier die alleen bij een nieuw artikel iets doen (catalogus, categorievoorstel, codevoorstel). */
  function setupNew() {
    const formElement = $('#edit-form');
    /** Vult naam en eenheid in als de code in de catalogus staat. */
    formElement.code.addEventListener('input', () => {
      if (!state.creating) return;
      const article = Catalog.articles[formElement.code.value.trim().toUpperCase()];
      if (article && !formElement.name.value) {
        formElement.name.value = article.name;
        fillUnits(article.unit || 'st');
        formElement.unit.value = article.unit || 'st';
      }
    });
    setupCodeProposal(formElement);
    /** Onthoudt dat de gebruiker zelf koos, zodat een voorstel de keuze niet meer overschrijft. */
    formElement.shopCategory.addEventListener('change', () => { categoryTouched = true; $('#n-category-hint').textContent = ''; });
    let suggestTimer = null;
    /** Stelt na een korte pauze een webshopcategorie voor uit de naam (alleen bij een nieuw artikel). */
    formElement.name.addEventListener('input', () => {
      clearTimeout(suggestTimer);
      suggestTimer = setTimeout(async () => {
        if (!state.creating || categoryTouched || formElement.name.value.trim().length < 4) return;
        try {
          const suggestion = await fillCategories(formElement.shopCategory, formElement.shopCategory.value, formElement.name.value.trim());
          if (suggestion && state.creating && !categoryTouched) { formElement.shopCategory.value = suggestion; $('#n-category-hint').textContent = 'Voorstel uit de naam; pas aan als het niet klopt.'; }
        } catch (error) { /* geen voorstel */ }
      }, 400);
    });
  }

  /**
   * Koppelt de keuze van soort, diameter en draadmaat aan het codevoorstel: bij elke wijziging vraagt het formulier de server om een
   * vrije code en vult het codeveld, zolang de gebruiker de code niet zelf heeft getypt.
   * @param {HTMLFormElement} formElement Het artikelformulier (bij een nieuw artikel).
   * @returns {void}
   */
  function setupCodeProposal(formElement) {
    const hint = $('#n-code-hint');
    let loaded = false;
    let typedByHand = false;
    /**
     * Vult de keuzelijst met de soorten (eenmalig, pas als het formulier gebruikt wordt).
     * @returns {Promise<void>}
     */
    loadKinds = async () => {
      if (loaded) return;
      loaded = true;
      try {
        const { mainGroups, subGroups } = await api('stock/code-groups');
        /**
         * Het merk van een soort, als voorvoegsel voor de keuzelijst.
         * @param {object} kind De soort.
         * @returns {string} Merkcode met scheidingsteken, of leeg zonder merk.
         */
        const brandOf = (kind) => { const brand = mainGroups.find((group) => group.id === kind.mainGroupId); return brand ? `${brand.code} · ` : ''; };
        formElement.subGroupId.innerHTML = `<option value="">Geen (eigen code)</option>${subGroups.map((kind) => `<option value="${esc(kind.id)}">${esc(brandOf(kind))}${esc(kind.code)} · ${esc(kind.name)}</option>`).join('')}`;
      } catch (error) {
        loaded = false;
      }
    };
    /**
     * Vraagt een codevoorstel en zet het in het codeveld.
     * @returns {Promise<void>}
     */
    const propose = async () => {
      hint.textContent = '';
      if (!formElement.subGroupId.value) return;
      const query = new URLSearchParams({ subGroupId: formElement.subGroupId.value, diameter: formElement.diameter.value.trim(), thread: formElement.thread.value.trim() });
      try {
        const result = await api(`stock/code-proposal?${query}`);
        hint.textContent = result.taken ? `${result.code} bestaat al als artikel.` : '';
        if (!typedByHand || !formElement.code.value) { formElement.code.value = result.code; typedByHand = false; }
      } catch (error) {
        hint.textContent = error.message;
      }
    };
    formElement.subGroupId.onfocus = loadKinds;
    formElement.subGroupId.onmousedown = loadKinds;
    formElement.subGroupId.onchange = propose;
    formElement.diameter.oninput = propose;
    formElement.thread.oninput = propose;
    formElement.code.addEventListener('input', (event) => { if (event.isTrusted) typedByHand = true; });
    formElement.addEventListener('reset', () => { typedByHand = false; hint.textContent = ''; });
  }

  // ---------- Uit de webshop ----------
  /**
   * Neemt alles uit de webshop over (volle synchronisatie) in een venster met
   * voortgangsbalk; artikelen die niet in de webshop staan worden gearchiveerd.
   * @returns {Promise<void>}
   */
  async function importShop() {
    const dialog = $('#shop-dialog');
    const button = $('#b-shop');
    const bar = $('#shop-bar');
    $('#shop-text').textContent = 'Producten ophalen uit de webshop en de voorraad bijwerken…';
    $('#shop-close').hidden = true;
    bar.removeAttribute('value');
    dialog.showModal();
    button.disabled = true;
    try {
      const result = await api('stock/import-shop', { method: 'POST', body: {} });
      bar.value = 1;
      $('#shop-text').textContent = `Klaar: ${result.created} nieuw, ${result.restored} teruggezet, ${result.archived} gearchiveerd (niet in de webshop)${result.skippedProducts ? `, ${result.skippedProducts} overgeslagen (geen geldige code)` : ''}.`;
      await Promise.all([load(), loadUnits().catch((error) => toast(error.message, true))]);
    } catch (error) {
      bar.value = 0;
      $('#shop-text').textContent = `Overnemen mislukt: ${error.message}`;
    } finally {
      button.disabled = false;
      $('#shop-close').hidden = false;
    }
  }

  /** Koppelt de knop om het venster te sluiten. */
  function setupShop() {
    /** Sluit het venster. */
    $('#shop-close').onclick = () => { $('#shop-dialog').close(); };
  }

  /**
   * Opent de lijst met catalogusartikelen om op voorraad te nemen.
   * @param {string[]} preselect codes die al aangevinkt zijn (bijv. vanuit een werkorder)
   */
  function openImport(preselect = []) {
    const formElement = $('#import-form');
    $('.err', formElement).textContent = '';
    const have = new Set(state.items.map((item) => item.code));
    const preselected = new Set(preselect.map((code) => code.toUpperCase()));
    $('#i-list').innerHTML = Object.entries(Catalog.articles).map(([code, article]) => (have.has(code)
      ? `<label class="have"><input type="checkbox" disabled checked> <span><span class="code">${esc(code)}</span> ${esc(article.name)} (al op voorraad)</span></label>`
      : `<label data-s="${esc(`${code} ${article.name}`.toLowerCase())}"><input type="checkbox" value="${esc(code)}"${preselected.has(code) ? ' checked' : ''}> <span><span class="code">${esc(code)}</span> ${esc(article.name)}</span></label>`)).join('');
    $('#i-search').value = '';
    formElement.hidden = false;
    if (preselected.size) formElement.scrollIntoView();
  }

  /** Koppelt het formulier "Uit catalogus". */
  function setupImport() {
    const formElement = $('#import-form');
    /** Sluit het formulier. */
    $('[data-cancel]', formElement).onclick = () => { formElement.hidden = true; };
    /** Filtert de lijst op de zoekterm. */
    $('#i-search').oninput = () => {
      const term = $('#i-search').value.trim().toLowerCase();
      formElement.querySelectorAll('#i-list label[data-s]').forEach((label) => { label.hidden = Boolean(term) && !label.dataset.s.includes(term); });
    };
    /** Vinkt alle zichtbare artikelen aan. */
    $('#i-all').onclick = () => { formElement.querySelectorAll('#i-list label[data-s]:not([hidden]) input').forEach((input) => { input.checked = true; }); };
    /**
     * Neemt de gekozen catalogusartikelen op voorraad.
     * @param {SubmitEvent} event het verzenden
     * @returns {Promise<void>}
     */
    formElement.onsubmit = async (event) => {
      event.preventDefault();
      const codes = [...formElement.querySelectorAll('#i-list input:checked:not([disabled])')].map((input) => input.value);
      const errorBox = $('.err', formElement);
      if (!codes.length) { errorBox.textContent = 'Kies een of meer artikelen.'; return; }
      try {
        const result = await api('stock/import', { method: 'POST', body: { codes } });
        formElement.hidden = true;
        toast(`${result.created} artikel${result.created === 1 ? '' : 'en'} op voorraad genomen`);
        await Promise.all([load(), loadUnits().catch((error) => toast(error.message, true))]);
      } catch (error) {
        errorBox.textContent = error.message;
      }
    };
  }

  /** Koppelt alle formulieren en knoppen van dit onderdeel. */
  function setupAll() {
    setupNew();
    setupImport();
    setupShop();
  }

  window.ArtikelenNew = { setup, setupAll, fillCategories, openNew, leaveNew, create, openImport, importShop };
})();
