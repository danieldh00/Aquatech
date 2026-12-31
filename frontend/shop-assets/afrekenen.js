// The checkout of the shop: with another shipping method, another country or a VAT
// number the summary and the total are updated at once (in the background), so one
// click on Bestelling plaatsen is enough. Without this script the button Totaal
// bijwerken (an ordinary form post) still works.

/**
 * Sets the text of a part of the summary, when that part is there.
 * @param {string} selector Selector of the part.
 * @param {string} text The new text.
 * @returns {void}
 */
function setText(selector, text) {
  const element = document.querySelector(selector);
  if (element) element.textContent = text;
}

/**
 * The chosen shipping method: the checked radio button.
 * @param {HTMLFormElement} form The checkout form.
 * @returns {?HTMLInputElement} The radio button, or null when there is no method to choose.
 */
function chosenShipping(form) {
  return form.querySelector('input[name="shippingMethod"]:checked');
}

/**
 * Updates the summary and the expected total for the chosen shipping method.
 * @param {HTMLInputElement} radio The chosen shipping method (radio button) with the calculated data.
 * @returns {void}
 */
function showChosenShipping(radio) {
  const shipNote = document.querySelector('[data-ship-note]');
  if (shipNote) {
    shipNote.textContent = radio.dataset.methodNote || '';
    shipNote.hidden = !radio.dataset.methodNote;
  }
  if (!radio.dataset.total) return;
  const shippingRow = document.querySelector('[data-ship-row]');
  if (shippingRow) shippingRow.hidden = false;
  setText('[data-ship-label]', radio.dataset.shipLabel);
  setText('[data-ship-price]', radio.dataset.shipPrice);
  setText('[data-total-caption]', radio.dataset.totalCaption);
  setText('[data-total-text]', radio.dataset.totalText);
  const note = document.querySelector('[data-vat-note]');
  if (note) {
    note.textContent = radio.dataset.note;
    note.hidden = !radio.dataset.note;
  }
  document.querySelector('[data-expected-total]').value = radio.dataset.total;
}

/**
 * Asks the server in the background to work out the summary and the shipping options again for the chosen country,
 * method and VAT number, and replaces those parts of the page. Fields that were filled in stay as they are.
 * @param {HTMLFormElement} form The checkout form.
 * @returns {Promise<void>} Done when the page is updated (also when that failed: then the page stays as it was).
 */
async function refreshTotals(form) {
  const sequence = ++refreshSequence;
  const body = new URLSearchParams({ action: 'update' });
  // With the postcode of the delivery: the shipping classes use it for the surcharge for the Wadden islands (Melding: TAK-0080).
  for (const name of ['country', 'vatNumber', 'guest', 'deliveryForm', 'postcode', 'deliveryPostcode']) {
    const field = form.querySelector(`[name="${name}"]`);
    if (field) body.set(name, field.value);
  }
  const same = form.querySelector('[name="deliverySame"]');
  if (same && same.checked) body.set('deliverySame', same.value);
  const method = chosenShipping(form);
  if (method) body.set('shippingMethod', method.value);
  try {
    const response = await fetch(form.getAttribute('action'), { method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'text/html' } });
    if (!response.ok || sequence !== refreshSequence) return;
    const updated = new DOMParser().parseFromString(await response.text(), 'text/html');
    if (sequence !== refreshSequence) return;
    const newOptions = updated.querySelector('[data-shipping-options]');
    const newSummary = updated.querySelector('.checkout-summary');
    const newTotal = updated.querySelector('[data-expected-total]');
    if (!newOptions || !newSummary || !newTotal) return;
    // When the customer chose another shipping method meanwhile, that choice stays (although the answer was for the earlier one).
    const chosenNow = chosenShipping(form);
    const chosenValue = chosenNow ? chosenNow.value : '';
    form.querySelector('[data-shipping-options]').innerHTML = newOptions.innerHTML;
    document.querySelector('.checkout-summary').innerHTML = newSummary.innerHTML;
    // uitleg.js binds the new "?" buttons.
    document.dispatchEvent(new Event('shop:updated'));
    form.querySelector('[data-expected-total]').value = newTotal.value;
    const sameChoice = chosenValue ? [...form.querySelectorAll('input[name="shippingMethod"]')].find((radio) => radio.value === chosenValue && !radio.disabled) : null;
    if (sameChoice) {
      sameChoice.checked = true;
      showChosenShipping(sameChoice);
    } else {
      // The earlier choice does not exist in this country: the server chose a valid method; the summary follows it.
      const fallback = chosenShipping(form);
      if (fallback) showChosenShipping(fallback);
    }
  } catch (error) {
    // No connection: the page stays, and the server still checks the total when ordering.
  }
}

