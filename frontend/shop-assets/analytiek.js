// Measuring and advertising in the shop: Google Analytics (GA4) and Microsoft Clarity for the category Analytisch, Google Ads and
// Google Tag Manager for the category Marketing. Nothing of these services loads without consent for their category (no script, no
// cookie, no connection): the consent banner decides everything. The choice is kept with its date and the version of the text, and can
// always be changed or withdrawn. Consent Mode v2 starts at "denied"; analytics_storage follows Analytisch, the ad_* signals Marketing.
// The page passes the IDs, the customer group and the events of the page as data attributes on <body> (src/shop/head.ts); this script
// itself measures clicks (select_item, add_to_cart, remove_from_cart) and the submit of the checkout form.
// With Tag Manager on, the server leaves the Google Ads ID out: the container loads Google Ads, so a purchase counts once.
// Without storage in the browser the banner asks again on every page.
// Note (decision Daniël 2026-11-20): in the settings window Analytisch is ticked beforehand while there is no earlier choice; nothing
// loads before a click. Under the GDPR (Planet49) a pre-ticked box is no valid consent: judge again before go-live. Marketing is
// never ticked beforehand.

/** Key in localStorage for the visitor's choice (JSON with version, choice per category and date). */
const CONSENT_KEY = 'aquatech_shop_consent';
/** Version of the consent text; another version in the storage counts as no choice and asks again. */
const CONSENT_VERSION = 1;
/** Cookies of Clarity (own domain) that are removed on refusal or withdrawal. */
const CLARITY_COOKIES = ['_clck', '_clsk', 'CLID', 'ANONCHK', 'MR', 'SM', 'MUID'];
/** Key in localStorage for the order numbers whose purchase was already passed on (against counting twice after a reload). */
const PURCHASED_KEY = 'aquatech_shop_purchased';
/** How many order numbers `PURCHASED_KEY` remembers. */
const PURCHASED_KEEP = 20;
/** Allowed event names (GA4: letters, digits and underscores). */
const EVENT_NAME_PATTERN = /^[a-z][a-z0-9_]{0,39}$/;

/**
 * The choice of a visitor per category; null = never asked about that category.
 * @typedef {{ analytics: ?boolean, marketing: ?boolean, at: string }} ConsentRecord
 */

/**
 * The storage of the browser, or null when it is not available (private window, blocked).
 * @param {Window} win The window.
 * @returns {?Storage} localStorage, or null.
 */
function safeStorage(win) {
  try {
    const storage = win.localStorage;
    storage.getItem(CONSENT_KEY);
    return storage;
  } catch (error) {
    return null;
  }
}

/**
 * Reads the earlier choice with the date on which it was made.
 * @param {?Storage} storage The storage of the browser.
 * @returns {?ConsentRecord} The choice per category, or null when the visitor did not choose yet or the version is outdated.
 */
function readConsentRecord(storage) {
  try {
    const parsed = JSON.parse((storage && storage.getItem(CONSENT_KEY)) || 'null');
    if (!parsed || parsed.v !== CONSENT_VERSION) return null;
    const answer = (value) => (typeof value === 'boolean' ? value : null);
    return { analytics: answer(parsed.analytics), marketing: answer(parsed.marketing), at: typeof parsed.at === 'string' ? parsed.at : '' };
  } catch (error) {
    return null;
  }
}

/**
 * Keeps the visitor's choice with version and date; if that fails it only counts for this page.
 * @param {?Storage} storage The storage of the browser.
 * @param {{ analytics: ?boolean, marketing: ?boolean }} choice The choice per category.
 * @returns {void}
 */
function writeConsent(storage, choice) {
  try { if (storage) storage.setItem(CONSENT_KEY, JSON.stringify({ v: CONSENT_VERSION, analytics: choice.analytics, marketing: choice.marketing, at: new Date().toISOString() })); } catch (error) { /* not keeping it is fine; the banner then returns */ }
}

/**
 * Reads the events the server put in the page and drops everything that does not look like an event.
 * @param {?string} text The JSON of data-shop-events.
 * @returns {{ name: string, params: object }[]} The usable events.
 */
