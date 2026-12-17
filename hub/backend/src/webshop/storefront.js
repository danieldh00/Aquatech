// Eigen webshop (stap 1, alleen lezen): openbare, server-side opgebouwde
// pagina's voor de artikelen uit de voorraad: startpagina, hoofdcategorie
// (/groep/), categorie, zoeken (/zoeken/) en productpagina (/product/<slug>/, zoals WooCommerce). Geen winkelwagen
// of betaling; wel inloggen en registreren (accounts.js: dezelfde accounts als de planner). De shop is een Express-router die op een eigen
// domein of onder een pad (bijv. de hoofdmap /) kan worden gemonteerd en alleen
// de gegevenslaag (storefront-data.js) nodig heeft; daardoor later ook als
// eigen container te draaien. Staat uit tot de instelling `storefront` aan is.
const fs = require('fs');
const path = require('path');
const express = require('express');
const { FRONTEND_DIR } = require('../paths');
const { createRateLimiter } = require('../beveiliging/rate-limit');
const { searchProducts } = require('./search');
const { looksLikeBot } = require('./funnel');
const { registerAddressRoute, normalizePostcode, addressCandidates } = require('../platform/address-lookup');
const { clientKey } = require('../beveiliging/auth');
const ContactForm = require('./contact');
const { catchAsync } = require('../platform/error-report');
const { createStorefrontData } = require('./storefront-data');
const { withVatNumber } = require('./storefront-vat-evidence');
const { homePage, aboutPage, contactPage, contentPage, renderWith, groupPage, categoryPage, searchPage, productPage, notFoundPage } = require('./storefront-pages');
const { productPageModel, browsePageModel, searchPageModel } = require('./storefront-vue-model');
const { applySpecFilters } = require('./storefront-spec-filters');
const { cartPageModel } = require('./storefront-vue-cart-model');
const { contactPageModel } = require('./storefront-vue-contact-model');
const { wholesalePageModel } = require('./storefront-vue-wholesale-model');
const { homePageModel } = require('./storefront-vue-home-model');
const { contentPageModel, aboutPageModel, knowledgeIndexModel, articleModel, adviceIndexModel, landingModel } = require('./storefront-vue-cms-model');
const AccountModels = require('./storefront-vue-account-model');
const OrderModels = require('./storefront-vue-order-model');
const { DEFAULT_SITE } = require('./shop-content');
const { wantsBusiness, sanitizeBusinessProfile } = require('./business-profile');
const { projectListsPage, projectListPage, quoteFormPage } = require('./storefront-project-list-pages');
const { shopQuotesPage, shopQuotePage } = require('./storefront-shop-quote-pages');
const { loginPage, registerPage, accountPage, plannerPage, forgotPage, resetPage, verifyPage, checkMailPage } = require('./storefront-account-pages');
const { shippingHint, cartPage, checkoutPage, checkoutLoginPage, orderPage, ordersPage, guestNoAccessPage, guestLinkInvalidPage } = require('./storefront-order-pages');
const { rememberGrant } = require('./guest-orders');
const { requestScope } = require('./shop-api');
const { wholesalePage, orderableProducts } = require('./storefront-wholesale-pages');
const Wholesale = require('./wholesale');
const { returnsBlock } = require('./storefront-return-pages');
const { legalDefaults, LEGAL_SLUGS, LEGAL_TITLES } = require('./legal-pages');
const Knowledge = require('./storefront-knowledge-core');
const KnowledgePages = require('./storefront-knowledge');
const Shipping = require('./shipping');
const DeliveryTimes = require('./delivery-times');
const DeliveryRules = require('./delivery-rules');
const Vat = require('./vat');
const { validPaymentId, cleanPublicUrl, sanitizePayment } = require('./mollie');
const Analytics = require('./shop-analytics');
const Seo = require('./seo');
const VatDisplay = require('./vat-display');
const { rememberList, lastListPath, readCart, writeCart, applyCartAction, cartActionRejected, addCartLines, setCartLines, plannedLinesFrom, convertPlannedQty, MAX_QTY } = require('./storefront-cart');
const { deliverySameOf } = require('./web-orders');
const { visibleFor: packagingVisibleFor } = require('../artikelen/packagings');
const { inspectSlip, MAX_SLIP_BYTES } = require('./order-slips');
const { cspWith: captchaCspWith } = require('../beveiliging/captcha');

/** Inhoud wanneer er geen opslag is: de standaardblokken, geen eigen pagina's. */
const DEFAULT_CONTENT = { site: DEFAULT_SITE, pages: [] };

/** Content-Security-Policy van de shop: alleen de eigen scripts voor de keuzelijsten van subartikelen en het afrekenen (die laatste vraagt het adres bij een postcode op bij onze eigen server); afbeeldingen van de webshop komen van https-adressen. */
const STOREFRONT_CSP = [
  "default-src 'none'", "script-src 'self'", "connect-src 'self'", "style-src 'self'", "img-src 'self' https:", "font-src 'self'",
  "base-uri 'none'", "form-action 'self'", "frame-ancestors 'none'",
].join('; ');

const SHARED_DIR = path.join(FRONTEND_DIR, 'shared');
/** Vaste bestanden die de shop serveert (pad onder assets/ → bestand en type). */
const ASSETS = {
  'brand.css': { file: path.join(SHARED_DIR, 'brand.css'), type: 'text/css; charset=utf-8' },
  'winkel.css': { file: path.join(__dirname, 'storefront.css'), type: 'text/css; charset=utf-8' },
  'zoeksuggesties.js': { file: path.join(__dirname, 'storefront-suggest.js'), type: 'text/javascript; charset=utf-8' },
  'menu.js': { file: path.join(__dirname, 'storefront-menu.js'), type: 'text/javascript; charset=utf-8' },
  'btw-wissel.js': { file: path.join(__dirname, 'storefront-vat-switch.js'), type: 'text/javascript; charset=utf-8' },
  'kaartaantal.js': { file: path.join(__dirname, 'storefront-card-qty.js'), type: 'text/javascript; charset=utf-8' },
  'subartikelen.js': { file: path.join(__dirname, 'storefront-sub-items.js'), type: 'text/javascript; charset=utf-8' },
  'adres.js': { file: path.join(SHARED_DIR, 'address-lookup.js'), type: 'text/javascript; charset=utf-8' },
  'afrekenen.js': { file: path.join(__dirname, 'storefront-checkout.js'), type: 'text/javascript; charset=utf-8' },
  'captcha.js': { file: path.join(SHARED_DIR, 'captcha.js'), type: 'text/javascript; charset=utf-8' },
  'analytiek.js': { file: path.join(__dirname, 'storefront-analytics.js'), type: 'text/javascript; charset=utf-8' },
  'winkelwagen.js': { file: path.join(__dirname, 'storefront-cart-page.js'), type: 'text/javascript; charset=utf-8' },
  'pakbon.js': { file: path.join(__dirname, 'storefront-slip.js'), type: 'text/javascript; charset=utf-8' },
  'groothandel.js': { file: path.join(__dirname, 'storefront-wholesale.js'), type: 'text/javascript; charset=utf-8' },
  'account-link.js': { file: path.join(__dirname, 'storefront-account-link.js'), type: 'text/javascript; charset=utf-8' },
  'favicon.png': { file: path.join(SHARED_DIR, 'icons', 'favicon-48.png'), type: 'image/png' },
};
/** Afbeeldingen van de shop zelf (logo, hero, merken, pictogrammen) uit de map assets/ naast dit bestand. */
const IMAGE_TYPES = { '.png': 'image/png', '.jpg': 'image/jpeg', '.webp': 'image/webp', '.svg': 'image/svg+xml' };
for (const name of fs.readdirSync(path.join(__dirname, 'assets'))) {
  const type = IMAGE_TYPES[path.extname(name)];
  if (type) ASSETS[name] = { file: path.join(__dirname, 'assets', name), type };
}
/** Paden waar een formulier naartoe mag posten (inloggen, registreren, uitloggen, planner, wachtwoord vergeten en herstellen, e-mail bevestigen). */
/** Het contactformulier (ADR 0124): altijd toegestaan, zonder verzender antwoordt de route zelf met 503. */
const CONTACT_POST = /^\/contact\/?$/;
const ACCOUNT_POSTS = /^\/(__shop-vm\/planner|account\/projectlijsten\/[0-9a-f-]{36}\/(?:winkelwagen|verwijderen)|account\/offertes\/[0-9a-f-]{36}\/akkoord|inloggen|registreren|uitloggen|planner|account\/zakelijk|account\/bevestigen|wachtwoord-vergeten|wachtwoord-herstellen|e-mail-bevestigen)\/?$/;
/** Paden waar de winkelwagen, het groothandelsvenster, het afrekenformulier, de webhook van Mollie en het retourformulier (met intrekken) naartoe posten. */
const ORDER_POSTS = /^\/(__shop-vm\/(?:afrekenen|bestelling\/[^/]+\/(?:account|retour(?:\/[^/]+\/intrekken)?|pakbon))|winkelwagen(?:\/(?:planner|offerte|samen|projectlijst))?|afrekenen|groothandel|mollie\/webhook\/[^/]+|bestelling\/[^/]+\/(?:opnieuw|wijzigen|retour(?:\/[^/]+\/intrekken)?|pakbon|account))\/?$/;
/** Hoeveel producten de suggesties onder het zoekveld tonen. */
const SUGGESTION_COUNT = 6;
/** Pad van het aanvraagformulier voor een zakelijk account op de startpagina. */
/** Het adres waarop Mollie een wijziging van een betaling meldt. */
const MOLLIE_WEBHOOK = /^\/mollie\/webhook\/[^/]+\/?$/;
const REQUEST_POST = /^\/zakelijk-aanvraag\/?$/;
/** Het formulier "Mail mij als hij weer binnen is" (voorraadmelding). */
const ALERT_POST = /^\/voorraadmelding\/?$/;
/** Aantal bestellingen per pagina in de bestelhistorie van een klant. */
const HISTORY_PAGE = 25;
const FONT_FILE = /^montserrat-latin-(400|600|700|800)-normal\.woff2$/;

/**
 * Maakt de router van de webshop.
 * @param {{ data?: object, addressLookup?: object, addressGuard?: object, db: object, tenantId: string, settingsFor: Function, accounts?: object, content?: object, itemImages?: object, itemDocuments?: object, previewAllowed?: Function, orders?: object, orderMail?: object, orderInvoices?: object, returns?: object, payments?: object, vies?: object, onOrder?: Function, onReturn?: Function, featureOn?: Function, orderSlips?: object, guestOrders?: object, stockAlerts?: object, searchMisses?: object, funnel?: object, quoteRequests?: object, contact?: object, captcha?: object, captchaGate?: Function, onQuoteRequest?: Function, onSlip?: Function, onGuestAccount?: Function, onContact?: Function }} options featureOn(id) = of een onderdeel uit Modules aan staat; data = de gegevenslaag met de catalogus (storefront-data.js; zonder een eigen met de standaard categorieboom), addressLookup = de opzoekdienst voor adressen (platform/address-lookup.js; zonder vult het afrekenformulier niets automatisch in), addressGuard = de adrescontrole (zonder wordt een Nederlands adres niet gecontroleerd), db = database, tenantId = omgeving waarvan de artikelen getoond worden, settingsFor(tenantId) = instellingen van die omgeving (leest `storefront` en `shopOrdering`), accounts = de accountfuncties (shop-accounts.js; zonder geen inloggen), content = de opgeslagen inhoud uit Beheer (shop-content.js; zonder geldt de standaard), itemImages = de afbeeldingen bij artikelen (item-images.js; zonder alleen de adressen van de webshopproducten), itemDocuments = de PDF's bij artikelen (item-documents.js; zonder geen downloads op de productpagina), previewAllowed(req) = of dit verzoek een beheerder is die het concept mag bekijken (`?voorbeeld=1`), orders = de bestelopslag (web-orders.js; zonder geen bestellen), orderMail = de bevestigingsmail (web-orders-mail.js), orderInvoices = de facturen bij bestellingen (web-order-invoices.js; voor de factuur in de bestelhistorie), orderSlips = de pakbonnen van klanten bij dropshipping (order-slips.js; zonder geen uploaden), returns = de retouropslag (web-returns.js; zonder geen retourneren in het account), guestOrders = de toegang van gasten tot hun bestelling (guest-orders.js; zonder geen bestellen als gast), stockAlerts = de voorraadmeldingen (stock-alerts.js; zonder geen formulier "Mail mij als hij weer binnen is"), searchMisses = de teller van zoektermen zonder resultaat (search-misses.js; zonder wordt dat niet bijgehouden), funnel = de eigen koopfunneltelling (funnel.js; zonder wordt er niet geteld), quoteRequests = de offerteaanvragen vanuit de winkelwagen (quote-requests.js; zonder geen knop Offerte aanvragen), contact = het versturen van het contactformulier (contact.js of api-contact.js; zonder toont de contactpagina alleen bellen en mailen), payments = het online betalen (web-payments.js; zonder alleen op rekening), vies = de controle van btw-nummers bij VIES (vies.js; zonder wordt verlegd zonder die controle), captcha = de onzichtbare captcha (beveiliging/captcha.js; zonder geen controle) en captchaGate(req, tenantId, actie, token) = de controle van een formulier met auditlog (server.js), onOrder(req, order) = aanroep na een geplaatste bestelling (auditlog) en onQuoteRequest(req, offerte, klant, gemeld) = aanroep na een offerteaanvraag (auditlog) en onReturn(req, retour) = aanroep na een aangevraagde retour (auditlog) en onSlip(req, order, action) = aanroep na het uploaden of verwijderen van een pakbon (auditlog) en onContact(req, onderwerp) = aanroep na een verstuurd contactbericht (auditlog, zonder gegevens van de bezoeker) en onGuestAccount(req, order, user) = aanroep nadat een gast na zijn bestelling een account maakte en de bestelling eraan is gekoppeld (auditlog).
 * @returns {Function} Express-router, te monteren met app.use('/', router) (zie server.js).
 */
