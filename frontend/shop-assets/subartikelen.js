// Keuzelijsten van subartikelen op de productkaarten en de productpagina: bij een andere uitvoering wisselen
// artikelnummer, kenmerken, prijs, voorraad en links direct, zonder de pagina te
// verversen. Zonder dit script werkt de knop Kies (de pagina laadt opnieuw).

/**
 * Shows the stock text of the choice, with the "?" only behind a lead time (Melding: TAK-0633).
 * @param {HTMLElement} row The card.
 * @param {HTMLOptionElement} option The chosen option.
 * @returns {void}
 */
function showStock(row, option) {
  const stock = row.querySelector('[data-sub-item-stock]');
  const text = option.dataset.stockLabel || (option.dataset.stock === 'in' ? 'Op voorraad' : 'Niet op voorraad');
  stock.className = `stock ${option.dataset.stockState || option.dataset.stock}`;
  // Only a card with a lead time at one of its choices has the inner parts.
  (stock.querySelector('[data-stock-text]') || stock).textContent = text;
  const help = stock.querySelector('[data-stock-help]');
  if (help) help.hidden = !/\bwerkdag(en)?\b/.test(text);
}

/**
 * Past één productkaart aan op de gekozen uitvoering.
 * @param {HTMLElement} row De kaart (data-sub-item-row).
 * @returns {void}
 */
function showChosenSubItem(row) {
  const select = row.querySelector('[data-sub-item-select]');
  const option = select.options[select.selectedIndex];
  row.querySelector('[data-sub-item-code]').textContent = option.dataset.code;
  row.querySelector('[data-sub-item-meta]').textContent = option.dataset.meta ? ` | ${option.dataset.meta}` : '';
  row.querySelector('[data-sub-item-price]').textContent = option.dataset.price;
  const inclusive = row.querySelector('[data-sub-item-incl]');
  if (inclusive) inclusive.textContent = `incl. btw ${option.dataset.priceIncl}`;
  const promo = row.querySelector('[data-promo]');
  if (promo) {
    promo.hidden = !option.dataset.promoBadge;
    promo.querySelector('[data-promo-old]').textContent = option.dataset.promoOld || '';
    promo.querySelector('[data-promo-badge]').textContent = option.dataset.promoBadge || '';
  }
  showStock(row, option);
  for (const link of row.querySelectorAll('[data-sub-item-link]')) link.setAttribute('href', option.dataset.href);
  const orderCode = row.querySelector('[data-order-code]');
  if (orderCode) {
    orderCode.value = option.dataset.code;
    const inStock = option.dataset.stock === 'in';
    for (const control of row.querySelectorAll('.card-order input[name="qty"], .card-order button:not(.qty-step)')) control.disabled = !inStock;
  }
}

/**
 * Past een productkaart aan op de gekozen verpakking: hoofdprijs, regel met prijs per stuk en voordeel, voorraadlabel en winkelwagencode.
 * @param {HTMLElement} row De kaart (data-pack-row).
 * @returns {void}
 */
function showChosenPackaging(row) {
  const select = row.querySelector('[data-pack-select]');
  const option = select.options[select.selectedIndex];
  row.querySelector('[data-pack-price]').textContent = option.dataset.price;
  // The offer is on the price per piece; a packaging has its own price.
  const promo = row.querySelector('[data-promo]');
  if (promo) promo.hidden = option.value !== '';
  const note = row.querySelector('[data-pack-note]');
  note.hidden = !option.dataset.per;
  row.querySelector('[data-pack-per]').textContent = option.dataset.per || '';
  row.querySelector('[data-pack-benefit]').textContent = option.dataset.benefit || '';
  showStock(row, option);
  const orderCode = row.querySelector('[data-order-code]');
  orderCode.value = option.dataset.code;
  const inStock = option.dataset.stock === 'in';
  for (const control of row.querySelectorAll('.card-order input[name="qty"], .card-order button:not(.qty-step)')) control.disabled = !inStock;
}

document.documentElement.classList.add('js-on');
// Keuzelijsten op de productpagina (subartikel, verpakking): direct naar de gekozen uitvoering, zonder op Kies te drukken.
// Een verpakking heeft een eigen adres: de keuzelijst gaat daar naartoe (zonder script werkt de knop Kies met ?p=).
for (const select of document.querySelectorAll('select[data-autosubmit]')) {
  select.addEventListener('change', () => {
    const href = select.options[select.selectedIndex].dataset.href;
    if (href) window.location.assign(href);
    else select.form.submit();
  });
}
for (const row of document.querySelectorAll('[data-sub-item-row]')) {
  row.querySelector('[data-sub-item-select]').addEventListener('change', () => showChosenSubItem(row));
}
for (const row of document.querySelectorAll('[data-pack-row]')) {
  row.querySelector('[data-pack-select]').addEventListener('change', () => showChosenPackaging(row));
}