function parseEvents(text) {
  if (!text) return [];
  try {
    const parsed = JSON.parse(text);
    return Array.isArray(parsed) ? parsed.filter((event) => event && typeof event.name === 'string' && EVENT_NAME_PATTERN.test(event.name) && event.params && typeof event.params === 'object' && !Array.isArray(event.params)) : [];
  } catch (error) {
    return [];
  }
}

/**
 * Leaves out the order numbers whose purchase was already passed on and remembers the new ones.
 * @param {?Storage} storage The storage of the browser.
 * @param {{ name: string, params: object }[]} events The events to send.
 * @returns {{ name: string, params: object }[]} The events without repeated purchases.
 */
function withoutRepeatedPurchases(storage, events) {
  let known = [];
  try { known = JSON.parse((storage && storage.getItem(PURCHASED_KEY)) || '[]'); } catch (error) { known = []; }
  if (!Array.isArray(known)) known = [];
  const fresh = [];
  for (const event of events) {
    if (event.name !== 'purchase') { fresh.push(event); continue; }
    const id = String(event.params.transaction_id || '');
    if (!id || known.includes(id)) continue;
    known.push(id);
    fresh.push(event);
  }
  try { if (storage) storage.setItem(PURCHASED_KEY, JSON.stringify(known.slice(-PURCHASED_KEEP))); } catch (error) { /* not keeping it is fine */ }
  return fresh;
}

/**
 * The article of an order form: the data of the server, with the variant and the quantity chosen now.
 * @param {HTMLFormElement} form A form with data-item (product card or product page).
 * @returns {?{ item: object, quantity: number }} The article (with quantity) and the quantity, or null when the form has no article.
 */
function itemFromForm(form) {
  let item;
  try { item = JSON.parse(form.getAttribute('data-item')); } catch (error) { return null; }
  if (!item || typeof item !== 'object') return null;
  const codeField = form.querySelector('[data-order-code]');
  if (codeField && codeField.value) item.item_id = codeField.value;
  const card = form.closest('[data-sub-item-row]');
  const select = card && card.querySelector('[data-sub-item-select]');
  const option = select && select.options[select.selectedIndex];
  if (option) {
    const price = Number(option.getAttribute('data-value'));
    if (Number.isFinite(price)) item.price = price;
    if (option.getAttribute('data-label')) item.item_variant = option.getAttribute('data-label');
  }
  const amount = form.querySelector('input[name="qty"]');
  const quantity = Math.max(1, Math.floor(Number(amount && amount.value)) || 1);
  item.quantity = quantity;
  return { item, quantity };
}

/**
 * Builds the gtag function: puts every call in the dataLayer the way Google expects it (the arguments object, not a list).
 * @param {Window} win The window.
 * @returns {Function} The function gtag(...).
 */
function createGtag(win) {
  win.dataLayer = win.dataLayer || [];
  return function gtag() { win.dataLayer.push(arguments); };
}

/**
 * Removes the cookies of this site whose name matches the test, on this host and the parent domains.
 * @param {Window} win The window.
 * @param {Document} doc The document.
 * @param {Function} matches Gets a cookie name and tells whether it must be removed.
 * @returns {void}
 */
function clearCookiesWhere(win, doc, matches) {
  const names = String(doc.cookie || '').split(';').map((part) => part.split('=')[0].trim()).filter((name) => name && matches(name));
  const host = (win.location && win.location.hostname) || '';
  // Google puts its cookies on the highest domain it may use, so on a subdomain they stand on a parent.
  const labels = host.split('.');
  const domains = ['', host, ...labels.slice(0, -1).map((label, index) => `.${labels.slice(index).join('.')}`)];
  for (const name of names) for (const domain of domains) doc.cookie = `${name}=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/${domain ? `; domain=${domain}` : ''}`;
}

/**
 * Microsoft Clarity: the script only loads after consent; input fields and forms are masked.
 * On refusal or withdrawal Clarity stops and its cookies are removed.
 * @param {{ window: Window, document: Document, projectId: string }} environment The browser and the project ID.
 * @returns {{ grant: Function, deny: Function, isLoaded: Function }} The controls.
 */
