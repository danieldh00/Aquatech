// The quick order list of the wholesale window (/groothandel/): filters the list on search text and category, rounds a
// typed quantity up to the packaging unit and the minimum, and shows how many lines and pieces are ready. Without this
// script the whole list stays visible and the server rounds the quantities.
// A large catalogue comes in pages and is searched on the server (Melding: TAK-0533). Then the typed quantities of the
// other pages are kept in this tab, and they go along when the list is sent.

/** Where the typed quantities are kept while the customer goes through the pages: article code to quantity. */
const KEPT_QUANTITIES = 'aquatech-groothandel-aantallen';

/**
 * Rounds a quantity up to what can be ordered (at least the minimum, else a multiple of the packaging unit).
 * @param {number} qty The typed quantity.
 * @param {number} pack The packaging unit.
 * @param {number} minimum The minimum quantity.
 * @returns {number} The quantity that can be ordered.
 */
function roundUpQuantity(qty, pack, minimum) {
  const wanted = Math.max(qty, minimum);
  return Math.ceil(wanted / pack) * pack;
}

/**
 * Shows only the rows that match the search text and the chosen category.
 * @param {HTMLFormElement} form The quick order list.
 * @returns {void}
 */
function filterRows(form) {
  const words = form.querySelector('[data-wholesale-search]').value.trim().toLowerCase().split(/\s+/).filter(Boolean);
  const category = form.querySelector('[data-wholesale-category]').value;
  let shown = 0;
  for (const row of form.querySelectorAll('[data-wholesale-row]')) {
    const visible = (!category || row.dataset.category === category) && words.every((word) => row.dataset.search.includes(word));
    row.hidden = !visible;
    if (visible) shown += 1;
  }
  form.querySelector('[data-wholesale-empty]').hidden = shown > 0;
}

/**
 * The quantities typed on this page.
 * @param {HTMLFormElement} form The quick order list.
 * @returns {Object<string, number>} The quantity per field name (`q:` and the article code).
 */
function typedQuantities(form) {
  const typed = {};
  for (const input of form.querySelectorAll('[data-wholesale-qty]')) {
    const qty = Math.floor(Number(input.value));
    if (qty >= 1) typed[input.name] = qty;
  }
  return typed;
}

/**
 * Updates the summary below the list: the number of lines and the total number of pieces.
 * @param {HTMLFormElement} form The quick order list.
 * @param {Object<string, number>} elsewhere The quantities typed on other pages.
 * @returns {void}
 */
function updateSummary(form, elsewhere) {
  const quantities = [...Object.values(typedQuantities(form)), ...Object.values(elsewhere)];
  const lines = quantities.length;
  const pieces = quantities.reduce((sum, qty) => sum + qty, 0);
  form.querySelector('[data-wholesale-summary]').textContent = lines ? `${lines} ${lines === 1 ? 'artikel' : 'artikelen'}, ${pieces} stuks klaar om te bestellen` : 'Vul bij de artikelen een aantal in.';
}

/**
 * Reads the kept quantities of this tab.
 * @returns {Object<string, number>} The quantity per field name; empty when there is nothing (or storage is blocked).
 */
function readKept() {
  try {
    const kept = JSON.parse(sessionStorage.getItem(KEPT_QUANTITIES) || '{}');
    return Object.fromEntries(Object.entries(kept).filter(([name, qty]) => name.startsWith('q:') && Number.isInteger(qty) && qty >= 1));
  } catch (error) {
    return {};
  }
}

/**
 * Keeps the quantities in this tab.
 * @param {Object<string, number>} quantities The quantity per field name.
 * @returns {void}
 */
function writeKept(quantities) {
  try {
    if (Object.keys(quantities).length) sessionStorage.setItem(KEPT_QUANTITIES, JSON.stringify(quantities));
    else sessionStorage.removeItem(KEPT_QUANTITIES);
  } catch (error) {
    // Storage is blocked: the quantities of this page still go along with this page.
  }
}

/**
 * Splits the kept quantities: those of this page go into the fields, the rest is returned.
 * @param {HTMLFormElement} form The quick order list.
 * @returns {Object<string, number>} The quantities typed on other pages.
 */
function takeKept(form) {
  const elsewhere = readKept();
  for (const input of form.querySelectorAll('[data-wholesale-qty]')) {
    if (!(input.name in elsewhere)) continue;
    if (!input.value) input.value = String(elsewhere[input.name]);
    delete elsewhere[input.name];
  }
  return elsewhere;
}

for (const form of document.querySelectorAll('[data-wholesale-form]')) {
  const paged = form.hasAttribute('data-wholesale-paged');
  const elsewhere = paged ? takeKept(form) : {};
  /**
   * Updates the summary and keeps the quantities for the other pages.
   * @returns {void}
   */
  const changed = () => {
    updateSummary(form, elsewhere);
    if (paged) writeKept({ ...elsewhere, ...typedQuantities(form) });
  };
  if (!paged) {
    form.querySelector('[data-wholesale-search]').addEventListener('input', () => filterRows(form));
    form.querySelector('[data-wholesale-category]').addEventListener('change', () => filterRows(form));
    // Enter in the search field does not send the whole list by accident.
    form.querySelector('[data-wholesale-search]').addEventListener('keydown', (event) => { if (event.key === 'Enter') event.preventDefault(); });
  }
  for (const input of form.querySelectorAll('[data-wholesale-qty]')) {
    input.addEventListener('change', () => {
      const qty = Math.floor(Number(input.value));
      if (qty >= 1) input.value = String(roundUpQuantity(qty, Number(input.dataset.pack) || 1, Number(input.dataset.minimum) || 1));
      else input.value = '';
      changed();
    });
    input.addEventListener('input', changed);
  }
  // Empty quantity fields are not sent: with a large catalogue the form stays below the parameter limit of the server.
  form.addEventListener('submit', () => {
    for (const input of form.querySelectorAll('[data-wholesale-qty]')) if (!(Math.floor(Number(input.value)) >= 1)) input.disabled = true;
    for (const [name, qty] of Object.entries(elsewhere)) {
      const field = document.createElement('input');
      field.type = 'hidden';
      field.name = name;
      field.value = String(qty);
      field.dataset.wholesaleElsewhere = '';
      form.append(field);
    }
    if (paged) writeKept({});
  });
  // Back on the page from the memory of the browser: the fields work again and the quantities are kept again.
  window.addEventListener('pageshow', (event) => {
    if (!event.persisted) return;
    for (const input of form.querySelectorAll('[data-wholesale-qty]')) input.disabled = false;
    for (const field of form.querySelectorAll('[data-wholesale-elsewhere]')) field.remove();
    changed();
  });
  updateSummary(form, elsewhere);
}
