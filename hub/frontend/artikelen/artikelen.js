// Artikelen: overzicht van de voorraad (stand, gereserveerd, beschikbaar),
// de reserveringen van open werkorders, het logboek met mutaties en per
// artikel (?id=) de gegevens, mutaties boeken (ontvangst, telling, correctie)
// en de geschiedenis. Gegevens uit /api/stock (recht 'voorraad'). Artikelcodes
// zijn die van de catalogus (window.Catalog), zodat stuklijst, offerte en
// werkorder vanzelf aan de voorraad gekoppeld zijn. Export als Excel.
// Een artikelgroep met subartikelen (bijv. per maat) staat als één regel in de
// lijst en klapt uit naar zijn subartikelen; op de artikelgroep beheer je de
// kenmerken, elk subartikel heeft een eigen code, prijs en voorraad.
(function () {
  const WorkOrderCore = window.WorkOrderCore;
  const Catalog = window.Catalog || { articles: {} };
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
  /**
   * Formatteert een aantal in Nederlandse notatie.
   * @param {number} value het aantal
   * @param {number} decimals maximaal aantal decimalen (standaard 3)
   * @returns {string} het aantal als tekst
   */
  const nl = (value, decimals = 3) => (Number(value) || 0).toLocaleString('nl-NL', { maximumFractionDigits: decimals });
  /**
   * Formatteert een bedrag in euro's.
   * @param {number|null} value het bedrag
   * @returns {string} bijv. '€ 12,50', of leeg zonder bedrag
   */
  const eur = (value) => (value == null ? '' : (Number(value) || 0).toLocaleString('nl-NL', { style: 'currency', currency: 'EUR' }));
  /**
   * Formatteert een tijdstip als datum met tijd.
   * @param {string} iso tijdstip in ISO-formaat
   * @returns {string} leesbare datum en tijd, of leeg
   */
  /**
   * Prijs per eenheid in euro's (tot vier decimalen).
   * @param {?number} value De prijs.
   * @returns {string} Bijv. "€ 0,1234" (leeg zonder prijs).
   */
  const unitEur = (value) => (value == null ? '' : (Number(value) || 0).toLocaleString('nl-NL', { style: 'currency', currency: 'EUR', minimumFractionDigits: 2, maximumFractionDigits: 4 }));
  /** Waar de vracht van een laag vandaan komt. */
  const FREIGHT_SOURCES = { geschat: 'geschat', handmatig: 'handmatig', factuur: 'factuur' };
  /** Waar een voorraadlaag vandaan komt, in gewone woorden. */
  const LAYER_SOURCES = { ontvangst: 'Ontvangst', retour: 'Retour', correctie: 'Correctie', telling: 'Telling', beginstand: 'Beginstand' };
  /**
   * Datum en tijd in het Nederlands.
   * @param {string} iso Tijdstip als ISO-tekst.
   * @returns {string} Bijv. "22 okt 2026 10:15".
   */
  const when = (iso) => (iso ? new Date(iso).toLocaleString('nl-NL', { dateStyle: 'medium', timeStyle: 'short' }) : '');
  /**
   * Formatteert een datum kort.
   * @param {string} iso datum als 'jjjj-mm-dd'
   * @returns {string} bijv. '3 nov 2026', of leeg
   */
  const day = (iso) => (iso ? new Date(`${iso}T12:00:00`).toLocaleDateString('nl-NL', { day: 'numeric', month: 'short', year: 'numeric' }) : '');
  /**
   * Past het prijsblok van een artikelformulier aan: de eigen factor telt alleen bij Inkoopprijs × factor, en de marge
   * (verkoopprijs min inkoopprijs, als percentage van de verkoopprijs) volgt de ingevulde prijzen.
   * @param {HTMLFormElement} form Het formulier voor een nieuw of bestaand artikel.
   * @returns {void}
   */
  function syncPricing(form) {
    const byFactor = form.priceMode.value === 'factor';
    form.priceFactor.disabled = !byFactor;
    const cost = num(form.costPrice.value);
    // In de modus factor is de verkoopprijs het resultaat van de berekening (ook elk uur bijgewerkt): alleen-lezen zodra er een inkoopprijs is.
    form.salePrice.readOnly = byFactor && cost != null;
    form.salePrice.title = byFactor ? 'Wordt automatisch berekend uit de inkoopprijs en de factor; wijzig de factor of de inkoopprijs om de prijs te veranderen. Zonder inkoopprijs blijft deze prijs staan.' : '';
    const sale = num(form.salePrice.value);
    const hint = form.querySelector('[data-margin]');
    hint.textContent = cost != null && sale ? `Marge nu: ${nl(Math.round(((sale - cost) / sale) * 1000) / 10)}% (op ${eur(sale)} excl. btw)` : '';
  }

  /**
   * Leest een getal uit een invoerveld (komma of punt).
   * @param {string} value de invoer
   * @returns {number|null} het getal, of null bij lege invoer
   */
  const num = (value) => (String(value).trim() === '' ? null : Number(String(value).replace(',', '.')));
  /**
   * Leest de staffelkorting uit het invoerveld: "50:10, 100:15" wordt vanaf 50 stuks 10% en vanaf 100 stuks 15%.
   * @param {string} text de ingevoerde tekst
   * @returns {{ minQty: number, discountPct: number }[]} de staffels (leeg bij een leeg veld)
   */
  const parseTiers = (text) => String(text).split(/[,;\n]/).map((part) => part.trim()).filter(Boolean).map((part) => {
    const match = /^(\d+)\s*[:=\s]\s*(\d+(?:[.,]\d+)?)\s*%?$/.exec(part);
    if (!match) throw new Error('Staffelkorting: gebruik de vorm aantal:korting, bijvoorbeeld 50:10, 100:15.');
    return { minQty: Number(match[1]), discountPct: Number(match[2].replace(',', '.')) };
  });
  /**
   * Maakt van de staffels de tekst voor het invoerveld.
   * @param {{ minQty: number, discountPct: number }[]} tiers de staffels van het artikel
   * @returns {string} bijvoorbeeld "50:10, 100:15"
   */
  const tiersText = (tiers) => (tiers || []).map((tier) => `${tier.minQty}:${tier.discountPct}`).join(', ');
  /**
   * Specificaties als tekst voor het invulveld: per regel "naam: waarde".
   * @param {{ name: string, value: string }[]} specifications De specificaties.
   * @returns {string} De tekst.
   */
  const specificationsText = (specifications) => (specifications || []).map((entry) => `${entry.name}: ${entry.value}`).join('\n');
  /**
   * Zet de regels van een artikel om naar de invoertekst, bijvoorbeeld "dpd:1-99, pallet:100-".
   * @param {{ method: string, minQty: number, maxQty: ?number }[]} rules De regels.
   * @returns {string} De tekst (leeg zonder regels).
   */
  const rulesText = (rules) => (rules || []).map((rule) => `${rule.method}:${rule.minQty}-${rule.maxQty == null ? '' : rule.maxQty}`).join(', ');

  /**
   * Leest de invoertekst met levermethoderegels.
   * @param {string} text De tekst, bijvoorbeeld "dpd:1-99, pallet:100-".
   * @returns {{ method: string, minQty: string, maxQty: string }[]} De regels; een regel die niet te lezen is geeft een lege methode, zodat de server hem met een melding weigert.
   */
  const parseRules = (text) => String(text).split(',').map((part) => part.trim()).filter(Boolean).map((part) => {
    const match = /^([a-z]+)\s*:\s*(\d*)\s*-?\s*(\d*)$/i.exec(part);
    return match ? { method: match[1].toLowerCase(), minQty: match[2], maxQty: match[3] } : { method: '', minQty: '', maxQty: '' };
  });

  /**
   * Toont het veld voor de levertijd bij nalevering alleen als die voorraadweergave gekozen is.
   * @param {HTMLFormElement} formElement Het artikelformulier.
   * @returns {void}
   */
  const toggleStockDisplayDays = (formElement) => {
    $('#d-stock-display-days').hidden = formElement.stockDisplay.value !== 'nalevering';
  };

  /**
   * Toont onder de levervelden wat de webshop met dit artikel doet: per levermethode het aantalbereik en de levertijd (op voorraad en niet op voorraad).
   * @param {object} item Het artikel (id).
   * @returns {Promise<void>}
   */
  const renderDeliveryPreview = async (item) => {
    const box = $('#d-delivery-preview');
    box.hidden = true;
    box.dataset.itemId = item && item.id ? String(item.id) : '';
    if (!box.dataset.itemId) return;
    try {
      const preview = await api(`stock/items/${encodeURIComponent(item.id)}/delivery-preview`);
      // Een trager antwoord van een eerder geopend artikel mag het overzicht van het huidige artikel niet overschrijven.
      if (!box.isConnected || box.dataset.itemId !== String(item.id)) return;
      const rows = preview.methods.map((method) => `<tr><td>${esc(method.label)}</td><td>${esc(method.quantities)}</td><td>${esc(method.leadInStock)}</td><td>${esc(method.leadOutOfStock)}</td></tr>`).join('');
      box.innerHTML = `<table class="grid"><caption class="muted small">In de webshop (${esc(preview.rulesSource)}; levertijden zijn indicatief)</caption><thead><tr><th>Levermethode</th><th>Aantal</th><th>Op voorraad</th><th>Niet op voorraad</th></tr></thead><tbody>${rows}</tbody></table>`;
      box.hidden = !rows;
    } catch (failure) {
      box.hidden = true;
    }
  };

  /**
   * Vult omschrijving en specificaties in het artikelformulier en toont wat de oude webshop heeft (12): zolang het
   * artikel zelf niets heeft, toont de shop die tekst; met de knop neem je hem over om aan te passen.
   * @param {HTMLFormElement} formElement Het formulier.
   * @param {object} item Het artikel (description, specifications, shopDescription, shopSpecifications).
   * @returns {void}
   */
  const renderDetails = (formElement, item) => {
    formElement.description.value = item.description || '';
    formElement.specifications.value = specificationsText(item.specifications);
    formElement.brand.value = item.brand || '';
    formElement.seoTitle.value = item.seoTitle || '';
    formElement.seoDescription.value = item.seoDescription || '';
    formElement.deliveryRules.value = rulesText(item.deliveryRules);
    formElement.leadMin.value = item.leadDays ? item.leadDays.min : '';
    formElement.leadMax.value = item.leadDays ? item.leadDays.max : '';
    formElement.stockDisplay.value = item.stockDisplay || 'auto';
    formElement.stockDisplayDays.value = item.stockDisplayDays == null ? '' : item.stockDisplayDays;
    toggleStockDisplayDays(formElement);
    renderDeliveryPreview(item);
    const hasShop = Boolean(item.shopDescription) || Boolean((item.shopSpecifications || []).length);
    const note = $('#d-details-shop');
    note.hidden = !hasShop;
    if (!hasShop) return;
    $('span', note).textContent = !item.description && !(item.specifications || []).length
      ? 'Leeg: de shop toont de omschrijving en specificaties uit de oude webshop.'
      : 'De oude webshop heeft ook een omschrijving en/of specificaties.';
    /** Neemt de omschrijving en specificaties uit de oude webshop over in de velden (nog niet opgeslagen). */
    $('#d-details-copy').onclick = () => {
      if (item.shopDescription) formElement.description.value = item.shopDescription;
      if ((item.shopSpecifications || []).length) formElement.specifications.value = specificationsText(item.shopSpecifications);
    };
  };
  const KINDS = { ontvangst: 'Ontvangst', afboeking: 'Afboeking', retour: 'Retour', correctie: 'Correctie', telling: 'Telling' };

  const state = { items: [], reservations: [], moves: null, categories: [], supplierLinks: new Map(), suppliers: [], tab: 'stock', item: null, units: [], open: new Set(), creating: false, newImage: null, media: null, sort: null };

  /**
   * Toont kort een melding onderin het scherm.
   * @param {string} message de tekst
   * @param {boolean} isError true voor een foutmelding (rood)
   */
  function toast(message, isError = false) {
    const element = $('#toast');
    element.textContent = message;
    element.className = `toast show${isError ? ' err' : ''}`;
    clearTimeout(toast.timer);
    toast.timer = setTimeout(() => { element.className = 'toast'; }, 3500);
  }

  /**
   * Roept de API aan en geeft de JSON terug.
   * @param {string} url pad na '../api/'
   * @param {{method: string, body: object, headers: object}} request methode, inhoud (standaard GET zonder inhoud) en extra koppen
   * @returns {Promise<object>} het antwoord; gooit een fout met code, field en status bij een foutstatus
   */
  async function api(url, { method = 'GET', body, headers = {} } = {}) {
    const res = await fetch(`../api/${url}`, {
      method, cache: 'no-store',
      headers: body === undefined ? { ...headers } : { 'Content-Type': 'application/json', ...headers },
      body: body === undefined ? undefined : JSON.stringify(body),
    });
    const result = await res.json().catch(() => ({}));
    if (!res.ok) throw Object.assign(new Error(result.message || AquatechCommon.statusMessage(res.status)), { code: result.error, field: result.field, status: res.status });
    return result;
  }

  /**
   * Maakt een link naar een werkorder.
   * @param {object} workOrder werkorder met id en number
   * @returns {string} HTML van de link, of leeg zonder werkorder
   */
  const woLink = (workOrder) => (workOrder && String(workOrder.id).startsWith('order:') ? esc(workOrder.number) : workOrder && workOrder.id ? `<a href="../werkorders/?id=${encodeURIComponent(workOrder.id)}">${esc(workOrder.number || 'werkorder')}</a>` : '');
  /**
   * Stand van de webshopkoppeling per artikel.
   * @param {object} item het voorraadartikel
   * @returns {string} HTML van het label
   */
  const shopPill = (item) => {
    if (!item.shopSync) return '<span class="pill" title="Concept: staat niet in de webshop">Concept</span>';
    if (item.shop.error) return `<span class="pill low" title="${esc(item.shop.error)}">Fout</span>`;
    if (!item.shop.productId) return '<span class="muted small">niet gekoppeld</span>';
    if (item.shop.pending) return '<span class="pill">Wordt bijgewerkt</span>';
    return `<span class="pill ok" title="${esc(item.shop.syncedAt ? `Bijgewerkt ${when(item.shop.syncedAt)}` : '')}">Gekoppeld</span>`;
  };
  /**
   * Maakt het label van een soort mutatie.
   * @param {string} kind bijv. 'ontvangst' of 'telling'
   * @returns {string} HTML van het label
   */
  const kindPill = (kind) => `<span class="pill k-${esc(kind)}">${esc(KINDS[kind] || kind)}</span>`;

  // ---------- Overzicht ----------
  /**
   * Past een artikel bij het gekozen categoriefilter? Leeg = alles, 'none' = zonder categorie, 'm:<id>' = een hoofdcategorie, 'c:<id>' = een tweede categorie.
   * @param {object} item het artikel
   * @returns {boolean} true als het in beeld mag
   */
  function inCategory(item) {
    const choice = $('#f-category').value;
    if (!choice) return true;
    if (choice === 'none') return !item.categoryId;
    const category = state.categories.find((candidate) => candidate.id === item.categoryId);
    if (!category) return false;
    // Het artikel hoort bij de categorie zelf en bij alles erboven (tweede en hoofdcategorie bij een derde categorie).
    const parent = state.categories.find((candidate) => candidate.id === category.parentId);
    return choice === `c:${category.id}` || choice === `m:${category.parentId}` || Boolean(parent && (choice === `c:${parent.id}` || choice === `m:${parent.parentId}`));
  }

  /**
   * Past een artikel bij het gekozen leveranciersfilter? Leeg = alles; anders alleen artikelen die deze leverancier levert.
   * @param {object} item het artikel
   * @returns {boolean} true als het in beeld mag
   */
  function inSupplier(item) {
    const choice = $('#f-supplier').value;
    if (!choice) return true;
    const suppliers = state.supplierLinks.get(item.id);
    return Boolean(suppliers && suppliers.has(choice));
  }

  /** Vult het leveranciersfilter met de actieve leveranciers en onthoudt welk artikel bij welke leverancier hoort. */
  async function loadSupplierFilter() {
    const [links, suppliers] = await Promise.all([api('stock/supplier-links'), api('suppliers')]);
    state.supplierLinks = new Map();
    for (const link of links.links) {
      if (!state.supplierLinks.has(link.itemId)) state.supplierLinks.set(link.itemId, new Set());
      state.supplierLinks.get(link.itemId).add(link.supplierId);
    }
    state.suppliers = suppliers.items.filter((supplier) => !supplier.archived);
    const select = $('#f-supplier');
    const chosen = select.value;
    select.innerHTML = `<option value="">Alle leveranciers</option>${state.suppliers.map((supplier) => `<option value="${esc(supplier.id)}">${esc(supplier.name)}</option>`).join('')}`;
    select.value = state.suppliers.some((supplier) => supplier.id === chosen) ? chosen : '';
  }

  /** Vult het categoriefilter: alle, zonder categorie (met aantal), per hoofdcategorie en per tweede categorie. */
  function fillCategoryFilter() {
    const select = $('#f-category');
    const chosen = select.value;
    const options = ['<option value="">Alle categorieën</option>', `<option value="none">Zonder categorie (${state.items.filter((item) => !item.archived && !item.groupId && !item.categoryId).length})</option>`];
    for (const root of state.categories.filter((category) => !category.parentId)) {
      options.push(`<option value="m:${esc(root.id)}">${esc(root.name)} (alle)</option>`);
      for (const child of state.categories.filter((category) => category.parentId === root.id)) {
        options.push(`<option value="c:${esc(child.id)}">${esc(root.name)} › ${esc(child.name)}</option>`);
        for (const third of state.categories.filter((category) => category.parentId === child.id)) options.push(`<option value="c:${esc(third.id)}">${esc(root.name)} › ${esc(child.name)} › ${esc(third.name)}</option>`);
      }
    }
    select.innerHTML = options.join('');
    select.value = [...select.options].some((option) => option.value === chosen) ? chosen : '';
  }

  /**
   * Geeft de artikelen die door de zoekterm en het filter "onder minimum" komen.
   * @returns {object[]} de zichtbare artikelen
   */
  function visible() {
    const term = $('#f-search').value.trim().toLowerCase();
    const low = $('#f-low').checked;
    const conceptOnly = $('#f-concept').checked;
    const inStock = $('#f-instock').checked;
    return state.items.filter((item) => inCategory(item) && inSupplier(item) && (!low || item.low) && (!inStock || item.onHand > 0) && (!conceptOnly || !item.shopSync) && (!term || `${item.code} ${item.name} ${item.location} ${(item.aliases || []).join(' ')}`.toLowerCase().includes(term)));
  }

  /** De sorteerbare kolommen van de artikellijst: kopnaam en de waarde per artikel (tekst of getal). */
  const STOCK_COLUMNS = [
    { label: 'Artikel', value: (item) => item.code },
    { label: 'Locatie', value: (item) => item.location },
    { label: 'Op voorraad', value: (item) => (item.isGroup ? null : item.onHand) },
    { label: 'Gereserveerd', value: (item) => (item.isGroup ? null : item.reserved) },
    { label: 'Beschikbaar', value: (item) => (item.isGroup ? null : item.available) },
    { label: 'Minimum', value: (item) => (item.isGroup || !item.minQty ? null : item.minQty) },
    { label: 'Verkoopprijs', value: (item) => (item.isGroup ? null : item.salePrice) },
    { label: 'Marge', value: (item) => (item.isGroup ? null : item.margin) },
    { label: 'Webshop', value: (item) => (!item.shopSync ? 'Concept' : item.shop.error ? 'Fout' : !item.shop.productId ? 'Niet gekoppeld' : item.shop.pending ? 'Wordt bijgewerkt' : 'Gekoppeld') },
    { label: 'Waarde', value: (item) => (item.isGroup ? null : item.value) },
  ];

  /**
   * Sorteert artikelen op de gekozen kolom met dezelfde regels als de andere tabellen (getallen op waarde, tekst Nederlands, leeg laatst).
   * @param {object[]} items De artikelen.
   * @returns {object[]} De artikelen in de nieuwe volgorde; zonder sortering dezelfde lijst.
   */
  function sortItems(items) {
    const column = state.sort ? STOCK_COLUMNS.find((candidate) => candidate.label === state.sort.label) : null;
    if (!column || items.length < 2) return items;
    const texts = items.map((item) => { const value = column.value(item); return value === null || value === undefined ? '' : String(value).replace('.', ','); });
    return window.AquatechPager.sortOrder(texts, state.sort.direction).map((index) => items[index]);
  }

  /**
   * De regels van de voorraadtabel: gewone artikelen en artikelgroepen, met
   * de subartikelen eronder als de artikelgroep open is (of als de zoekterm of
   * het filter een subartikel vindt).
   * @returns {{ item: object, subartikel?: boolean, open?: boolean, count?: number }[]} De regels in volgorde.
   */
  function stockRows() {
    const term = $('#f-search').value.trim().toLowerCase();
    const low = $('#f-low').checked;
    const conceptOnly = $('#f-concept').checked;
    const inStock = $('#f-instock').checked;
    /**
     * Past een artikel bij de zoekterm en het filter?
     * @param {object} item het artikel
     * @returns {boolean} true als het in beeld moet
     */
    const matches = (item) => inCategory(item) && inSupplier(item) && (!low || item.low) && (!inStock || item.onHand > 0) && (!conceptOnly || !item.shopSync) && (!term || `${item.code} ${item.name} ${item.location} ${(item.aliases || []).join(' ')}`.toLowerCase().includes(term));
    const groupIds = new Set(state.items.filter((item) => item.isGroup).map((item) => item.id));
    const subItemsOf = new Map();
    for (const item of state.items) {
      if (!item.groupId || !groupIds.has(item.groupId)) continue;
      if (!subItemsOf.has(item.groupId)) subItemsOf.set(item.groupId, []);
      subItemsOf.get(item.groupId).push(item);
    }
    // Subartikelen van klein naar groot, gelezen uit de code (diameter, dan draadmaat).
    for (const subItems of subItemsOf.values()) subItems.sort((left, right) => ArticleCode.compareCodes(left.code, right.code));
    const rows = [];
    for (const item of sortItems(state.items)) {
      if (item.groupId && groupIds.has(item.groupId)) continue;
      if (!item.isGroup) {
        if (matches(item)) rows.push({ item });
        continue;
      }
      const subItems = subItemsOf.get(item.id) || [];
      const found = sortItems(subItems.filter(matches));
      const filtered = Boolean(term || low || conceptOnly || inStock || $('#f-category').value || $('#f-supplier').value);
      if (!matches(item) && !found.length) continue;
      const open = state.open.has(item.id) || (filtered && found.length > 0);
      rows.push({ item, open, count: subItems.filter((subItem) => !subItem.archived).length });
      if (open) rows.push(...(filtered && found.length ? found : sortItems(subItems)).map((subItem) => ({ item: subItem, subItem: true })));
    }
    return rows;
  }

  /**
   * De waarden van een subartikel als tekst.
   * @param {object} item het subartikel (values)
   * @returns {string} bijv. 'Maat: 16 mm'
   */
  const valuesText = (item) => Object.entries(item.values || {}).map(([name, value]) => `${name}: ${value}`).join(' · ');

  /** Tekent de tellers boven het overzicht. */
  function renderStats() {
    const live = state.items.filter((item) => !item.archived && !item.isGroup);
    const value = live.reduce((total, item) => total + (item.value || 0), 0);
    const orders = new Set(state.reservations.map((reservation) => reservation.workOrder.id)).size;
    $('#v-stats').innerHTML = [
      [live.length, 'artikelen op voorraad'],
      [live.filter((item) => item.low).length, 'onder de minimumvoorraad'],
      [live.filter((item) => item.available < 0).length, 'met tekort (meer gereserveerd dan er ligt)'],
      [orders, 'open werkorders met een reservering'],
      [eur(value), 'voorraadwaarde (inkoop)'],
    ].map(([value, label]) => `<div class="stat"><b>${esc(value)}</b><span>${esc(label)}</span></div>`).join('');
    $('#t-reserved').textContent = state.reservations.length ? String(state.reservations.length) : '';
  }

  /** De gedeelde paginering van de artikellijst (balken boven en onder de tabel). */
  const pager = window.AquatechPager.attach({ bars: [$('#s-pager-top'), $('#s-pager-bottom')], noun: 'artikelen', onChange: () => renderStock() });
  state.sort = window.AquatechPager.storedSort($('#s-table'));

  /**
   * Knipt de regels in pagina's. Een artikelgroep blijft samen met zijn open subartikelen op één pagina.
   * @param {object[]} rows Alle regels uit `stockRows`.
   * @returns {object[]} De regels van de huidige pagina.
   */
  function paginate(rows) {
    const groups = window.AquatechPager.groupRows(rows, (row) => row.subItem);
    const view = pager.view(groups.length);
    return groups.slice(view.start, view.end).flat();
  }

  /** Tekent de voorraadtabel. */
  function renderStock() {
    const table = $('#s-table');
    if (!state.items.length) {
      table.innerHTML = '<tbody><tr><td class="empty">Nog geen voorraadartikelen. Kies <b>Uit catalogus</b> om artikelen uit de stuklijst op voorraad te nemen, of <b>+ Artikel</b> voor een eigen artikel.</td></tr></tbody>';
      window.StockBulk.bind(table, []);
      pager.view(0);
      return;
    }
    const rows = paginate(stockRows());
    table.innerHTML = `<thead><tr>${window.StockBulk.headerCell(rows)}${STOCK_COLUMNS.map((column) => `<th class="${['Artikel', 'Locatie', 'Webshop'].includes(column.label) ? '' : 'num'} sort-th${state.sort && state.sort.label === column.label ? (state.sort.direction === 1 ? ' sort-asc' : ' sort-desc') : ''}" data-stock-sort="${esc(column.label)}" tabindex="0" aria-sort="${state.sort && state.sort.label === column.label ? (state.sort.direction === 1 ? 'ascending' : 'descending') : 'none'}" title="Klik om te sorteren">${esc(column.label)}</th>`).join('')}</tr></thead>
      <tbody>${rows.map(({ item, subItem, open, count }) => `<tr data-id="${esc(item.id)}" class="${item.low ? 'low' : ''}${item.archived ? ' arch' : ''}${subItem ? ' sub-item' : ''}${item.isGroup ? ' articleGroup' : ''}${window.StockBulk.selected.has(item.id) ? ' picked' : ''}">
        ${window.StockBulk.cell(item)}
        <td class="wrap">${item.isGroup ? `<button class="toggle" data-toggle="${esc(item.id)}" aria-expanded="${open ? 'true' : 'false'}" title="${open ? 'Subartikelen verbergen' : 'Subartikelen tonen'}">${open ? '▾' : '▸'}</button>` : ''}<b class="code">${esc(item.code)}</b>${item.isGroup ? ` <span class="pill">${count} subartikel${count === 1 ? '' : 'en'}</span>` : ''}${item.archived ? ' <span class="pill">Gearchiveerd</span>' : ''}<span class="sub">${esc(subItem && valuesText(item) ? valuesText(item) : item.name)}</span></td>
        <td>${esc(item.location)}</td>
        <td class="num${item.onHand < 0 ? ' neg' : ''}">${esc(nl(item.onHand))} ${esc(item.unit)}</td>
        <td class="num">${item.reserved ? `${esc(nl(item.reserved))}<span class="sub">${item.orders} werkorder${item.orders === 1 ? '' : 's'}</span>` : ''}</td>
        <td class="num avail">${esc(nl(item.available))}${item.low ? ' <span class="pill low">Bijbestellen</span>' : ''}</td>
        <td class="num">${item.minQty && !item.isGroup ? esc(nl(item.minQty)) : ''}</td>
        <td class="num">${item.isGroup ? '' : `${esc(eur(item.salePrice))}${item.salePrice != null && item.vatRate !== 21 ? `<span class="sub">${item.vatRate}% btw</span>` : ''}${item.priceMode === 'factor' ? '<span class="sub">× factor</span>' : ''}${item.promo && item.promoStatus !== 'verlopen' ? `<span class="sub">${item.promo.direction === 'omlaag' ? 'Actie' : 'Aanpassing'} ${item.promoStatus === 'gepland' ? 'gepland' : 'actief'}</span>` : ''}`}</td>
        <td class="num${item.margin != null && item.margin < 0 ? ' neg' : ''}">${item.isGroup || item.margin == null ? '' : `${esc(nl(item.margin))}%`}</td>
        <td>${shopPill(item)}</td>
        <td class="num">${esc(eur(item.value))}</td>
      </tr>`).join('') || '<tr><td colspan="11" class="empty">Niets gevonden.</td></tr>'}</tbody>`;
    table.querySelectorAll('tr[data-id]').forEach((row) => {
      /**
       * Opent het artikel, of klapt bij het pijltje de subartikelen uit of in.
       * @param {MouseEvent} event de klik
       * @returns {Promise<void>|undefined}
       */
      row.onclick = (event) => {
        const toggle = event.target.closest('[data-toggle]');
        if (!toggle) return openItem(row.dataset.id, true);
        if (state.open.has(toggle.dataset.toggle)) state.open.delete(toggle.dataset.toggle); else state.open.add(toggle.dataset.toggle);
        renderStock();
        return undefined;
      };
    });
    table.querySelectorAll('th[data-stock-sort]').forEach((header) => {
      /** Zet de sortering op deze kolom: oplopend, aflopend, uit. */
      const toggleSort = () => {
        const label = header.dataset.stockSort;
        const direction = state.sort && state.sort.label === label ? state.sort.direction : 0;
        state.sort = direction === 0 ? { label, direction: 1 } : (direction === 1 ? { label, direction: -1 } : null);
        window.AquatechPager.storeSort(table, state.sort);
        pager.reset();
        renderStock();
      };
      header.onclick = toggleSort;
      header.addEventListener('keydown', (event) => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); toggleSort(); } });
    });
    window.StockBulk.bind(table, rows);
  }

  /** Tekent de tabel met reserveringen van open werkorders. */
  function renderReserved() {
    const table = $('#r-table');
    if (!state.reservations.length) {
      table.innerHTML = '<tbody><tr><td class="empty">Er staat niets gereserveerd.</td></tr></tbody>';
      return;
    }
    table.innerHTML = `<thead><tr><th>Werkorder</th><th>Status</th><th>Gepland</th><th>Artikel</th><th class="num">Gereserveerd</th></tr></thead>
      <tbody>${state.reservations.map((reservation) => `<tr>
        <td class="wrap">${woLink(reservation.workOrder)}<span class="sub">${esc(reservation.workOrder.title)}${reservation.workOrder.customer ? ` · ${esc(reservation.workOrder.customer)}` : ''}</span></td>
        <td><span class="pill wo-${esc(reservation.workOrder.status)}">${esc((WorkOrderCore && WorkOrderCore.STATUSES[reservation.workOrder.status]) || reservation.workOrder.status)}</span></td>
        <td>${esc(day(reservation.workOrder.plannedDate)) || '<span class="muted">–</span>'}</td>
        <td class="wrap"><span class="code">${esc(reservation.code)}</span><span class="sub">${esc(reservation.name)}</span></td>
        <td class="num">${esc(nl(reservation.qty))} ${esc(reservation.unit)}</td>
      </tr>`).join('')}</tbody>`;
  }

  /** Zoveel mutaties per keer van de server (de rest komt met Meer laden of bij de Excel-export). */
  const MOVES_PAGE = 1000;
  /** Teller van het laatste verzoek om mutaties, om late antwoorden te negeren. */
  let movesRequest = 0;

  /**
   * Laadt de mutaties in de gekozen periode en tekent het logboek.
   * @param {boolean} [everything] Ook alle volgende porties ophalen (voor de Excel-export).
   * @returns {Promise<boolean>} Of alle gevraagde porties zijn opgehaald (bij een fout false).
   */
  async function loadMoves(everything) {
    const from = $('#m-from').value;
    const to = $('#m-to').value;
    movesRequest += 1;
    const request = movesRequest;
    const loaded = [];
    let total = 0;
    let complete = true;
    try {
      do {
        const page = await api(`stock/movements?from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}&limit=${MOVES_PAGE}&offset=${loaded.length}`);
        loaded.push(...page.items);
        total = page.total;
        if (!page.items.length) break;
      } while (everything && loaded.length < total);
    } catch (error) {
      complete = false;
      toast(error.message, true);
    }
    if (request !== movesRequest) return false;
    state.moves = loaded;
    state.movesTotal = total;
    renderMoves();
    return complete;
  }

  /** Haalt de volgende portie mutaties op en voegt ze toe aan het logboek. */
  async function loadMoreMoves() {
    const from = $('#m-from').value;
    const to = $('#m-to').value;
    movesRequest += 1;
    const request = movesRequest;
    $('#m-more').disabled = true;
    try {
      const page = await api(`stock/movements?from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}&limit=${MOVES_PAGE}&offset=${state.moves.length}`);
      if (request !== movesRequest) return;
      state.moves = state.moves.concat(page.items);
      state.movesTotal = page.total;
    } catch (error) {
      toast(error.message, true);
    }
    $('#m-more').disabled = false;
    renderMoves();
  }

  /**
   * Geeft de geladen mutaties, gefilterd op soort.
   * @returns {object[]} de mutaties
   */
  const movesShown = () => {
    const kind = $('#m-kind').value;
    return (state.moves || []).filter((movement) => !kind || movement.kind === kind);
  };

  /** Tekent het logboek met mutaties. */
  function renderMoves() {
    const table = $('#m-table');
    const items = movesShown();
    table.innerHTML = items.length ? `<thead><tr><th>Datum</th><th>Soort</th><th>Artikel</th><th class="num">Aantal</th><th class="num">Stand</th><th>Werkorder</th><th>Door</th><th>Opmerking</th></tr></thead>
      <tbody>${items.map((movement) => `<tr>
        <td>${esc(when(movement.createdAt))}</td><td>${kindPill(movement.kind)}</td>
        <td class="wrap"><span class="code">${esc(movement.code)}</span><span class="sub">${esc(movement.name)}</span></td>
        <td class="num${movement.qty < 0 ? ' neg' : ''}">${movement.qty > 0 ? '+' : ''}${esc(nl(movement.qty))} ${esc(movement.unit)}</td>
        <td class="num">${esc(nl(movement.balance))}</td>
        <td>${movement.workOrderId ? woLink({ id: movement.workOrderId, number: movement.workOrderNumber }) : ''}</td>
        <td>${esc(movement.userName)}</td><td class="wrap">${esc(movement.note)}</td>
      </tr>`).join('')}</tbody>` : '<tbody><tr><td class="empty">Geen mutaties in deze periode.</td></tr></tbody>';
    const more = $('#m-more');
    const remaining = (state.movesTotal || 0) - (state.moves || []).length;
    more.hidden = remaining <= 0;
    more.disabled = false;
    more.textContent = `Meer laden (nog ${nl(remaining)} van ${nl(state.movesTotal)})`;
  }

  /** De tabbladen, ook als #-adres (de zijbalk onder Inkoop wijst naar moves, reorder, suppliers en orders). */
  const TABS = ['stock', 'reserved', 'moves', 'reorder', 'suppliers', 'orders', 'pricefactor', 'freight', 'counts', 'media', 'texts', 'related', 'import', 'groups', 'categories', 'convert', 'units'];

  /** De titel boven de pagina per onderdeel (zonder zijbalk staan de tabbladen er nog; met zijbalk laat de titel zien waar je bent). */
  const TAB_TITLES = {
    stock: 'Artikelen', reserved: 'Artikelen · Gereserveerd', moves: 'Artikelen · Mutaties', reorder: 'Artikelen · Bestelvoorstel', suppliers: 'Artikelen · Leveranciers',
    orders: 'Artikelen · Inkooporders', pricefactor: 'Artikelen · Prijsfactor', freight: 'Artikelen · Vracht', counts: 'Artikelen · Telling', media: 'Artikelen · Afbeeldingen',
    texts: 'Artikelen · Specificaties en teksten', related: 'Artikelen · Past bij', import: 'Artikelen · Import en export', groups: 'Artikelen · Merken en soorten', categories: 'Artikelen · Categorieën', convert: 'Artikelen · Bestaande omzetten', units: 'Artikelen · Eenheden',
  };

  /**
   * De melding bij een bestelvoorstelregel die bij een backupleverancier uitkomt.
   * @param {object} item De voorstelregel (backup, allSuppliersUnavailable).
   * @returns {string} HTML met de melding, of leeg.
   */
  function backupNote(item) {
    if (item.allSuppliersUnavailable) return '<br><span class="err small">Alle leveranciers staan op niet leverbaar</span>';
    if (!item.backup) return '';
    const extra = item.backup.extraAmount == null || item.backup.extraAmount === 0 ? '' : `, ${item.backup.extraAmount > 0 ? '+' : '−'}${esc(eur(Math.abs(item.backup.extraAmount)))} t.o.v. de voorkeur`;
    return `<br><span class="pill">Backup</span> <span class="muted small">${esc(item.backup.preferredSupplierName)} is niet leverbaar${extra}</span>`;
  }

  /**
   * Tekent het bestelvoorstel op het scherm: per leverancier de artikelen die onder het minimum zitten.
   * @returns {Promise<void>}
   */
  async function loadReorder() {
    // De automatische voorstellen staan boven de tabel; beide tegelijk ophalen. Een fout in de voorstellen laat de tabel staan.
    const [proposal] = await Promise.all([
      api('stock/reorder'),
      window.ArtikelenProposals.load().catch((error) => toast(error.message, true)),
    ]);
    $('#rv-table').innerHTML = proposal.items.length
      ? `<thead><tr><th>Leverancier</th><th>Code</th><th>Omschrijving</th><th class="num">Beschikbaar</th><th class="num">Onderweg</th><th class="num">Minimum</th><th class="num">Backorder</th><th class="num">Te bestellen</th><th class="num">Bedrag</th></tr></thead><tbody>${proposal.items.map((item) => `<tr>
        <td>${esc(item.supplierName || 'Zonder leverancier')}${backupNote(item)}</td><td>${esc(item.code)}</td><td class="wrap">${esc(item.name)}</td>
        <td class="num">${esc(nl(item.available))} ${esc(item.unit)}</td><td class="num">${item.incoming ? esc(nl(item.incoming)) : ''}</td><td class="num">${esc(nl(item.minQty))}</td>
        <td class="num">${item.backorder ? `${esc(nl(item.backorder.qty))}<span class="sub">${esc(item.backorder.orders.map((entry) => entry.number).join(', '))}</span>` : ''}</td>
        <td class="num"><b>${esc(nl(item.orderQty))}</b> ${esc(item.unit)}</td><td class="num">${item.amount == null ? '' : esc(eur(item.amount))}</td></tr>`).join('')}</tbody>`
      : '<tbody><tr><td class="empty">Niets te bestellen: alle artikelen zitten op of boven de minimumvoorraad.</td></tr></tbody>';
  }

  /**
   * Toont een tabblad en zet het in de URL (de zijbalk volgt het mee).
   * @param {string} name Een van TABS.
   */
  function showTab(name) {
    state.tab = name;
    document.querySelectorAll('.tab').forEach((button) => button.classList.toggle('active', button.dataset.tab === name));
    for (const tabName of TABS) $(`#tab-${tabName}`).hidden = tabName !== name;
    $('#v-title').textContent = TAB_TITLES[name] || 'Artikelen';
    // De formulieren staan buiten de tabbladen: een open formulier sluit bij het wisselen van pagina.
    document.querySelectorAll('#v-forms > form').forEach((formElement) => { formElement.hidden = true; });
    // Intro en KPI's horen bij de lijst; op de andere onderdelen maken ze de pagina alleen drukker.
    for (const element of [$('#v-intro'), $('#v-stats')]) element.style.display = name === 'stock' ? '' : 'none';
    if (name === 'units') { $('#units-form').hidden = false; loadUnits().catch((error) => toast(error.message, true)); }
    if (name === 'moves' && !state.moves) loadMoves();
    window.ArtikelenProposals.setTab(name);
    if (name === 'reorder') loadReorder().catch((error) => toast(error.message, true));
    if (name === 'groups') window.ArtikelenCodeGroups.load().catch((error) => toast(error.message, true));
    if (name === 'categories') window.ArtikelenCategories.load().catch((error) => toast(error.message, true));
    if (name === 'convert') window.ArtikelenConvert.load().catch((error) => toast(error.message, true));
    if (name === 'suppliers') window.ArtikelenSuppliers.load().catch((error) => toast(error.message, true));
    if (name === 'orders') window.ArtikelenOrders.load().catch((error) => toast(error.message, true));
    if (name === 'pricefactor') window.ArtikelenPriceFactor.load().catch((error) => toast(error.message, true));
    if (name === 'freight') window.ArtikelenFreight.load().catch((error) => toast(error.message, true));
    if (name === 'counts') window.ArtikelenCounts.load().catch((error) => toast(error.message, true));
    if (name === 'texts') window.ArtikelenTexts.load().catch((error) => toast(error.message, true));
    if (name === 'import') window.ArtikelenRelated.loadWp().catch((error) => toast(error.message, true));
    if (name === 'related') window.ArtikelenRelated.load().catch((error) => toast(error.message, true));
    if (name === 'media') window.ArtikelenMedia.loadMedia().catch((error) => toast(error.message, true));
    try { history.replaceState(null, '', `./#${name}`); } catch { /* file:// */ }
    if (window.AquatechNav) window.AquatechNav.refresh();
  }

  /**
   * Opent het tabblad uit het adres (bladwijzer of zijbalk), tenzij het bij een onderdeel hoort dat uit staat: dan
   * blijft het huidige tabblad staan.
   * @param {string} name Een van TABS.
   * @returns {Promise<void>}
   */
  async function showTabFromAddress(name) {
    const button = document.querySelector(`.tab[data-tab="${name}"]`);
    const feature = button && button.dataset.feature;
    if (feature && window.AquatechModuleTools && !(await window.AquatechModuleTools.featureOn(feature))) return;
    showTab(name);
  }

  /**
   * Opent een inkooporder in het tabblad Inkooporders (Aanpassen bij een bestelvoorstel, of ?order= in het adres).
   * @param {string} orderId Het id van de order.
   * @returns {Promise<void>}
   */
  async function openPurchaseOrder(orderId) {
    showTab('orders');
    try { await window.ArtikelenOrders.openOrder(orderId); } catch (error) { toast(error.status === 404 ? 'Inkooporder niet gevonden.' : error.message, true); }
  }

  /**
   * Laadt de voorraad en de reserveringen en tekent het overzicht.
   * @returns {Promise<void>}
   */
  async function load() {
    const [stock, reservations, categories] = await Promise.all([api(`stock${$('#f-archived').checked ? '?archived=1' : ''}`), api('stock/reservations'), api('stock/categories')]);
    state.items = stock.items;
    state.categories = categories.categories;
    fillCategoryFilter();
    await loadSupplierFilter().catch(() => {});
    state.reservations = reservations.items;
    renderStats();
    renderStock();
    renderReserved();
    if (state.moves) loadMoves();
  }

  // ---------- Eenheden ----------
  /**
   * Vult de keuzelijsten Eenheid met de eenheden; een eenheid die een artikel al
   * heeft maar niet (meer) in de lijst staat blijft keuzemogelijk, net als de
   * eenheid die op dat moment in een zichtbare keuzelijst gekozen is (verborgen
   * formulieren beginnen opnieuw, zodat een verwijderde eenheid niet terugkomt).
   * @param {string} extra eenheid die altijd in de lijst moet staan (bijv. die van het geopende artikel)
   */
  function fillUnits(extra = '') {
    const names = state.units.map((unit) => unit.name);
    if (extra && !names.includes(extra)) names.push(extra);
    document.querySelectorAll('select[data-units]').forEach((select) => {
      const keep = select.offsetParent === null ? '' : select.value;
      const options = keep && !names.includes(keep) ? [...names, keep] : names;
      select.innerHTML = options.map((name) => `<option value="${esc(name)}">${esc(name)}</option>`).join('');
      select.value = options.includes(keep) ? keep : (options.includes('st') ? 'st' : options[0] || '');
    });
  }

  /**
   * Laadt de eenheden en vult de keuzelijsten en het beheerscherm.
   * @returns {Promise<void>}
   */
  async function loadUnits() {
    state.units = (await api('stock/units')).items;
    fillUnits(state.item ? state.item.unit : '');
    renderUnits();
  }

  /** Tekent de eenheden als labels met een verwijderknop (uitgeschakeld zolang een artikel de eenheid gebruikt). */
  function renderUnits() {
    $('#u-list').innerHTML = state.units.map((unit) => `<span class="chip">${esc(unit.name)}${unit.items ? ` <small>${unit.items}×</small>` : ''}
      <button type="button" data-id="${esc(unit.id)}" aria-label="${esc(unit.name)} verwijderen" title="${unit.items ? 'In gebruik door artikelen' : 'Verwijderen'}"${unit.items ? ' disabled' : ''}>×</button></span>`).join('');
  }

  /** Koppelt het formulier om eenheden aan te maken en te verwijderen. */
  function setupUnits() {
    const formElement = $('#units-form');
    /**
     * Voegt de ingevulde eenheid toe.
     * @param {SubmitEvent} event het verzenden
     * @returns {Promise<void>}
     */
    formElement.onsubmit = async (event) => {
      event.preventDefault();
      const errorBox = $('.err', formElement);
      errorBox.textContent = '';
      try {
        const unit = await api('stock/units', { method: 'POST', body: { name: formElement.name.value } });
        formElement.name.value = '';
        await loadUnits();
        toast(`Eenheid ${unit.name} toegevoegd`);
      } catch (error) {
        errorBox.textContent = error.message;
      }
    };
    /**
     * Verwijdert een eenheid.
     * @param {MouseEvent} event de klik op een verwijderknop
     * @returns {Promise<void>}
     */
    $('#u-list').onclick = async (event) => {
      const button = event.target.closest('button[data-id]');
      if (!button) return;
      try {
        await api(`stock/units/${encodeURIComponent(button.dataset.id)}`, { method: 'DELETE' });
        await loadUnits();
      } catch (error) {
        $('.err', formElement).textContent = error.message;
      }
    };
  }

  // ---------- Artikel ----------
  /**
   * Vult het bewerkformulier met de gegevens van het artikel.
   * @param {HTMLFormElement} formElement Het formulier.
   * @param {object} item Het artikel.
   */
  function fillEditForm(formElement, item) {
    fillUnits(item.unit);
    for (const key of ['code', 'name', 'unit', 'location', 'notes']) formElement[key].value = item[key] || '';
    // Een uitgegeven sprekende code (artikel met een soort) verandert nooit meer.
    formElement.code.readOnly = Boolean(item.subGroupId);
    formElement.code.title = item.subGroupId ? 'Deze code is uitgegeven en verandert niet meer.' : '';
    formElement.minQty.value = item.minQty || '';
    formElement.reorderQty.value = item.reorderQty == null ? '' : item.reorderQty;
    formElement.costPrice.value = item.costPrice == null ? '' : item.costPrice;
    formElement.transportCost.value = item.transportCost == null ? '' : item.transportCost;
    const freightLayer = (item.layers || []).find((layer) => layer.freightSource);
    $('#f-transport-hint').innerHTML = freightLayer
      ? `Laatste levering ${esc(day(String(freightLayer.receivedAt).slice(0, 10)))}, ${esc(FREIGHT_SOURCES[freightLayer.freightSource])}${freightLayer.invoices && freightLayer.invoices.length ? ` ${esc(freightLayer.invoices.join(', '))}` : ''} (<a href="#layer-${esc(freightLayer.id)}">naar de laag</a>)`
      : 'Volgt de vracht van de laatste ontvangst.';
    formElement.salePrice.value = item.salePrice == null ? '' : item.salePrice;
    formElement.vatRate.value = String(item.vatRate);
    formElement.weightGrams.value = item.weightGrams == null ? '' : item.weightGrams;
    formElement.businessPrice.value = item.businessPrice == null ? '' : item.businessPrice;
    formElement.revenueGroup.value = item.revenueGroup;
    formElement.concept.checked = !item.shopSync;
    // De webshopcategorie: alleen voor een artikel dat zelf in het menu hangt (een subartikel volgt zijn artikelgroep).
    $('#d-category-label').hidden = Boolean(item.groupId);
    delete formElement.shopCategory.dataset.loaded;
    window.ArtikelenNew.fillCategories(formElement.shopCategory, item.shopCategory).catch(() => {});
    window.ArtikelenCategories.fillForm(formElement, item.categoryId || null, Boolean(item.groupId)).catch((error) => toast(error.message, true));
    formElement.packSize.value = item.packSize > 1 ? item.packSize : '';
    formElement.unitContent.value = item.unitContent == null ? '' : item.unitContent;
    formElement.ean.value = item.ean || '';
    formElement.priceMode.value = item.priceMode;
    formElement.priceFactor.value = item.priceFactor == null ? '' : item.priceFactor;
    syncPricing(formElement);
    fillPromo(formElement, item);
    formElement.orderMinQty.value = item.orderMinQty > 1 ? item.orderMinQty : '';
    formElement.priceTiers.value = tiersText(item.priceTiers);
    renderDetails(formElement, item);
  }

  /** De tekst bij de stand van een tijdelijke prijsaanpassing. */
  const PROMO_STATUS = { actief: 'Actief nu', gepland: 'Gepland', verlopen: 'Verlopen' };

  /**
   * Vult het blok Tijdelijke prijsaanpassing van het formulier.
   * @param {HTMLFormElement} formElement Het formulier.
   * @param {object} item Het artikel (met promo en promoStatus).
   * @returns {void}
   */
  function fillPromo(formElement, item) {
    const promo = item.promo;
    formElement.promoDirection.value = promo ? promo.direction : 'omlaag';
    formElement.promoKind.value = promo ? promo.kind : 'pct';
    formElement.promoValue.value = promo ? promo.value : '';
    formElement.promoFrom.value = promo && promo.from ? promo.from : '';
    formElement.promoUntil.value = promo && promo.until ? promo.until : '';
    $('#f-promo-hint').textContent = promo && item.promoStatus
      ? `${PROMO_STATUS[item.promoStatus]}. De verkoopprijs hierboven blijft de basis; zakelijke klanten rekenen over die prijs en betalen nooit meer dan de actieprijs.`
      : 'De verkoopprijs hierboven blijft de basis; de aanpassing geldt alleen voor particulieren en gaat vanzelf in en uit.';
  }

  /**
   * Leest alle velden van het artikelformulier (nieuw en bewerken) als verzoek aan de server.
   * @param {HTMLFormElement} formElement Het formulier.
   * @param {string|null} groupId Id van de artikelgroep als het artikel een subartikel is (die volgt de categorie van de groep), anders leeg.
   * @returns {object} De velden voor POST of PUT /api/stock/items.
   */
  function itemFields(formElement, groupId) {
    return {
      categoryId: groupId ? undefined : window.ArtikelenCategories.valueOf(formElement) || null,
      code: formElement.code.value, name: formElement.name.value, unit: formElement.unit.value, location: formElement.location.value, notes: formElement.notes.value,
      minQty: num(formElement.minQty.value), reorderQty: num(formElement.reorderQty.value), costPrice: num(formElement.costPrice.value), transportCost: num(formElement.transportCost.value),
      salePrice: num(formElement.salePrice.value), vatRate: Number(formElement.vatRate.value), weightGrams: num(formElement.weightGrams.value), businessPrice: num(formElement.businessPrice.value), revenueGroup: formElement.revenueGroup.value, shopSync: !formElement.concept.checked, shopCategory: groupId || !formElement.shopCategory.dataset.loaded ? undefined : formElement.shopCategory.value,
      packSize: num(formElement.packSize.value), orderMinQty: num(formElement.orderMinQty.value), priceTiers: parseTiers(formElement.priceTiers.value), unitContent: num(formElement.unitContent.value), ean: formElement.ean.value,
      priceMode: formElement.priceMode.value, priceFactor: num(formElement.priceFactor.value),
      promo: { direction: formElement.promoDirection.value, kind: formElement.promoKind.value, value: formElement.promoValue.value, from: formElement.promoFrom.value, until: formElement.promoUntil.value },
      description: formElement.description.value, specifications: formElement.specifications.value,
      brand: formElement.brand.value, seoTitle: formElement.seoTitle.value, seoDescription: formElement.seoDescription.value,
      deliveryRules: parseRules(formElement.deliveryRules.value), leadDays: { min: formElement.leadMin.value, max: formElement.leadMax.value },
      stockDisplay: formElement.stockDisplay.value, stockDisplayDays: formElement.stockDisplay.value === 'nalevering' ? formElement.stockDisplayDays.value : '',
    };
  }

  /** Tekent het geopende artikel: tellers, formulier, webshop, reserveringen en mutaties. */
  function renderItem() {
    const item = state.item;
    $('#d-title').innerHTML = `<span class="code">${esc(item.code)}</span> ${esc(item.name)}${item.archived ? ' <span class="pill">Gearchiveerd</span>' : ''}`;
    document.title = `${item.code} – Artikelen`;
    $('#d-stats').innerHTML = [
      [`${nl(item.onHand)} ${item.unit}`, 'op voorraad'],
      [nl(item.reserved), `gereserveerd (${item.orders} werkorder${item.orders === 1 ? '' : 's'})`],
      [nl(item.available), item.low ? 'beschikbaar: onder het minimum' : 'beschikbaar'],
      [item.location || '–', 'locatie'],
      [eur(item.value) || '–', 'waarde (inkoop)'],
    ].map(([value, label]) => `<div class="stat"><b>${esc(value)}</b><span>${esc(label)}</span></div>`).join('');
    const formElement = $('#edit-form');
    formElement.code.removeAttribute('list');
    $('button[type="submit"]', formElement).textContent = 'Opslaan';
    // Niet-opgeslagen invoer in het bewerkformulier blijft staan als een andere actie (mutatie, prijs) het scherm ververst.
    const keepEdits = formElement.dataset.itemId === item.id && formElement.dataset.dirty === '1';
    if (!keepEdits) fillEditForm(formElement, item);
    else {
      // De prijsvelden worden door de mutatie of de inkoopprijs zelf bijgewerkt (verkoopprijs volgt de prijsfactor): die altijd actueel houden.
      formElement.costPrice.value = item.costPrice == null ? '' : item.costPrice;
      formElement.salePrice.value = item.salePrice == null ? '' : item.salePrice;
    }
    formElement.dataset.itemId = item.id;
    $('#d-shop').innerHTML = item.shop.error ? `Webshop: <span class="err">${esc(item.shop.error)}</span>`
      : !item.shopSync ? 'Concept: dit artikel staat niet in de webshop. Haal het vinkje Concept weg om het te publiceren.'
      : !item.shop.productId ? 'Nog niet gekoppeld aan een webshopproduct (koppelen gaat op SKU = artikelcode).'
        : item.shop.pending ? 'Webshop: wijziging wordt binnen enkele seconden verstuurd.'
          : `Webshop: gekoppeld (product ${esc(item.shop.productId)})${item.shop.syncedAt ? `, bijgewerkt ${esc(when(item.shop.syncedAt))}` : ''}.`;
    window.ArtikelenMedia.renderImage();
    $('#d-remove').hidden = item.archived;
    $('#d-restore').hidden = !item.archived;
    $('#move-form').hidden = item.archived || item.isGroup;
    $('#d-articleGroup-note').hidden = !item.isGroup;
    $('#d-labels').hidden = item.isGroup || item.archived;
    $('#d-promo').hidden = item.isGroup;
    if (!$('#d-labels').hidden) window.ItemLabels.attach($('#labels-form'), $('#l-preview'), $('#l-err'), () => state.item);
    $('#d-publish').hidden = Boolean(item.shop.productId || !item.shopSync || item.groupId || item.archived);
    $('#d-res-card').hidden = item.isGroup;
    $('#d-moves-card').hidden = item.isGroup;
    const subItemOf = $('#d-sub-item-of');
    subItemOf.hidden = !item.articleGroup;
    subItemOf.innerHTML = item.articleGroup ? `Subartikel van <a href="./?id=${encodeURIComponent(item.articleGroup.id)}" data-open="${esc(item.articleGroup.id)}">${esc(item.articleGroup.code)} ${esc(item.articleGroup.name)}</a>${valuesText(item) ? ` · ${esc(valuesText(item))}` : ''}` : '';
    renderSubItems();
    renderCosts();
    window.ArtikelenFreight.showItem(item).catch((error) => toast(error.message, true));
    window.ArtikelenSuppliers.showItem(item).catch((error) => toast(error.message, true));
    window.ArtikelenPackagings.showItem(item).catch((error) => toast(error.message, true));
    window.ArtikelenDocuments.showItem(item).catch((error) => toast(error.message, true));
    window.ArtikelenTexts.showItem(item).catch((error) => toast(error.message, true));
    $('#d-res').innerHTML = item.reservations.length ? `<thead><tr><th>Werkorder</th><th>Status</th><th>Gepland</th><th class="num">Gereserveerd</th></tr></thead>
      <tbody>${item.reservations.map((reservation) => `<tr><td class="wrap">${woLink(reservation.workOrder)}<span class="sub">${esc(reservation.workOrder.title)}</span></td>
        <td><span class="pill wo-${esc(reservation.workOrder.status)}">${esc((WorkOrderCore && WorkOrderCore.STATUSES[reservation.workOrder.status]) || reservation.workOrder.status)}</span></td>
        <td>${esc(day(reservation.workOrder.plannedDate))}</td><td class="num">${esc(nl(reservation.qty))} ${esc(item.unit)}</td></tr>`).join('')}</tbody>`
      : '<tbody><tr><td class="empty">Niet gereserveerd.</td></tr></tbody>';
    $('#d-moves').innerHTML = item.movements.length ? `<thead><tr><th>Datum</th><th>Soort</th><th class="num">Aantal</th><th class="num">Stand</th><th>Werkorder</th><th>Door</th><th>Opmerking</th></tr></thead>
      <tbody>${item.movements.map((movement) => `<tr><td>${esc(when(movement.createdAt))}</td><td>${kindPill(movement.kind)}</td>
        <td class="num${movement.qty < 0 ? ' neg' : ''}">${movement.qty > 0 ? '+' : ''}${esc(nl(movement.qty))}</td><td class="num">${esc(nl(movement.balance))}</td>
        <td>${movement.workOrderId ? woLink({ id: movement.workOrderId, number: movement.workOrderNumber }) : ''}</td><td>${esc(movement.userName)}</td><td class="wrap">${esc(movement.note)}</td></tr>`).join('')}</tbody>`
      : '<tbody><tr><td class="empty">Nog geen mutaties.</td></tr></tbody>';
  }

  /**
   * Tekent de prijshistorie en de voorraadlagen (FIFO) van het artikel; een laag
   * met een onbekende prijs (of de beginstand) krijgt een veld om de prijs in te vullen.
   * @returns {void}
   */
  function renderCosts() {
    const item = state.item;
    const section = $('#d-costs');
    section.hidden = item.isGroup;
    if (item.isGroup) return;
    $('#cost-form').hidden = item.archived;
    const prices = item.costPrices || [];
    $('#d-prices').innerHTML = prices.length ? `<thead><tr><th>Geldig vanaf</th><th class="num">Prijs</th><th class="num">Verschil</th><th>Door</th><th>Opmerking</th></tr></thead>
      <tbody>${prices.map((price, index) => {
    const older = prices[index + 1];
    const change = older && older.price ? ((price.price - older.price) / older.price) * 100 : null;
    return `<tr><td>${esc(day(price.validFrom))}</td><td class="num">${esc(unitEur(price.price))}</td>
          <td class="num${change > 0 ? ' neg' : ''}">${change == null ? '' : `${change > 0 ? '+' : ''}${esc(nl(change, 1))}%`}</td><td>${esc(price.userName)}</td><td class="wrap">${esc(price.note)}</td></tr>`;
  }).join('')}</tbody>`
      : '<tbody><tr><td class="empty">Nog geen inkoopprijs.</td></tr></tbody>';
    const layers = item.layers || [];
    $('#d-layers').innerHTML = layers.length ? `<thead><tr><th>Ontvangen</th><th>Soort</th><th class="num">Over</th><th class="num">Inkoopprijs</th><th class="num">Vracht per stuk</th><th class="num">Kostprijs per stuk</th><th class="num">Waarde</th></tr></thead>
      <tbody>${layers.map((layer) => `<tr id="layer-${esc(layer.id)}"><td>${esc(day(String(layer.receivedAt).slice(0, 10)))}${layer.note ? `<br><span class="muted small">${esc(layer.note)}</span>` : ''}</td><td>${esc(LAYER_SOURCES[layer.source] || layer.source)}</td>
        <td class="num">${esc(nl(layer.remaining))} <span class="muted">van ${esc(nl(layer.qty))}</span></td>
        <td class="num">${layer.unitCost == null ? '<span class="pill k-correctie">onbekend</span>' : esc(unitEur(layer.unitCost))}${layer.editable && !item.archived
    ? `<form class="layer-cost" data-layer="${esc(layer.id)}" novalidate><input name="unitCost" type="number" min="0" step="0.0001" inputmode="decimal" aria-label="Inkoopprijs van deze laag" placeholder="${layer.unitCost == null ? 'prijs' : 'wijzig'}"><button class="btn small" type="submit">${layer.unitCost == null ? 'Invullen' : 'Wijzigen'}</button></form>` : ''}</td>
        <td class="num">${layer.freightSource ? `${esc(unitEur(layer.freightUnitCost))}<br><span class="muted small">${esc(FREIGHT_SOURCES[layer.freightSource] || '')}${layer.invoices && layer.invoices.length ? ` ${esc(layer.invoices.join(', '))}` : ''}</span>` : '–'}</td>
        <td class="num">${layer.totalUnitCost == null ? '–' : esc(unitEur(layer.totalUnitCost))}</td>
        <td class="num">${layer.value == null ? '–' : esc(eur(layer.value))}</td></tr>`).join('')}</tbody>`
      : '<tbody><tr><td class="empty">Niets op voorraad.</td></tr></tbody>';
  }

  /**
   * Een regel van het kenmerkenformulier.
   * @param {{ name: string, values: string[] }} attribute het kenmerk (leeg voor een nieuw)
   * @returns {string} HTML van de regel
   */
  const attributeRow = (attribute) => `<div class="row v-attr">
      <label>Optie<input data-a="name" maxlength="40" value="${esc(attribute.name)}" placeholder="Bijv. Diameter"></label>
      <label class="grow">Waarden (met komma's)<input data-a="values" value="${esc(attribute.values.join(', '))}" placeholder="Bijv. 16 mm, 20 mm, 25 mm"></label>
      <button class="btn ghost icon" type="button" data-del-attr title="Optie weghalen">✕</button>
    </div>`;

  /** Tekent het blok Subartikelen: de kenmerken en de subartikelen van een artikelgroep (niet bij een subartikel). */
  function renderSubItems() {
    const item = state.item;
    const card = $('#d-sub-items');
    card.hidden = Boolean(item.groupId) || (item.archived && !item.isGroup);
    if (card.hidden) return;
    // Klein naar groot, zoals in de webshop.
    const subItems = [...(item.subItems || [])].sort((left, right) => ArticleCode.compareCodes(left.code, right.code));
    // Een nieuw subartikel toevoegen: per kenmerk één waarde, de rest (code, naam, prijs) volgt de artikelgroep.
    const quickAdd = $('#sub-quick-add');
    quickAdd.hidden = !item.isGroup || item.archived;
    $('#v-quick-fields').innerHTML = item.isGroup ? item.attributes.map((attribute, index) => `<label>${esc(attribute.name)}<input data-q="${index}" maxlength="60" placeholder="${esc(attribute.values[attribute.values.length - 1] || 'Bijv. 63 mm')}"></label>`).join('') : '';
    $('#v-hint').textContent = item.isGroup
      ? 'Klik op een subartikel om het aan te passen (prijs, voorraad, code). Nieuwe subartikelen voeg je toe met de knop Subartikel toevoegen; extra waarden of opties kun je hieronder bijwerken. Een subartikel weghalen doe je op het subartikel zelf.'
      : 'Heeft dit artikel maten, kleuren of lengtes? Geef de opties op (bijvoorbeeld Diameter of Draad); elke combinatie wordt een subartikel met een eigen code, prijs en voorraad. Kan alleen zolang dit artikel zelf geen voorraad of boekingen heeft.';
    $('#v-attrs').innerHTML = (item.attributes.length ? item.attributes : [{ name: '', values: [] }]).map(attributeRow).join('');
    $('#d-var-table').innerHTML = subItems.length ? `<thead><tr><th>Subartikel</th><th class="num">Op voorraad</th><th class="num">Gereserveerd</th><th class="num">Beschikbaar</th><th class="num">Minimum</th><th class="num">Inkoopprijs</th><th class="num">Verkoopprijs</th><th>Webshop</th></tr></thead>
      <tbody>${subItems.map((subItem) => `<tr data-id="${esc(subItem.id)}" class="${subItem.low ? 'low' : ''}${subItem.archived ? ' arch' : ''}">
        <td class="wrap"><a class="code sub-item-link" href="./?id=${esc(encodeURIComponent(subItem.id))}">${esc(subItem.code)}</a>${subItem.archived ? ' <span class="pill">Gearchiveerd</span>' : ''}<span class="sub">${esc(valuesText(subItem))}</span></td>
        <td class="num${subItem.onHand < 0 ? ' neg' : ''}">${esc(nl(subItem.onHand))} ${esc(subItem.unit)}</td>
        <td class="num">${subItem.reserved ? esc(nl(subItem.reserved)) : ''}</td>
        <td class="num avail">${esc(nl(subItem.available))}${subItem.low ? ' <span class="pill low">Bijbestellen</span>' : ''}</td>
        <td class="num">${subItem.minQty ? esc(nl(subItem.minQty)) : ''}</td>
        <td class="num">${esc(eur(subItem.costPrice))}</td>
        <td class="num">${esc(eur(subItem.salePrice))}</td>
        <td>${shopPill(subItem)}</td></tr>`).join('')}</tbody>` : '';
    $('#d-var-table').querySelectorAll('tr[data-id]').forEach((row) => {
      /**
       * Opent het subartikel.
       * @returns {Promise<void>}
       */
      row.onclick = () => openItem(row.dataset.id, true);
    });
    $('#d-var-table').querySelectorAll('.sub-item-link').forEach((link) => {
      /**
       * Opent het subartikel via de link (ook met het toetsenbord), zonder de pagina te herladen.
       * @param {MouseEvent} event de klik
       * @returns {void}
       */
      link.onclick = (event) => {
        if (event.ctrlKey || event.metaKey || event.shiftKey) { event.stopPropagation(); return; }
        event.preventDefault();
        event.stopPropagation();
        openItem(link.closest('tr').dataset.id, true, null, { focus: true });
      };
    });
  }

  /**
   * Opent een artikel.
   * @param {string} id id van het artikel
   * @param {boolean} push true om het adres (?id=) in de geschiedenis te zetten
   * @param {Promise<object>|null} pending het al lopende verzoek om het artikel (of null)
   * @param {{ focus?: boolean, keepScroll?: boolean }} [options] focus: de focus naar de titel van het artikel (na een toetsenbord- of linkactie); keepScroll: niet naar boven scrollen (verversen na een actie)
   * @returns {Promise<void>}
   */
  async function openItem(id, push = false, pending = null, { focus = false, keepScroll = false } = {}) {
    try {
      state.item = await (pending || api(`stock/items/${encodeURIComponent(id)}`));
    } catch (error) {
      toast(error.status === 404 ? 'Artikel niet gevonden.' : error.message, true);
      showList();
      return;
    }
    window.ArtikelenNew.leaveNew();
    if (push) history.pushState(null, '', `./?id=${encodeURIComponent(id)}`);
    // Een artikel dat opnieuw geopend wordt begint met de opgeslagen gegevens, niet met oude invoer.
    if (!keepScroll) $('#edit-form').dataset.dirty = '';
    $('#v-list').hidden = true;
    $('#v-item').hidden = false;
    renderItem();
    if (!keepScroll) window.scrollTo(0, 0);
    const heading = focus ? $('#d-title') : null;
    if (heading) { heading.tabIndex = -1; heading.focus({ preventScroll: true }); }
  }

  /**
   * Haalt het geopende artikel opnieuw op en tekent het zonder te scrollen (na het plaatsen van een producttekst).
   * @returns {Promise<void>}
   */
  async function reloadItem() {
    if (state.item) await openItem(state.item.id, false, null, { keepScroll: true });
  }

  /** Toont het overzicht in plaats van het artikel. */
  function showList() {
    window.ArtikelenNew.leaveNew();
    $('#v-item').hidden = true;
    $('#v-list').hidden = false;
    document.title = 'Artikelen – AquaTech Hub';
  }

  /** Koppelt de knoppen en formulieren van het artikelscherm. */
  function setupItem() {
    const back = $('#d-back');
    const from = window.AquatechCommon ? window.AquatechCommon.origin() : null;
    if (from && new URLSearchParams(location.search).get('id')) {
      back.textContent = from.label;
      back.href = from.href;
      /**
       * Terug naar de pagina waar je vandaan kwam.
       * @param {MouseEvent} event de klik
       */
      back.onclick = (event) => { event.preventDefault(); from.go(); };
    } else {
      /**
       * Terug naar het overzicht.
       * @param {MouseEvent} event de klik
       */
      back.onclick = (event) => { event.preventDefault(); history.pushState(null, '', `./#${state.tab}`); showList(); load().catch(() => {}); };
    }
    const moveForm = $('#move-form');
    /** Een correctie mag negatief zijn, de andere soorten niet. */
    moveForm.kind.onchange = () => {
      moveForm.qty.min = moveForm.kind.value === 'correctie' ? '' : '0';
      $('[data-receipt-only]', moveForm).hidden = moveForm.kind.value !== 'ontvangst';
    };
    /**
     * Boekt een mutatie op het artikel.
     * @param {SubmitEvent} event het verzenden
     * @returns {Promise<void>}
     */
    moveForm.onsubmit = async (event) => {
      event.preventDefault();
      const errorBox = $('.err', moveForm);
      errorBox.textContent = '';
      const qty = num(moveForm.qty.value);
      if (qty === null || !Number.isFinite(qty)) { errorBox.textContent = 'Vul een aantal in.'; return; }
      const submitButton = $('button[type="submit"]', moveForm);
      submitButton.disabled = true;
      try {
        const unitCost = moveForm.kind.value === 'ontvangst' ? num(moveForm.unitCost.value) : null;
        state.item = await api(`stock/items/${encodeURIComponent(state.item.id)}/movements`, { method: 'POST', headers: { 'Idempotency-Key': crypto.randomUUID() }, body: { kind: moveForm.kind.value, qty, note: moveForm.note.value, ...(unitCost === null ? {} : { unitCost }) } });
        moveForm.qty.value = '';
        moveForm.note.value = '';
        moveForm.unitCost.value = '';
        renderItem();
        toast('Geboekt');
      } catch (error) {
        errorBox.textContent = error.message;
      } finally {
        submitButton.disabled = false;
      }
    };
    const costForm = $('#cost-form');
    /**
     * Voegt een nieuwe inkoopprijs toe (de oude blijft in de historie).
     * @param {SubmitEvent} event het verzenden
     * @returns {Promise<void>}
     */
    costForm.onsubmit = async (event) => {
      event.preventDefault();
      const errorBox = $('#cost-err');
      errorBox.textContent = '';
      const price = num(costForm.price.value);
      if (price === null || !Number.isFinite(price)) { errorBox.textContent = 'Vul een inkoopprijs in.'; return; }
      const submitButton = $('button[type="submit"]', costForm);
      submitButton.disabled = true;
      try {
        state.item = await api(`stock/items/${encodeURIComponent(state.item.id)}/cost-prices`, { method: 'POST', headers: { 'Idempotency-Key': crypto.randomUUID() }, body: { price, validFrom: costForm.validFrom.value, note: costForm.note.value } });
        costForm.reset();
        renderItem();
        toast('Inkoopprijs toegevoegd');
      } catch (error) {
        errorBox.textContent = error.message;
      } finally {
        submitButton.disabled = false;
      }
    };
    /**
     * Vult de inkoopprijs in van een voorraadlaag (formulier in de tabel met lagen).
     * @param {SubmitEvent} event het verzenden
     * @returns {Promise<void>}
     */
    $('#d-layers').onsubmit = async (event) => {
      const layerForm = event.target.closest('form.layer-cost');
      if (!layerForm) return;
      event.preventDefault();
      const errorBox = $('#cost-err');
      errorBox.textContent = '';
      const unitCost = num(layerForm.unitCost.value);
      if (unitCost === null || !Number.isFinite(unitCost)) { errorBox.textContent = 'Vul de inkoopprijs van deze laag in.'; return; }
      try {
        state.item = await api(`stock/items/${encodeURIComponent(state.item.id)}/layers/${encodeURIComponent(layerForm.dataset.layer)}`, { method: 'PUT', body: { unitCost } });
        renderItem();
        toast('Inkoopprijs van de laag ingevuld');
      } catch (error) {
        errorBox.textContent = error.message;
      }
    };
    const editForm = $('#edit-form');
    /** Houdt bij dat er niet-opgeslagen invoer in het bewerkformulier staat (blijft behouden bij een verversing). */
    editForm.addEventListener('input', () => { editForm.dataset.dirty = '1'; });
    editForm.addEventListener('change', () => { editForm.dataset.dirty = '1'; });
    editForm.stockDisplay.addEventListener('change', () => toggleStockDisplayDays(editForm));
    /**
     * Slaat de gewijzigde artikelgegevens op.
     * @param {SubmitEvent} event het verzenden
     * @returns {Promise<void>}
     */
    editForm.onsubmit = async (event) => {
      event.preventDefault();
      const errorBox = $(':scope > .err', editForm);
      errorBox.textContent = '';
      if (state.creating) { await window.ArtikelenNew.create(editForm); return; }
      try {
        state.item = { ...state.item, ...await api(`stock/items/${encodeURIComponent(state.item.id)}`, { method: 'PUT', body: itemFields(editForm, state.item.groupId) }) };
        toast('Opgeslagen');
        editForm.dataset.dirty = '';
        await loadUnits().catch((error) => toast(error.message, true));
        renderItem();
      } catch (error) {
        errorBox.textContent = error.message;
      }
    };
    /**
     * Verwijdert het artikel na bevestiging (met mutaties: archiveren).
     * @returns {Promise<void>}
     */
    $('#d-remove').onclick = async () => {
      const item = state.item;
      if (!confirm(`${item.code} verwijderen?\n\nHeeft het artikel al mutaties, dan wordt het gearchiveerd (het logboek blijft bewaard). Reserveringen op werkorders vervallen. Staat het artikel op een open webshopbestelling, dan kan het niet weg.`)) return;
      try {
        const result = await api(`stock/items/${encodeURIComponent(item.id)}`, { method: 'DELETE' });
        toast(result.archived ? `${item.code} gearchiveerd` : `${item.code} verwijderd`);
        history.pushState(null, '', './');
        showList();
        await Promise.all([load(), loadUnits().catch((error) => toast(error.message, true))]);
      } catch (error) {
        toast(error.message, true);
      }
    };
    /**
     * Opent de artikelgroep vanaf een subartikel.
     * @param {MouseEvent} event de klik
     */
    $('#d-sub-item-of').onclick = (event) => {
      const link = event.target.closest('[data-open]');
      if (!link) return;
      event.preventDefault();
      openItem(link.dataset.open, true);
    };
    const subItemsForm = $('#sub-items-form');
    /** Voegt een lege regel voor een optie toe (hooguit drie). */
    $('#v-add-attr').onclick = () => {
      if ($('#v-attrs').children.length >= 3) { toast('Hooguit drie opties per artikel.', true); return; }
      $('#v-attrs').insertAdjacentHTML('beforeend', attributeRow({ name: '', values: [] }));
    };
    /**
     * Haalt een optie weg uit het formulier.
     * @param {MouseEvent} event de klik
     */
    $('#v-attrs').onclick = (event) => {
      const button = event.target.closest('[data-del-attr]');
      if (button) button.closest('.v-attr').remove();
    };
    /**
     * Slaat de kenmerken op; de server maakt de ontbrekende subartikelen aan.
     * @param {SubmitEvent} event het verzenden
     * @returns {Promise<void>}
     */
    subItemsForm.onsubmit = async (event) => {
      event.preventDefault();
      const errorBox = $('.err', subItemsForm);
      errorBox.textContent = '';
      const attributes = [...subItemsForm.querySelectorAll('.v-attr')].map((row) => ({
        name: $('[data-a="name"]', row).value, values: $('[data-a="values"]', row).value.split(','),
      })).filter((attribute) => attribute.name.trim() || attribute.values.some((value) => value.trim()));
      if (!state.item.isGroup && !attributes.length) { errorBox.textContent = 'Geef minstens één optie met waarden op.'; return; }
      await saveSubItemAttributes(attributes, errorBox);
    };
    /**
     * Voegt één subartikel toe aan de artikelgroep: de ingevulde waarde per kenmerk komt bij de bestaande waarden.
     * @param {SubmitEvent} event het verzenden
     * @returns {Promise<void>}
     */
    $('#sub-quick-add').onsubmit = async (event) => {
      event.preventDefault();
      const errorBox = $('.err', event.target);
      errorBox.textContent = '';
      const added = [...event.target.querySelectorAll('[data-q]')].map((input) => input.value.trim());
      if (!added.length || added.some((value) => !value)) { errorBox.textContent = 'Vul bij elke optie een waarde in.'; return; }
      const attributes = state.item.attributes.map((attribute, index) => ({
        name: attribute.name,
        values: attribute.values.some((value) => value.toLowerCase() === added[index].toLowerCase()) ? attribute.values : [...attribute.values, added[index]],
      }));
      if (attributes.every((attribute, index) => attribute.values.length === state.item.attributes[index].values.length)) { errorBox.textContent = 'Dit subartikel bestaat al.'; return; }
      await saveSubItemAttributes(attributes, errorBox);
    };
    /**
     * Slaat de kenmerken van de artikelgroep op; de server maakt de ontbrekende subartikelen aan.
     * @param {{ name: string, values: string[] }[]} attributes de kenmerken met alle waarden
     * @param {Element} errorBox waar een fout getoond wordt
     * @returns {Promise<void>}
     */
    async function saveSubItemAttributes(attributes, errorBox) {
      try {
        const result = await api(`stock/items/${encodeURIComponent(state.item.id)}/sub-items`, { method: 'PUT', body: { attributes } });
        state.item = result;
        renderItem();
        toast(result.created || result.restored ? `${result.created} subartikel${result.created === 1 ? '' : 'en'} aangemaakt${result.restored ? `, ${result.restored} teruggezet` : ''}` : 'Opgeslagen');
      } catch (error) {
        errorBox.textContent = error.message;
      }
    }
    /**
     * Zet het artikel (met subartikelen) als nieuw product in de webshop.
     * @returns {Promise<void>}
     */
    $('#d-publish').onclick = async () => {
      const item = state.item;
      if (!confirm(`${item.code} als nieuw product in de webshop zetten${item.isGroup ? ' (met alle subartikelen)' : ''}? Het product is daarna meteen zichtbaar in de webshop.`)) return;
      const button = $('#d-publish');
      button.disabled = true;
      try {
        state.item = await api(`stock/items/${encodeURIComponent(item.id)}/publish`, { method: 'POST', body: {} });
        renderItem();
        const warning = state.item.published && state.item.published.warning;
        toast(warning || 'In de webshop gezet', Boolean(warning));
      } catch (error) {
        toast(error.message, true);
      } finally {
        button.disabled = false;
      }
    };
    /**
     * Zet een gearchiveerd artikel terug.
     * @returns {Promise<void>}
     */
    $('#d-restore').onclick = async () => {
      try {
        state.item = { ...state.item, ...await api(`stock/items/${encodeURIComponent(state.item.id)}`, { method: 'PUT', body: { archived: false } }) };
        renderItem();
        toast('Teruggezet');
      } catch (error) {
        toast(error.message, true);
      }
    };
  }

  // ---------- Start ----------
  /**
   * Start de pagina: rechten controleren, knoppen koppelen en het overzicht of
   * het artikel uit de URL laden.
   * @returns {Promise<void>}
   */
  async function init() {
    const params = new URLSearchParams(location.search);
    const id = params.get('id');
    // Het artikel zelf al ophalen terwijl de login-check loopt.
    const pendingItem = id ? api(`stock/items/${encodeURIComponent(id)}`) : null;
    if (pendingItem) pendingItem.catch(() => {});
    const me = await window.AquatechAccount.load('../');
    const rights = me.rights || [];
    if (!me.user || !rights.includes('voorraad')) {
      const deniedBox = $('#v-denied');
      deniedBox.hidden = false;
      deniedBox.innerHTML = me.user && me.user.kind !== 'gast'
        ? 'Je rol heeft geen toegang tot Artikelen. <a href="../">Terug naar het overzicht</a>'
        : 'Log eerst in. <a href="../login">Inloggen</a>';
      return;
    }
    $('#m-kind').innerHTML += Object.entries(KINDS).map(([kind, label]) => `<option value="${kind}">${esc(label)}</option>`).join('');
    document.querySelectorAll('.tab').forEach((button) => {
      /** Toont dit tabblad. */
      button.onclick = () => { showTab(button.dataset.tab); };
    });
    /** Volgt een ander #-adres (terugknop) met het bijbehorende tabblad. */
    window.addEventListener('hashchange', () => { const hash = location.hash.slice(1); if (TABS.includes(hash) && hash !== state.tab) showTabFromAddress(hash); });
    /** Een nieuwe zoekterm of ander filter begint weer op pagina 1. */
    const restartList = () => { pager.reset(); renderStock(); };
    $('#f-search').oninput = restartList;
    $('#f-low').onchange = restartList;
    $('#f-concept').onchange = restartList;
    $('#f-instock').onchange = restartList;
    $('#f-category').onchange = restartList;
    $('#f-supplier').onchange = restartList;
    /**
     * Laadt het overzicht opnieuw (met of zonder gearchiveerde artikelen).
     * @returns {Promise<void>}
     */
    $('#f-archived').onchange = () => load().catch((error) => toast(error.message, true));
    /** Opent het scherm voor een nieuw artikel. */
    $('#b-new').onclick = () => { window.ArtikelenNew.openNew(true); };
    /** Opent het formulier "Uit catalogus". */
    $('#b-import').onclick = () => { window.ArtikelenNew.openImport(); };
    /**
     * Opent het formulier "Uit de webshop".
     * @returns {Promise<void>}
     */
    $('#b-shop').onclick = () => window.ArtikelenNew.importShop();
    /**
     * Voegt alleen de ontbrekende webshopproducten toe (tijdelijk, zolang WooCommerce draait).
     * @returns {Promise<void>}
     */
    $('#b-shop-missing').onclick = () => window.ArtikelenShopMissing.open();
    /** Opent het venster om de afbeeldingen van de webshop over te nemen. */
    $('#b-images').onclick = () => { window.ArtikelenMedia.openImagesImport(); };
    window.StockBulk.init({ api, toast, reload: load, rerender: renderStock, items: () => state.items, categories: () => state.categories });
    window.ArtikelenBulkEdit.init({ api, toast, esc, reload: load, items: () => state.items, categories: () => state.categories, units: () => state.units, suppliers: () => state.suppliers, chosen: () => window.StockBulk.chosen(), afterApply: () => window.StockBulk.clear() });
    /**
     * Opent het importvenster: Excel kiezen, controleren en verwerken.
     * @returns {void}
     */
    $('#b-import-excel').onclick = () => window.AquatechExcelImport.open({
      title: 'Artikelen importeren uit Excel', subject: 'De artikelen', keyLabel: 'Artikelcode', templateName: 'artikelen-importeren-voorbeeld.xlsx', api,
      intro: 'Een artikel wordt herkend op de artikelcode. Lege cellen laten een bestaand artikel ongemoeid; de beginvoorraad geldt alleen voor nieuwe artikelen. Eerst volgt een controle; er wordt pas iets opgeslagen als je op Verwerken drukt.',
      fieldsPath: 'stock/import-excel/fields', importPath: 'stock/import-excel', onDone: () => load().catch((error) => toast(error.message, true)),
    });
    /**
     * Ververst de lijst na een import.
     * @returns {Promise<void>}
     */
    function reloadAfterImport() { return load().catch((error) => toast(error.message, true)); }
    const newImport = {
      title: 'Nieuwe artikelen importeren', subject: 'De artikelen', keyLabel: 'Artikelcode', templateName: 'artikelen-importsjabloon.xlsx', errorsName: 'artikelen-import-fouten.xlsx', api,
      intro: 'Nieuwe artikelcodes worden aangemaakt (direct bruikbaar, verborgen in de webshop). Bestaat de code al, dan blijft het artikel staan en wordt alleen de inkoopprijs bijgewerkt. Eerst volgt een controle; er wordt pas iets opgeslagen als je op Verwerken drukt.',
      fieldsPath: 'stock/import-new/fields', importPath: 'stock/import-new', onDone: reloadAfterImport,
    };
    /**
     * Opent het importvenster voor nieuwe artikelen (sjabloon met 12 kolommen).
     * @returns {void}
     */
    $('#b-import-new').onclick = () => window.AquatechExcelImport.open(newImport);
    /**
     * Downloadt het lege importsjabloon met uitleg en toegestane waarden.
     * @returns {Promise<void>}
     */
    $('#b-import-template').onclick = () => api('stock/import-new/fields')
      .then((spec) => window.AquatechExcelImport.downloadTemplate({ ...spec, fields: spec.fields.map((field) => ({ ...field, example: '' })) }, newImport.templateName))
      .catch((error) => toast(error.message, true));
    /**
     * Exporteert de voorraad.
     * @returns {Promise<void>}
     */
    $('#b-export').onclick = () => window.ArtikelenExports.exportStock().catch((error) => toast(`Export mislukt: ${error.message}`, true));
    /**
     * Opent het importvenster voor een voorraadtelling: dezelfde voorraad-export, ingevuld, wordt teruggelezen (alleen het blad Voorraad).
     * @returns {void}
     */
    $('#b-import-count').onclick = () => window.AquatechExcelImport.open({
      title: 'Voorraadtelling importeren (Excel)', subject: 'De artikelen', keyLabel: 'Artikelcode', templateName: 'voorraadtelling-uitleg.xlsx', errorsName: 'voorraadtelling-fouten.xlsx', api,
      intro: 'Upload de voorraad-export met ingevulde kolommen Geteld aantal en Inkoopprijs (en eventueel Inkoopdatum). Dezelfde artikelcode op meer regels = meer voorraadlagen. Lege Geteld aantal wordt overgeslagen. Eerst volgt een controle; er wordt pas iets geboekt als je op Verwerken drukt.',
      cards: [['wijzigt', 'Wordt geboekt'], ['ongewijzigd', 'Ongewijzigd'], ['overgeslagen', 'Overgeslagen'], ['fout', 'Met fouten']],
      sheetName: 'Voorraad', reduceTable: window.ArtikelenExports.reduceCountTable,
      fieldsPath: 'stock/import-count/fields', importPath: 'stock/import-count', onDone: reloadAfterImport,
    });
    /**
     * Maakt het bestelvoorstel als Excel.
     * @returns {Promise<void>}
     */
    $('#b-reorder').onclick = () => window.ArtikelenExports.exportReorder().catch((error) => toast(`Bestelvoorstel mislukt: ${error.message}`, true));
    /**
     * Exporteert de mutaties.
     * @returns {Promise<void>}
     */
    $('#m-export').onclick = () => window.ArtikelenExports.exportMoves().catch((error) => toast(`Export mislukt: ${error.message}`, true));
    /**
     * Laadt het logboek opnieuw na een andere periode (vanaf de eerste portie).
     * @returns {Promise<void>}
     */
    const reloadMoves = () => loadMoves();
    $('#m-from').onchange = reloadMoves;
    $('#m-more').onclick = loadMoreMoves;
    $('#m-to').onchange = reloadMoves;
    $('#m-kind').onchange = renderMoves;
    /**
     * Berekent de reserveringen van alle open werkorders opnieuw.
     * @returns {Promise<void>}
     */
    $('#b-resync').onclick = async () => {
      try {
        const result = await api('stock/resync', { method: 'POST', body: {} });
        toast(`Reserveringen van ${result.workOrders} werkorder${result.workOrders === 1 ? '' : 's'} bijgewerkt`);
        await load();
      } catch (error) { toast(error.message, true); }
    };
    setupUnits();
    window.ArtikelenExports.setup({ state, api, toast, visible, valuesText, loadMoves, movesShown, KINDS });
    window.ArtikelenNew.setup({ state, api, toast, num, load, loadUnits, fillUnits, fillEditForm, itemFields, openItem });
    window.ArtikelenShopMissing.setup({ api, toast, load });
    window.ArtikelenNew.setupAll();
    window.ArtikelenMedia.setup({ state, api, toast, load, openItem });
    window.ArtikelenMedia.setupAll();
    window.ArtikelenMerge.setup({
      api, toast, esc, eur, nl, getItems: () => state.items,
      /**
       * Na het samenvoegen: de lijst verversen en de nieuwe artikelgroep openen.
       * @param {object} articleGroup de nieuwe artikelgroep
       * @returns {Promise<void>}
       */
      onMerged: async (articleGroup) => { state.open.add(articleGroup.id); await load(); await openItem(articleGroup.id, true); },
      /**
       * Na Alles samenvoegen: alleen de lijst verversen (het scherm toont het resultaat per groep).
       * @returns {Promise<void>}
       */
      onMergedAll: async () => { await load(); },
    });
    window.ArtikelenSuppliers.setup({ api, toast, esc, nl, eur });
    window.ArtikelenCodeGroups.setup({ api, toast, esc });
    window.ArtikelenCategories.setup({ api, toast, esc, canCreate: rights.includes('beheer') });
    window.ArtikelenConvert.setup({ api, toast, esc });
    window.ArtikelenPackagings.setup({ api, toast, esc });
    window.ArtikelenDocuments.setup({ toast, esc, reload: (id) => openItem(id, false, null, { keepScroll: true }) });
    const pricingForm = $('#edit-form');
    pricingForm.addEventListener('input', () => syncPricing(pricingForm));
    pricingForm.addEventListener('change', () => syncPricing(pricingForm));
    pricingForm.addEventListener('reset', () => setTimeout(() => syncPricing(pricingForm)));
    window.ArtikelenRelated.setup({ api, toast, esc });
    window.ArtikelenTexts.setup({ api, toast, esc, openItem: (id) => openItem(id, true), reloadItem: () => reloadItem() });
    window.ArtikelenCounts.setup({ api, toast, esc, nl, eur, workbook: window.ArtikelenExports.workbook, save: window.ArtikelenExports.save, stamp: window.ArtikelenExports.stamp });
    window.ArtikelenFreight.setup({ api, toast, esc, nl, eur });
    window.ArtikelenPriceFactor.setup({ api, toast, esc, nl, eur, workbook: window.ArtikelenExports.workbook, save: window.ArtikelenExports.save, stamp: window.ArtikelenExports.stamp });
    window.ArtikelenOrders.setup({ api, toast, esc, nl, eur, getItems: () => state.items, workbook: window.ArtikelenExports.workbook, save: window.ArtikelenExports.save, stamp: window.ArtikelenExports.stamp, afterProposal: () => loadReorder().catch((error) => toast(error.message, true)) });
    window.ArtikelenProposals.setup({
      api, toast, esc, nl, eur, openOrder: openPurchaseOrder,
      /** Toont het tabblad Bestelvoorstel (vanuit de melding boven de tabbladen). */
      showReorder: () => { showTab('reorder'); },
    });
    loadUnits().catch((error) => toast(error.message, true));
    setupItem();
    window.addEventListener('popstate', () => {
      const query = new URLSearchParams(location.search);
      const itemId = query.get('id');
      if (itemId) openItem(itemId); else if (query.get('nieuw')) window.ArtikelenNew.openNew(false); else { showList(); load().catch(() => {}); }
    });
    if (id) {
      await openItem(id, false, pendingItem);
      load().catch(() => {});
    } else if (params.get('nieuw')) {
      window.ArtikelenNew.openNew(false);
      load().catch(() => {});
    } else {
      $('#v-list').hidden = false;
      const hash = location.hash.slice(1);
      const orderId = params.get('order');
      // De teller van de voorstellen tegelijk met het overzicht; op het tabblad Bestelvoorstel haalt dat ze zelf op.
      if (hash !== 'reorder') window.ArtikelenProposals.loadCount();
      try { await load(); } catch (error) { toast(error.message, true); }
      // Vanuit het dashboard: alleen de artikelen zonder categorie.
      if (params.get('zonderCategorie')) { $('#f-category').value = 'none'; renderStock(); }
      if (orderId) await openPurchaseOrder(orderId);
      else if (TABS.includes(hash)) await showTabFromAddress(hash);
      // Vanuit een werkorder: "Op voorraad nemen" met de ontbrekende codes.
      const codes = (params.get('codes') || '').split(',').map((code) => code.trim()).filter((code) => Catalog.articles[code.toUpperCase()]);
      if (codes.length) window.ArtikelenNew.openImport(codes);
    }
    if (window.AquatechCommon) {
      window.AquatechCommon.onReturn(() => {
        if (state.item && !$('#v-item').hidden) openItem(state.item.id);
        else load().catch(() => {});
      });
    }
  }

  init();
})();