function createClarity({ window: win, document: doc, projectId }) {
  let loaded = false;
  let watching = false;

  /**
   * Prepares the queue of Clarity (as its standard snippet does) and loads the script once.
   * @returns {void}
   */
  function load() {
    if (loaded) return;
    loaded = true;
    win.clarity = win.clarity || function clarity() { (win.clarity.q = win.clarity.q || []).push(arguments); };
    const script = doc.createElement('script');
    script.async = true;
    script.src = `https://www.clarity.ms/tag/${encodeURIComponent(projectId)}`;
    doc.head.appendChild(script);
  }

  /**
   * Masks all input fields and forms, so Clarity never records what someone types.
   * @returns {void}
   */
  function maskInputs() {
    if (!doc.querySelectorAll) return;
    for (const element of doc.querySelectorAll('input, textarea, select, form')) element.setAttribute('data-clarity-mask', 'True');
  }

  /**
   * Also masks fields that appear later (for example the address of the postcode search or an updated form).
   * @returns {void}
   */
  function watchNewInputs() {
    if (watching || typeof win.MutationObserver !== 'function' || !doc.body) return;
    watching = true;
    new win.MutationObserver(maskInputs).observe(doc.body, { childList: true, subtree: true });
  }

  return {
    /**
     * The visitor allows measuring: loads Clarity (analytics storage only, never advertising) and masks the fields.
     * @returns {void}
     */
    grant() {
      maskInputs();
      watchNewInputs();
      load();
      win.clarity('consentv2', { ad_Storage: 'denied', analytics_Storage: 'granted' });
    },
    /**
     * The visitor refuses or withdraws: stops Clarity and removes its cookies.
     * @returns {void}
     */
    deny() {
      if (loaded) {
        win.clarity('consentv2', { ad_Storage: 'denied', analytics_Storage: 'denied' });
        win.clarity('stop');
      }
      clearCookiesWhere(win, doc, (name) => CLARITY_COOKIES.includes(name));
    },
    /**
     * Whether the Clarity script was requested (only after consent).
     * @returns {boolean} true when the script was requested.
     */
    isLoaded() { return loaded; },
  };
}

/**
 * Everything of Google on this page: loads each service once after consent for its category and sends the events.
 * @param {{ window: Window, document: Document, measurementId: string, ads: string, tagManagerId: string, customerGroup: string, internal: boolean }} environment
 *   The browser and the settings of the page; `ads` is the Google Ads ID with the label of the purchase conversion ("AW-1/label").
 * @returns {{ apply: Function, track: Function, isLoaded: Function }} The controls.
 */