/**
 * Starts a calculation in the background and remembers it, so Bestelling plaatsen can wait until the total is right.
 * @param {HTMLFormElement} form The checkout form.
 * @returns {void}
 */
function scheduleRefresh(form) {
  const refresh = refreshTotals(form).then(() => { if (pendingRefresh === refresh) pendingRefresh = null; });
  pendingRefresh = refresh;
}

let refreshSequence = 0;
let pendingRefresh = null;

document.documentElement.classList.add('js-on');
const checkoutForm = document.querySelector('form[action="./"]');
if (checkoutForm) {
  // No button needed any more: everything works in the background.
  checkoutForm.querySelector('.update-totals').hidden = true;
  checkoutForm.addEventListener('change', (event) => {
    const field = event.target;
    if (field.name === 'shippingMethod') showChosenShipping(field);
    if (['country', 'vatNumber', 'postcode', 'deliveryPostcode', 'deliverySame'].includes(field.name)) scheduleRefresh(checkoutForm);
  });
  // Ordering while the calculation still runs waits for it, so the total that is shown is right.
  checkoutForm.addEventListener('submit', (event) => {
    if (!pendingRefresh || event.submitter?.value === 'update') return;
    event.preventDefault();
    const submitter = event.submitter;
    pendingRefresh.then(() => checkoutForm.requestSubmit(submitter));
  });
  const submitButtons = () => [...checkoutForm.elements].filter((element) => element.type === 'submit');
  // One order for a double click: the buttons go off once the form is really on its way. That is known after this event (the captcha
  // or a check can still stop it), and a button that is off during the event does not send its value.
  checkoutForm.addEventListener('submit', (event) => {
    setTimeout(() => {
      if (event.defaultPrevented || event.submitter?.value === 'update') return;
      for (const button of submitButtons()) button.disabled = true;
    }, 0);
  });
  // Back on the page from the memory of the browser (back button): the form can be sent again.
  window.addEventListener('pageshow', () => {
    for (const button of submitButtons()) button.disabled = false;
  });
}

/**
 * Connects the postcode and house number of one address block to the look-up of street and town (adres.js). For the Netherlands
 * street and town are read-only (they come from PDOK and the server checks them again); for other countries the customer types them.
 * @param {HTMLElement} block The address block (invoice or delivery address) with postcode, street, town and the tick for an address that is not found.
 * @param {HTMLFormElement} form The checkout form.
 * @param {{ prefix: string, countryOf: Function, isUsed: Function }} options `prefix` is the prefix of the field names ('' or 'delivery'); `countryOf` gives the country of this address; `isUsed` says whether this address counts now (the delivery address does not when it is the same as the invoice address).
 * @returns {{ validate: Function, refresh: Function }|null} `validate()` gives true when the address is right (else there is a message), `refresh()` sets read-only after another country; null when this block cannot be connected.
 */
function setUpAddressBlock(block, form, { prefix, countryOf, isUsed }) {
  /**
   * The field name with the prefix of this address block.
   * @param {string} name Base name (street, postcode, city).
   * @returns {string} The field name in the form.
   */
  const fieldName = (name) => (prefix ? `${prefix}${name[0].toUpperCase()}${name.slice(1)}` : name);
  const row = block.querySelector('[data-address-row]');
  const postcodeInput = block.querySelector(`input[name="${fieldName('postcode')}"]`);
  if (!row || !postcodeInput || !window.AddressLookup) return null;
  row.hidden = false;
  const streetInput = block.querySelector(`input[name="${fieldName('street')}"]`);
  const cityInput = block.querySelector(`input[name="${fieldName('city')}"]`);
  const statusElement = row.querySelector('[data-address-status]');
  const manualCheckbox = block.querySelector('[data-address-manual]');
  /**
   * Whether street and town come from the look-up now (the Netherlands, not typed by hand) and so cannot be changed.
   * @returns {boolean} true for the Netherlands without typing by hand.
   */
  const isDutch = () => countryOf() === 'NL' && !(manualCheckbox && manualCheckbox.checked);
  /**
   * Makes street and town read-only for the Netherlands and editable for other countries.
   * @returns {void}
   */
  const syncReadOnly = () => {
    streetInput.readOnly = isDutch();
    cityInput.readOnly = isDutch();
  };
  syncReadOnly();
  // Address not found or PDOK out of reach: the customer types it, the server stores it as 'niet gecontroleerd' (W-11).
  if (manualCheckbox) manualCheckbox.addEventListener('change', syncReadOnly);
  const lookup = window.AddressLookup.attach({
    postcodeInput,
    numberInput: row.querySelector('[data-address-number]'),
    suffixInput: row.querySelector('[data-address-suffix]'),
    statusElement,
    endpoint: form.dataset.addressEndpoint,
    isActive: isDutch,
    getDestination: () => `${streetInput.value}|${cityInput.value}`,
    onFound: (address) => {
      streetInput.value = window.AddressLookup.streetLine(address);
      postcodeInput.value = address.postcode;
      cityInput.value = address.city;
    },
    onClear: () => {
      streetInput.value = '';
      cityInput.value = '';
    },
  });
  /**
   * Checks this address before ordering (the Netherlands: an address must have been found), else sets a message and the focus.
   * @returns {boolean} true when the address is right or does not count.
   */
  const validate = () => {
    if (!isUsed() || !isDutch()) return true;
    if (streetInput.value && cityInput.value && !lookup.hasProblem()) return true;
    statusElement.textContent = streetInput.value && cityInput.value ? statusElement.textContent : 'Vul je postcode en huisnummer in; het adres wordt dan automatisch ingevuld.';
    statusElement.dataset.kind = 'error';
    postcodeInput.focus();
    return false;
  };
  return { validate, refresh: syncReadOnly };
}