function createStorefront({ addressLookup = null, addressGuard = null, db, tenantId, settingsFor, accounts = null, content = null, data = createStorefrontData(db), itemImages = null, itemDocuments = null, previewAllowed = () => false, orders = null, orderEdit = null, projectLists = null, orderMail = null, orderInvoices = null, orderSlips = null, returns = null, guestOrders = null, stockAlerts = null, searchMisses = null, funnel = null, quoteRequests = null, contact = null, featureOn = () => true, payments = null, vies = null, captcha = null, captchaGate = null, onOrder = () => {}, onQuoteRequest = () => {}, onReturn = () => {}, onSlip = () => {}, onGuestAccount = () => {}, onContact = () => {} }) {
  // Een async route die een fout gooit gaat naar de foutafhandeling in plaats van te blijven hangen.
  const router = catchAsync(express.Router());
  const limiter = createRateLimiter({ windowMs: 60 * 1000, max: 240, keyFn: clientKey });
  // Shop op de webshop-API van de nieuwe stack (ADR 0061): de accounts lezen de shopsessie per verzoek in (resolve).
  const apiMode = Boolean(accounts && accounts.resolve);

  /**
   * Stuurt een bestand (CSS, afbeelding, lettertype). Met `?v=<versie>` in het
   * adres (zo linkt elke pagina) een jaar cache, want een nieuwe versie heeft een
   * ander adres; zonder versie maar 5 minuten, zodat een oude CSS niet blijft hangen.
   * @param {object} res Het antwoord.
   * @param {string} file Pad van het bestand.
   * @param {string} type Content-Type.
   * @param {boolean} versioned Of het adres een versie bevat.
   * @param {number} unversionedSeconds Hoe lang (s) zonder versie in het adres gecachet mag worden.
   * @returns {void}
   */
  const sendAsset = (res, file, type, versioned, unversionedSeconds = 300) => {
    res.setHeader('Cache-Control', versioned ? 'public, max-age=31536000, immutable' : `public, max-age=${unversionedSeconds}`);
    res.type(type);
    fs.createReadStream(file).on('error', () => res.status(404).end()).pipe(res);
  };

  /**
   * Het volledige webadres van de shop (met slash achteraan) voor canonical-links, de sitemap, de feeds en de links in
   * mails (wachtwoord herstellen, e-mail bevestigen): alleen het webadres uit Beheer (Betalen), nooit de Host-kop van het
   * verzoek, want die kan een bezoeker zelf kiezen (W-07; anders een vreemd domein in canonical/sitemap of in een herstellink).
   * @param {object} req Het verzoek (niet gebruikt; de vorm blijft gelijk voor de aanroepers).
   * @returns {string} Het webadres, leeg zolang het niet is ingevuld (dan geen canonical, sitemap, feeds of mail-links).
   */
  const publicBaseUrl = (req) => {
    const payment = settingsFor(tenantId).get('shopPayment');
    return cleanPublicUrl(payment && payment.publicUrl);
  };
  /**
   * De instelling `shopShipping`: uit de API als de shop daarop draait en de API hem meestuurt (ADR 0123), anders de eigen instelling.
   * @returns {*} De (nog niet gesaneerde) instelling.
   */
  const shippingSetting = () => (data.shippingSetting && data.shippingSetting(tenantId)) || settingsFor(tenantId).get('shopShipping');
  /**
   * De instelling `shopSeo`: uit de API als de shop daarop draait en de API hem meestuurt (ADR 0123), anders de eigen instelling.
   * @returns {*} De (nog niet gesaneerde) instelling.
   */
  const seoSetting = () => (data.seoSetting && data.seoSetting(tenantId)) || settingsFor(tenantId).get('shopSeo');
  /**
   * Staat de shop open voor zoekmachines? Alleen met de vrijgaveschakelaar (Beheer > Webshop > Zoekmachines) én een ingevuld webadres.
   * Zolang dat niet zo is: noindex op elke pagina, robots.txt blokkeert alles en sitemap en feeds bestaan niet.
   * @param {object} req Het verzoek.
   * @returns {boolean} true als zoekmachines de shop mogen opnemen.
   */
  const indexingOpen = (req) => Seo.indexingOn(seoSetting(), publicBaseUrl(req));
  /**
   * De vaste pagina's van de shop (Over ons, de pagina's uit Beheer en de juridische pagina's) met slug en titel.
   * @param {object} req Het verzoek.
   * @returns {{ slug: string, title: string }[]} De pagina's.
   */
  const infoPagesOf = (req) => {
    const own = contentOf(req).pages.filter((page) => Knowledge.typeOf(page) === 'informatie').map((page) => ({ slug: page.slug, title: page.title, description: page.description || '' }));
    const legal = LEGAL_SLUGS.filter((slug) => !own.some((page) => page.slug === slug)).map((slug) => ({ slug, title: LEGAL_TITLES[slug] }));
    return [...(own.some((page) => page.slug === 'over-ons') ? [] : [{ slug: 'over-ons', title: 'Over ons' }]), ...own, ...legal];
  };
  /**
   * De adressen van de kennisbank voor de sitemap: de overzichten (alleen met inhoud), de artikelen en de landingspagina's.
   * @param {object} req Het verzoek.
   * @returns {{ path: string }[]} De adressen.
   */
  const knowledgeEntriesOf = (req) => {
    const { pages } = contentOf(req);
    const today = Knowledge.todayOf();
    const articles = Knowledge.articlesOf(pages, today);
    const landings = Knowledge.landingsOf(pages, today);
    return [
      ...(articles.length ? [{ path: 'kennisbank/' }] : []),
      ...Object.keys(Knowledge.RUBRIEK_TITLES).filter((rubriek) => articles.some((page) => page.rubriek === rubriek)).map((rubriek) => ({ path: `kennisbank/${rubriek}/` })),
      ...(landings.length ? [{ path: 'advies/' }] : []),
      ...[...articles, ...landings].map((page) => ({ path: Knowledge.pagePathOf(page) })),
    ];
  };
  /**
   * Stuurt een tekstbestand voor zoekmachines of AI-zoekers (robots.txt, sitemap, llms.txt, productfeed) met een uur cache.
   * @param {object} res Het antwoord.
   * @param {string} type Content-Type.
   * @param {?string} body De inhoud, of null als het webadres van de shop onbekend is (dan 404).
   * @returns {void}
   */
  const sendSeoFile = (res, type, body) => {
    if (body == null) { res.status(404).end(); return; }
    res.setHeader('Cache-Control', 'public, max-age=3600');
    res.setHeader('Vary', 'Host, X-Forwarded-Proto');
    res.type(type).send(body);
  };

  /**
   * Sets the page headers (X-Robots-Tag, Cache-Control) and gives the shop flags of this visitor for renderWith.
   * @param {object} req The request.
   * @param {object} res The response.
   * @param {number} status The HTTP status.
   * @returns {{ preview: boolean, flags: object }} Whether this is a preview and the flags (see renderWith in storefront-pages.js).
   */
  const pageStateOf = (req, res, status) => {
    const preview = isPreview(req);
    const ordering = orderingOn();
    res.status(status);
    const indexing = !preview && indexingOpen(req);
    if (!indexing) res.setHeader('X-Robots-Tag', 'noindex');
    if (preview) res.setHeader('Cache-Control', 'no-store');
    else if (!res.getHeader('Cache-Control')) res.setHeader('Cache-Control', ordering ? 'private, no-cache' : 'no-cache');
    // Een zakelijke klant ziet overal prijzen excl. btw; die pagina's zijn persoonlijk en worden niet gedeeld.
    const viewer = accounts ? accounts.viewer(req) : null;
    const business = Boolean(viewer) && viewer.customerGroup === 'zakelijk';
    // Een medewerker of beheerder krijgt de knop naar het beheer; die pagina's zijn persoonlijk en worden niet gedeeld.
    // Someone signed in to the shop is judged by that account alone: a staff app session in the same browser never makes a shop customer staff (TAK-0170).
    const staff = viewer ? viewer.isStaff : Boolean(accounts && accounts.appStaff && accounts.appStaff(req));
    if (business || (staff && !preview)) res.setHeader('Cache-Control', 'private, no-store');
    const flags = { indexing, baseUrl: preview ? '' : publicBaseUrl(req), analytics: preview ? '' : analyticsIdOf(), clarity: preview ? '' : clarityIdOf(), captcha: preview ? '' : captchaKeyOf(), footerMethods: sanitizePayment(settingsFor(tenantId).get('shopPayment')).footerMethods, ordering, cartCount: ordering ? (req.pendingCart || readCart(req)).reduce((total, line) => total + line.qty, 0) : 0, business, exclVat: VatDisplay.showsExcl(req, business), staff, canStock: Boolean(viewer) && viewer.isStaff && viewer.canStock, wholesale: ordering && business && viewer.wholesale, businessForm: Boolean(orderMail && orderMail.businessRequestReady && orderMail.businessRequestReady(tenantId)), businessSent: ['ja', 'fout'].includes(req.query.aanvraag) ? req.query.aanvraag : '' };
    return { preview, flags };
  };
  /**
   * Builds an HTML page with the content from Beheer and sends it with the shop headers.
   * @param {object} req The request.
   * @param {object} res The response.
   * @param {number} status The HTTP status.
   * @param {Function} render Function without arguments that builds the page (HTML).
   * @returns {void}
   */
  const sendPage = (req, res, status, render) => {
    const { preview, flags } = pageStateOf(req, res, status);
    const html = renderWith(contentOf(req), render, flags);
    const plannerWith = html.replace(/<!--planner:([^>]*)-->/g, (_, root) => (plannerOn() ? `<li class="nav-planner"><a href="${root}planner/">Planner</a></li>` : ''));
    // De plannerpromotie (startpagina en beregeningscategorieën) verschijnt alleen als de planner aan staat.
    const withPlanner = plannerWith.replace(/<!--planner-promo:([^>]*)-->/g, (_, root) => (plannerOn() ? `<section class="planner-promo"><div class="wrap"><div class="planner-promo-card"><div class="planner-promo-top"><div><h2>Ontwerp je beregening gratis</h2><p>Teken je tuin in onze planner en bestel de complete materiaallijst in één keer.</p></div><a class="button" href="${root}planner/">Naar de planner <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a></div><ol class="planner-promo-steps"><li><span class="planner-promo-num">1</span><div><b>Teken je tuin</b><span>Upload een foto of plattegrond, of teken zelf.</span></div></li><li><span class="planner-promo-num">2</span><div><b>Sproeiers plaatsen</b><span>De planner rekent druk, debiet en zones uit.</span></div></li><li><span class="planner-promo-num">3</span><div><b>Bestel alles in één keer</b><span>Complete materiaallijst direct in je winkelwagen.</span></div></li></ol></div></div></section>` : ''));
    // In een voorbeeld blijven de menu- en categorielinks in het concept, ook voor categorieën die er alleen in staan.
    // Ook het zoekformulier houdt de voorbeeldstatus vast (verborgen veld), anders valt een zoekopdracht terug op de gepubliceerde boom.
    const inPreview = withPlanner
      .replace(/href="((?:\.\.?\/)*(?:categorie|groep)\/[^"?#]*)"/g, 'href="$1?voorbeeld=1"')
      .replace(/(<form class="shop-search"[^>]*>)/, '$1<input type="hidden" name="voorbeeld" value="1">');
    res.type('html').send(preview ? inPreview : withPlanner);
  };
  /**
   * Het actieve GA4-meet-ID van de shop (instelling shopAnalytics: aan en een geldig ID).
   * @returns {string} Het meet-ID, leeg als er niet gemeten mag worden.
   */
  const analyticsIdOf = () => Analytics.activeMeasurementId(settingsFor(tenantId).get('shopAnalytics'));
  /**
   * Het actieve Clarity-project-ID van de shop (instelling shopClarity: aan en een geldig ID).
   * @returns {string} Het project-ID, of leeg.
   */
  const clarityIdOf = () => Analytics.activeClarityId(settingsFor(tenantId).get('shopClarity'));
  /**
   * De sitesleutel van de onzichtbare captcha van de shop (instelling captcha met geheim en aan).
   * @returns {string} De sitesleutel, leeg als de captcha uit staat.
   */
  const captchaKeyOf = () => {
    const open = captcha ? captcha.publicOf(tenantId) : null;
    return open ? open.siteKey : '';
  };
  /**
   * Wat de shop nu werkelijk gebruikt, voor de cookieverklaring: alleen diensten die aan staan worden genoemd.
   * @returns {{ analytics: boolean, clarity: boolean, captcha: boolean, guestOrders: boolean, onlinePayment: boolean }} Per dienst of de shop hem laadt of gebruikt.
   */
  const cookieServicesOf = () => ({
    analytics: Boolean(analyticsIdOf()),
    clarity: Boolean(clarityIdOf()),
    captcha: Boolean(captchaKeyOf()),
    guestOrders: Boolean(guestOrders) && Boolean(payments) && payments.guestCheckoutAllowed(tenantId),
    onlinePayment: Boolean(payments) && payments.optionsFor(tenantId, null).includes('online'),
  });
  /**
   * Controleert de onzichtbare captcha van een formulier van de shop (alleen als hij aan staat).
   * @param {object} req Het verzoek met het formulier in req.body.
   * @param {string} action De actie van het formulier (zie ACTIONS in beveiliging/captcha.js).
   * @returns {Promise<{ ok: boolean, status?: number, message?: string }>} De uitkomst; bij een weigering de HTTP-status en een leesbare melding.
   */
  const humanCheck = async (req, action) => (captchaGate ? captchaGate(req, tenantId, action, req.body && req.body.captchaToken) : { ok: true });

  /**
   * Of dit verzoek het concept van de inhoud moet tonen: `?voorbeeld=1` door een beheerder.
   * @param {object} req Het verzoek.
   * @returns {boolean} true bij een voorbeeld.
   */
  const isPreview = (req) => req.query.voorbeeld === '1' && Boolean(content) && previewAllowed(req);

  /**
   * Telt een stap van de koopfunnel (funnel.js), anoniem. Medewerkers, voorbeelden en robots tellen niet mee en een fout in de telling
   * stoort de pagina nooit.
   * @param {object} req Het verzoek.
   * @param {string} step De stap (bijv. 'product', 'cart', 'order').
   * @returns {void}
   */
  const track = (req, step) => {
    if (!funnel || isPreview(req) || looksLikeBot(req)) return;
    try {
      const viewer = accounts ? accounts.viewer(req) : null;
      if (viewer && viewer.isStaff) return;
      funnel.count(tenantId, step);
    } catch (error) { console.error(`Funneltelling (${step}) mislukt: ${error.message}`); }
  };
  /**
   * De catalogus voor dit verzoek: met het concept van de menuboom bij een voorbeeld (`?voorbeeld=1`), anders de gepubliceerde.
   * @param {object} req Het verzoek.
   * @returns {object} De catalogus (zie buildCatalog).
   */
  const catalogOf = (req) => data.catalogOf(tenantId, { preview: isPreview(req), stale: Boolean(req.catalogStaleOk) });
  /**
   * De inhoud uit Beheer waarmee een pagina wordt getekend (gepubliceerd, of het concept bij een voorbeeld).
   * @param {object} req Het verzoek.
   * @returns {{ site: object, pages: object[] }} Blokken en pagina's.
   */
  const contentOf = (req) => (content ? content.publicContent(tenantId, { preview: isPreview(req) }) : DEFAULT_CONTENT);
  /**
   * Of het kopje Planner (aanmelden en doorgaan naar de planner) aan staat.
   * @returns {boolean} true als de instelling shopPlanner aan staat en de shop accounts heeft.
   */
  const plannerOn = () => Boolean(accounts) && settingsFor(tenantId).get('shopPlanner') !== false;
  /** Prijsberekeningen van verpakkingen voor lijstpagina's, per catalogus bewaard (zie packagingsForMany). */
  const packagingPriceCache = new WeakMap();
  /**
   * Of bestellen aan staat: de instelling shopOrdering, met accounts en een bestelopslag.
   * @returns {boolean} true als klanten mogen bestellen.
   */
  const orderingOn = () => Boolean(orders) && Boolean(accounts) && settingsFor(tenantId).get('shopOrdering') === true;

  /**
   * De verpakkingen (doos, pallet) die deze bezoeker bij artikelen mag kiezen, met de prijs per verpakking en de stuksprijs uit de
   * winkelwagenberekening (dezelfde regels voor btw, klantgroep en kortingen). Alleen actieve verpakkingen die voor de klantgroep van de
   * bezoeker zichtbaar zijn. Eén prijsberekening voor alle artikelen samen; artikelen zonder zichtbare verpakking kosten niets extra.
   * A staff member (owner's wish, TAK-0135) also sees the packagings for business customers, labelled "(alleen zakelijk)" and at the
   * business price, so a packaging that is not for everyone is never invisible to the people who maintain it. Such a choice has
   * `staffOnly` and is display-only: the cart prices per visitor and would refuse it.
   * @param {object} req Het verzoek (voor de klantgroep van de bezoeker).
   * @param {string[]} itemCodes Artikelcodes (bij een artikelgroep: van het getoonde subartikel).
   * @param {?object} [catalog] De catalogus van de lijstpagina: de prijsberekening wordt zolang bewaard als die catalogus geldt (leeg = altijd opnieuw rekenen).
   * @returns {Map<string, { packCode: string, cartCode: string, name: string, factor: number, price: number, priceIncl: number, unitPrice: ?number, inStock: boolean }[]>} Per artikelcode de keuzes, kleinste eerst (zonder keuze ontbreekt de code).
   */
  const packagingsForMany = (req, itemCodes, catalog = null) => {
    const result = new Map();
    if (!orders || !accounts || !orderingOn() || !data.packagingsOf || !itemCodes.length) return result;
    const viewer = accounts.viewer(req);
    const group = viewer && viewer.customerGroup === 'zakelijk' ? 'zakelijk' : '';
    const wholesale = viewer && viewer.wholesale ? { discountPct: viewer.wholesaleDiscount } : null;
    const all = data.packagingsOf(tenantId, itemCodes);
    // A staff member also sees what a business customer sees (TAK-0135); a guest's own view stays unchanged.
    const staff = group !== 'zakelijk' && (viewer ? viewer.isStaff : Boolean(accounts.appStaff && accounts.appStaff(req)));
    const visibleOf = new Map();
    const staffOnlyOf = new Map();
    for (const itemCode of itemCodes) {
      const packagings = all.get(itemCode) || [];
      const visible = packagings.filter((packaging) => packagingVisibleFor(packaging.audience, { group, wholesale: Boolean(wholesale) }));
      if (visible.length) visibleOf.set(itemCode, visible);
      const staffOnly = staff ? packagings.filter((packaging) => !visible.includes(packaging) && packagingVisibleFor(packaging.audience, { group: 'zakelijk' })) : [];
      if (staffOnly.length) staffOnlyOf.set(itemCode, staffOnly);
    }
    if (!visibleOf.size && !staffOnlyOf.size) return result;
    /**
     * Prices a set of articles with their packagings for one customer group; the outcome is kept with the catalogue of the page.
     * @param {Map<string, object[]>} packagingsByCode Per article code the packagings to price.
     * @param {string} priceGroup The customer group ('zakelijk' or empty).
     * @param {?{ discountPct: number }} wholesaleTerms The wholesale terms of the visitor, or null.
     * @returns {{ lines: object[], pricesExcl: boolean }} The priced lines (see priceCart).
     */
    const priceSet = (packagingsByCode, priceGroup, wholesaleTerms) => {
      const wanted = [];
      for (const [itemCode, packagings] of packagingsByCode) wanted.push({ code: itemCode, qty: 1 }, ...packagings.map((packaging) => ({ code: `${itemCode}@${packaging.code}`, qty: 1 })));
      // Met de catalogus van de pagina (lijsten) blijft de prijsberekening bewaard zolang die catalogus geldt: een categorie- of zoekpagina
      // rekent dan niet bij elk bezoek opnieuw, en een wijziging van prijzen of kortingen bouwt de catalogus (en dit) vanzelf opnieuw op.
      const cacheKey = `${priceGroup}|${wholesaleTerms ? wholesaleTerms.discountPct : ''}|${wanted.map((entry) => entry.code).join(',')}`;
      const perCatalog = catalog ? (packagingPriceCache.get(catalog) || packagingPriceCache.set(catalog, new Map()).get(catalog)) : null;
      let priced = perCatalog && perCatalog.get(cacheKey);
      if (!priced) {
        priced = data.packagingPricesOf ? data.packagingPricesOf(tenantId, wanted, { group: priceGroup }) : orders.priceCart(tenantId, wanted, { group: priceGroup, wholesale: wholesaleTerms });
        if (perCatalog && perCatalog.size < 200) perCatalog.set(cacheKey, priced);
      }
      return priced;
    };
    /**
     * Turns priced packagings into the choices of the picker.
     * @param {Map<string, object[]>} packagingsByCode Per article code the packagings.
     * @param {{ lines: object[], pricesExcl: boolean }} priced The prices of those packagings (see priceSet).
     * @param {string} label Text after the name of each choice (empty = none); a labelled choice is display-only (`staffOnly`).
     * @returns {void}
     */
    const addChoices = (packagingsByCode, priced, label) => {
      const lineOf = new Map(priced.lines.map((line) => [line.code.toUpperCase(), line]));
      /**
       * De getoonde stuksprijs van een regel: excl. of incl. btw naar de keuze van de bezoeker (zakelijk: standaard excl.).
       * @param {object} line Een regel uit priceCart.
       * @returns {number} De prijs.
       */
      const priceOf = (line) => (VatDisplay.showsExcl(req, Boolean(priced.pricesExcl)) ? line.unitExcl : line.unitIncl);
      for (const [itemCode, packagings] of packagingsByCode) {
        const baseLine = lineOf.get(itemCode.toUpperCase());
        const choices = packagings.filter((packaging) => lineOf.has(`${itemCode}@${packaging.code}`.toUpperCase())).map((packaging) => {
          const line = lineOf.get(`${itemCode}@${packaging.code}`.toUpperCase());
          return { packCode: packaging.code, cartCode: line.code, name: label ? `${packaging.name} ${label}` : packaging.name, factor: packaging.factor, price: priceOf(line), priceIncl: line.unitIncl, unitPrice: baseLine ? priceOf(baseLine) : null, inStock: line.available >= 1, staffOnly: Boolean(label) };
        });
        if (choices.length) result.set(itemCode, [...(result.get(itemCode) || []), ...choices].sort((left, right) => left.factor - right.factor));
      }
    };
    if (visibleOf.size) addChoices(visibleOf, priceSet(visibleOf, group, wholesale), '');
    if (staffOnlyOf.size) addChoices(staffOnlyOf, priceSet(staffOnlyOf, 'zakelijk', null), '(alleen zakelijk)');
    return result;
  };


  router.use((req, res, next) => {
    res.setHeader('X-Content-Type-Options', 'nosniff');
    {
      const policy = Analytics.cspWith(STOREFRONT_CSP, analyticsIdOf(), clarityIdOf());
      res.setHeader('Content-Security-Policy', captchaKeyOf() ? captchaCspWith(policy) : policy);
    }
    res.setHeader('Referrer-Policy', 'same-origin');
    const accountPost = req.method === 'POST' && ((accounts && (ACCOUNT_POSTS.test(req.path) || (orders && ORDER_POSTS.test(req.path)))) || (orderMail && orderMail.sendBusinessRequest && REQUEST_POST.test(req.path)) || (stockAlerts && ALERT_POST.test(req.path)) || CONTACT_POST.test(req.path));
    if (req.method !== 'GET' && req.method !== 'HEAD' && !accountPost) return res.status(405).set('Allow', 'GET, HEAD').end();
    const previewFile = Boolean(content) && /^\/(assets|media)\//.test(req.path) && previewAllowed(req);
    // De melding van Mollie over een betaling moet ook aankomen als de webshop (tijdelijk) uit staat (audit 1.33.0 T-20).
    const paymentWebhook = req.method === 'POST' && MOLLIE_WEBHOOK.test(req.path);
    if (!settingsFor(tenantId).get('storefront') && !isPreview(req) && !previewFile && !paymentWebhook) return res.status(404).type('text').send('Niet gevonden.');
    next();
  });
  // Een categorie toont alle producten met hun foto: de afbeeldingen krijgen een ruimere eigen limiet.
  const imageLimiter = createRateLimiter({ windowMs: 60 * 1000, max: 1200, keyFn: (req) => `foto:${clientKey(req)}` });
  router.use((req, res, next) => (req.path.startsWith('/artikelfoto/') ? imageLimiter : limiter)(req, res, next));
  // Met de webshop-API: elke aanroep binnen dit verzoek stuurt de bezoeker mee (requestScope), en de shopsessie wordt één keer
  // per verzoek bij de API gecontroleerd, zodat accounts.viewer(req) daarna gewoon synchroon werkt. Niet voor bestanden.
  if (apiMode) {
    router.use((req, res, next) => requestScope.run(req, () => {
      if (/^\/(assets|media|artikelfoto|artikel-pdf)\//.test(req.path)) return next();
      accounts.resolve(req, res).then(() => next(), next);
      return undefined;
    }));
  }
  // De inhoud uit de webshop-API (ADR 0137) alvast ophalen als hij verlopen is: blokken, menu en pagina's lezen hem daarna
  // zonder te wachten. De eigen opslag heeft geen `ensure` en slaat dit over.
  router.use((req, res, next) => {
    if (!content || !content.ensure || !['GET', 'HEAD', 'POST'].includes(req.method) || /^\/(assets|media|artikelfoto|artikel-pdf)\//.test(req.path)) return next();
    content.ensure(tenantId, { preview: isPreview(req) }).then(() => next(), () => next());
    return undefined;
  });

  // De catalogus alvast ophalen via de pool (data.warm), zodat een pagina met een koude cache de hoofdthread niet
  // stilzet. Ook bij een POST (winkelwagen, afrekenen): die rekent de prijzen met de kortingen uit de catalogus. Niet voor
  // bestanden en afbeeldingen, en niet bij een voorbeeld (dat wordt niet onthouden).
  router.use((req, res, next) => {
    if (!data.warm || !['GET', 'HEAD', 'POST'].includes(req.method) || /^\/(assets|media|artikelfoto|artikel-pdf)\//.test(req.path) || isPreview(req)) return next();
    // Pagina's van het assortiment mogen een verlopen catalogus (hoogstens twee minuten) tonen terwijl hij op de
    // achtergrond ververst; winkelwagen, afrekenen, bestellingen en alles met een POST rekenen altijd met verse prijzen.
    req.catalogStaleOk = ['GET', 'HEAD'].includes(req.method) && !/^\/(winkelwagen|afrekenen|bestelling|account|groothandel|mollie)(\/|$)/.test(req.path);
    data.warm(tenantId, { allowStale: req.catalogStaleOk }).then(() => next(), () => next());
    return undefined;
  });

  // Een account met een tijdelijk wachtwoord kiest eerst een eigen wachtwoord, net als in de app: pagina's en formulieren
  // van de shop sturen door naar het wachtwoordscherm (uitloggen en de melding van de betaaldienst blijven werken).
  router.use((req, res, next) => {
    const page = req.method === 'GET' && req.path.endsWith('/') && !req.path.startsWith('/adres/') && !req.path.startsWith('/btw/');
    const form = req.method === 'POST' && !/^\/uitloggen\/?$/.test(req.path) && !req.path.startsWith('/mollie/');
    if (!accounts || !(page || form) || !accounts.mustChangePassword(req)) return next();
    const depth = req.path.split('/').filter(Boolean).length - (req.path.endsWith('/') ? 0 : 1);
    return res.redirect(req.method === 'POST' ? 303 : 302, `${'../'.repeat(Math.max(depth, 0))}app/wachtwoord`);
  });

  if (addressLookup) registerAddressRoute(router, '/adres/', addressLookup, createRateLimiter({ windowMs: 60 * 1000, max: 30, keyFn: (req) => `adres:${clientKey(req)}` }));

  // Btw-nummer bij het afrekenen controleren (TAK-0024): geeft alleen de uitslag, de naam en het adres die VIES kent; schrijft niets en wijzigt de btw nooit.
  if (vies && accounts) {
    const viesPerVisitor = createRateLimiter({ windowMs: 60 * 1000, max: 10, keyFn: (req) => `vies-afrekenen:${clientKey(req)}` });
    router.get('/btw/', viesPerVisitor, async (req, res, next) => {
      res.setHeader('Cache-Control', 'no-store');
      if (!accounts.viewer(req)) return res.status(401).json({ error: 'login_required', message: 'Log in om een btw-nummer te controleren.' });
      const vatNumber = Vat.normalizeVatNumber(String(req.query.nummer || ''));
      if (!Vat.validVatNumber(vatNumber)) return res.json({ vatNumber, status: 'ongeldig', name: '', address: null });
      try {
        const found = await vies.check(vatNumber);
        const known = found.status === 'geldig';
        const candidate = known ? addressCandidates(found.address)[0] || null : null;
        return res.json({ vatNumber, status: found.status, name: known && found.name !== '---' ? found.name : '', address: candidate });
      } catch (error) {
        return next(error);
      }
    });
  }

  router.get('/assets/:name', (req, res) => {
    const asset = Object.prototype.hasOwnProperty.call(ASSETS, req.params.name) ? ASSETS[req.params.name] : null;
    if (!asset) return res.status(404).end();
    sendAsset(res, asset.file, asset.type, Boolean(req.query.v));
  });
  router.get('/assets/fonts/:name', (req, res) => {
    if (!FONT_FILE.test(req.params.name)) return res.status(404).end();
    sendAsset(res, path.join(SHARED_DIR, 'fonts', req.params.name), 'font/woff2', Boolean(req.query.v), 86400);
  });

  // Voor zoekmachines en AI-zoekers (seo.js): robots.txt, sitemap, llms.txt en de productfeed voor Google Merchant Center.
  // Zolang de shop niet is vrijgegeven (Beheer > Webshop > Zoekmachines): robots.txt blokkeert alles, de rest bestaat niet.
  router.get('/robots.txt', (req, res) => {
    const baseUrl = publicBaseUrl(req);
    sendSeoFile(res, 'text/plain; charset=utf-8', indexingOpen(req) ? Seo.robotsTxt(baseUrl) : Seo.robotsBlockedTxt());
  });
  router.get('/sitemap.xml', (req, res) => {
    const baseUrl = indexingOpen(req) ? publicBaseUrl(req) : '';
    sendSeoFile(res, 'application/xml; charset=utf-8', baseUrl ? Seo.sitemapXml([...Seo.sitemapEntriesOf({ catalog: data.catalogOf(tenantId), pages: infoPagesOf(req), packagings: orderingOn() && data.publicPackagingsOf ? data.publicPackagingsOf(tenantId) : new Map() }), ...knowledgeEntriesOf(req)], baseUrl) : null);
  });
  router.get('/llms.txt', (req, res) => {
    const baseUrl = indexingOpen(req) ? publicBaseUrl(req) : '';
    const catalog = baseUrl ? data.catalogOf(tenantId) : null;
    sendSeoFile(res, 'text/plain; charset=utf-8', baseUrl ? Seo.llmsTxt({ shopName: 'Aquatechshop.nl', baseUrl, site: contentOf(req).site, groups: catalog.groups, pages: infoPagesOf(req) }) : null);
  });
  router.get('/productfeed.xml', (req, res) => {
    const baseUrl = indexingOpen(req) ? publicBaseUrl(req) : '';
    const catalog = baseUrl ? data.catalogOf(tenantId) : null;
    sendSeoFile(res, 'application/xml; charset=utf-8', baseUrl ? Seo.merchantFeedXml({ shopName: 'Aquatechshop.nl', baseUrl, products: catalog.products, groups: catalog.groups, details: data.detailsOf ? data.detailsOf(tenantId) : new Map() }) : null);
  });

  // Wisselen tussen prijzen incl. en excl. btw (TAK-0028): onthoudt de keuze en keert terug naar de pagina waar de bezoeker vandaan kwam.
  router.get('/btw/:keuze/', (req, res) => {
    VatDisplay.rememberChoice(req, res, String(req.params.keuze));
    res.setHeader('Cache-Control', 'no-store');
    res.redirect(303, VatDisplay.returnPathOf(req.get('referer')));
  });

  // The start page (router.get('/') and its view model address) is registered below, next to cmsRoute.

  if (orderMail && orderMail.sendBusinessRequest) {
    const requestLimiter = createRateLimiter({ windowMs: 60 * 60 * 1000, max: 5, keyFn: (req) => `zakelijk-aanvraag:${clientKey(req)}` });
    // Aanvraag voor een zakelijk account vanaf de startpagina: een mail aan het bedrijf (geen opslag van de gegevens in de database).
    /**
     * Weigert een verzoek dat vanaf een andere site komt, nog vóór de verwerking en de limiet.
     * @param {object} req Express-verzoek.
     * @param {object} res Express-antwoord.
     * @param {Function} next Volgende stap.
     * @returns {void}
     */
    const refuseOtherSite = (req, res, next) => {
      if (['cross-site', 'same-site'].includes(req.headers['sec-fetch-site'])) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
      return next();
    };
    router.post('/zakelijk-aanvraag', refuseOtherSite, express.urlencoded({ extended: false, limit: '4kb' }), requestLimiter, async (req, res) => {
      const body = req.body || {};
      // Het verborgen veld is ingevuld: een robot. Doen alsof het gelukt is.
      if (body.website) return res.redirect(303, '../?aanvraag=ja#zakelijk');
      if (!(await humanCheck(req, 'business_request')).ok) return res.redirect(303, '../?aanvraag=fout#zakelijk');
      let sent = false;
      try { sent = await orderMail.sendBusinessRequest(tenantId, { company: body.company, email: body.email, phone: body.phone, message: body.message }); } catch (failure) { console.error(`Aanvraag zakelijk account niet verstuurd: ${failure.message}`); }
      return res.redirect(303, `../?aanvraag=${sent ? 'ja' : 'fout'}#zakelijk`);
    });
  }

  /**
   * Of de voorraadmelding aan staat: er is een opslag en een mailserver, bestellen staat aan en het onderdeel is niet uitgezet in Modules.
   * @returns {boolean} true als het formulier getoond en verwerkt wordt.
   */
  const alertsOn = () => Boolean(stockAlerts && featureOn('webshop-voorraadmelding') && orderingOn() && (stockAlerts.viaApi || (orderMail && orderMail.mailReady && orderMail.mailReady(tenantId))));
  if (stockAlerts) {
    const alertLimiter = createRateLimiter({ windowMs: 60 * 60 * 1000, max: 8, keyFn: (req) => `voorraadmelding:${clientKey(req)}` });
    // Voorraadmelding bij een artikel dat niet op voorraad is: het adres wordt bewaard tot de mail is verstuurd (stock-alerts.js).
    router.post('/voorraadmelding', (req, res, next) => {
      if (['cross-site', 'same-site'].includes(req.headers['sec-fetch-site'])) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
      return next();
    }, express.urlencoded({ extended: false, limit: '4kb' }), alertLimiter, async (req, res) => {
      const body = req.body || {};
      const code = String(body.code || '').slice(0, 80);
      const catalog = catalogOf(req);
      const articleGroup = catalog.products.find((candidate) => (candidate.subItems || []).some((entry) => entry.code === code));
      const product = articleGroup || catalog.products.find((candidate) => candidate.code === code);
      if (!product || !alertsOn()) return res.redirect(303, '../');
      /**
       * Het adres van de productpagina na het aanmelden, met de uitkomst.
       * @param {string} status `ja` of `fout`.
       * @returns {string} Het relatieve adres.
       */
      const back = (status) => `../product/${product.slug}/?${articleGroup ? `v=${encodeURIComponent(code)}&` : ''}melding=${status}#voorraadmelding`;
      // Het verborgen veld is ingevuld: een robot. Doen alsof het gelukt is.
      if (body.website) return res.redirect(303, back('ja'));
      if (!(await humanCheck(req, 'stock_alert')).ok) return res.redirect(303, back('fout'));
      const outcome = await stockAlerts.subscribe(tenantId, { code, email: body.email });
      return res.redirect(303, back(outcome.ok ? 'ja' : 'fout'));
    });
  }

  if (accounts) {
    const form = express.urlencoded({ extended: false, limit: '4kb' });
    /**
     * Weigert een formulier van een andere site (zelfde regel als de API).
     * @param {object} req Het verzoek.
     * @returns {boolean} true als het verzoek van een andere site komt.
     */
    const crossSite = (req) => ['cross-site', 'same-site'].includes(req.headers['sec-fetch-site']);
    /**
     * Stuurt een bezoeker zonder slash naar het adres met slash.
     * @param {object} req Het verzoek.
     * @param {object} res Het antwoord.
     * @returns {boolean} true als er is doorverwezen.
     */
    const withSlash = (req, res) => {
      const pathname = req.originalUrl.split('?')[0];
      if (pathname.endsWith('/')) return false;
      res.redirect(302, `${path.posix.basename(pathname)}/`);
      return true;
    };
    /**
     * Stuurt een pagina met de productgroepen voor het menu.
     * @param {object} req Het verzoek.
     * @param {object} res Het antwoord.
     * @param {number} status De statuscode.
     * @param {Function} render Functie (groepen) => HTML.
     * @returns {void}
     */
    const sendWithGroups = (req, res, status, render) => sendPage(req, res, status, () => render(catalogOf(req).groups));
    /**
     * Answers an account page (Melding: TAK-0168): the old HTML page, or on the internal /__shop-vm/ address its view model
     * for the Vue page in the new stack (storefront-vue-account-model.js). Same headers and status as the old page.
     * @param {object} req The request.
     * @param {object} res The response.
     * @param {boolean} asModel true = answer the view model as JSON instead of the HTML page.
     * @param {(groups: object[]) => string} render Builds the old HTML page.
     * @param {(state: { content: object, shop: object, groups: object[], plannerOn: boolean }) => object} model Builds the view model.
     * @returns {void}
     */
    const sendAccount = (req, res, asModel, render, model) => {
      if (!asModel) return sendWithGroups(req, res, 200, render);
      const { flags } = pageStateOf(req, res, 200);
      res.setHeader('X-Shop-View-Model', '1');
      return res.json(model({ content: contentOf(req), shop: flags, groups: catalogOf(req).groups, plannerOn: plannerOn() }));
    };
    /**
     * A GET route of an account page (Melding: TAK-0168), registered twice: the page itself and, on the internal address
     * /__shop-vm/..., the same handler answering the view model. The internal address answers only with header
     * X-Shop-View-Model (else 404), and in a preview it answers the old page (like cmsRoute).
     * @param {string} pattern The address below the shop root (e.g. '/inloggen').
     * @param {(req: object, res: object, asModel: boolean) => any} handle Answers the page.
     * @returns {void}
     */
    const accountRoute = (pattern, handle) => {
      router.get(pattern, (req, res, next) => handle(req, res, false, next));
      router.get(`/__shop-vm${pattern}`, (req, res, next) => {
        if (req.get('X-Shop-View-Model') !== '1') return res.status(404).end();
        return handle(req, res, !isPreview(req), next);
      });
    };

    accountRoute('/account', (req, res, asModel) => {
      if (withSlash(req, res)) return;
      const viewer = accounts.viewer(req);
      if (!viewer) return res.redirect(302, '../inloggen/');
      res.setHeader('Cache-Control', 'no-store');
      const options = { ordering: orderingOn(), projectLists: Boolean(projectLists) && orderingOn() && viewer.isCustomer && viewer.customerGroup === 'zakelijk', shopQuotes: Boolean(projectLists && projectLists.quotes) && orderingOn() && viewer.isCustomer && viewer.customerGroup === 'zakelijk', profile: accounts.businessProfile(viewer), requested: req.query.aangevraagd === '1',
        verification: { available: accounts.mailReady(), sent: ['ja', 'nee', 'limiet'].includes(req.query.bevestiging) ? req.query.bevestiging : '' } };
      sendAccount(req, res, asModel, (groups) => accountPage(viewer, groups, options), (state) => AccountModels.accountModel({ ...state, viewer, ...options }));
    });
    router.post('/account/bevestigen', async (req, res, next) => {
      if (crossSite(req)) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
      const viewer = accounts.viewer(req);
      if (!viewer) return res.redirect(303, '../../inloggen/');
      try {
        if (!viewer.emailVerified && accounts.verificationLimited(req, viewer)) return res.redirect(303, '../?bevestiging=limiet');
        const sent = !viewer.emailVerified && await accounts.sendVerification(viewer, publicBaseUrl(req));
        res.redirect(303, `../?bevestiging=${sent ? 'ja' : 'nee'}`);
      } catch (error) { next(error); }
    });
    accountRoute('/wachtwoord-vergeten', (req, res, asModel) => {
      if (withSlash(req, res)) return;
      res.setHeader('Cache-Control', 'no-store');
      sendAccount(req, res, asModel, (groups) => forgotPage({}, groups), (state) => AccountModels.forgotModel(state));
    });
    // Eigen limiet voor de links uit de mail (wachtwoord vergeten, herstellen, e-mail bevestigen): elke poging is een aanroep naar de server.
    const accountLinkLimiter = createRateLimiter({ windowMs: 15 * 60 * 1000, max: 20, keyFn: (req) => `accountlink:${clientKey(req)}` });
    router.post('/wachtwoord-vergeten', form, accountLinkLimiter, async (req, res, next) => {
      if (crossSite(req)) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
      try {
        req.shopBaseUrl = publicBaseUrl(req);
        const email = String(req.body?.email ?? '').slice(0, 200);
        const human = await humanCheck(req, 'forgot_password');
        if (!human.ok) return sendWithGroups(req, res, human.status, (groups) => forgotPage({ error: human.message, email }, groups));
        const out = await accounts.forgotPassword(req, res, email);
        res.setHeader('Cache-Control', 'no-store');
        if (out.error) return sendWithGroups(req, res, out.status, (groups) => forgotPage({ error: out.error, email }, groups));
        sendWithGroups(req, res, 200, (groups) => forgotPage({ sent: true }, groups));
      } catch (error) { next(error); }
    });
    /**
     * De gegevens uit een link van de webshop-API (in het adres, zie ADR 0048) voor verborgen velden; zonder API of zonder
     * gegevens null (dan leest het script het token uit #t=).
     * @param {object} source De zoekopdracht of het formulier.
     * @param {string[]} names De velden van de link.
     * @returns {?Record<string, string>} Veldnaam en waarde (ingekort), of null.
     */
    const linkOf = (source, names) => {
      if (!apiMode) return null;
      const link = {};
      for (const name of names) link[name] = String(source[name] ?? '').slice(0, 200);
      return names.some((name) => link[name]) ? link : null;
    };
    accountRoute('/wachtwoord-herstellen', (req, res, asModel) => {
      if (withSlash(req, res)) return;
      res.setHeader('Cache-Control', 'no-store');
      res.setHeader('Referrer-Policy', 'no-referrer');
      const link = linkOf(req.query, ['token', 'email']);
      sendAccount(req, res, asModel, (groups) => resetPage({ link }, groups), (state) => AccountModels.resetModel({ ...state, link }));
    });
    router.post('/wachtwoord-herstellen', form, accountLinkLimiter, async (req, res, next) => {
      if (crossSite(req)) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
      try {
        const out = await accounts.resetPassword(req, res, req.body || {});
        res.setHeader('Cache-Control', 'no-store');
        if (out.error) return sendWithGroups(req, res, out.status, (groups) => resetPage({ error: out.error, expired: Boolean(out.expired), link: out.expired ? null : linkOf(req.body || {}, ['token', 'email']) }, groups));
        // Alle sessies van het account zijn vervallen (nieuw wachtwoord): opnieuw inloggen.
        sendWithGroups(req, res, 200, (groups) => resetPage({ done: true }, groups));
      } catch (error) { next(error); }
    });
    accountRoute('/e-mail-bevestigen', (req, res, asModel) => {
      if (withSlash(req, res)) return;
      res.setHeader('Cache-Control', 'no-store');
      res.setHeader('Referrer-Policy', 'no-referrer');
      const link = linkOf(req.query, ['id', 'exp', 'sig']);
      sendAccount(req, res, asModel, (groups) => verifyPage({ link }, groups), (state) => AccountModels.verifyModel({ ...state, link }));
    });
    router.post('/e-mail-bevestigen', form, accountLinkLimiter, async (req, res) => {
      if (crossSite(req)) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
      const out = await accounts.verifyEmail(req, res, apiMode ? { id: req.body?.id, exp: req.body?.exp, sig: req.body?.sig } : req.body?.token);
      res.setHeader('Cache-Control', 'no-store');
      if (out.error) return sendWithGroups(req, res, out.status, (groups) => verifyPage({ error: out.error }, groups));
      sendWithGroups(req, res, 200, (groups) => verifyPage({ done: true }, groups));
    });
    const viesPerVisitor = createRateLimiter({ windowMs: 60 * 1000, max: 10, keyFn: (req) => `vies-winkel:${clientKey(req)}` });
    router.post('/account/zakelijk', form, async (req, res, next) => {
      if (crossSite(req)) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
      try {
        const viewer = accounts.viewer(req);
        if (!viewer) return res.redirect(303, '../../inloggen/');
        if (!viewer.isCustomer) return res.status(403).type('text').send('Alleen klanten kunnen een zakelijk account aanvragen.');
        const values = { companyName: String(req.body?.companyName ?? '').slice(0, 120), kvkNumber: String(req.body?.kvkNumber ?? '').slice(0, 20), vatNumber: String(req.body?.vatNumber ?? '').slice(0, 40) };
        // Bedrijfsnaam voorstellen (nooit stil overschrijven): kent VIES bij het btw-nummer een andere naam, dan kiest de klant zelf.
        const choice = String(req.body?.viesChoice ?? '');
        const vatNumber = Vat.normalizeVatNumber(values.vatNumber);
        // Alleen voor een verder geldige aanvraag (een fout in de invoer meldt requestBusiness zelf, zonder VIES-vraag). Bij een volle limiet blijft het voorstel weg en gaat de aanvraag door met de eigen naam.
        if (vies && choice !== 'keep' && values.companyName.trim() && Vat.validVatNumber(vatNumber) && !sanitizeBusinessProfile(values).error) {
          const looked = await new Promise((resolve) => viesPerVisitor(req, { setHeader: () => {}, status: () => ({ json: () => resolve(null) }) }, async () => resolve(await vies.check(vatNumber))));
          const known = looked && looked.status === 'geldig' && looked.name && looked.name !== '---' ? looked.name.slice(0, 80) : '';
          if (choice === 'vies' && !known) {
            res.setHeader('Cache-Control', 'no-store');
            return sendWithGroups(req, res, 200, (groups) => accountPage(viewer, groups, { ordering: orderingOn(), profile: accounts.businessProfile(viewer), values, error: 'VIES is nu niet bereikbaar, dus de voorgestelde bedrijfsnaam kan niet worden gebruikt. Probeer het later opnieuw of vraag aan met je eigen naam.' }));
          }
          if (known && known.toLowerCase() !== values.companyName.trim().toLowerCase()) {
            if (choice === 'vies') values.companyName = known;
            else {
              res.setHeader('Cache-Control', 'no-store');
              return sendWithGroups(req, res, 200, (groups) => accountPage(viewer, groups, { ordering: orderingOn(), profile: accounts.businessProfile(viewer), values, viesName: known }));
            }
          }
        }
        const out = await accounts.requestBusiness(req, viewer, values);
        if (out.error) {
          res.setHeader('Cache-Control', 'no-store');
          return sendWithGroups(req, res, out.status, (groups) => accountPage(viewer, groups, { ordering: orderingOn(), profile: accounts.businessProfile(viewer), error: out.error, values }));
        }
        res.redirect(303, '../?aangevraagd=1');
      } catch (error) { next(error); }
    });
    /**
     * Waar een bezoeker na inloggen of registreren naartoe gaat (het veld volgende): de planner, het afrekenen of het account.
     * @param {*} value De waarde van het veld.
     * @returns {string} 'planner', 'afrekenen' (alleen als bestellen aan staat) of ''.
     */
    const nextOf = (value) => (value === 'planner' || (value === 'afrekenen' && orderingOn()) ? value : '');
    /**
     * Het adres (relatief aan een pagina één niveau diep) waar een bezoeker naartoe gaat na inloggen of registreren.
     * @param {string} next 'planner', 'afrekenen' of ''.
     * @param {string} fallback Adres als er geen bestemming is.
     * @returns {string} Het relatieve adres.
     */
    const destination = (next, fallback) => (next === 'planner' && plannerOn() ? '../app/beregening/' : next === 'afrekenen' ? '../afrekenen/' : fallback);
    accountRoute('/inloggen', (req, res, asModel) => {
      if (withSlash(req, res)) return;
      const next = nextOf(req.query.volgende);
      if (accounts.viewer(req)) return res.redirect(302, destination(next, '../account/'));
      sendAccount(req, res, asModel, (groups) => loginPage({ next }, groups), (state) => AccountModels.loginModel({ ...state, next }));
    });
    accountRoute('/registreren', (req, res, asModel) => {
      if (withSlash(req, res)) return;
      const next = nextOf(req.query.volgende);
      if (accounts.viewer(req)) return res.redirect(302, destination(next, '../account/'));
      const registerNext = next === 'afrekenen' ? next : '';
      sendAccount(req, res, asModel, (groups) => registerPage({ next: registerNext }, groups), (state) => AccountModels.registerModel({ ...state, next: registerNext }));
    });
    router.post('/inloggen', form, async (req, res, next) => {
      if (crossSite(req)) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
      try {
        const next = nextOf(req.body?.volgende);
        const human = await humanCheck(req, 'login');
        if (!human.ok) return sendWithGroups(req, res, human.status, (groups) => loginPage({ error: human.message, login: String(req.body?.login ?? '').slice(0, 200), next }, groups));
        const out = await accounts.login(req, res, { login: req.body?.login, password: req.body?.password });
        if (out.error) return sendWithGroups(req, res, out.status, (groups) => loginPage({ error: out.error, login: String(req.body?.login ?? '').slice(0, 200), next }, groups));
        res.redirect(303, out.user.must_change_password ? '../app/wachtwoord' : destination(next, '../account/'));
      } catch (error) { next(error); }
    });
    router.post('/registreren', form, async (req, res, next) => {
      if (crossSite(req)) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
      try {
        req.shopBaseUrl = publicBaseUrl(req);
        const next = nextOf(req.body?.volgende) === 'afrekenen' ? 'afrekenen' : '';
        const human = await humanCheck(req, 'register');
        const out = human.ok ? await accounts.register(req, res, req.body || {}) : { error: human.message, status: human.status };
        if (out.skipped) return res.redirect(303, '../');
        if (out.error) return sendWithGroups(req, res, out.status, (groups) => registerPage({ error: out.error, displayName: String(req.body?.displayName ?? '').slice(0, 80), email: String(req.body?.email ?? '').slice(0, 200), next,
          business: wantsBusiness(req.body?.business), companyName: String(req.body?.companyName ?? '').slice(0, 120), kvkNumber: String(req.body?.kvkNumber ?? '').slice(0, 20), vatNumber: String(req.body?.vatNumber ?? '').slice(0, 40) }, groups));
        track(req, 'signup');
        if (out.pendingVerification) return sendWithGroups(req, res, 200, (groups) => checkMailPage({ email: out.user.email }, groups));
        res.redirect(303, destination(next, '../account/'));
      } catch (error) { next(error); }
    });
    // The planner link (Melding: TAK-0179): its sign-up page is drawn by Vue as an account page (plannerModel); the
    // internal address /__shop-vm/planner answers the view model, the redirects stay as they are.
    accountRoute('/planner', (req, res, asModel) => {
      if (withSlash(req, res)) return;
      if (!plannerOn()) return sendWithGroups(req, res, 404, (groups) => notFoundPage('../', groups));
      if (accounts.viewer(req)) return res.redirect(302, '../app/beregening/');
      // Zonder account direct de planner in (tekenen, sproeiers, materiaal bestellen); het aanmeldformulier blijft bereikbaar met ?account=1.
      if (!Object.prototype.hasOwnProperty.call(req.query, 'account')) return res.redirect(302, '../app/beregening/?tekenen');
      sendAccount(req, res, asModel, (groups) => plannerPage({}, groups), (state) => AccountModels.plannerModel(state));
    });
    // The sign-up form. Laravel hands it on unchanged to /__shop-vm/planner/ (header X-Shop-View-Model: 1 = answer a
    // re-render as view model, html = the old page); without that header the internal address does not exist.
    router.post(['/planner', '/__shop-vm/planner'], form, async (req, res, next) => {
      const internal = req.path.startsWith('/__shop-vm/');
      const mode = req.get('X-Shop-View-Model');
      if (internal && mode !== '1' && mode !== 'html') return res.status(404).end();
      const asModel = internal && mode === '1' && !isPreview(req);
      if (crossSite(req)) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
      if (!plannerOn()) return sendWithGroups(req, res, 404, (groups) => notFoundPage('../', groups));
      try {
        req.shopBaseUrl = publicBaseUrl(req);
        const human = await humanCheck(req, 'planner_signup');
        const out = human.ok ? await accounts.register(req, res, { ...(req.body || {}), password2: undefined }) : { error: human.message, status: human.status };
        if (out.skipped) return res.redirect(303, '../');
        if (out.error) {
          const values = { error: out.error, displayName: String(req.body?.displayName ?? '').slice(0, 80), email: String(req.body?.email ?? '').slice(0, 200) };
          if (!asModel) return sendWithGroups(req, res, out.status, (groups) => plannerPage(values, groups));
          const { flags } = pageStateOf(req, res, out.status);
          res.status(out.status).setHeader('X-Shop-View-Model', '1');
          return res.json(AccountModels.plannerModel({ ...values, content: contentOf(req), shop: flags, groups: catalogOf(req).groups, plannerOn: plannerOn() }));
        }
        if (out.pendingVerification) return sendWithGroups(req, res, 200, (groups) => checkMailPage({ email: out.user.email }, groups));
        res.redirect(303, '../app/beregening/');
      } catch (error) { next(error); }
    });
    router.post('/uitloggen', async (req, res) => {
      if (crossSite(req)) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
      await accounts.logout(req, res);
      res.redirect(303, '../');
    });

    if (orders) {
      // Pogingen per bezoeker ruim (een adres corrigeren telt mee, meerdere klanten achter één bedrijfsadres), geplaatste bestellingen per account krap (W-12).
      const attemptLimiter = createRateLimiter({ windowMs: 60 * 60 * 1000, max: 40, keyFn: (req) => `bestelpoging:${clientKey(req)}` });
      // Het totaal bijwerken tijdens het invullen (land, btw-nummer, verzendmethode): ruim genoeg voor gewoon gebruik, maar begrensd omdat elke aanroep de wagen doorrekent.
      const totalsLimiter = createRateLimiter({ windowMs: 60 * 60 * 1000, max: 300, keyFn: (req) => `afrekentotaal:${clientKey(req)}` });
      /**
       * Past de limiet op het bijwerken van het totaal toe zonder JSON-antwoord.
       * @param {object} req Het verzoek.
       * @param {object} res Het antwoord.
       * @returns {boolean} true als het verzoek geweigerd moet worden.
       */
      const totalsLimited = (req, res) => {
        let refused = false;
        totalsLimiter(req, { setHeader: (name, value) => res.setHeader(name, value), status: () => ({ json: () => { refused = true; } }) }, () => {});
        return refused;
      };
      /** Hoogstens zoveel geplaatste bestellingen per account per uur. */
      const ORDERS_PER_HOUR = 10;
      /**
       * Past de limiet op bestelpogingen toe zonder JSON-antwoord.
       * @param {object} req Het verzoek.
       * @param {object} res Het antwoord.
       * @returns {boolean} true als het verzoek geweigerd moet worden.
       */
      const attemptsLimited = (req, res) => {
        let refused = false;
        attemptLimiter(req, { setHeader: (name, value) => res.setHeader(name, value), status: () => ({ json: () => { refused = true; } }) }, () => {});
        return refused;
      };
      /**
       * Of een account dit uur al het maximum aantal bestellingen heeft geplaatst (geteld in de database, dus ook na een herstart).
       * @param {object} viewer Het ingelogde account.
       * @returns {boolean} true als er geen bestelling meer bij mag.
       */
      const ordersLimited = (viewer) => orders.countSince(tenantId, viewer.id, new Date(Date.now() - 60 * 60 * 1000).toISOString()) >= ORDERS_PER_HOUR;
      /** Hoogstens zoveel bestellingen als gast per e-mailadres per uur (tegen misbruik van andermans adres en het vasthouden van voorraad). */
      const GUEST_ORDERS_PER_EMAIL_PER_HOUR = 3;
      /** Hoogstens zoveel bestellingen als gast per bezoeker (IP-adres) per uur. */
      const guestOrderLimiter = createRateLimiter({ windowMs: 60 * 60 * 1000, max: 10, keyFn: (req) => `gastbestelling:${clientKey(req)}` });
      /**
       * Past de limieten voor bestellen als gast toe: per e-mailadres (geteld in de database) en per bezoeker.
       * @param {object} req Het verzoek.
       * @param {object} res Het antwoord.
       * @param {string} email Het ingevulde e-mailadres.
       * @returns {boolean} true als er geen bestelling als gast meer bij mag.
       */
      const guestOrdersLimited = (req, res, email) => {
        const address = String(email || '').trim().toLowerCase().slice(0, 200);
        if (address && orders.countGuestSince(tenantId, address, new Date(Date.now() - 60 * 60 * 1000).toISOString()) >= GUEST_ORDERS_PER_EMAIL_PER_HOUR) return true;
        let refused = false;
        guestOrderLimiter(req, { setHeader: (name, value) => res.setHeader(name, value), status: () => ({ json: () => { refused = true; } }) }, () => {});
        return refused;
      };
      /** Hoogstens zoveel onbetaalde bestellingen als gast tegelijk open per e-mailadres en per bezoeker (audit 1.33.0 B-13: voorraad vasthouden zonder te betalen). */
      const OPEN_GUEST_ORDERS_PER_EMAIL = 2;
      const OPEN_GUEST_ORDERS_PER_VISITOR = 3;
      /** Per bezoeker de gastbestellingen die hij plaatste (in het geheugen, zoals de andere limieten; of ze nog openstaan zegt de database). */
      const guestOrdersByVisitor = new Map();
      /**
       * Of een gast eerst zijn openstaande onbetaalde bestellingen moet afrekenen (of laten vervallen) voor hij een nieuwe plaatst.
       * @param {object} req Het verzoek.
       * @param {string} email Het ingevulde e-mailadres.
       * @returns {boolean} true als er te veel onbetaalde gastbestellingen openstaan.
       */
      const guestOpenOrdersLimited = (req, email) => {
        const address = String(email || '').trim().toLowerCase().slice(0, 200);
        if (address && orders.countOpenUnpaidGuest(tenantId, address) >= OPEN_GUEST_ORDERS_PER_EMAIL) return true;
        const visitor = clientKey(req);
        const known = guestOrdersByVisitor.get(visitor);
        if (!known || !known.length) return false;
        const open = orders.unpaidAmong(tenantId, known);
        if (open.length) guestOrdersByVisitor.set(visitor, open); else guestOrdersByVisitor.delete(visitor);
        return open.length >= OPEN_GUEST_ORDERS_PER_VISITOR;
      };
      /**
       * Onthoudt dat deze bezoeker een bestelling als gast plaatste (voor het plafond op openstaande onbetaalde bestellingen).
       * @param {object} req Het verzoek.
       * @param {string} orderId Id van de bestelling.
       * @returns {void}
       */
      const rememberGuestOrder = (req, orderId) => {
        // Begrensd geheugen: loopt de lijst vol, dan begint hij opnieuw (de limiet per e-mailadres en per uur blijven gelden).
        if (guestOrdersByVisitor.size > 20000) guestOrdersByVisitor.clear();
        const visitor = clientKey(req);
        guestOrdersByVisitor.set(visitor, [...(guestOrdersByVisitor.get(visitor) || []), orderId].slice(-20));
      };
      /**
       * Onthoudt het gasttoken van een bestelling in de browser (cookie): met de webshop-API in een eigen cookie (guestOrders.remember).
       * @param {object} req Het verzoek.
       * @param {object} res Het antwoord.
       * @param {string} orderId Id van de bestelling.
       * @param {string} token Het gasttoken.
       * @returns {void}
       */
      const rememberGuestGrant = (req, res, orderId, token) => (guestOrders && guestOrders.remember ? guestOrders.remember(req, res, orderId, token) : rememberGrant(req, res, orderId, token));
      /**
       * Of een bezoeker zonder account mag afrekenen (online betalen werkt en de beheerder heeft bestellen als gast niet uitgezet).
       * @returns {boolean} true als bestellen als gast kan.
       */
      const guestCheckoutOn = () => Boolean(guestOrders) && Boolean(payments) && payments.guestCheckoutAllowed(tenantId);
      /** Het lege profiel van een gast op het afrekenformulier: geen naam, geen e-mailadres, een particulier. */
      const GUEST_VIEWER = Object.freeze({ id: null, displayName: '', email: '', customerGroup: '', wholesale: false, wholesaleDiscount: 0, profile: null, isGuest: true });
      /**
       * Wie een bestelling mag zien: het ingelogde account waar hij bij hoort, of een gast met een geldig toegangstoken in de cookie
       * (ook als bestellen als gast intussen is uitgezet: bestaande gastbestellingen blijven bereikbaar).
       * @param {object} req Het verzoek.
       * @param {string} orderId Id uit de URL.
       * @returns {Promise<?{ order: object, viewer: ?object, guest: boolean }>} De bestelling en hoe de bezoeker er bij kwam, of null.
       */
      const orderAccessOf = async (req, orderId) => {
        const viewer = accounts.viewer(req);
        if (orders.accessOf) return orders.accessOf(tenantId, req, orderId, viewer);
        const own = viewer ? orders.getForUser(tenantId, viewer.id, orderId) : null;
        if (own) return { order: own, viewer, guest: false };
        if (guestOrders && guestOrders.grantedToken(tenantId, req, orderId)) {
          const order = orders.get(tenantId, orderId);
          if (order && order.guest) return { order, viewer, guest: true };
        }
        return null;
      };
      /**
       * Stuurt het antwoord voor een bestelling waar de bezoeker geen toegang toe heeft: bij een gastbestelling een neutrale pagina
       * zonder gegevens (de klant betaalde bijvoorbeeld in een andere browser), zonder inlog naar de inlogpagina, anders niet gevonden.
       * @param {object} req Het verzoek.
       * @param {object} res Het antwoord.
       * @param {string} orderId Id uit de URL.
       * @param {string} loginPath Relatief pad naar de inlogpagina vanaf deze pagina.
       * @param {string} rootPath Relatief pad naar de startpagina vanaf deze pagina.
       * @param {boolean} [asModel] Answer the view model of the Vue page instead of the HTML page (Melding: TAK-0179).
       * @returns {void}
       */
      const orderAccessDenied = (req, res, orderId, loginPath, rootPath, asModel = false) => {
        if (guestOrders && orders.guestAccessOf(tenantId, orderId)) return sendOrderPage(req, res, asModel, 200, (groups) => guestNoAccessPage(groups), (state) => OrderModels.guestNoAccessModel(state));
        if (!accounts.viewer(req)) return res.redirect(302, loginPath);
        return sendWithGroups(req, res, 404, (groups) => notFoundPage(rootPath, groups));
      };
      /**
       * Antwoord als bestellen uit staat: de pagina bestaat dan niet.
       * @param {object} req Het verzoek.
       * @param {object} res Het antwoord.
       * @returns {void}
       */
      const orderingOff = (req, res) => sendWithGroups(req, res, 404, (groups) => notFoundPage('../', groups));

      /**
       * De klantgroep van de ingelogde bezoeker (bepaalt de prijzen in de winkelwagen).
       * @param {object} req Het verzoek.
       * @returns {string} 'zakelijk', of een lege tekst (particulier of niet ingelogd).
       */
      const groupOf = (req) => {
        const viewer = accounts.viewer(req);
        return viewer && viewer.customerGroup === 'zakelijk' ? 'zakelijk' : '';
      };

      /**
       * De groothandelsvoorwaarden van de ingelogde bezoeker (de vaste korting van een groothandelsklant), of niets.
       * @param {?{ wholesale?: boolean, wholesaleDiscount?: number }} viewer De ingelogde klant.
       * @returns {?{ discountPct: number }} De voorwaarden voor de prijsberekening, of null.
       */
      const wholesaleOf = (viewer) => (viewer && viewer.wholesale ? { discountPct: viewer.wholesaleDiscount } : null);
      /**
       * De klantgroep en groothandelsvoorwaarden waarmee de winkelwagen van deze bezoeker geprijsd wordt.
       * @param {object} req Het verzoek.
       * @returns {{ group: string, wholesale: ?{ discountPct: number }, customerId?: string }} De opties voor priceCart (met de webshop-API ook de klant).
       */
      const priceOptionsOf = (req) => {
        const viewer = accounts.viewer(req);
        return { group: groupOf(req), wholesale: wholesaleOf(viewer), ...(apiMode && viewer ? { customerId: viewer.id } : {}) };
      };
      /**
       * De prijsopties bij het afrekenen: die van de bezoeker plus het land en de postcode van de aflevering, zodat de
       * verzendklassen (Melding: TAK-0080) de toeslag Waddeneilanden meerekenen. De oude bestelopslag negeert ze.
       * @param {object} req Het verzoek.
       * @param {object} body Het afrekenformulier (country, postcode, of deliveryPostcode bij een afwijkend afleveradres).
       * @returns {{ group: string, wholesale: ?{ discountPct: number }, customerId?: string, country: string, postcode?: string }} De opties voor priceCart.
       */
      const checkoutPriceOptionsOf = (req, body) => {
        const input = body || {};
        const postcode = String((deliverySameOf(input) ? input.postcode : input.deliveryPostcode) || '').trim().slice(0, 10);
        return { ...priceOptionsOf(req), country: String(input.country || 'NL').toUpperCase(), ...(postcode ? { postcode } : {}) };
      };

      /**
       * Of bij deze winkelwagen de knop Offerte aanvragen getoond wordt: een ingelogde zakelijke klant met een winkelwagen vanaf het drempelbedrag.
       * @param {object} req Het verzoek.
       * @param {object} cart De geprijsde winkelwagen.
       * @returns {boolean} true als de knop erbij hoort.
       */
      const quoteOffered = (req, cart) => {
        const viewer = accounts.viewer(req);
        return Boolean(quoteRequests && viewer && viewer.isCustomer && viewer.customerGroup === 'zakelijk' && quoteRequests.offered(tenantId, cart));
      };
      const quoteLimiter = createRateLimiter({ windowMs: 60 * 60 * 1000, max: 5, keyFn: (req) => `offerte:${(accounts.viewer(req) || {}).id || clientKey(req)}` });
      /**
       * De projectgegevens uit het offerteformulier: alleen de bekende velden, als tekst, zonder lege waarden.
       * @param {any} body Het formulier.
       * @returns {Record<string, string>} Bekende velden met inhoud.
       */
      const projectFieldsOf = (body) => {
        const out = {};
        for (const key of ['name', 'wish_date', 'address', 'contact_name', 'contact_phone', 'remark', 'ofa_number', 'project_list_id']) {
          const value = String((body || {})[key] || '').trim();
          if (value) out[key] = value;
        }
        return out;
      };
      // The form to request a quote with project details (business only and on the webshop API; otherwise the button posts directly).
      // An account page (Melding: TAK-0176): the internal /__shop-vm/ address answers its view model for the Vue page.
      accountRoute('/winkelwagen/offerte', async (req, res, asModel, next) => {
        try {
          if (withSlash(req, res)) return;
          if (!orderingOn()) return orderingOff(req, res);
          if (!accounts.viewer(req)) return res.redirect(303, '../../inloggen/');
          if (!quoteRequests || !projectListsOffered(req)) return res.redirect(303, '../');
          const cart = await orders.priceCart(tenantId, readCart(req), priceOptionsOf(req));
          if (!quoteRequests.offered(tenantId, cart)) return res.redirect(303, '../');
          const overview = await projectLists.overview(req);
          const listId = String(req.query.lijst || '');
          res.setHeader('Cache-Control', 'no-store');
          const values = listId ? { project_list_id: listId } : {};
          sendAccount(req, res, asModel, (groups) => quoteFormPage({ lists: overview.lists || [], values }, groups), (state) => AccountModels.quoteFormModel({ ...state, lists: overview.lists || [], values }));
        } catch (error) { next(error); }
      });
      // Een zakelijke klant vraagt een offerte aan voor zijn winkelwagen: dat maakt een concept in Offertes (nooit verstuurd) en meldt het aan het bedrijf.
      router.post('/winkelwagen/offerte', quoteLimiter, express.urlencoded({ extended: false, limit: '4kb' }), async (req, res, next) => {
        try {
          if (crossSite(req)) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
          if (!orderingOn()) return orderingOff(req, res);
          const viewer = accounts.viewer(req);
          if (!viewer) return res.redirect(303, '../../inloggen/');
          if (!quoteRequests || !viewer.isCustomer || viewer.customerGroup !== 'zakelijk') return res.redirect(303, '../');
          const cart = await orders.priceCart(tenantId, readCart(req), priceOptionsOf(req));
          if (!quoteRequests.offered(tenantId, cart)) return res.redirect(303, '../');
          // Met projectgegevens (het formulier): de API maakt de aanvraag met die gegevens en zet de projectlijst op "offerte aangevraagd".
          const project = projectFieldsOf(req.body);
          if (projectListsOffered(req) && Object.keys(project).length) {
            const asked = await projectLists.requestQuote(req, { lines: cart.lines, project });
            if (asked.error) {
              if (asked.error === 'invalid' || asked.error === 'not_found') {
                const overview = await projectLists.overview(req);
                return sendWithGroups(req, res, 422, (groups) => quoteFormPage({ lists: overview.lists || [], values: project, error: asked.error === 'not_found' ? 'lijst' : 'ongeldig' }, groups));
              }
              return res.redirect(303, `../?offerte=${asked.error === 'not_possible' ? 'niet' : asked.error === 'limit' ? 'limiet' : 'fout'}`);
            }
            return res.redirect(303, '../?offerte=ja');
          }
          const made = await quoteRequests.request(tenantId, viewer, accounts.businessProfile(viewer), cart, req);
          // Een mislukte aanvraag krijgt een vaste melding op de winkelwagen (nooit de tekst van de API in het adres).
          if (made.error) return res.redirect(303, `../?offerte=${made.status === 409 ? 'niet' : made.status === 429 ? 'limiet' : 'fout'}`);
          // In de API-stand legt de API de aanvraag zelf vast (`audited`); het account bestaat dan niet in deze database.
          if (made.quote && !made.duplicate && !made.audited) onQuoteRequest(req, made.quote, viewer, made.mailed);
          res.redirect(303, '../?offerte=ja');
        } catch (error) { next(error); }
      });
      // Projectlijsten (TAK-0044): alleen voor een zakelijke klant, en alleen als de shop op de webshop-API draait. De API weigert de rest.
      /**
       * Of dit verzoek van een zakelijke klant komt en de shop projectlijsten heeft (de API weigert de rest).
       * @param {object} req Het verzoek.
       * @returns {boolean} true als projectlijsten getoond worden.
       */
      const projectListsOffered = (req) => {
        const viewer = accounts.viewer(req);
        return Boolean(projectLists && viewer && viewer.isCustomer && viewer.customerGroup === 'zakelijk');
      };
      const listForm = express.urlencoded({ extended: false, limit: '4kb' });
      // De winkelwagen opslaan als projectlijst.
      router.post('/winkelwagen/projectlijst', listForm, async (req, res, next) => {
        try {
          if (crossSite(req)) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
          if (!orderingOn()) return orderingOff(req, res);
          if (!accounts.viewer(req)) return res.redirect(303, '../../inloggen/');
          if (!projectListsOffered(req)) return res.redirect(303, '../');
          const lines = readCart(req);
          const name = String((req.body || {}).name || '').trim().slice(0, 120);
          if (!lines.length) return res.redirect(303, '../?projectlijst=leeg');
          if (!name) return res.redirect(303, '../?projectlijst=ongeldig');
          const saved = await projectLists.save(req, { name, note: '', lines });
          const codes = { limit: 'limiet', invalid: 'ongeldig' };
          res.redirect(303, `../?projectlijst=${saved.error ? (codes[saved.error] || 'fout') : 'opgeslagen'}`);
        } catch (error) { next(error); }
      });
      /**
       * Gemeenschappelijke voorwaarden van de projectlijstpagina's: bestellen aan, ingelogd en lijsten beschikbaar.
       * @param {object} req Het verzoek.
       * @param {object} res Het antwoord.
       * @param {Function} render Bouwt het antwoord als alles klopt.
       * @param {string} depth Relatief pad van deze pagina naar de shop-startpagina (bijvoorbeeld `../../`).
       * @returns {Promise<any>} Uitkomst van render of een doorverwijzing.
       */
      const listsRoot = async (req, res, render, depth) => {
        if (!orderingOn()) return orderingOff(req, res);
        if (!accounts.viewer(req)) return res.redirect(303, `${depth}inloggen/`);
        if (!projectLists) return res.redirect(303, `${depth}account/`);
        res.setHeader('Cache-Control', 'no-store');
        return render();
      };
      accountRoute('/account/projectlijsten', async (req, res, asModel, next) => {
        try {
          if (withSlash(req, res)) return;
          await listsRoot(req, res, async () => {
            const result = await projectLists.overview(req);
            const notice = String(req.query.melding || '');
            sendAccount(req, res, asModel, (groups) => projectListsPage(result, groups, notice), (state) => AccountModels.projectListsModel({ ...state, result, notice }));
          }, '../../');
        } catch (error) { next(error); }
      });
      accountRoute('/account/projectlijsten/:id', async (req, res, asModel, next) => {
        try {
          if (withSlash(req, res)) return;
          await listsRoot(req, res, async () => {
            const result = await projectLists.show(req, req.params.id);
            if (result.error === 'not_found') return sendWithGroups(req, res, 404, (groups) => notFoundPage('../../../', groups));
            if (!result.list) return res.redirect(303, '../?melding=fout');
            const notice = String(req.query.melding || '');
            sendAccount(req, res, asModel, (groups) => projectListPage(result.list, groups, notice), (state) => AccountModels.projectListModel({ ...state, list: result.list, notice }));
          }, '../../../');
        } catch (error) { next(error); }
      });
      // Een lijst in de winkelwagen zetten (erbij of de wagen vervangen): prijzen en voorraad worden daarna zoals altijd opnieuw berekend.
      router.post('/account/projectlijsten/:id/winkelwagen', listForm, async (req, res, next) => {
        try {
          if (crossSite(req)) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
          await listsRoot(req, res, async () => {
            const result = await projectLists.show(req, req.params.id);
            if (!result.list) return res.redirect(303, '../../?melding=fout');
            const wanted = result.list.lines.filter((line) => line.available && line.qty >= 1).map((line) => ({ code: String(line.code).toUpperCase(), qty: line.qty }));
            const base = (req.body || {}).mode === 'replace' ? [] : readCart(req);
            const merged = addCartLines(base, wanted);
            writeCart(req, res, merged.lines);
            const notOrderable = [...result.list.lines.filter((line) => !line.available).map((line) => line.code), ...merged.skipped];
            res.redirect(303, `../../../../winkelwagen/?opnieuw=${wanted.length - merged.skipped.length}${notOrderable.length ? `&niet=${encodeURIComponent(notOrderable.join(','))}` : ''}`);
          }, '../../../../');
        } catch (error) { next(error); }
      });
      router.post('/account/projectlijsten/:id/verwijderen', listForm, async (req, res, next) => {
        try {
          if (crossSite(req)) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
          await listsRoot(req, res, async () => {
            const out = await projectLists.remove(req, req.params.id);
            res.redirect(303, `../../?melding=${out.ok ? 'verwijderd' : 'fout'}`);
          }, '../../../../');
        } catch (error) { next(error); }
      });
      // Mijn account > Offertes (TAK-0044): overzicht, één offerte en "Akkoord, bestellen". Dezelfde voorwaarden als de projectlijsten.
      const shopQuotes = projectLists ? projectLists.quotes : null;
      /**
       * Gemeenschappelijke voorwaarden van de offertepagina's: bestellen aan, ingelogd en offertes beschikbaar.
       * @param {object} req Het verzoek.
       * @param {object} res Het antwoord.
       * @param {Function} render Bouwt het antwoord als alles klopt.
       * @param {string} depth Relatief pad van deze pagina naar de shop-startpagina.
       * @returns {Promise<any>} Uitkomst van render of een doorverwijzing.
       */
      const quotesRoot = async (req, res, render, depth) => {
        if (!orderingOn()) return orderingOff(req, res);
        if (!accounts.viewer(req)) return res.redirect(303, `${depth}inloggen/`);
        if (!shopQuotes) return res.redirect(303, `${depth}account/`);
        res.setHeader('Cache-Control', 'no-store');
        return render();
      };
      accountRoute('/account/offertes', async (req, res, asModel, next) => {
        try {
          if (withSlash(req, res)) return;
          await quotesRoot(req, res, async () => {
            const result = await shopQuotes.overview(req);
            const notice = String(req.query.melding || '');
            sendAccount(req, res, asModel, (groups) => shopQuotesPage(result, groups, notice), (state) => AccountModels.shopQuotesModel({ ...state, result, notice }));
          }, '../../');
        } catch (error) { next(error); }
      });
      accountRoute('/account/offertes/:id', async (req, res, asModel, next) => {
        try {
          if (withSlash(req, res)) return;
          await quotesRoot(req, res, async () => {
            const result = await shopQuotes.show(req, req.params.id);
            if (result.error === 'not_found') return sendWithGroups(req, res, 404, (groups) => notFoundPage('../../../', groups));
            if (!result.quote) return res.redirect(303, '../?melding=fout');
            const notice = String(req.query.melding || '');
            sendAccount(req, res, asModel, (groups) => shopQuotePage(result.quote, groups, notice), (state) => AccountModels.shopQuoteModel({ ...state, quote: result.quote, notice }));
          }, '../../../');
        } catch (error) { next(error); }
      });
      router.get('/account/offertes/:id/offerte.pdf', async (req, res, next) => {
        try {
          await quotesRoot(req, res, async () => {
            const file = await shopQuotes.pdf(req, req.params.id);
            if (file.error === 'not_found') return sendWithGroups(req, res, 404, (groups) => notFoundPage('../../../', groups));
            if (!file.body) return res.redirect(303, '../?melding=fout');
            res.setHeader('Content-Disposition', `attachment; filename="${file.name.replace(/[^A-Za-z0-9._-]/g, '_')}"`);
            res.setHeader('X-Content-Type-Options', 'nosniff');
            res.type('application/pdf').send(file.body);
          }, '../../../');
        } catch (error) { next(error); }
      });
      router.post('/account/offertes/:id/akkoord', listForm, async (req, res, next) => {
        try {
          if (crossSite(req)) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
          await quotesRoot(req, res, async () => {
            const body = req.body || {};
            const out = await shopQuotes.accept(req, req.params.id, { version: String(body.version || '').slice(0, 64), terms: String(body.terms || '') === 'ja', deliveryAddress: String(body.delivery_address || '').trim().slice(0, 400), projectNote: String(body.project_note || '').trim().slice(0, 300) });
            if (out.error === 'not_found') return sendWithGroups(req, res, 404, (groups) => notFoundPage('../../../../', groups));
            res.redirect(303, `../?melding=${out.ok ? 'akkoord' : (out.error || 'fout')}`);
          }, '../../../../');
        } catch (error) { next(error); }
      });
      // Een eerdere bestelling opnieuw bestellen: de artikelen die nog te koop zijn komen bij de winkelwagen; prijzen en voorraad worden opnieuw berekend.
      router.post('/bestelling/:id/opnieuw', express.urlencoded({ extended: false, limit: '2kb' }), async (req, res) => {
        if (crossSite(req)) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
        if (!orderingOn()) return orderingOff(req, res);
        const access = await orderAccessOf(req, req.params.id);
        if (!access) return orderAccessDenied(req, res, req.params.id, '../../../inloggen/', '../../../');
        const wanted = access.order.lines.map((line) => ({ code: String(line.code).toUpperCase(), qty: line.qty }));
        const priced = await orders.priceCart(tenantId, wanted, priceOptionsOf(req));
        const known = wanted.filter((line) => !priced.missing.map((code) => String(code).toUpperCase()).includes(line.code) && line.qty >= 1);
        const merged = addCartLines(readCart(req), known);
        writeCart(req, res, merged.lines);
        const notOrderable = [...priced.missing, ...merged.skipped];
        res.redirect(303, `../../../winkelwagen/?opnieuw=${known.length - merged.skipped.length}${notOrderable.length ? `&niet=${encodeURIComponent(notOrderable.join(','))}` : ''}`);
      });
      // De klant wijzigt een open bestelling in Mijn account (TAK-0041): aantallen, regels weg of een artikel erbij. Alleen met de webshop-API
      // en een account; de API beslist wat mag. Een uitkomst komt als vaste code terug in het adres.
      router.post('/bestelling/:id/wijzigen', express.urlencoded({ extended: false, limit: '8kb' }), async (req, res, next) => {
        try {
          if (crossSite(req)) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
          if (!orderingOn()) return orderingOff(req, res);
          const access = await orderAccessOf(req, req.params.id);
          if (!access || access.guest || !orderEdit) return orderAccessDenied(req, res, req.params.id, '../../../inloggen/', '../../../');
          res.setHeader('Cache-Control', 'no-store');
          const body = req.body || {};
          const details = await orderEdit.details(req, req.params.id, access.viewer);
          if (!details) return res.redirect(303, '../#wijzigen');
          const changes = [];
          for (const [index, line] of access.order.lines.entries()) {
            line.lineId = details.lineIds[index];
            const wanted = body[`qty:${line.lineId}`];
            if (!line.lineId || wanted === undefined || wanted === '') continue;
            const qty = Math.floor(Number(wanted));
            if (!Number.isFinite(qty) || qty < 0 || qty > 99999) return res.redirect(303, '../?wijziging=invalid_quantity#wijzigen');
            if (qty === 0) changes.push({ op: 'remove', line_id: line.lineId });
            else if (qty !== line.qty) changes.push({ op: 'qty', line_id: line.lineId, qty });
          }
          const addCode = String(body.addCode || '').trim().slice(0, 60);
          if (addCode) {
            const addQty = Math.floor(Number(body.addQty));
            if (!Number.isFinite(addQty) || addQty < 1 || addQty > 99999) return res.redirect(303, '../?wijziging=invalid_quantity#wijzigen');
            changes.push({ op: 'add', code: addCode, qty: addQty });
          }
          if (!changes.length) return res.redirect(303, '../#wijzigen');
          const out = await orderEdit.change(req, req.params.id, changes);
          res.redirect(303, `../?wijziging=${out.error ? encodeURIComponent(out.error) : 'ok'}#wijzigen`);
        } catch (error) { next(error); }
      });
      /**
       * The cart page, answered twice like the CMS pages: as HTML (the old page) and, on the internal /__shop-vm/ address,
       * as view model for the Vue page (ADR 0154, Melding: TAK-0164).
       * @param {boolean} internal Whether this is the view model address.
       * @returns {(req: object, res: object) => Promise<void>} The handler.
       */
      const cartHandler = (internal) => async (req, res) => {
        if (internal && req.get('X-Shop-View-Model') !== '1') return res.status(404).end();
        if (!internal && withSlash(req, res)) return;
        if (!orderingOn()) return orderingOff(req, res);
        res.setHeader('Cache-Control', 'no-store');
        const cart = await orders.priceCart(tenantId, readCart(req), priceOptionsOf(req));
        // A visit to the /test/ preview is no funnel step (the real address records it).
        if (cart.lines.length && !(internal && req.get('X-Shop-Test'))) track(req, 'cart');
        /**
         * Leest een lijst artikelcodes uit de zoekopdracht (alleen veilige tekens, hoogstens 60).
         * @param {*} value De waarde uit de zoekopdracht.
         * @returns {string[]} De codes.
         */
        const codesOf = (value) => String(value || '').split(',').map((code) => code.replace(/[^A-Za-z0-9._\- ]/g, '').trim().slice(0, 60)).filter(Boolean).slice(0, 60);
        const fromPlan = req.query.plan === undefined ? null : { added: Math.max(0, Math.floor(Number(req.query.plan)) || 0), notOrderable: codesOf(req.query.niet), otherUnit: codesOf(req.query.eenheid) };
        const continuePath = lastListPath(req);
        const shipping = cart.lines.length ? shippingHintOf(cart) : null;
        const notice = req.query.vol === '1' ? 'Je winkelwagen is vol: deze wijziging paste er niet meer bij. Plaats eerst deze bestelling en bestel de rest daarna.' : '';
        const extras = { shipping, paymentOptions: paymentOptionsOf(accounts.viewer(req)), continueHref: continuePath ? `../${continuePath}` : '../', quoteRequest: quoteOffered(req, cart), projectList: projectListsOffered(req), projectListNotice: String(req.query.projectlijst || ''), quoteSent: req.query.offerte === 'ja', quoteError: ['niet', 'limiet', 'fout'].includes(req.query.offerte) ? req.query.offerte : '', quoteForm: projectListsOffered(req), reordered: req.query.opnieuw === undefined ? null : { added: Math.max(0, Math.floor(Number(req.query.opnieuw)) || 0), notOrderable: codesOf(req.query.niet) } };
        sendCms(req, res, internal && !isPreview(req), () => cartPage(cart, catalogOf(req).groups, notice, fromPlan, extras), (state) => cartPageModel({ cart, groups: catalogOf(req).groups, notice, fromPlan, extras, continuePath: continuePath || '', ...state }));
      };
      router.get('/winkelwagen', cartHandler(false));
      router.get('/__shop-vm/winkelwagen', cartHandler(true));
      // Het materiaal uit de stuklijst van de planner in één keer in de winkelwagen (formulier uit de planner, velden q:<code>).
      // "Alles in winkelwagen" bij Vaak samen besteld: het artikel met zijn partners in één keer (één stuk elk). Alleen wat bestaat, leverbaar is en de gewone prijsregels van deze bezoeker volgt.
      router.post('/winkelwagen/samen', express.urlencoded({ extended: false, limit: '2kb', parameterLimit: 10 }), async (req, res) => {
        if (crossSite(req)) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
        if (!orderingOn()) return orderingOff(req, res);
        const codes = [...new Set([].concat(req.body && req.body.code || []).map((code) => String(code).trim().toUpperCase()).filter(Boolean))].slice(0, 4);
        if (!codes.length) return res.redirect(303, '../');
        const priced = await orders.priceCart(tenantId, codes.map((code) => ({ code, qty: 1 })), priceOptionsOf(req));
        const orderable = priced.lines.filter((line) => line.available >= 1).map((line) => ({ code: String(line.code).toUpperCase(), qty: 1 }));
        const merged = addCartLines(readCart(req), orderable);
        if (orderable.length) writeCart(req, res, merged.lines);
        if (orderable.length && !merged.skipped.length) track(req, 'cart_add');
        res.redirect(303, merged.skipped.length ? '../?vol=1' : '../');
      });
      router.post('/winkelwagen/planner', express.urlencoded({ extended: false, limit: '32kb', parameterLimit: 200 }), async (req, res) => {
        if (crossSite(req)) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
        if (!orderingOn()) return orderingOff(req, res);
        const wanted = plannedLinesFrom(req.body);
        if (!wanted.length) return res.redirect(303, '../');
        const priced = await orders.priceCart(tenantId, wanted, priceOptionsOf(req));
        const viewer = accounts.viewer(req);
        const plannedByCode = new Map(wanted.map((line) => [line.code, line]));
        // De eenheid van het plan (meestal meter of stuk) moet passen bij die van het artikel: anders omrekenen met de inhoud per eenheid, of weglaten (W-10).
        const converted = priced.lines.map((line) => ({ line, qty: convertPlannedQty(plannedByCode.get(String(line.code).toUpperCase()), line) }));
        const otherUnit = converted.filter((entry) => entry.qty === null).map((entry) => String(entry.line.code).toUpperCase());
        // Een groothandelsklant bestelt per verpakkingseenheid en vanaf een minimum: die aantallen kloppen dan meteen.
        const rounded = converted.filter((entry) => entry.qty !== null).map(({ line, qty }) => ({ code: String(line.code).toUpperCase(), qty: viewer && viewer.wholesale ? Wholesale.roundUpQty(qty, { packSize: line.packSize, orderMinQty: line.minimum }) : qty }));
        // Een afgerond aantal boven het maximum per regel kan niet besteld worden: die regel blijft weg en een bestaande regel in de wagen ongewijzigd.
        const known = rounded.filter((line) => line.qty <= MAX_QTY);
        const tooMany = rounded.filter((line) => line.qty > MAX_QTY).map((line) => line.code);
        const merged = setCartLines(readCart(req), known);
        writeCart(req, res, merged.lines);
        const notOrderable = [...priced.missing, ...tooMany, ...merged.skipped];
        res.redirect(303, `../?plan=${known.length - merged.skipped.length}${notOrderable.length ? `&niet=${encodeURIComponent(notOrderable.join(','))}` : ''}${otherUnit.length ? `&eenheid=${encodeURIComponent(otherUnit.join(','))}` : ''}`);
      });
      /**
       * Controleert dat de bezoeker een groothandelsklant is bij een bestelling; anders is de pagina er niet (of moet hij eerst inloggen).
       * @param {object} req Het verzoek.
       * @param {object} res Het antwoord.
       * @returns {?object} De ingelogde groothandelsklant, of null nadat er een antwoord is gestuurd.
       */
      const wholesaleViewer = (req, res) => {
        if (!orderingOn()) { orderingOff(req, res); return null; }
        const viewer = accounts.viewer(req);
        if (!viewer) { res.redirect(req.method === 'POST' ? 303 : 302, '../inloggen/'); return null; }
        if (!viewer.wholesale) { sendWithGroups(req, res, 404, (groups) => notFoundPage('../', groups)); return null; }
        return viewer;
      };
      /**
       * Zet gevraagde artikelen om in winkelwagenregels: onbekende codes vallen af (met een melding) en aantallen worden naar boven afgerond op de verpakkingseenheid en minimale afname.
       * @param {object} catalog De catalogus.
       * @param {{ code: string, qty: number }[]} wanted De gevraagde codes en aantallen.
       * @returns {{ entries: { code: string, qty: number }[], adjusted: object[], problems: object[] }} De regels voor de wagen, de aangepaste aantallen en de codes die niet bestaan.
       */
      const resolveWanted = (catalog, wanted) => {
        const byCode = new Map(orderableProducts(catalog).map((product) => [product.code.toUpperCase(), product]));
        const entries = [];
        const adjusted = [];
        const problems = [];
        for (const want of wanted) {
          const product = byCode.get(want.code);
          if (!product) { problems.push({ text: want.code, message: 'Onbekende artikelcode, of niet meer te koop.' }); continue; }
          const terms = { packSize: product.packSize, orderMinQty: product.minimum };
          const qty = Wholesale.roundUpQty(want.qty, terms);
          if (qty > MAX_QTY) { problems.push({ text: want.code, message: `Het afgeronde aantal (${qty}) is hoger dan het maximum van ${MAX_QTY} stuks per regel.` }); continue; }
          if (qty !== want.qty) adjusted.push({ code: product.code, from: want.qty, to: qty, reason: Wholesale.quantityProblem(want.qty, terms) });
          entries.push({ code: product.code.toUpperCase(), qty });
        }
        return { entries, adjusted, problems };
      };
      /**
       * De gevraagde artikelen uit een formulier van het groothandelsvenster: de ingevulde lijst, een geplakte lijst of een eerdere bestelling.
       * @param {object} body De velden van het formulier (action, q:<code>, lijst of orderId).
       * @param {object} viewer De ingelogde klant.
       * @returns {Promise<{ wanted: { code: string, qty: number }[], problems: object[], pasted: string }|null>} De gevraagde regels, de regels die niet te lezen waren en de geplakte tekst; null bij een onbekende actie.
       */
      const wantedFrom = async (body, viewer) => {
        if (body.action === 'bestellen') {
          const wanted = [];
          for (const [key, value] of Object.entries(body)) {
            const qty = Math.floor(Number(value));
            if (key.startsWith('q:') && qty >= 1) wanted.push({ code: key.slice(2).trim().toUpperCase(), qty });
          }
          return { wanted, problems: wanted.length ? [] : [{ text: 'Snelbestellijst', message: 'Vul bij minstens één artikel een aantal in.' }], pasted: '' };
        }
        if (body.action === 'plakken') {
          const text = String(body.lijst ?? '').slice(0, 20000);
          const parsed = Wholesale.parseOrderList(text);
          const problems = parsed.problems.map((problem) => ({ text: `Regel ${problem.line} (${problem.text})`, message: problem.message }));
          if (parsed.truncated) problems.push({ text: 'Lijst', message: `Alleen de eerste ${Wholesale.MAX_PASTE_LINES} regels zijn gelezen; plak de rest apart.` });
          if (!parsed.entries.length && !problems.length) problems.push({ text: 'Lijst', message: 'Er staan geen artikelcodes in de lijst.' });
          return { wanted: parsed.entries, problems, pasted: text, problemLines: parsed.problems.map((problem) => problem.line), rows: parsed.rows, stoppedAt: parsed.stoppedAt };
        }
        if (body.action === 'opnieuw') {
          // Met de webshop-API is ophalen async (ADR 0092); de eigen opslag geeft de bestelling meteen.
          const order = await orders.getForUser(tenantId, viewer.id, String(body.orderId ?? ''));
          if (!order) return { wanted: [], problems: [{ text: 'Bestelling', message: 'Deze bestelling is niet gevonden.' }], pasted: '' };
          return { wanted: order.lines.map((line) => ({ code: String(line.code).toUpperCase(), qty: line.qty })), problems: [], pasted: '' };
        }
        return null;
      };
      /**
       * De regels van een geplakte lijst die niet verwerkt zijn (onleesbaar, onbekende code of niet meer in de wagen gepast), zodat een gecorrigeerde lijst geen regels dubbel toevoegt.
       * @param {{ pasted: string, problemLines?: number[], rows?: object[], stoppedAt?: number }} request De uitkomst van wantedFrom.
       * @param {Set<string>} failedCodes De artikelcodes die niet in de wagen kwamen.
       * @returns {string} De overgebleven regels, onder elkaar.
       */
      const unprocessedLines = (request, failedCodes) => {
        if (!request.problemLines) return request.pasted;
        const unreadable = new Set(request.problemLines);
        const failedRows = new Set(request.rows.filter((row) => failedCodes.has(row.code)).map((row) => row.line));
        return request.pasted.replace(/\r/g, '').split('\n').filter((line, index) => line.trim() && (unreadable.has(index + 1) || failedRows.has(index + 1) || index >= request.stoppedAt)).join('\n');
      };
      /**
       * Toont het groothandelsvenster.
       * @param {object} req Het verzoek.
       * @param {object} res Het antwoord.
       * @param {object} viewer De groothandelsklant.
       * @param {{ notice?: ?object, pasted?: string }} [state] De melding na een actie en de geplakte tekst.
       * @returns {Promise<void>}
       */
      const showWholesale = async (req, res, viewer, { notice = null, pasted = '' } = {}) => {
        res.setHeader('Cache-Control', 'no-store');
        const recent = (await orders.listForUser(tenantId, viewer.id, { limit: 5 })).items.filter((order) => order.status !== 'geannuleerd');
        sendWithGroups(req, res, 200, (groups) => wholesalePage({ catalog: catalogOf(req), viewer, recent, notice, pasted }, groups));
      };
      /**
       * The wholesale window is answered twice: as HTML (the old page) and, on the internal /__shop-vm/ address, as view model for the
       * Vue page (ADR 0154, Melding: TAK-0171). The outcomes of an action (POST) stay HTML answers of the old storefront.
       * @param {boolean} internal Whether this is the view model address.
       * @returns {(req: object, res: object) => Promise<void>} The handler.
       */
      const wholesaleHandler = (internal) => async (req, res) => {
        if (internal && req.get('X-Shop-View-Model') !== '1') return res.status(404).end();
        if (!internal && withSlash(req, res)) return;
        const viewer = wholesaleViewer(req, res);
        if (!viewer) return;
        if (!internal || isPreview(req)) return showWholesale(req, res, viewer);
        res.setHeader('Cache-Control', 'no-store');
        const recent = (await orders.listForUser(tenantId, viewer.id, { limit: 5 })).items.filter((order) => order.status !== 'geannuleerd');
        return sendCms(req, res, true, () => '', (state) => wholesalePageModel({ catalog: catalogOf(req), viewer, recent, groups: catalogOf(req).groups, ...state }));
      };
      router.get('/groothandel', wholesaleHandler(false));
      router.get('/__shop-vm/groothandel', wholesaleHandler(true));
      // Eén adres voor alle acties van het venster (veld action), zodat de pagina na een actie op dezelfde plek blijft.
      router.post('/groothandel', express.urlencoded({ extended: false, limit: '256kb', parameterLimit: 3000 }), async (req, res) => {
        if (crossSite(req)) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
        const viewer = wholesaleViewer(req, res);
        if (!viewer) return;
        const request = await wantedFrom(req.body || {}, viewer);
        if (!request) return res.redirect(303, './');
        const resolved = resolveWanted(catalogOf(req), request.wanted);
        const merged = addCartLines(readCart(req), resolved.entries);
        if (resolved.entries.length) writeCart(req, res, merged.lines);
        const problems = [...request.problems, ...resolved.problems];
        const notice = { added: resolved.entries.length - merged.skipped.length, adjusted: resolved.adjusted, problems, skipped: merged.skipped };
        // Alles gelukt zonder iets te melden: meteen naar de winkelwagen.
        if (notice.added > 0 && !problems.length && !notice.adjusted.length && !notice.skipped.length) return res.redirect(303, '../winkelwagen/');
        if (resolved.entries.length) req.pendingCart = merged.lines;
        const failedCodes = new Set([...resolved.problems.map((problem) => problem.text), ...merged.skipped]);
        await showWholesale(req, res, viewer, { notice, pasted: problems.length || notice.skipped.length ? unprocessedLines(request, failedCodes) : '' });
      });
      router.post('/winkelwagen', form, async (req, res) => {
        if (crossSite(req)) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
        if (!orderingOn()) return orderingOff(req, res);
        const before = readCart(req);
        const after = applyCartAction(before, req.body || {});
        writeCart(req, res, after);
        const rejected = cartActionRejected(before, after, req.body || {});
        if (!rejected && req.body && req.body.action === 'add') track(req, 'cart_add');
        res.redirect(303, rejected ? './?vol=1' : './');
      });
      /**
       * De verzendinstelling van deze winkel (de instelling `shopShipping`, gesaneerd).
       * @returns {object} De instelling met ophalen en DPD.
       */
      const shippingConfig = () => Shipping.sanitizeShipping(shippingSetting());
      /**
       * De verzendgegevens voor de winkelwagenpagina: kosten, levertijd en wat er aan gratis bezorgen ontbreekt, voor het eerste bezorgbare land.
       * @param {object} cart De geprijsde winkelwagen.
       * @returns {?object} De gegevens (storefront-order-pages.js, shippingHint), of null zonder bezorgmethode.
       */
      const shippingHintOf = (cart) => {
        const config = shippingConfig();
        const countries = Shipping.countriesOf(config);
        const first = countries.length ? countries[0] : { code: 'NL', name: 'Nederland' };
        return shippingHint(orders.shippingQuote(cart, config, first.code), cart, first.name);
      };
      /**
       * De betaalwijzen die deze klant bij het afrekenen mag kiezen.
       * @param {{ customerGroup?: string }} viewer De ingelogde klant.
       * @returns {string[]} 'online' en/of 'rekening'.
       */
      const paymentOptionsOf = (viewer) => (viewer && viewer.isGuest ? ['online'] : payments ? payments.optionsFor(tenantId, viewer) : ['rekening']);
      /**
       * Bepaalt het land en de verzendmethode die bij het afrekenen getoond worden.
       * @param {object} cart De geprijsde winkelwagen.
       * @param {object} input Het gekozen land en de gekozen methode (query of formulier).
       * @param {object|null} viewer De ingelogde klant (withBusinessProfile): alleen het goedgekeurde btw-nummer van zijn account verlegt de btw.
       * @returns {{ quote: object, country: string, method: string, summary: ?object, summaries: object }} De opties, het land (een bezorgbaar land), de methode (de gekozen, anders de eerste beschikbare), de totalen bij die methode en de totalen per beschikbare methode.
       */
      const checkoutChoice = (cart, input, viewer) => {
        const config = shippingConfig();
        const countries = Shipping.countriesOf(config);
        const asked = String(input.country || input.land || '').toUpperCase();
        const country = countries.some((entry) => entry.code === asked) ? asked : countries.length ? countries[0].code : 'NL';
        const quote = orders.shippingQuote(cart, config, country);
        const asking = String(input.shippingMethod || '');
        const available = quote.options.filter((option) => option.available);
        const method = Shipping.defaultMethod(quote.options, asking);
        const chosen = available.find((option) => option.method === method);
        const group = cart.pricesExcl ? 'zakelijk' : '';
        const vatNumber = Vat.normalizeVatNumber(input.vatNumber);
        const summaries = {};
        const approvedVatNumber = viewer && viewer.profile ? viewer.profile.vatNumber : '';
        for (const option of available) summaries[option.method] = orders.orderTotals(cart, option, { group, country, vatNumber, approvedVatNumber });
        return { quote, country, method, summary: chosen ? summaries[method] : null, summaries };
      };

      /**
       * Vult een zakelijke klant aan met de bedrijfsgegevens uit het account (voor het vooraf invullen van het afrekenformulier).
       * @param {object|null} viewer De ingelogde klant, of null.
       * @returns {object|null} De klant, bij een zakelijke klant met `profile` (companyName, vatNumber).
       */
      const withBusinessProfile = (viewer) => (viewer && viewer.customerGroup === 'zakelijk' ? { ...viewer, profile: accounts.businessProfile(viewer) } : viewer);

      /**
       * De uitslag van de btw-controle voor een bestelling van een ingelogde, niet-zakelijke klant die een btw-nummer invulde.
       * @param {object|null} account De ingelogde klant (null bij een gast).
       * @param {*} rawNumber Het ingevulde btw-nummer.
       * @returns {Promise<{ number: string, status: string, checkedAt: string, name?: string }|null>} De uitslag (geldig, ongeldig of onbereikbaar), of null zonder nummer.
       */
      const vatCheckOf = async (account, rawNumber) => {
        const number = Vat.normalizeVatNumber(String(rawNumber || '').slice(0, 40));
        if (!account || account.customerGroup === 'zakelijk' || !number) return null;
        const checkedAt = new Date().toISOString();
        if (!Vat.validVatNumber(number)) return { number, status: 'ongeldig', checkedAt };
        if (!vies) return { number, status: 'onbereikbaar', checkedAt };
        const found = await vies.check(number);
        return { number, status: found.status, checkedAt: found.checkedAt || checkedAt, ...(found.status === 'geldig' && found.name && found.name !== '---' ? { name: found.name } : {}) };
      };

      /**
       * Answers a checkout or order page (Melding: TAK-0179): the old HTML page, or on the internal /__shop-vm/ address its view
       * model for the Vue page in the new stack (storefront-vue-order-model.js), with the same status and headers.
       * @param {object} req The request.
       * @param {object} res The response.
       * @param {boolean} asModel true = answer the view model as JSON instead of the HTML page.
       * @param {number} status The status code.
       * @param {(groups: object[]) => string} render Builds the old HTML page.
       * @param {(state: { content: object, shop: object, groups: object[], plannerOn: boolean }) => object} model Builds the view model.
       * @returns {void}
       */
      const sendOrderPage = (req, res, asModel, status, render, model) => {
        if (!asModel) return sendWithGroups(req, res, status, render);
        const { flags } = pageStateOf(req, res, status);
        res.setHeader('X-Shop-View-Model', '1');
        return res.json(model({ content: contentOf(req), shop: flags, groups: catalogOf(req).groups, plannerOn: plannerOn() }));
      };
      /**
       * Answers the checkout form (checkoutPage) as HTML or as view model.
       * @param {object} req The request.
       * @param {object} res The response.
       * @param {boolean} asModel true = the view model.
       * @param {number} status The status code.
       * @param {object} input The inputs of checkoutPage().
       * @returns {void}
       */
      const sendCheckout = (req, res, asModel, status, input) => sendOrderPage(req, res, asModel, status, (groups) => checkoutPage(input, groups), (state) => OrderModels.checkoutModel({ ...input, ...state }));
      /**
       * Whether this form (POST) came in on the internal view model address of a checkout or order page (Laravel hands the
       * form on there): then it needs header X-Shop-View-Model (otherwise 404). `1` asks for the view model of a re-render,
       * `html` for the old HTML page (the page's switch is off); a preview always gets the old page.
       * @param {object} req The request.
       * @param {object} res The response.
       * @returns {{ refused: boolean, asModel: boolean }} refused = 404 sent; asModel = answer the view model.
       */
      const internalOf = (req, res) => {
        if (!req.path.startsWith('/__shop-vm/')) return { refused: false, asModel: false };
        const wanted = req.get('X-Shop-View-Model');
        if (wanted !== '1' && wanted !== 'html') { res.status(404).end(); return { refused: true, asModel: false }; }
        return { refused: false, asModel: wanted === '1' && !isPreview(req) };
      };

      /**
       * The checkout page (GET), also on the internal view model address.
       * @param {boolean} internal Whether this is the view model address.
       * @returns {(req: object, res: object) => Promise<void>} The handler.
       */
      const checkoutHandler = (internal) => async (req, res) => {
        if (internal && req.get('X-Shop-View-Model') !== '1') return res.status(404).end();
        const asModel = internal && !isPreview(req);
        if (!internal && withSlash(req, res)) return;
        if (!orderingOn()) return orderingOff(req, res);
        res.setHeader('Cache-Control', 'no-store');
        const cart = await orders.priceCart(tenantId, readCart(req), priceOptionsOf(req));
        if (!cart.lines.length || !cart.ok) return res.redirect(302, '../winkelwagen/');
        const viewer = withBusinessProfile(accounts.viewer(req));
        /**
         * Counts a funnel step; a visit to the /test/ preview is none (the real address records it).
         * @param {string} step The funnel step.
         * @returns {void}
         */
        const count = (step) => { if (!(internal && req.get('X-Shop-Test'))) track(req, step); };
        if (!viewer) {
          // Zonder account: kiezen (inloggen, account maken of als gast bestellen) of, na die keuze, het afrekenformulier voor een gast.
          if (guestCheckoutOn() && req.query.gast === '1') { count('checkout'); return sendCheckout(req, res, asModel, 200, { cart, viewer: GUEST_VIEWER, guest: true, paymentOptions: ['online'], ...checkoutChoice(cart, req.query || {}, null) }); }
          count('checkout_login');
          return sendOrderPage(req, res, asModel, 200, (groups) => checkoutLoginPage(groups, cart, { guestAllowed: guestCheckoutOn() }), (state) => OrderModels.checkoutLoginModel({ ...state, cart, guestAllowed: guestCheckoutOn() }));
        }
        count('checkout');
        sendCheckout(req, res, asModel, 200, { cart, viewer, paymentOptions: paymentOptionsOf(viewer), ...checkoutChoice(cart, { vatNumber: viewer.profile ? viewer.profile.vatNumber : '', ...(req.query || {}) }, viewer) });
      };
      router.get('/afrekenen', checkoutHandler(false));
      router.get('/__shop-vm/afrekenen', checkoutHandler(true));
      // The checkout form (POST). The Vue page in the new stack posts the same form; Laravel hands it on unchanged to the
      // internal address /__shop-vm/afrekenen/, which answers a re-render as view model and everything else (redirect, refusal) as is.
      router.post(['/afrekenen', '/__shop-vm/afrekenen'], form, async (req, res, next) => {
        const internal = internalOf(req, res);
        if (internal.refused) return;
        const asModel = internal.asModel;
        if (crossSite(req)) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
        if (!orderingOn()) return orderingOff(req, res);
        const body = req.body || {};
        const account = withBusinessProfile(accounts.viewer(req));
        // Zonder account alleen als gast (verborgen veld `guest` van het gastformulier) en alleen als dat aan staat.
        const guestMode = !account && guestCheckoutOn() && body.guest === 'ja';
        if (!account && !guestMode) return res.redirect(303, './');
        const viewer = account || GUEST_VIEWER;
        // Limieten vóór het rekenwerk (B-39): het bijwerken van het totaal (ook op de achtergrond bij elke wijziging) heeft een eigen ruime limiet, een bestelpoging de strengere.
        if (body.action === 'update' ? totalsLimited(req, res) : attemptsLimited(req, res)) return res.status(429).type('text').send('Te veel bestelpogingen vanaf dit adres. Probeer het later opnieuw.');
        // Land wijzigen: alleen de pagina opnieuw tonen met de kosten voor dat land, zonder te bestellen.
        if (body.action === 'update') {
          res.setHeader('Cache-Control', 'no-store');
          const cart = await orders.priceCart(tenantId, readCart(req), checkoutPriceOptionsOf(req, body));
          if (!cart.lines.length || !cart.ok) return res.redirect(303, '../winkelwagen/');
          return sendCheckout(req, res, asModel, 200, { cart, viewer, guest: guestMode, paymentOptions: paymentOptionsOf(viewer), values: body, ...checkoutChoice(cart, body, viewer) });
        }
        // Onzichtbare captcha (alleen als hij aan staat), vóór het doorrekenen van de bestelling (B-39): bij een weigering de afrekenpagina opnieuw met alles wat is ingevuld.
        const human = await humanCheck(req, 'checkout');
        if (!human.ok) {
          const cart = await orders.priceCart(tenantId, readCart(req), checkoutPriceOptionsOf(req, body));
          if (!cart.lines.length || !cart.ok) return res.redirect(303, '../winkelwagen/');
          res.setHeader('Cache-Control', 'no-store');
          return sendCheckout(req, res, asModel, human.status, { cart, viewer, guest: guestMode, paymentOptions: paymentOptionsOf(viewer), error: human.message, values: body, ...checkoutChoice(cart, body, viewer) });
        }
        // Hoort het getoonde totaal niet bij de actuele invoer (btw-nummer, land, methode) of ontbreekt het? Dan eerst opnieuw tonen, zonder te bestellen.
        {
          const cart = await orders.priceCart(tenantId, readCart(req), checkoutPriceOptionsOf(req, body));
          if (cart.lines.length && cart.ok) {
            const choice = checkoutChoice(cart, body, viewer);
            const shown = String(body.expectedTotal === undefined ? '' : body.expectedTotal).trim();
            const current = choice.summary ? choice.summary.totals.total : null;
            if (current !== null && (!/^\d+(\.\d+)?$/.test(shown) || Math.abs(Number(shown) - current) > 0.005)) {
              res.setHeader('Cache-Control', 'no-store');
              return sendCheckout(req, res, asModel, 200, { cart, viewer, guest: guestMode, paymentOptions: paymentOptionsOf(viewer), error: 'Het totaal is bijgewerkt voor je invoer. Controleer het bedrag en plaats je bestelling opnieuw.', values: body, ...choice });
            }
          }
        }
        if (guestMode ? guestOrdersLimited(req, res, body.email) : ordersLimited(viewer)) return res.status(429).type('text').send('Je hebt het afgelopen uur al veel bestellingen geplaatst. Probeer het later opnieuw of neem contact met ons op.');
        if (guestMode && guestOpenOrdersLimited(req, body.email)) return res.status(429).type('text').send('Je hebt nog bestellingen openstaan die niet betaald zijn. Reken die eerst af (via de bestelpagina of de link in je mail) of probeer het later opnieuw.');
        try {
          // Een Nederlands adres komt uit postcode + huisnummer (PDOK): straat en woonplaats uit de browser worden niet vertrouwd,
          // behalve als de klant aangeeft dat zijn adres niet gevonden wordt (dan 'niet gecontroleerd'). Dat geldt voor het factuuradres
          // en, als het afleveradres afwijkt, ook voor dat adres (velden met voorvoegsel `delivery`).
          let placed = body;
          let addressUnverified = false;
          let deliveryUnverified = false;
          if (addressGuard && Shipping.CARRIERS.includes(String(body.shippingMethod || ''))) {
            const deliveryCountry = String(body.country || 'NL').toUpperCase();
            const same = deliverySameOf(body);
            const parts = [{ delivery: false, country: same ? deliveryCountry : String(body.billingCountry || 'NL').toUpperCase() }];
            if (!same) parts.push({ delivery: true, country: deliveryCountry });
            for (const part of parts) {
              if (part.country !== 'NL') continue;
              /**
               * De veldnaam van dit adres in het formulier (voorvoegsel `delivery` voor het afleveradres).
               * @param {string} name Basisnaam (street, postcode, city).
               * @returns {string} De veldnaam.
               */
              const key = (name) => (part.delivery ? `delivery${name[0].toUpperCase()}${name.slice(1)}` : name);
              const manualKey = part.delivery ? 'deliveryAddressManual' : 'addressManual';
              const resolved = await addressGuard.resolveParts({ street: String(body[key('street')] || '').trim(), postcode: String(body[key('postcode')] || '').trim() });
              // Niet gevonden of PDOK onbereikbaar, en de klant vult het adres bewust zelf in: bestellen mag, met de markering 'niet gecontroleerd' voor de medewerker (W-11).
              const manual = !resolved.ok && body[manualKey] === 'ja' && String(body[key('street')] || '').trim().length >= 3 && String(body[key('city')] || '').trim().length >= 2 && Boolean(normalizePostcode(body[key('postcode')]));
              if (manual) {
                if (part.delivery) deliveryUnverified = true; else addressUnverified = true;
              } else if (!resolved.ok) {
                res.setHeader('Cache-Control', 'no-store');
                const cart = await orders.priceCart(tenantId, readCart(req), checkoutPriceOptionsOf(req, body));
                const which = part.delivery ? 'het afleveradres' : 'je adres';
                return sendCheckout(req, res, asModel, resolved.status, { cart, viewer, guest: guestMode, paymentOptions: paymentOptionsOf(viewer), error: `${resolved.message} Wordt ${which} niet gevonden (bijvoorbeeld nieuwbouw)? Vink dan onder het adres aan dat je het zelf invult.`, values: body, ...checkoutChoice(cart, body, viewer) });
              } else placed = { ...placed, [key('street')]: resolved.street, [key('postcode')]: resolved.postcode, [key('city')]: resolved.city };
            }
          }
          // De bevestiging gaat naar het e-mailadres van het account, niet naar een vrij ingevuld adres (W-08).
          if (viewer.email) placed = { ...placed, email: viewer.email };
          // Btw verleggen (W-01): alleen met het goedgekeurde nummer van het account, en VIES moet het op dit moment niet ongeldig noemen.
          const approvedVatNumber = viewer.profile ? viewer.profile.vatNumber : '';
          let viesResult = null;
          {
            const cart = await orders.priceCart(tenantId, readCart(req), checkoutPriceOptionsOf(req, body));
            const choice = cart.lines.length ? checkoutChoice(cart, body, viewer) : null;
            // Met de webshop-API controleert de API zelf bij VIES (ADR 0092) en weigert met een melding; dan niet nog eens hier.
            if (choice && choice.summary && choice.summary.shifted && vies && !orders.checksVies) {
              const requester = Vat.normalizeVatNumber((settingsFor(tenantId).get('quoteProfile') || {}).vatNumber);
              viesResult = await vies.check(approvedVatNumber, Vat.validVatNumber(requester) ? requester : '');
              if (viesResult.status === 'ongeldig') {
                res.setHeader('Cache-Control', 'no-store');
                return sendCheckout(req, res, asModel, 409, { cart, viewer, guest: guestMode, paymentOptions: paymentOptionsOf(viewer), error: `Het btw-nummer ${approvedVatNumber} is volgens VIES (de btw-database van de EU) op dit moment niet geldig, dus de btw kan niet worden verlegd. Neem contact met ons op, of laat het btw-nummer leeg om met btw te bestellen.`, values: body, ...choice });
              }
            }
          }
          // Een btw-nummer van een niet-zakelijke klant (TAK-0024) wordt alleen vastgelegd en gecontroleerd; de btw blijft 21% en een ongeldig nummer of een storing houdt de bestelling niet tegen.
          const vatCheck = await vatCheckOf(account, body.vatNumber);
          // Een gast krijgt een toegangstoken voor zijn bestelling; de browser onthoudt het (cookie) en de mails bevatten de link.
          const access = guestMode ? guestOrders.newAccess(tenantId) : null;
          const out = await withVatNumber(vatCheck, () => orders.place(tenantId, { id: viewer.id, group: viewer.customerGroup, wholesale: wholesaleOf(viewer), vatNumber: approvedVatNumber, vies: viesResult, vatCheck, addressUnverified, deliveryUnverified, ...(access ? { guest: access } : {}) }, placed, readCart(req), shippingConfig(), Number(body.expectedTotal), paymentOptionsOf(viewer), sanitizePayment(settingsFor(tenantId).get('shopPayment'))));
          if (out.cart) return res.redirect(303, '../winkelwagen/');
          if (out.error) {
            const cart = await orders.priceCart(tenantId, readCart(req), checkoutPriceOptionsOf(req, body));
            return sendCheckout(req, res, asModel, out.status, { cart, viewer, guest: guestMode, paymentOptions: paymentOptionsOf(viewer), error: out.error, values: body, ...checkoutChoice(cart, body, viewer) });
          }
          writeCart(req, res, []);
          if (access) { rememberGuestGrant(req, res, out.order.id, access.token); rememberGuestOrder(req, out.order.id); }
          // De bestelling staat al vast: een fout in audit of mail mag de klant niet naar een foutpagina sturen, en de ene stap niet de andere overslaan.
          track(req, 'order');
          try { onOrder(req, out.order); } catch (failure) { console.error(`Audit van bestelling ${out.order.number} mislukt: ${failure.message}`); }
          // Een online bestelling wordt pas bevestigd als hij betaald is (zie payments.onPaid); de klant gaat eerst naar de betaalpagina.
          if (out.order.payment === 'online') return res.redirect(303, `../bestelling/${out.order.id}/?bedankt=1&betalen=1`);
          try { if (orderMail) await orderMail.sendPlaced(tenantId, out.order); } catch (failure) { console.error(`Mail van bestelling ${out.order.number} mislukt: ${failure.message}`); }
          res.redirect(303, `../bestelling/${out.order.id}/?bedankt=1`);
        } catch (error) { next(error); }
      });
      /**
       * The order page (GET), also on the internal view model address (Melding: TAK-0179).
       * @param {boolean} internal Whether this is the view model address.
       * @returns {(req: object, res: object, next: Function) => Promise<void>} The handler.
       */
      const orderHandler = (internal) => async (req, res, next) => {
        try {
          if (internal && req.get('X-Shop-View-Model') !== '1') return res.status(404).end();
          const asModel = internal && !isPreview(req);
          if (!internal && withSlash(req, res)) return;
          if (!orderingOn()) return orderingOff(req, res);
          res.setHeader('Cache-Control', 'no-store');
          // De persoonlijke link uit een mail: het token wordt tegen een cookie ingewisseld en de bezoeker gaat door naar het adres zonder token
          // (zo staat het token niet in de adresbalk, de geschiedenis, de Referer of de meting van Google Analytics).
          if (req.query.k !== undefined) {
            res.setHeader('Referrer-Policy', 'no-referrer');
            if (!guestOrders || !(await guestOrders.hasAccess(tenantId, req.params.id, req.query.k))) return sendOrderPage(req, res, asModel, 404, (groups) => guestLinkInvalidPage(groups), (state) => OrderModels.guestLinkInvalidModel(state));
            rememberGuestGrant(req, res, req.params.id, req.query.k);
            return res.redirect(302, './');
          }
          const access = await orderAccessOf(req, req.params.id);
          if (!access) return orderAccessDenied(req, res, req.params.id, '../../inloggen/', '../../', asModel);
          const { viewer, guest } = access;
          let order = access.order;
          // Terug van de betaalpagina (of een open betaling): de uitkomst eerst bij Mollie opvragen, want de webhook kan nog onderweg zijn.
          if (payments && order.payment === 'online' && order.pay && order.pay.status === 'open' && order.pay.id) {
            try {
              const synced = await payments.sync(tenantId, order.id, { order });
              if (synced.order) order = (await orders.get(tenantId, order.id)) || synced.order;
            } catch (failure) { console.error(`Betaling van bestelling ${order.number} opvragen mislukt: ${failure.message}`); }
          }
          const invoice = orderInvoices ? await orderInvoices.invoiceFor(tenantId, order.id, order) : null;
          const payError = req.query.betaalfout === '1' ? 'De betaalpagina is nu niet bereikbaar. Probeer het zo opnieuw met de knop hieronder.'
            : req.query.betaalfout === '2' ? 'Je bestelling stond te lang open en een of meer artikelen zijn intussen niet meer op voorraad. Betalen kan daarom nu niet. Plaats een nieuwe bestelling of neem contact met ons op.' : '';
          // Een gast zonder ingelogd account krijgt het aanbod om een account te maken, zolang de bestelling nog van niemand is.
          const accountOffer = guest && !viewer && !order.userId && order.status !== 'geannuleerd' && isPaid(order) ? {} : null;
          const returnsView = await returnsViewOf(order);
          // Wat de klant nog zelf mag wijzigen (TAK-0041): alleen met de webshop-API en een account.
          const editDetails = orderEdit && !guest ? await orderEdit.details(req, order.id, viewer) : null;
          if (editDetails) order = { ...order, edit: editDetails.edit, lines: order.lines.map((line, index) => ({ ...line, lineId: editDetails.lineIds[index] })) };
          const options = { thanks: req.query.bedankt === '1' || (req.query.betaald === '1' && order.pay && order.pay.status === 'betaald'), invoice: invoice && invoice.status !== 'concept' ? invoice : null, payError, autoPay: req.query.betalen === '1', guest: guest && !order.userId, accountOffer, accountCreated: req.query.account === '1', editNotice: String(req.query.wijziging || '').replace(/[^a-z_]/g, '').slice(0, 40) };
          sendOrderPage(req, res, asModel, 200, (groups) => orderPage(order, groups, { ...options, returnsHtml: returnsHtmlFrom(returnsView) }), (state) => OrderModels.orderModel({ ...state, order, ...options, returns: returnsView }));
        } catch (error) { next(error); }
      };
      router.get('/bestelling/:id', orderHandler(false));
      router.get('/__shop-vm/bestelling/:id', orderHandler(true));
      if (payments) {
        const payLimiter = createRateLimiter({ windowMs: 60 * 60 * 1000, max: 40, keyFn: (req) => `betalen:${clientKey(req)}` });
        const webhookLimiter = createRateLimiter({ windowMs: 60 * 1000, max: 120, keyFn: (req) => `mollie:${clientKey(req)}` });
        /**
         * Past een limiet toe zonder JSON-antwoord.
         * @param {Function} limit De limiet (createRateLimiter).
         * @param {object} req Het verzoek.
         * @param {object} res Het antwoord.
         * @returns {boolean} true als het verzoek geweigerd moet worden.
         */
        const limitedBy = (limit, req, res) => {
          let refused = false;
          limit(req, { setHeader: (name, value) => res.setHeader(name, value), status: () => ({ json: () => { refused = true; } }) }, () => {});
          return refused;
        };
        // Naar de betaalpagina van Mollie: de lopende betaling, of een nieuwe als de vorige mislukte.
        // Also on the internal address: Laravel hands the visit on unchanged and passes the redirect back (Melding: TAK-0179).
        router.get(['/bestelling/:id/betalen', '/__shop-vm/bestelling/:id/betalen'], async (req, res, next) => {
          try {
            if (internalOf(req, res).refused) return;
            if (withSlash(req, res)) return;
            if (!orderingOn()) return orderingOff(req, res);
            res.setHeader('Cache-Control', 'no-store');
            const access = await orderAccessOf(req, req.params.id);
            if (!access) return orderAccessDenied(req, res, req.params.id, '../../../inloggen/', '../../../');
            const order = access.order;
            if (limitedBy(payLimiter, req, res)) return res.status(429).type('text').send('Te veel pogingen vanaf dit adres. Probeer het later opnieuw.');
            const out = await payments.start(tenantId, order);
            if (out.paid) return res.redirect(303, '../?betaald=1');
            if (out.checkoutUrl && /^https:\/\//.test(out.checkoutUrl)) return res.redirect(302, out.checkoutUrl);
            if (out.status === 502) return res.redirect(303, '../?betaalfout=1');
            if (out.soldOut) return res.redirect(303, '../?betaalfout=2');
            res.redirect(303, '../');
          } catch (error) { next(error); }
        });
        // De melding van Mollie dat een betaling van stand is veranderd. Alleen het id komt mee; de uitkomst vragen we zelf bij Mollie op.
        // Met de webshop-API gaat die melding rechtstreeks naar de API (ADR 0046), niet via de shop.
        if (!apiMode) router.post('/mollie/webhook/:orderId', form, async (req, res) => {
          if (limitedBy(webhookLimiter, req, res)) return res.status(429).end();
          const paymentId = String(req.body && req.body.id || '');
          if (!validPaymentId(paymentId)) return res.status(200).end();
          try {
            await payments.sync(tenantId, String(req.params.orderId), { paymentId });
          } catch (failure) {
            console.error(`Webhook van Mollie voor ${paymentId} mislukt: ${failure.message}`);
            return res.status(502).end();
          }
          res.status(200).end();
        });
      }
      // Een gast maakt na zijn bestelling alsnog een account: alleen een wachtwoord kiezen (naam en e-mailadres komen van de bestelling) en
      // de bestelling wordt aan het account gekoppeld. Het account is gewoon een nieuwe klant (particulier, e-mailadres nog te bevestigen).
      /**
       * Of de bestelling online betaald is (alleen dan mag een gast er een account bij maken).
       * @param {object} order De bestelling.
       * @returns {boolean} true bij een betaalde bestelling.
       */
      const isPaid = (order) => Boolean(order.pay && order.pay.status === 'betaald');
      // Also on the internal address: the Vue order page posts the same form and Laravel hands it on (Melding: TAK-0179).
      router.post(['/bestelling/:id/account', '/__shop-vm/bestelling/:id/account'], form, async (req, res, next) => {
        try {
          const internal = internalOf(req, res);
          if (internal.refused) return;
          const asModel = internal.asModel;
          if (crossSite(req)) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
          if (!orderingOn()) return orderingOff(req, res);
          res.setHeader('Cache-Control', 'no-store');
          const access = await orderAccessOf(req, req.params.id);
          if (!access) return orderAccessDenied(req, res, req.params.id, '../../inloggen/', '../../', asModel);
          const { order } = access;
          if (!access.guest || access.viewer || order.userId || !isPaid(order)) return res.redirect(303, './');
          req.shopBaseUrl = publicBaseUrl(req);
          const body = req.body || {};
          const human = await humanCheck(req, 'register');
          // Met de webshop-API maakt de API het account en koppelt hij de bestelling in één stap (ADR 0091).
          const out = !human.ok ? { error: human.message, status: human.status }
            : apiMode ? await accounts.registerForOrder(req, res, order, { password: body.password, password2: body.password2, website: body.website })
              : await accounts.register(req, res, { displayName: order.customer.name, email: order.email, password: body.password, password2: body.password2, website: body.website });
          if (out.skipped) return res.redirect(303, '../../');
          if (out.error) {
            const invoice = orderInvoices ? await orderInvoices.invoiceFor(tenantId, order.id, order) : null;
            const returnsView = await returnsViewOf(order);
            const options = { invoice: invoice && invoice.status !== 'concept' ? invoice : null, guest: true, accountOffer: { error: out.error } };
            return sendOrderPage(req, res, asModel, out.status, (groups) => orderPage(order, groups, { ...options, returnsHtml: returnsHtmlFrom(returnsView) }), (state) => OrderModels.orderModel({ ...state, order, ...options, returns: returnsView }));
          }
          if (apiMode || orders.attachToUser(tenantId, order.id, out.user.id)) {
            try { onGuestAccount(req, order, out.user); } catch (failure) { console.error(`Audit van gastaccount bij ${order.number} mislukt: ${failure.message}`); }
          }
          // Met de API vervalt het gasttoken bij het koppelen: zonder sessie (e-mailadres nog te bevestigen) toont de shop de bestelling nu nog
          // één keer met de bevestiging, daarna ziet de klant hem na het inloggen in zijn account.
          if (apiMode && out.pendingVerification) return sendOrderPage(req, res, asModel, 200, (groups) => orderPage({ ...order, userId: out.user.id }, groups, { accountCreated: true }), (state) => OrderModels.orderModel({ ...state, order: { ...order, userId: out.user.id }, accountCreated: true }));
          res.redirect(303, './?account=1');
        } catch (error) { next(error); }
      });
      /**
       * The data of the block Retourneren (the earlier returns and what can go back), for the old page and the Vue page alike.
       * @param {object} order The order.
       * @param {{ values?: object, error?: string }} [formState] On an error the filled-in values and the message.
       * @returns {Promise<?object>} The data, or null when returning is off.
       */
      const returnsViewOf = async (order, formState = {}) => (returns ? { items: await returns.listForOrder(tenantId, order.id, order), eligibility: await returns.eligibility(tenantId, order), ...formState } : null);
      /**
       * The HTML of the block Retourneren from its data.
       * @param {?object} view The data (returnsViewOf).
       * @returns {string} HTML of the block, empty when returning is off.
       */
      const returnsHtmlFrom = (view) => (view ? returnsBlock(view) : '');
      /**
       * Wie een retour aanvraagt of intrekt: het ingelogde account, of een gast met de toegang tot precies deze bestelling.
       * @param {{ order: object, viewer: ?object, guest: boolean }} access De toegang tot de bestelling (orderAccessOf).
       * @returns {object} De klant voor de retouropslag (web-returns.js).
       */
      const returnActorOf = (access) => (access.guest ? { guestOrderId: access.order.id, displayName: access.order.customer.name } : access.viewer);
      if (returns) {
        const returnLimiter = createRateLimiter({ windowMs: 60 * 60 * 1000, max: 20, keyFn: (req) => `retour:${clientKey(req)}` });
        /**
         * Past de retourlimiet toe zonder JSON-antwoord.
         * @param {object} req Het verzoek.
         * @param {object} res Het antwoord.
         * @returns {boolean} true als het verzoek geweigerd moet worden.
         */
        const returnLimited = (req, res) => {
          let refused = false;
          returnLimiter(req, { setHeader: (name, value) => res.setHeader(name, value), status: () => ({ json: () => { refused = true; } }) }, () => {});
          return refused;
        };
        // Een retour aanvragen voor een eigen bestelling. Also on the internal address: the Vue order page posts the same form
        // and Laravel hands it on; a refusal is then drawn again from the view model (Melding: TAK-0179).
        router.post(['/bestelling/:id/retour', '/__shop-vm/bestelling/:id/retour'], form, async (req, res, next) => {
          try {
            const internal = internalOf(req, res);
            if (internal.refused) return;
            if (crossSite(req)) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
            if (!orderingOn()) return orderingOff(req, res);
            const access = await orderAccessOf(req, req.params.id);
            if (!access) return accounts.viewer(req) ? sendWithGroups(req, res, 404, (groups) => notFoundPage('../../', groups)) : res.redirect(303, '../../inloggen/');
            if (returnLimited(req, res)) return res.status(429).type('text').send('Te veel aanvragen vanaf dit adres. Probeer het later opnieuw.');
            res.setHeader('Cache-Control', 'no-store');
            const body = req.body || {};
            // Met de webshop-API draagt de bestelling (access.order) de toegang; de oude opslag negeert dat laatste argument.
            const out = await returns.request(tenantId, returnActorOf(access), req.params.id, {
              reason: body.reason, note: body.note,
              lines: Object.keys(body).filter((key) => key.startsWith('qty:')).map((key) => ({ code: key.slice(4), qty: body[key] })),
            }, access.order);
            if (out.error) {
              const order = apiMode ? access.order : orders.get(tenantId, req.params.id);
              if (!order) return sendWithGroups(req, res, 404, (groups) => notFoundPage('../../', groups));
              const returnsView = await returnsViewOf(order, { values: body, error: out.error });
              const guest = access.guest && !order.userId;
              return sendOrderPage(req, res, internal.asModel, out.status || 400, (groups) => orderPage(order, groups, { guest, returnsHtml: returnsHtmlFrom(returnsView) }), (state) => OrderModels.orderModel({ ...state, order, guest, returns: returnsView }));
            }
            try { onReturn(req, out.return); } catch (failure) { console.error(`Audit van retour ${out.return.number} mislukt: ${failure.message}`); }
            res.redirect(303, './');
          } catch (error) { next(error); }
        });
        // Een aangevraagde retour intrekken.
        router.post(['/bestelling/:id/retour/:returnId/intrekken', '/__shop-vm/bestelling/:id/retour/:returnId/intrekken'], async (req, res, next) => {
          try {
            if (internalOf(req, res).refused) return;
            if (crossSite(req)) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
            if (!orderingOn()) return orderingOff(req, res);
            const access = await orderAccessOf(req, req.params.id);
            if (!access) return accounts.viewer(req) ? sendWithGroups(req, res, 404, (groups) => notFoundPage('../../../../', groups)) : res.redirect(303, '../../../../inloggen/');
            // De retour moet bij deze bestelling horen (waar de bezoeker toegang toe heeft). Een retour die als gast is aangevraagd en nog geen
            // eigenaar heeft (de bestelling is daarna aan een account gekoppeld, T-19) trekt de eigenaar van de bestelling in via de toegang tot die bestelling.
            const found = await returns.get(tenantId, req.params.returnId, access.order);
            if (!found || found.orderId !== access.order.id || (!access.guest && found.userId && found.userId !== access.viewer.id)) return sendWithGroups(req, res, 404, (groups) => notFoundPage('../../../../', groups));
            const actor = access.guest || found.userId ? returnActorOf(access) : { ...access.viewer, guestOrderId: access.order.id };
            const out = await returns.withdraw(tenantId, actor, found.id, access.order);
            if (out.error) return res.status(out.status || 400).type('text').send(out.error);
            res.redirect(303, '../../');
          } catch (error) { next(error); }
        });
      }
      if (orderSlips) {
        const slipLimiter = createRateLimiter({ windowMs: 60 * 60 * 1000, max: 30, keyFn: (req) => `pakbon:${clientKey(req)}` });
        /**
         * Past de uploadlimiet toe zonder eigen antwoord.
         * @param {object} req Het verzoek.
         * @param {object} res Het antwoord.
         * @returns {boolean} true als het verzoek geweigerd moet worden.
         */
        const slipLimited = (req, res) => {
          let refused = false;
          slipLimiter(req, { setHeader: (name, value) => res.setHeader(name, value), status: () => ({ json: () => { refused = true; } }) }, () => {});
          return refused;
        };
        // Per bestelling hoogstens een paar uploads per minuut (B-31): elke upload start een zware controle. De sleutel bevat het
        // account, zodat iemand anders die het bestelnummer kent de limiet van de eigenaar niet kan opmaken.
        const slipOrderLimiter = createRateLimiter({ windowMs: 60 * 1000, max: 10, keyFn: (req) => `pakbon-bestelling:${(accounts.viewer(req) || {}).id || ''}:${String(req.params.id).slice(0, 64)}` });
        /**
         * Past de uploadlimiet per bestelling toe zonder eigen antwoord.
         * @param {object} req Het verzoek.
         * @param {object} res Het antwoord.
         * @returns {boolean} true als het verzoek geweigerd moet worden.
         */
        const slipOrderLimited = (req, res) => {
          let refused = false;
          slipOrderLimiter(req, { setHeader: (name, value) => res.setHeader(name, value), status: () => ({ json: () => { refused = true; } }) }, () => {});
          return refused;
        };
        /**
         * Leest de PDF uit het verzoek (type application/pdf, hoogstens 2 MB); bij een fout een JSON-melding.
         * @param {object} req Het verzoek.
         * @param {object} res Het antwoord.
         * @param {Function} next Volgende stap als de PDF is gelezen.
         * @returns {void}
         */
        const readSlipBody = (req, res, next) => {
          express.raw({ type: 'application/pdf', limit: MAX_SLIP_BYTES })(req, res, (failure) => {
            if (failure) return res.status(failure.status === 413 ? 413 : 400).json({ message: failure.status === 413 ? 'De pakbon is te groot (hoogstens 2 MB).' : 'De pakbon kon niet worden gelezen.' });
            next();
          });
        };
        /**
         * Controleert vóór het lezen van de PDF of de upload zin heeft: andere site, niet ingelogd of te veel uploads wordt meteen geweigerd.
         * @param {object} req Het verzoek.
         * @param {object} res Het antwoord.
         * @param {Function} next Volgende stap.
         * @returns {void}
         */
        const slipGate = (req, res, next) => {
          // The internal address (Laravel hands the upload on byte for byte, Melding: TAK-0179) only with the view model header.
          if (internalOf(req, res).refused) return;
          if (crossSite(req)) return res.status(403).json({ message: 'Verzoek van een andere site geweigerd.' });
          if (!orderingOn()) return res.status(404).json({ message: 'Bestellen is niet beschikbaar.' });
          if (!accounts.viewer(req)) return res.status(401).json({ message: 'Log opnieuw in om de pakbon te uploaden.' });
          if (slipLimited(req, res)) return res.status(429).json({ message: 'Te veel uploads vanaf dit adres. Probeer het later opnieuw.' });
          if (slipOrderLimited(req, res)) return res.status(429).json({ message: 'Je hebt net al een pakbon voor deze bestelling geüpload. Wacht een minuut en probeer het opnieuw.' });
          next();
        };
        // De eigen pakbon van een dropshippingbestelling uploaden of vervangen (POST met de PDF als inhoud) (alleen de eigenaar, zolang de bestelling nieuw is).
        router.post(['/bestelling/:id/pakbon', '/__shop-vm/bestelling/:id/pakbon'], slipGate, readSlipBody, async (req, res, next) => {
          try {
            const viewer = accounts.viewer(req);
            res.setHeader('Cache-Control', 'no-store');
            // Met await werkt het ook als de bestellingen en pakbonnen in de webshop-API staan (ADR 0093); de bestelling gaat mee voor de toegang.
            const order = await orders.getForUser(tenantId, viewer.id, req.params.id);
            if (!order) return res.status(404).json({ message: 'Bestelling niet gevonden.' });
            if (!order.dropshipping) return res.status(409).json({ message: 'Dit is geen dropshippingbestelling.' });
            if (order.status !== 'nieuw' || order.packingSlip) return res.status(409).json({ message: 'Deze bestelling is al in behandeling of de pakbon is al afgedrukt; de pakbon kan niet meer worden gewijzigd.' });
            if (!Buffer.isBuffer(req.body) || !req.body.length) return res.status(415).json({ message: 'Stuur een PDF-bestand (application/pdf).' });
            const checked = await inspectSlip(req.body);
            if (checked.busy) { res.setHeader('Retry-After', '10'); return res.status(429).json({ message: checked.error }); }
            if (checked.error) return res.status(400).json({ message: checked.error });
            const saved = await orderSlips.save(tenantId, order.id, { bytes: checked.bytes, pages: checked.pages, fileName: `Pakbon ${order.number}.pdf` }, order);
            if (saved.error) return res.status(saved.status || 409).json({ message: saved.error });
            try { onSlip(req, order, 'geupload'); } catch (failure) { console.error(`Audit van pakbon bij ${order.number} mislukt: ${failure.message}`); }
            res.json({ ok: true, pages: checked.pages });
          } catch (error) { next(error); }
        });
        // De eigen geüploade pakbon bekijken.
        router.get('/bestelling/:id/pakbon.pdf', async (req, res, next) => {
          try {
            if (!orderingOn()) return orderingOff(req, res);
            res.setHeader('Cache-Control', 'private, no-store');
            const viewer = accounts.viewer(req);
            if (!viewer) return res.redirect(302, '../../inloggen/');
            const order = await orders.getForUser(tenantId, viewer.id, req.params.id);
            const slip = order && order.dropshipping ? await orderSlips.read(tenantId, order.id, order) : null;
            if (!slip) return res.status(404).type('text').send('Geen pakbon gevonden.');
            res.setHeader('Content-Disposition', `inline; filename="${slip.fileName.replace(/[^A-Za-z0-9._ -]/g, '_')}"`);
            res.type('application/pdf').send(slip.bytes);
          } catch (error) { next(error); }
        });
      }
      // De factuur van een eigen bestelling als PDF (alleen als hij definitief is).
      // Also on the internal address, which Laravel passes on unchanged (Melding: TAK-0179).
      router.get(['/bestelling/:id/factuur.pdf', '/__shop-vm/bestelling/:id/factuur.pdf'], async (req, res) => {
        if (internalOf(req, res).refused) return;
        if (!orderingOn() || !orderInvoices) return orderingOff(req, res);
        res.setHeader('Cache-Control', 'no-store');
        const access = await orderAccessOf(req, req.params.id);
        if (!access && !accounts.viewer(req) && !(guestOrders && orders.guestAccessOf(tenantId, req.params.id))) return res.redirect(302, '../../inloggen/');
        const pdf = access ? await orderInvoices.pdfFor(tenantId, access.order.id, access.order) : null;
        if (!pdf) return res.status(404).type('text').send('Geen factuur gevonden.');
        res.setHeader('Content-Disposition', `attachment; filename="${pdf.name.replace(/[^A-Za-z0-9._-]/g, '_')}"`);
        res.type('application/pdf').send(pdf.body);
      });
      // De bestelhistorie van de ingelogde klant.
      accountRoute('/bestellingen', async (req, res, asModel) => {
        if (withSlash(req, res)) return;
        if (!orderingOn()) return orderingOff(req, res);
        res.setHeader('Cache-Control', 'no-store');
        const viewer = accounts.viewer(req);
        if (!viewer) return res.redirect(302, '../inloggen/');
        const page = Math.max(1, Math.floor(Number(req.query.pagina)) || 1);
        const history = await orders.listForUser(tenantId, viewer.id, { limit: HISTORY_PAGE, offset: (page - 1) * HISTORY_PAGE });
        const backorders = orders.backordersForUser ? await orders.backordersForUser(tenantId, viewer.id) : [];
        sendAccount(req, res, asModel, (groups) => ordersPage(history, groups, { page, pageSize: HISTORY_PAGE, backorders }), (state) => AccountModels.ordersModel({ ...state, list: history, page, pageSize: HISTORY_PAGE, backorders }));
      });
    }
  }

  // Contact (ADR 0124): de pagina met bel- en mailknop en het formulier. Het bericht gaat als mail naar het bedrijf (contact.js) of,
  // met de webshop-API, via de API die het met SpamGuard controleert (api-contact.js). Volgorde: andere site weigeren, limiet,
  // lokveld (doen alsof het gelukt is), invultijd, captcha, en pas dan opschonen en versturen.
  const contactLimiter = createRateLimiter({ windowMs: 60 * 60 * 1000, max: 5, keyFn: (req) => `contact:${clientKey(req)}` });
  /**
   * Stuurt de contactpagina, met de huidige tijd als begin van de invultijd (daarom nooit uit een cache).
   * @param {object} req Het verzoek.
   * @param {object} res Het antwoord.
   * @param {number} status De statuscode.
   * @param {{ sent?: boolean, error?: string, values?: Record<string, string> }} state Uitkomst en ingevulde waarden.
   * @returns {void}
   */
  const sendContact = (req, res, status, state) => {
    res.setHeader('Cache-Control', 'no-store');
    sendPage(req, res, status, () => contactPage({ formOn: Boolean(contact), openedAt: Date.now(), ...state }, catalogOf(req).groups));
  };
  /**
   * The contact page is answered twice: as HTML (the old page) and, on the internal /__shop-vm/ address, as view model for the
   * Vue page (ADR 0154, Melding: TAK-0171). The outcomes of a send (POST) stay HTML answers of the old storefront.
   * @param {boolean} internal Whether this is the view model address.
   * @returns {(req: object, res: object) => void} The handler.
   */
  const contactHandler = (internal) => (req, res) => {
    if (internal && req.get('X-Shop-View-Model') !== '1') return res.status(404).end();
    const pathname = req.originalUrl.split('?')[0];
    // A constant target (never built from the request), keeping only the one known query parameter.
    if (!internal && !pathname.endsWith('/')) return res.redirect(302, req.query.verstuurd === '1' ? 'contact/?verstuurd=1' : 'contact/');
    const state = { sent: req.query.verstuurd === '1' };
    if (!internal || isPreview(req)) return sendContact(req, res, 200, state);
    res.setHeader('Cache-Control', 'no-store');
    return sendCms(req, res, true, () => '', (input) => contactPageModel({ groups: catalogOf(req).groups, formOn: Boolean(contact), openedAt: Date.now(), ...state, ...input }));
  };
  router.get('/contact', contactHandler(false));
  router.get('/__shop-vm/contact', contactHandler(true));
  router.post('/contact', (req, res, next) => {
    if (['cross-site', 'same-site'].includes(req.headers['sec-fetch-site'])) return res.status(403).type('text').send('Verzoek van een andere site geweigerd.');
    return next();
  }, express.urlencoded({ extended: false, limit: '12kb' }), contactLimiter, async (req, res, next) => {
    try {
      const body = req.body || {};
      if (!contact) return sendContact(req, res, 503, {});
      // Het verborgen veld is ingevuld: een robot. Doen alsof het gelukt is.
      if (body.website) return res.redirect(303, './?verstuurd=1');
      const { value, error, values } = ContactForm.cleanContact(body);
      // Zonder (geldig) invulmoment, of een moment in de toekomst, geldt het als te snel.
      const opened = /^\d{1,15}$/.test(String(body.opened || '')) ? Number(body.opened) : 0;
      const formMs = opened > 0 && opened <= Date.now() ? Date.now() - opened : 0;
      if (formMs < ContactForm.MIN_FILL_MS) return sendContact(req, res, 422, { error: 'Het formulier is te snel verstuurd. Wacht een paar seconden en probeer het opnieuw.', values });
      const human = await humanCheck(req, 'contact');
      if (!human.ok) return sendContact(req, res, human.status || 400, { error: human.message || 'De beveiligingscontrole is mislukt. Probeer het opnieuw.', values });
      if (error || !value) return sendContact(req, res, 422, { error: error || 'Controleer je gegevens.', values });
      const outcome = await contact.send(tenantId, value, req, formMs);
      if (outcome.error) return sendContact(req, res, outcome.status || 502, { error: outcome.error, values });
      onContact(req, value.subject);
      return res.redirect(303, './?verstuurd=1');
    } catch (failure) { return next(failure); }
  });

  /**
   * The CMS pages (Over ons, Kennisbank, Advies, Vaste pagina's) are answered twice: as HTML (the old page) and, on the internal
   * /__shop-vm/ address, as view model for the Vue page (ADR 0154, Melding: TAK-0161). This answers one of the two.
   * @param {object} req The request.
   * @param {object} res The response.
   * @param {boolean} asModel true = answer the view model as JSON instead of the HTML page.
   * @param {() => string} html Builds the old HTML page.
   * @param {(input: { content: object, shop: object, plannerOn: boolean }) => object} model Builds the view model.
   * @returns {void}
   */
  const sendCms = (req, res, asModel, html, model) => {
    if (!asModel) return sendPage(req, res, 200, html);
    const { flags } = pageStateOf(req, res, 200);
    res.setHeader('X-Shop-View-Model', '1');
    return res.json(model({ content: contentOf(req), shop: flags, plannerOn: plannerOn() }));
  };
  /**
   * A route of a CMS page: without a slash at the end the old redirect, otherwise `handle`. The internal view model address
   * (/__shop-vm/...) answers a model only with header X-Shop-View-Model, and never in a preview (that gets the old page).
   * @param {string} pattern The address below the shop root (e.g. '/kennisbank/:rubriek').
   * @param {(req: object, res: object, asModel: boolean, today: string) => void} handle Answers the page.
   * @returns {void}
   */
  const cmsRoute = (pattern, handle) => {
    /**
     * The shared part of both addresses.
     * @param {boolean} internal Whether this is the view model address.
     * @returns {(req: object, res: object) => void} The handler.
     */
    const handler = (internal) => (req, res) => {
      if (internal && req.get('X-Shop-View-Model') !== '1') return res.status(404).end();
      const pathname = req.originalUrl.split('?')[0];
      if (!internal && !pathname.endsWith('/')) return res.redirect(302, `${path.posix.basename(pathname)}/${req.originalUrl.slice(pathname.length)}`);
      return handle(req, res, internal && !isPreview(req), Knowledge.todayOf());
    };
    router.get(pattern, handler(false));
    router.get(`/__shop-vm${pattern}`, handler(true));
  };

  // The start page (Melding: TAK-0163): the page itself and its view model (/__shop-vm/) for the Vue page.
  cmsRoute('/', (req, res, asModel) => sendCms(req, res, asModel, () => homePage(catalogOf(req)), (state) => homePageModel({ catalog: catalogOf(req), ...state })));

  // Over ons: de standaardpagina, of een eigen versie uit Beheer (pagina "over-ons").
  cmsRoute('/over-ons', (req, res, asModel) => {
    const own = contentOf(req).pages.find((page) => page.slug === 'over-ons');
    const groups = catalogOf(req).groups;
    if (own) return sendCms(req, res, asModel, () => contentPage(own, groups, '../', catalogOf(req)), (state) => contentPageModel({ page: own, groups, catalog: catalogOf(req), ...state }));
    return sendCms(req, res, asModel, () => aboutPage(groups), (state) => aboutPageModel({ groups, ...state }));
  });

  // Kennisbank (TAK-0048): overzicht, rubriek en artikel; een concept of een artikel met een publicatiedatum in de toekomst is er niet (404).
  /**
   * Het antwoord voor een pagina van de kennisbank die niet (of nog niet) bestaat.
   * @param {object} req Het verzoek.
   * @param {object} res Het antwoord.
   * @param {number} depth Hoeveel mappen diep de pagina ligt (voor het relatieve pad naar de shop).
   * @returns {void}
   */
  const missing = (req, res, depth) => sendPage(req, res, 404, () => notFoundPage('../'.repeat(depth), catalogOf(req).groups));
  cmsRoute('/kennisbank', (req, res, asModel, today) => {
    const query = typeof req.query.q === 'string' ? req.query.q : '';
    const input = { pages: contentOf(req).pages, groups: catalogOf(req).groups, query, today };
    sendCms(req, res, asModel, () => KnowledgePages.knowledgeIndexPage(input), (state) => knowledgeIndexModel({ ...input, ...state }));
  });
  cmsRoute('/kennisbank/:rubriek', (req, res, asModel, today) => {
    if (!Object.hasOwn(Knowledge.RUBRIEK_TITLES, req.params.rubriek)) return missing(req, res, 2);
    const query = typeof req.query.q === 'string' ? req.query.q : '';
    const input = { pages: contentOf(req).pages, groups: catalogOf(req).groups, rubriek: req.params.rubriek, query, today };
    return sendCms(req, res, asModel, () => KnowledgePages.knowledgeIndexPage(input), (state) => knowledgeIndexModel({ ...input, ...state }));
  });
  cmsRoute('/kennisbank/:rubriek/:slug', (req, res, asModel, today) => {
    const page = contentOf(req).pages.find((candidate) => candidate.slug === req.params.slug && Knowledge.typeOf(candidate) === 'artikel' && candidate.rubriek === req.params.rubriek && Knowledge.isShown(candidate, today));
    if (!page) return missing(req, res, 3);
    const input = { page, groups: catalogOf(req).groups, catalog: catalogOf(req) };
    return sendCms(req, res, asModel, () => KnowledgePages.articlePage(input), (state) => articleModel({ ...input, ...state }));
  });
  cmsRoute('/advies', (req, res, asModel, today) => {
    const input = { pages: contentOf(req).pages, groups: catalogOf(req).groups, today };
    sendCms(req, res, asModel, () => KnowledgePages.adviceIndexPage(input), (state) => adviceIndexModel({ ...input, ...state }));
  });
  cmsRoute('/advies/:slug', (req, res, asModel, today) => {
    const page = contentOf(req).pages.find((candidate) => candidate.slug === req.params.slug && Knowledge.typeOf(candidate) === 'landing' && Knowledge.isShown(candidate, today));
    if (!page) return missing(req, res, 2);
    const input = { page, pages: contentOf(req).pages, groups: catalogOf(req).groups, catalog: catalogOf(req), today };
    return sendCms(req, res, asModel, () => KnowledgePages.landingPage(input), (state) => landingModel({ ...input, ...state }));
  });

  // Vaste pagina's uit Beheer.
  cmsRoute('/pagina/:slug', (req, res, asModel) => {
    const site = contentOf(req).site;
    const page = contentOf(req).pages.find((candidate) => candidate.slug === req.params.slug && Knowledge.typeOf(candidate) === 'informatie') || legalDefaults(site.contact, cookieServicesOf())[req.params.slug];
    const groups = catalogOf(req).groups;
    if (!page) return sendPage(req, res, 404, () => notFoundPage('../../', groups));
    return sendCms(req, res, asModel, () => contentPage(page, groups, '../../', catalogOf(req)), (state) => contentPageModel({ page, groups, catalog: catalogOf(req), ...state }));
  });

  // Afbeeldingen die in Beheer zijn geüpload; het id is onraadbaar en de afbeelding verandert nooit.
  router.get('/media/:id', async (req, res) => {
    const file = content && /^[0-9a-f-]{36}$/.test(req.params.id) ? await content.imageFile(tenantId, req.params.id) : null;
    if (!file) return res.status(404).end();
    res.setHeader('Cache-Control', 'public, max-age=31536000, immutable');
    res.type(file.mime).send(file.body);
  });

  // Afbeeldingen die bij een artikel zijn geüpload of overgenomen; het id is onraadbaar en de afbeelding verandert nooit.
  router.get('/artikelfoto/:id', async (req, res) => {
    const file = itemImages ? await itemImages.file(tenantId, req.params.id) : null;
    if (!file) return res.status(404).end();
    res.setHeader('Cache-Control', 'public, max-age=31536000, immutable');
    res.type(file.mime).send(file.body);
  });

  // PDF van de leverancier bij een artikel (productinformatie): alleen als hij voor de webshop openbaar staat; het id is onraadbaar, de naam in het adres is alleen voor de bezoeker.
  router.get('/artikel-pdf/:id/:name', async (req, res) => {
    const file = itemDocuments ? await itemDocuments.file(tenantId, req.params.id, { publicOnly: true }) : null;
    if (!file) return res.status(404).end();
    res.setHeader('Cache-Control', 'public, max-age=300');
    res.setHeader('X-Content-Type-Options', 'nosniff');
    res.setHeader('Content-Security-Policy', "default-src 'none'; sandbox");
    res.setHeader('Content-Disposition', `attachment; filename="${file.name.replace(/[^\w.\- ]/g, '_')}"; filename*=UTF-8''${encodeURIComponent(file.name)}`);
    res.type('application/pdf').send(file.body);
  });

  // De miniatuur voor kaartjes (zonder miniatuur: de gewone afbeelding).
  router.get('/artikelfoto/:id/klein', async (req, res) => {
    const file = itemImages && itemImages.thumbFile ? await itemImages.thumbFile(tenantId, req.params.id) : null;
    if (!file) return res.status(404).end();
    // Zonder miniatuur is dit tijdelijk de grote foto: kort cachen, zodat de miniatuur later wel verschijnt.
    res.setHeader('Cache-Control', file.fallback ? 'public, max-age=300' : 'public, max-age=31536000, immutable');
    res.type(file.mime).send(file.body);
  });

  /**
   * The specification filters of a request for the Vue pages (TAK-0162; new shop only, the old pages have none): a function
   * that narrows a product list by the f-* parameters, or null when the data layer has no specifications.
   * @param {object} req The request.
   * @returns {?(products: object[]) => { products: object[], params: [string, string][], model: ?object }} The filter.
   */
  const specFilterOf = (req) => {
    if (!data.specsOf || !data.articleOf) return null;
    const specs = data.specsOf(tenantId);
    if (!specs.attributes.length) return null;
    return (products) => applySpecFilters({ products, specs, articleOf: (code) => data.articleOf(tenantId, code), query: req.query });
  };
  /**
   * Answers a browse page (main category or category): as HTML, or as the view model for the Vue page (ADR 0154).
   * @param {object} req The request.
   * @param {object} res The response.
   * @param {boolean} asModel true = answer the view model as JSON (storefront-vue-model.js) instead of the HTML page.
   * @param {{ group: object, category?: ?object, products?: object[], catalog: object, options?: object }} page What the old groupPage/categoryPage get.
   * @returns {void}
   */
  const sendBrowse = (req, res, asModel, { group, category = null, products = [], catalog, options = {} }) => {
    if (!asModel) return sendPage(req, res, 200, () => (category ? categoryPage(category, products, catalog.groups, options) : groupPage(group, catalog.groups)));
    const { flags } = pageStateOf(req, res, 200);
    res.setHeader('X-Shop-View-Model', '1');
    res.json(browsePageModel({ group, category, products, groups: catalog.groups, options: { ...options, specFilter: specFilterOf(req) }, content: contentOf(req), shop: flags, plannerOn: plannerOn() }));
  };
  /**
   * The main category page, as HTML or as view model for the Vue page.
   * @param {object} req The request.
   * @param {object} res The response.
   * @param {boolean} asModel true = view model.
   * @returns {void}
   */
  const groupRoute = (req, res, asModel) => {
    const pathname = req.originalUrl.split('?')[0];
    if (!pathname.endsWith('/')) return res.redirect(302, `${path.posix.basename(pathname)}/`);
    const catalog = catalogOf(req);
    const group = catalog.groups.find((candidate) => candidate.slug === req.params.slug);
    if (!group) return sendPage(req, res, 404, () => notFoundPage('../../', catalog.groups));
    if (orderingOn()) rememberList(req, res, 'groep', group.slug);
    sendBrowse(req, res, asModel, { group, catalog });
  };
  router.get('/groep/:slug', (req, res) => groupRoute(req, res, false));
  // Internal only, like /__shop-vm/product/: the browse pages as view model for Laravel (ADR 0154). A preview gets the normal page.
  router.get('/__shop-vm/groep/:slug', (req, res) => {
    if (req.get('X-Shop-View-Model') !== '1') return res.status(404).end();
    groupRoute(req, res, !isPreview(req));
  });

  // Suggesties tijdens het typen: een paar producten, met een eigen (ruimere) limiet omdat het script per paar toetsaanslagen vraagt.
  const suggestLimiter = createRateLimiter({ windowMs: 60 * 1000, max: 120, keyFn: (req) => `suggesties:${clientKey(req)}` });
  router.get('/zoeken/suggesties', suggestLimiter, (req, res) => {
    const query = typeof req.query.q === 'string' ? Array.from(req.query.q.trim()).slice(0, 80).join('') : '';
    const { products } = query.length >= 2 ? searchProducts(catalogOf(req).products, query, { limit: SUGGESTION_COUNT }) : { products: [] };
    res.set('Cache-Control', 'private, no-store').json({ items: products.map((product) => ({ name: product.name, code: product.code, category: product.categoryName || '', url: `product/${product.slug}/` })) });
  });
  // Zoeken doorloopt de hele catalogus: een eigen, strengere limiet per bezoeker dan de algemene.
  const searchLimiter = createRateLimiter({ windowMs: 60 * 1000, max: 40, keyFn: (req) => `zoeken:${clientKey(req)}` });
  /**
   * The search page, as HTML or as view model for the Vue page.
   * @param {object} req The request.
   * @param {object} res The response.
   * @param {boolean} asModel true = answer the view model as JSON (storefront-vue-model.js) instead of the HTML page.
   * @returns {void}
   */
  const searchRoute = (req, res, asModel) => {
    const pathname = req.originalUrl.split('?')[0];
    if (!pathname.endsWith('/')) return res.redirect(302, `${path.posix.basename(pathname)}/${req.originalUrl.slice(pathname.length)}`);
    const catalog = catalogOf(req);
    const query = typeof req.query.q === 'string' ? Array.from(req.query.q.trim()).slice(0, 80).join('') : '';
    const onlyInStock = req.query.voorraad === '1';
    const { products: found, widened } = searchProducts(catalog.products, query, { onlyInStock });
    // Een zoekopdracht zonder enig resultaat (ook zonder voorraadfilter, en niet in het voorbeeld) telt mee voor het overzicht in Beheer.
    // The /test/ address of the Vue page asks with X-Shop-Test: its visits are no real searches.
    if (searchMisses && query && !found.length && !onlyInStock && !isPreview(req) && req.get('X-Shop-Test') !== '1') searchMisses.record(tenantId, query);
    /**
     * The packagings the visitor may choose, for the products of this search.
     * @param {string[]} codes The article codes shown.
     * @returns {Map<string, object[]>} The packagings per article code.
     */
    const packagingsForCodes = (codes) => packagingsForMany(req, codes, catalog);
    if (!asModel) return sendPage(req, res, 200, () => searchPage(query, found, catalog.groups, onlyInStock, isPreview(req), widened, packagingsForCodes));
    const { flags } = pageStateOf(req, res, 200);
    res.setHeader('X-Shop-View-Model', '1');
    res.json(searchPageModel({ query, products: found, groups: catalog.groups, onlyInStock, preview: isPreview(req), widened, packagingsForMany: packagingsForCodes, specFilter: specFilterOf(req), content: contentOf(req), shop: flags, plannerOn: plannerOn() }));
  };
  router.get('/zoeken', searchLimiter, (req, res) => searchRoute(req, res, false));
  // Internal only, like /__shop-vm/product/: the search page as view model for Laravel (ADR 0154). A preview gets the normal page.
  router.get('/__shop-vm/zoeken', searchLimiter, (req, res) => {
    if (req.get('X-Shop-View-Model') !== '1') return res.status(404).end();
    searchRoute(req, res, !isPreview(req));
  });

  /**
   * The category page, as HTML or as view model for the Vue page.
   * @param {object} req The request.
   * @param {object} res The response.
   * @param {boolean} asModel true = view model.
   * @returns {void}
   */
  const categoryRoute = (req, res, asModel) => {
    const pathname = req.originalUrl.split('?')[0];
    if (!pathname.endsWith('/')) return res.redirect(302, `${path.posix.basename(pathname)}/${req.originalUrl.slice(pathname.length)}`);
    const catalog = catalogOf(req);
    const category = catalog.categories.find((candidate) => candidate.slug === req.params.slug);
    if (!category) return sendPage(req, res, 404, () => notFoundPage('../../', catalog.groups));
    /**
     * Leest een prijsgrens uit de adresbalk (komma of punt als decimaalteken).
     * @param {*} value De ruwe waarde.
     * @returns {?number} Het bedrag, of null als er geen geldig bedrag staat.
     */
    const priceLimit = (value) => {
      const amount = typeof value === 'string' && value.trim() ? Number(value.replace(',', '.')) : NaN;
      return Number.isFinite(amount) && amount >= 0 ? amount : null;
    };
    const options = {
      onlyInStock: req.query.voorraad === '1', min: priceLimit(req.query.min), max: priceLimit(req.query.max),
      sort: ['prijs-laag', 'prijs-hoog'].includes(req.query.sorteer) ? req.query.sorteer : '', page: Number.parseInt(req.query.pagina, 10) || 1, preview: isPreview(req),
    };
    const inCategory = catalog.products.filter((product) => product.categorySlug === category.slug);
    if (orderingOn()) rememberList(req, res, 'categorie', category.slug);
    const group = catalog.groups.find((candidate) => candidate.slug === category.groupSlug) || { slug: category.groupSlug, name: category.name, categories: [category], count: category.count };
    sendBrowse(req, res, asModel, { group, category, products: inCategory, catalog, options: { ...options, packagingsForMany: (codes) => packagingsForMany(req, codes, catalog) } });
  };
  router.get('/categorie/:slug', (req, res) => categoryRoute(req, res, false));
  router.get('/__shop-vm/categorie/:slug', (req, res) => {
    if (req.get('X-Shop-View-Model') !== '1') return res.status(404).end();
    categoryRoute(req, res, !isPreview(req));
  });

  // Een verpakking heeft een eigen adres (product/<naam>/<verpakking>/); ?p=<verpakking> op het artikeladres blijft werken.
  /**
   * The product page (also for a packaging: product/<naam>/<verpakking>/), as HTML or as view model for the Vue page.
   * @param {object} req The request.
   * @param {object} res The response.
   * @param {boolean} asModel true = answer the view model as JSON (storefront-vue-model.js) instead of the HTML page.
   * @returns {void}
   */
  const productRoute = (req, res, asModel) => {
    const pathname = req.originalUrl.split('?')[0];
    if (!pathname.endsWith('/')) return res.redirect(302, `${path.posix.basename(pathname)}/${req.originalUrl.slice(pathname.length)}`);
    const catalog = catalogOf(req);
    const subItem = catalog.subItemProducts.find((candidate) => candidate.slug === req.params.slug);
    const articleGroup = subItem && catalog.products.find((candidate) => candidate.slug === subItem.articleGroupSlug);
    // Een subartikel krijgt de keuzelijst van zijn artikelgroep en staat zelf geselecteerd.
    const product = catalog.products.find((candidate) => candidate.slug === req.params.slug)
      || (articleGroup ? { ...subItem, subItems: articleGroup.subItems, attributeName: articleGroup.attributeName } : subItem);
    const packPage = typeof req.params.pack === 'string';
    if (!product) return sendPage(req, res, 404, () => notFoundPage(packPage ? '../../../' : '../../', catalog.groups));
    track(req, 'product');
    const chosenCode = typeof req.query.v === 'string' ? req.query.v.slice(0, 80) : (subItem ? subItem.code : '');
    const details = !data.detailsOf ? new Map() : data.detailsOf(tenantId, [product.code, ...(product.subItems || []).map((entry) => entry.code)]);
    /**
     * De verpakkingen die deze bezoeker bij één artikel mag kiezen (zie packagingsForMany).
     * @param {string} itemCode Artikelcode.
     * @returns {object[]} De keuzes, kleinste eerst.
     */
    const packagingsFor = (itemCode) => packagingsForMany(req, [itemCode]).get(itemCode) || [];
    const packCode = packPage ? req.params.pack.slice(0, 40) : (typeof req.query.p === 'string' ? req.query.p.slice(0, 40) : '');
    if (packPage) {
      // Een onbekende of voor deze bezoeker verborgen verpakking heeft geen pagina.
      const subItems = product.subItems || [];
      const shownCode = subItems.length ? (subItems.find((entry) => entry.code === chosenCode) || subItems.find((entry) => entry.inStock) || subItems[0]).code : product.code;
      if (!packagingsFor(shownCode).some((packaging) => !packaging.staffOnly && packaging.packCode.toUpperCase() === packCode.toUpperCase())) return sendPage(req, res, 404, () => notFoundPage('../../../', catalog.groups));
    }
    // De indicatieve levertijd bij een artikel: met de eerste bezorgmethode die aan staat (anders afhalen), zie delivery-times.js.
    const leadInfo = data.leadInfoOf ? data.leadInfoOf(tenantId, [product.code, ...(product.subItems || []).map((entry) => entry.code)]) : new Map();
    const shipping = Shipping.sanitizeShipping(shippingSetting());
    const leadMethod = Shipping.CARRIERS.map((carrier) => shipping[carrier]).find((carrier) => carrier.enabled && carrier.zones.some((zone) => zone.tiers.length || (zone.qtyTiers || []).length)) || (shipping.pickup.enabled ? shipping.pickup : null);
    /**
     * De tekst met de levertijd van een artikel.
     * @param {string} itemCode Artikelcode.
     * @param {boolean} inStock Of het artikel (of de gekozen verpakking) op voorraad is.
     * @returns {string} Bijvoorbeeld "Levertijd ca. 1-2 dagen" of "Levertijd op aanvraag"; leeg als er geen bezorgmethode aan staat.
     */
    const leadTextFor = (itemCode, inStock) => {
      if (!leadMethod) return '';
      const info = leadInfo.get(itemCode) || { override: null, supplierLeadDays: null, expectedDate: '' };
      const lead = DeliveryTimes.leadFor({ override: info.override, inStock, methodLead: leadMethod.leadDays, dayType: leadMethod.dayType, expectedDate: info.expectedDate, supplierLeadDays: info.supplierLeadDays });
      return lead ? (lead.max === 0 ? 'Direct beschikbaar' : `Levertijd ca. ${DeliveryTimes.leadText(lead)}`) : DeliveryTimes.UNKNOWN_TEXT;
    };
    /**
     * De beperkingen op de levermethode van een artikel in gewone taal (bijvoorbeeld pallet vanaf 100 stuks).
     * @param {string} itemCode Artikelcode.
     * @returns {string} De tekst, of leeg zonder beperkingen.
     */
    const deliveryNoteFor = (itemCode) => {
      const info = leadInfo.get(itemCode);
      if (!info || !orders || !orders.deliveryRulesOf) return '';
      const rules = DeliveryRules.effectiveRules(info.itemRules, info.groupRules, orders.deliveryRulesOf(tenantId).get(itemCode));
      return DeliveryRules.describeRules(rules, (method) => (shipping[method] ? shipping[method].label : method), product.unit);
    };
    const firstZone = leadMethod && leadMethod.zones ? leadMethod.zones.find((zone) => zone.tiers.length || (zone.qtyTiers || []).length) : null;
    const trust = { freeFrom: firstZone ? firstZone.freeFrom : 0, online: Boolean(orders && payments && payments.optionsFor(tenantId, accounts ? accounts.viewer(req) : null).includes('online')) };
    // Gerelateerde artikelen (Past bij en Vaak samen besteld): alleen met het onderdeel aan en als er iets is; de codes komen uit het geheugen (data.relatedFor).
    const mainCode = articleGroup ? articleGroup.code : product.code;
    const relatedAll = featureOn('gerelateerde-artikelen') && data.relatedFor ? data.relatedFor(tenantId) : null;
    // Een artikelgroep, het getoonde artikel en de gekozen subartikel: van elk de lijsten samen (TAK-0134: een subartikel kan zelf in Past bij-lijsten staan).
    const relatedParts = relatedAll ? [...new Set([mainCode, product.code, subItem ? subItem.code : ''])].map((code) => relatedAll.get(code)).filter(Boolean) : [];
    const relatedEntry = relatedParts.length ? { fits: [...new Set(relatedParts.flatMap((part) => part.fits))], together: [...new Set(relatedParts.flatMap((part) => part.together))] } : null;
    const related = relatedEntry && (relatedEntry.fits.length || relatedEntry.together.length) ? { catalog, fits: relatedEntry.fits, together: relatedEntry.together, mainCode } : null;
    const pageChosenCode = chosenCode || (subItem ? subItem.code : '');
    const options = { related, packagingsFor, packCode, packPage, leadTextFor, deliveryNoteFor, trust, stockAlert: alertsOn() ? { status: ['ja', 'fout'].includes(req.query.melding) ? req.query.melding : '' } : null };
    if (!asModel) return sendPage(req, res, 200, () => productPage(product, catalog.groups, pageChosenCode, details, options));
    // The view model for the Vue page (ADR 0154): the same inputs, with the same page headers, as JSON.
    const { flags } = pageStateOf(req, res, 200);
    res.setHeader('X-Shop-View-Model', '1');
    res.json(productPageModel({ product, groups: catalog.groups, chosenCode: pageChosenCode, details, options, content: contentOf(req), shop: flags, plannerOn: plannerOn() }));
  };
  router.get(['/product/:slug', '/product/:slug/:pack'], (req, res) => productRoute(req, res, false));
  // Internal only (nginx answers 404 on this address from outside): the product page as view model for Laravel, which
  // renders it with Vue (ADR 0154). A preview or a request without trailing slash gets the normal page or redirect.
  router.get(['/__shop-vm/product/:slug', '/__shop-vm/product/:slug/:pack'], (req, res) => {
    if (req.get('X-Shop-View-Model') !== '1') return res.status(404).end();
    productRoute(req, res, !isPreview(req));
  });

  router.use((req, res) => {
    const segments = req.path.split('/').filter(Boolean).length;
    const depth = req.path.endsWith('/') ? segments : Math.max(segments - 1, 0);
    sendPage(req, res, 404, () => notFoundPage('../'.repeat(depth), catalogOf(req).groups));
  });
  router.clearCache = data.clearCache;
  return router;
}

module.exports = { createStorefront, STOREFRONT_CSP };