function createGoogle({ window: win, document: doc, measurementId, ads, tagManagerId, customerGroup, internal }) {
  const gtag = createGtag(win);
  const adsId = ads.split('/')[0];
  const configured = new Set();
  let consent = { analytics: false, marketing: false };
  let tagLoaded = false;
  let containerLoaded = false;
  let stopped = false;
  // Consent Mode v2: everything denied until the visitor chooses. This only puts a line in the dataLayer; nothing is loaded.
  gtag('consent', 'default', { ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', analytics_storage: 'denied', wait_for_update: 500 });
  // Google can be set to look for e-mail addresses, phone numbers and addresses on the page by itself (automatic detection of user
  // data, on by default for some accounts). Our order page shows those, so we say explicitly that there is none to use.
  gtag('set', 'user_data', null);

  /**
   * Adds a script of Google to the page.
   * @param {string} file The script with its ID, for example "gtag/js?id=G-1".
   * @returns {void}
   */
  function addScript(file) {
    const script = doc.createElement('script');
    script.async = true;
    script.src = `https://www.googletagmanager.com/${file}`;
    doc.head.appendChild(script);
  }

  /**
   * Starts one destination of the Google tag (once); the script itself is shared by all destinations.
   * @param {string} id The measurement ID or the Google Ads ID.
   * @param {object} config The settings of this destination.
   * @returns {void}
   */
  function configure(id, config) {
    if (configured.has(id)) return;
    configured.add(id);
    if (!tagLoaded) {
      tagLoaded = true;
      addScript(`gtag/js?id=${encodeURIComponent(id)}`);
      gtag('js', new Date());
      gtag('set', 'user_properties', { customer_group: customerGroup });
    }
    gtag('config', id, config);
  }

  /**
   * Loads the Tag Manager container (once), as its standard snippet does.
   * @returns {void}
   */
  function loadContainer() {
    if (containerLoaded) return;
    containerLoaded = true;
    win.dataLayer.push({ 'gtm.start': Date.now(), event: 'gtm.js' });
    addScript(`gtm.js?id=${encodeURIComponent(tagManagerId)}`);
  }

  return {
    /**
     * Applies the visitor's choice: loads what is allowed, and stops and cleans up what is not.
     * @param {{ analytics: ?boolean, marketing: ?boolean }} choice The choice per category.
     * @returns {void}
     */
    apply(choice) {
      const before = consent;
      consent = { analytics: Boolean(measurementId) && choice.analytics === true, marketing: Boolean(ads || tagManagerId) && !internal && choice.marketing === true };
      // The signals go first, so a service that loads below starts with the right ones.
      const signal = (granted) => (granted ? 'granted' : 'denied');
      if (consent.analytics || consent.marketing || before.analytics || before.marketing) {
        gtag('consent', 'update', { analytics_storage: signal(consent.analytics), ad_storage: signal(consent.marketing), ad_user_data: signal(consent.marketing), ad_personalization: signal(consent.marketing) });
      }
      if (measurementId) win[`ga-disable-${measurementId}`] = !consent.analytics;
      if (consent.analytics) configure(measurementId, { allow_google_signals: false, allow_ad_personalization_signals: false, ...(internal ? { traffic_type: 'internal' } : {}) });
      else clearCookiesWhere(win, doc, (name) => name === '_ga' || name.indexOf('_ga_') === 0);
      if (consent.marketing) {
        if (tagManagerId) loadContainer(); else configure(adsId, {});
      } else {
        clearCookiesWhere(win, doc, (name) => name.indexOf('_gcl_') === 0 || name.indexOf('_gac_') === 0);
      }
      // A loaded script cannot be unloaded: after a withdrawal of Marketing this page sends nothing more, the next page starts clean.
      if (consent.marketing) stopped = false;
      else if (before.marketing) stopped = true;
    },
    /**
     * Whether events go anywhere now: a service of Google is allowed and not stopped.
     * @returns {boolean} true when an event would be sent.
     */
    isActive() { return !stopped && (consent.analytics || consent.marketing); },
    /**
     * Whether a purchase goes to Google Ads from this page itself, not through a container.
     * @returns {boolean} true with direct Google Ads and consent for Marketing.
     */
    convertsDirectly() { return !stopped && consent.marketing && !tagManagerId; },
    /**
     * Whether Analytics takes events now.
     * @returns {boolean} true with consent for Analytisch.
     */
    measures() { return !stopped && consent.analytics; },
    /**
     * Passes a purchase on to Analytics only, so Google Ads does not see the same purchase a second time.
     * @param {object} fields The fields of the purchase.
     * @returns {void}
     */
    measurePurchase(fields) { gtag('event', 'purchase', { ...fields, send_to: measurementId }); },
    /**
     * Passes a purchase on to Google Ads as the one conversion of the settings.
     * @param {object} fields The fields of the purchase.
     * @returns {void}
     */
    convert(fields) { gtag('event', 'conversion', { send_to: ads, value: fields.value, currency: fields.currency, transaction_id: fields.transaction_id }); },
    /**
     * Sends an event to the services the visitor allows. A purchase goes to Google Ads as the one conversion of the settings.
     * @param {string} name The GA4 name, for example "add_to_cart".
     * @param {object} params The fields of the event.
     * @returns {boolean} true when the event was passed on.
     */
    track(name, params) {
      if (!this.isActive() || !EVENT_NAME_PATTERN.test(name)) return false;
      const fields = params || {};
      if (name !== 'purchase' || !this.convertsDirectly()) {
        gtag('event', name, fields);
        return true;
      }
      this.convert(fields);
      if (consent.analytics) this.measurePurchase(fields);
      return true;
    },
    /**
     * Whether a script of Google was requested (only after consent).
     * @returns {boolean} true when a script of Google was requested.
     */
    isLoaded() { return tagLoaded || containerLoaded; },
  };
}

/**
 * Creates an element with a class and text.
 * @param {Document} doc The document.
 * @param {string} tag The tag name.
 * @param {string} className The class (empty = none).
 * @param {string} text The text (empty = none).
 * @returns {Element} The new element.
 */
function makeElement(doc, tag, className, text) {
  const element = doc.createElement(tag);
  if (className) element.className = className;
  if (text) element.textContent = text;
  return element;
}

/**
 * Creates a button. Accepteren and Weigeren get the same style and size (equal); Instellingen is a text link.
 * @param {Document} doc The document.
 * @param {string} label The label.
 * @param {string} className The class(es) of the button.
 * @param {Function} onClick What a click does.
 * @returns {Element} The button.
 */
function makeButton(doc, label, className, onClick) {
  const button = makeElement(doc, 'button', className, label);
  button.type = 'button';
  button.addEventListener('click', onClick);
  return button;
}

/**
 * The categories a visitor can choose: name, explanation and the start position of the switch while there is no earlier choice.
 * Decision Daniël 2026-11-20: Analytisch starts ticked; Marketing never does.
 */
const CATEGORIES = [
  { key: 'analytics', label: 'Analytisch', text: 'Anonieme statistieken en schermopnames om de webshop te verbeteren. Invoervelden worden gemaskeerd.', preset: true },
  { key: 'marketing', label: 'Marketing', text: 'Meten of onze advertenties werken en advertenties tonen die bij je passen.', preset: false },
];

/**
 * An answer for the given categories; the others keep their earlier answer.
 * @param {string[]} offered The categories that are answered.
 * @param {?ConsentRecord} current The earlier choice.
 * @param {(key: string) => boolean} answer The answer per category.
 * @returns {{ analytics: ?boolean, marketing: ?boolean }} The choice per category.
 */
function choiceOf(offered, current, answer) {
  const of = (key) => (offered.includes(key) ? answer(key) : (current ? current[key] : null));
  return { analytics: of('analytics'), marketing: of('marketing') };
}

/**
 * Shows the settings window: Noodzakelijk (always on) and a switch per offered category, with the date of the earlier choice.
 * @param {Document} doc The document.
 * @param {{ privacyUrl: string, offered: string[], current: ?ConsentRecord, onChoice: Function }} options The privacy statement, the
 *   offered categories, the current choice and what a choice does.
 * @returns {void}
 */
function showConsentSettings(doc, { privacyUrl, offered, current, onChoice }) {
  const existing = doc.querySelector('[data-consent-settings-dialog]');
  if (existing) existing.remove();
  const overlay = makeElement(doc, 'div', 'consent-overlay');
  overlay.setAttribute('data-consent-settings-dialog', '');
  const dialog = makeElement(doc, 'div', 'consent-dialog');
  dialog.setAttribute('role', 'dialog');
  dialog.setAttribute('aria-modal', 'true');
  dialog.setAttribute('aria-labelledby', 'consent-dialog-title');
  const title = makeElement(doc, 'h2', '', 'Cookie-instellingen');
  title.id = 'consent-dialog-title';
  dialog.appendChild(title);
  dialog.appendChild(makeElement(doc, 'p', 'consent-lead', 'Kies zelf welke cookies we mogen gebruiken. Je kunt dit altijd wijzigen via Cookie-instellingen onderaan de pagina.'));

  /**
   * Adds a row with a name and an explanation to the window.
   * @param {string} tag The tag of the row.
   * @param {string} label The name of the category.
   * @param {string} text The explanation.
   * @param {Element} control What stands at the end of the row.
   * @returns {void}
   */
  const addRow = (tag, label, text, control) => {
    const row = makeElement(doc, tag, 'consent-category');
    const words = makeElement(doc, 'div', 'consent-category-text');
    words.appendChild(makeElement(doc, 'strong', '', label));
    words.appendChild(makeElement(doc, 'span', '', text));
    row.appendChild(words);
    row.appendChild(control);
    dialog.appendChild(row);
  };
  addRow('div', 'Noodzakelijk', 'Winkelwagen, inloggen en veiligheid. Altijd aan, hier is geen toestemming voor nodig.', makeElement(doc, 'span', 'consent-always', 'Altijd aan'));
  const toggles = {};
  for (const category of CATEGORIES.filter((entry) => offered.includes(entry.key))) {
    const toggle = makeElement(doc, 'input', 'consent-toggle');
    toggle.type = 'checkbox';
    toggle.setAttribute(`data-consent-${category.key}`, '');
    // An earlier answer stays as the visitor gave it.
    toggle.checked = current && current[category.key] !== null ? current[category.key] : category.preset;
    toggles[category.key] = toggle;
    addRow('label', category.label, category.text, toggle);
  }

  const note = makeElement(doc, 'p', 'consent-note');
  if (current && current.at) note.appendChild(doc.createTextNode(`Je keuze is opgeslagen op ${current.at.slice(0, 10).split('-').reverse().join('-')}. `));
  const link = makeElement(doc, 'a', '', 'Privacyverklaring');
  link.setAttribute('href', privacyUrl);
  note.appendChild(link);
  dialog.appendChild(note);

  const actions = makeElement(doc, 'div', 'consent-actions');
  /**
   * Handles the choice: closes the window and the banner and passes the choice on.
   * @param {(key: string) => boolean} answer The answer per category.
   * @returns {void}
   */
  const choose = (answer) => { overlay.remove(); const banner = doc.querySelector('[data-consent-banner]'); if (banner) banner.remove(); onChoice(choiceOf(offered, current, answer)); };
  actions.appendChild(makeButton(doc, 'Alles accepteren', 'button', () => choose(() => true)));
  actions.appendChild(makeButton(doc, 'Alles weigeren', 'button', () => choose(() => false)));
  actions.appendChild(makeButton(doc, 'Keuze opslaan', 'button', () => choose((key) => toggles[key].checked)));
  dialog.appendChild(actions);
  overlay.appendChild(dialog);
  overlay.addEventListener('keydown', (event) => { if (event.key === 'Escape') overlay.remove(); });
  doc.body.appendChild(overlay);
  const first = Object.values(toggles)[0];
  if (first && first.focus) first.focus();
}

/** What the banner says, by the categories it asks about. It names the purposes, never the services (Daniël). */
const BANNER_TEXT = {
  analytics: 'Met jouw toestemming meten we ook anoniem hoe de webshop wordt gebruikt om hem te verbeteren. ',
  marketing: 'Met jouw toestemming meten we ook of onze advertenties werken en tonen we advertenties die bij je passen. ',
  both: 'Met jouw toestemming meten we ook anoniem hoe de webshop wordt gebruikt om hem te verbeteren, meten we of onze advertenties werken en tonen we advertenties die bij je passen. ',
};

/**
 * Builds or shows the consent banner. Accepteren and Weigeren are equally clear (same button style); Instellingen opens the window per category.
 * @param {Document} doc The document.
 * @param {{ privacyUrl: string, offered: string[], current: ?ConsentRecord, onChoice: Function }} options The address of the privacy
 *   statement, the offered categories, the current choice and what a choice does.
 * @returns {void}
 */
function showConsentBanner(doc, { privacyUrl, offered, current, onChoice }) {
  const existing = doc.querySelector('[data-consent-banner]');
  if (existing) existing.remove();
  const banner = makeElement(doc, 'section', 'consent-banner');
  banner.setAttribute('data-consent-banner', '');
  banner.setAttribute('aria-label', 'Cookies');
  const text = makeElement(doc, 'div', 'consent-text');
  text.appendChild(makeElement(doc, 'h2', '', 'Cookies op AquaTech Shop'));
  const paragraph = makeElement(doc, 'p', '');
  // Only what was never asked: an earlier answer about another category stays as it is.
  const asked = offered.filter((key) => !current || current[key] === null);
  paragraph.appendChild(doc.createTextNode(`We gebruiken noodzakelijke cookies voor je winkelwagen en inloggen. ${BANNER_TEXT[asked.length > 1 ? 'both' : asked[0]]}`));
  const link = makeElement(doc, 'a', '', 'Privacyverklaring');
  link.setAttribute('href', privacyUrl);
  paragraph.appendChild(link);
  text.appendChild(paragraph);
  banner.appendChild(text);
  const actions = makeElement(doc, 'div', 'consent-actions');
  /**
   * Handles the choice: closes the banner and passes the same answer on for every category it asks about.
   * @param {boolean} granted Whether the visitor accepts.
   * @returns {void}
   */
  const choose = (granted) => { banner.remove(); onChoice(choiceOf(asked, current, () => granted)); };
  actions.appendChild(makeButton(doc, 'Accepteren', 'button', () => choose(true)));
  actions.appendChild(makeButton(doc, 'Weigeren', 'button button-secondary', () => choose(false)));
  actions.appendChild(makeButton(doc, 'Instellingen', 'link-button', () => showConsentSettings(doc, { privacyUrl, offered, current, onChoice })));
  banner.appendChild(actions);
  doc.body.appendChild(banner);
}

/**
 * Starts the measuring on this page: reads the consent, shows the banner while a category is unanswered, sends the events of
 * the page and follows clicks and forms.
 * @param {{ window: Window, document: Document, storage: ?Storage }} environment The browser.
 * @returns {?object} The controls, or null when the page asks for no measuring at all.
 */
function startAnalytics({ window: win, document: doc, storage }) {
  const body = doc.body;
  const setting = (name) => (body && body.getAttribute(name)) || '';
  const measurementId = setting('data-shop-analytics');
  const clarityId = setting('data-shop-clarity');
  const ads = setting('data-shop-ads');
  const tagManagerId = setting('data-shop-tag-manager');
  const offered = [...(measurementId || clarityId ? ['analytics'] : []), ...(ads || tagManagerId ? ['marketing'] : [])];
  if (!offered.length) return null;
  const internal = setting('data-internal') === '1';
  const google = measurementId || ads || tagManagerId ? createGoogle({ window: win, document: doc, measurementId, ads, tagManagerId, customerGroup: setting('data-customer-group') || 'particulier', internal }) : null;
  // Staff are not recorded and their orders are no result of an advertisement: Clarity and Marketing only load for visitors.
  const clarity = clarityId && !internal ? createClarity({ window: win, document: doc, projectId: clarityId }) : null;
  let choice = { analytics: null, marketing: null };
  const tracker = {
    /**
     * Applies a choice to every service of the page.
     * @param {{ analytics: ?boolean, marketing: ?boolean }} next The choice per category.
     * @returns {void}
     */
    apply(next) {
      choice = next;
      if (google) google.apply(next);
      if (clarity) { if (next.analytics) clarity.grant(); else clarity.deny(); }
    },
    /**
     * Sends an event to Google, only with consent.
     * @param {string} name The GA4 name.
     * @param {object} params The fields of the event.
     * @returns {boolean} true when the event was passed on.
     */
    track(name, params) { return google ? google.track(name, params) : false; },
    /**
     * Whether the visitor allows a category at this moment.
     * @param {string} category "analytics" or "marketing".
     * @returns {boolean} true while the visitor allows it.
     */
    isGranted(category) { return choice[category] === true; },
    /**
     * Whether a script of Google was requested (only after consent).
     * @returns {boolean} true when a script of Google was requested.
     */
    isLoaded() { return Boolean(google && google.isLoaded()); },
    /**
     * Whether the Clarity script was requested (only after consent, never for staff).
     * @returns {boolean} true when the Clarity script was requested.
     */
    isClarityLoaded() { return Boolean(clarity && clarity.isLoaded()); },
  };
  const pageEvents = parseEvents(body.getAttribute('data-shop-events'));
  const listItems = new Map();
  const cartItems = new Map();
  let checkoutEvent = null;
  for (const event of pageEvents) {
    const items = Array.isArray(event.params.items) ? event.params.items : [];
    if (event.name === 'view_item_list') for (const item of items) listItems.set(item.item_id, item);
    if (event.name === 'view_cart') for (const item of items) cartItems.set(item.item_id, item);
    if (event.name === 'begin_checkout') checkoutEvent = event;
  }
  let pageEventsSent = false;
  // Purchases of this page that one of the two did not get, because its category was not allowed yet.
  let unconverted = [];
  let unmeasured = [];

  /**
   * Sends the events of this page, once. When the other category is allowed only after that, on this same page, its service still gets
   * the purchase. A container needs no help: it reads the earlier events of the page itself when it loads.
   * @returns {void}
   */
  function sendPageEvents() {
    const converts = google.convertsDirectly();
    const measures = google.measures();
    if (pageEventsSent) {
      if (converts) for (const event of unconverted.splice(0)) google.convert(event.params);
      if (measures) for (const event of unmeasured.splice(0)) google.measurePurchase(event.params);
      return;
    }
    pageEventsSent = true;
    const events = withoutRepeatedPurchases(storage, pageEvents);
    const purchases = events.filter((event) => event.name === 'purchase');
    if (!converts) unconverted = purchases;
    // Not with a container: it would see the second event as a second purchase.
    if (!measures && converts) unmeasured = purchases;
    for (const event of events) tracker.track(event.name, event.params);
  }

  /**
   * Applies a choice and sends the events of the page once a service that takes them is allowed.
   * @param {{ analytics: ?boolean, marketing: ?boolean }} next The choice per category.
   * @returns {void}
   */
  function use(next) {
    tracker.apply(next);
    if (google && google.isActive()) sendPageEvents();
  }

  /**
   * What the banner and the settings window need, with the choice as it is stored now.
   * @returns {{ privacyUrl: string, offered: string[], current: ?ConsentRecord, onChoice: Function }} The options.
   */
  function consentOptions() {
    return { privacyUrl: setting('data-privacy-url') || '#', offered, current: readConsentRecord(storage), onChoice: (next) => { writeConsent(storage, next); use(next); } };
  }

  const earlier = readConsentRecord(storage);
  if (earlier) use(earlier);
  // Also when a category was added after the earlier choice: that one was never asked, and stays off until there is an answer.
  if (!earlier || offered.some((category) => earlier[category] === null)) showConsentBanner(doc, consentOptions());

  doc.addEventListener('click', (event) => {
    const target = event.target && event.target.closest ? event.target : null;
    if (!target) return;
    if (target.closest('[data-consent-settings]')) { showConsentSettings(doc, consentOptions()); return; }
    const link = target.closest('.product-card a.product-name, .product-card a.product-image');
    if (!link) return;
    const form = link.closest('.product-card').querySelector('form[data-item]');
    const read = form ? itemFromForm(form) : null;
    if (!read) return;
    const listed = listItems.get(read.item.item_id);
    const item = { ...read.item, ...(listed ? { item_list_name: listed.item_list_name, index: listed.index } : {}) };
    delete item.quantity;
    tracker.track('select_item', { item_list_name: item.item_list_name, items: [item] });
  });

  doc.addEventListener('submit', (event) => {
    const form = event.target;
    if (!form || !form.closest) return;
    const action = form.querySelector('input[name="action"]');
    if (form.hasAttribute('data-item') && action && action.value === 'add') {
      const read = itemFromForm(form);
      if (read) tracker.track('add_to_cart', { currency: 'EUR', value: Math.round((read.item.price || 0) * read.quantity * 100) / 100, placement: form.classList.contains('product-order') ? 'productpagina' : 'kaart', items: [read.item], transport_type: 'beacon' });
    } else if (action && action.value === 'remove') {
      const code = form.querySelector('input[name="code"]');
      const known = code && cartItems.get(code.value);
      if (known) tracker.track('remove_from_cart', { currency: 'EUR', value: Math.round((known.price || 0) * (known.quantity || 1) * 100) / 100, items: [known], transport_type: 'beacon' });
    } else if (form.hasAttribute('data-shop-checkout') && checkoutEvent) {
      const shipping = form.querySelector('input[name="shippingMethod"]:checked') || form.querySelector('input[type="hidden"][name="shippingMethod"]');
      const payment = form.querySelector('input[name="paymentMethod"]:checked') || form.querySelector('input[name="paymentMethod"]');
      const base = { currency: 'EUR', value: checkoutEvent.params.value, items: checkoutEvent.params.items };
      if (shipping && shipping.value) tracker.track('add_shipping_info', { ...base, shipping_tier: shipping.value, transport_type: 'beacon' });
      if (payment && payment.value) tracker.track('add_payment_info', { ...base, payment_type: payment.value, transport_type: 'beacon' });
    }
  });
  return tracker;
}

if (typeof document !== 'undefined' && document.body) startAnalytics({ window, document, storage: safeStorage(window) });