/**
 * Sets up the invoice and delivery address: the tick "Afleveradres gelijk aan factuuradres" (on by default) hides the second
 * block, and with another delivery address the customer also chooses the country of the invoice address. Ordering is only
 * possible once the Dutch addresses that count are found; the server checks them again.
 * @param {HTMLFormElement} form The checkout form.
 * @returns {void}
 */
function setUpAddresses(form) {
  const billingBlock = form.querySelector('[data-address-block="billing"]');
  const deliveryBlock = form.querySelector('[data-address-block="delivery"]');
  const sameBox = form.querySelector('[data-delivery-same]');
  if (!billingBlock || !deliveryBlock || !sameBox) return;
  const countryField = form.querySelector('[name="country"]');
  const billingCountryField = form.querySelector('[name="billingCountry"]');
  /**
   * Whether the customer chose pickup (then no address is needed).
   * @returns {boolean} true for pickup.
   */
  const pickup = () => chosenShipping(form)?.value === 'ophalen';
  /**
   * The country of delivery (the Netherlands without a list to choose from).
   * @returns {string} Country code.
   */
  const deliveryCountry = () => (countryField ? countryField.value : 'NL');
  /**
   * The country of the invoice address: that of the delivery, or its own choice with another delivery address.
   * @returns {string} Country code.
   */
  const billingCountry = () => (sameBox.checked || !billingCountryField ? deliveryCountry() : billingCountryField.value);
  const billing = setUpAddressBlock(billingBlock, form, { prefix: '', countryOf: billingCountry, isUsed: () => !pickup() });
  const delivery = setUpAddressBlock(deliveryBlock, form, { prefix: 'delivery', countryOf: deliveryCountry, isUsed: () => !pickup() && !sameBox.checked });
  /**
   * Follows the tick: shows or hides the delivery address and the country of the invoice address.
   * @returns {void}
   */
  const sync = () => {
    deliveryBlock.hidden = sameBox.checked;
    const heading = form.querySelector('[data-address-heading]');
    if (heading) heading.textContent = sameBox.checked ? heading.dataset.headingSame : heading.dataset.headingOther;
    const countryRow = form.querySelector('[data-billing-country]');
    if (countryRow) countryRow.hidden = sameBox.checked;
    if (billing) billing.refresh();
    if (delivery) delivery.refresh();
  };
  sync();
  sameBox.addEventListener('change', sync);
  for (const field of [countryField, billingCountryField]) if (field) field.addEventListener('change', sync);
  // Ordering is only possible once the addresses that count are found (the Netherlands).
  form.addEventListener('submit', (event) => {
    if (event.submitter?.value === 'update') return;
    const valid = [billing, delivery].every((part) => !part || part.validate());
    if (valid) return;
    event.preventDefault();
    event.stopImmediatePropagation();
  }, true);
}

if (checkoutForm) setUpAddresses(checkoutForm);

/**
 * Dropshipping on the checkout form: the field for the e-mail address of the proof of delivery is only there with the tick on,
 * and the whole block goes with pickup (that does not go with dropshipping).
 * @param {HTMLFormElement} form The checkout form.
 * @returns {void}
 */
function setUpDropshipping(form) {
  const section = form.querySelector('[data-dropship-section]');
  const box = form.querySelector('[data-dropship]');
  const fields = form.querySelector('[data-dropship-fields]');
  if (!section || !box || !fields) return;
  const proofInput = fields.querySelector('input');
  /**
   * Follows the choice: hides the block with pickup (and takes the tick off) and shows the e-mail field only with the tick.
   * @returns {void}
   */
  const sync = () => {
    const pickup = chosenShipping(form)?.value === 'ophalen';
    section.hidden = pickup;
    if (pickup) box.checked = false;
    fields.hidden = !box.checked;
    proofInput.required = box.checked;
  };
  sync();
  box.addEventListener('change', sync);
  form.addEventListener('change', (event) => { if (event.target.name === 'shippingMethod') sync(); });
}

if (checkoutForm) setUpDropshipping(checkoutForm);

/**
 * The tick "Ik bestel zakelijk, zonder bedenktijd" belongs to a filled in VAT number: it is only shown, and then required, with a
 * number. The server checks the same (Melding: TAK-0370).
 * @param {HTMLFormElement} form The checkout form.
 * @returns {void}
 */
function setUpBusinessOrder(form) {
  const row = form.querySelector('[data-business-order]');
  const input = form.querySelector('input[name="vatNumber"]');
  if (!row || !input) return;
  const box = row.querySelector('input');
  /**
   * Shows or hides the tick; without a number it is off.
   * @returns {void}
   */
  const sync = () => {
    const filled = input.value.trim() !== '';
    row.hidden = !filled;
    box.required = filled;
    if (!filled) box.checked = false;
  };
  sync();
  input.addEventListener('input', sync);
}

if (checkoutForm) setUpBusinessOrder(checkoutForm);

/**
 * Checks the VAT number a private customer typed with VIES (on leaving the field) and shows the result below the field.
 * A valid number fills in an empty company name, postcode and house number (the customer can change everything). This never changes the VAT:
 * the order keeps 21% VAT, also with a number that is not valid or when VIES is out of reach.
 * @param {HTMLFormElement} form The checkout form.
 * @returns {void}
 */
function setUpVatCheck(form) {
  const input = form.querySelector('input[name="vatNumber"]');
  const message = form.querySelector('[data-vat-check-status]');
  if (!input || !message || !form.dataset.vatEndpoint) return;
  /**
   * Shows a message below the field of the VAT number.
   * @param {string} text The message; empty hides the block.
   * @param {string} kind 'error' or empty.
   * @returns {void}
   */
  const say = (text, kind) => { message.textContent = text; message.hidden = !text; message.dataset.kind = kind || ''; };
  /**
   * Fills in a field only when it is empty and then tells the rest of the form.
   * @param {HTMLInputElement|null} field The field.
   * @param {string} value The value from VIES.
   * @returns {void}
   */
  const fillIfEmpty = (field, value) => {
    if (!field || !value || field.value.trim()) return;
    field.value = value;
    field.dispatchEvent(new Event('input', { bubbles: true }));
    field.dispatchEvent(new Event('change', { bubbles: true }));
  };
  input.addEventListener('change', async () => {
    const number = input.value.replace(/[\s.\-]/g, '');
    if (!number) { say('', ''); return; }
    say('Btw-nummer controleren…', '');
    try {
      const response = await fetch(`${form.dataset.vatEndpoint}?nummer=${encodeURIComponent(number)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
      const out = await response.json();
      if (out.status === 'ongeldig') { say('Dit btw-nummer is niet geldig. Controleer het nummer of laat het veld leeg.', 'error'); return; }
      if (out.status !== 'geldig') { say('We konden het btw-nummer nu niet controleren. Je kunt gewoon bestellen; we controleren het later.', ''); return; }
      say('Btw-nummer geldig.', '');
      fillIfEmpty(form.querySelector('input[name="company"]'), out.name);
      if (out.address && form.querySelector('input[name="postcode"]') && !form.querySelector('input[name="postcode"]').value.trim()) {
        const row = form.querySelector('[data-address-block="billing"]');
        fillIfEmpty(row.querySelector('[data-address-number]'), out.address.houseNumber);
        fillIfEmpty(row.querySelector('[data-address-suffix]'), out.address.suffix);
        fillIfEmpty(form.querySelector('input[name="postcode"]'), out.address.postcode);
      }
    } catch (error) {
      say('We konden het btw-nummer nu niet controleren. Je kunt gewoon bestellen; we controleren het later.', '');
    }
  });
}

if (checkoutForm) setUpVatCheck(checkoutForm);
