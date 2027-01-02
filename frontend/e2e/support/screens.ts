import type { Visitor } from './api-mock'

/**
 * Every screen (route) of the SPA, with the view file that renders it and the API mocks it
 * needs. Layout and axe tests run per screen; add a screen here when adding a route.
 */
export interface Screen {
  name: string
  path: string
  /** View file relative to `frontend/`, used to select screens touched by a PR. */
  view: string
  /** Who is signed in when the screen is checked (see `mockApi`); defaults to the owner. */
  visitor?: Visitor
  /** Parts that belong to another page, as [frame, selector]; the axe check leaves them out. */
  axeExclude?: [string, string][]
}

export const screens: Screen[] = [
  { name: 'home', path: './', view: 'src/views/HomeView.vue' },
  { name: 'login', path: './inloggen', view: 'src/views/LoginView.vue', visitor: 'guest' },
  { name: 'microsoft-return', path: './microsoft?code=e2e&state=e2e', view: 'src/views/MicrosoftTerugView.vue', visitor: 'guest' },
  { name: 'security', path: './beveiliging', view: 'src/views/ProfielView.vue' },
  { name: 'security-setup', path: './beveiliging', view: 'src/views/ProfielView.vue', visitor: 'owner-without-2fa' },
  { name: 'news', path: './nieuws', view: 'src/views/NieuwsView.vue' },
  { name: 'guides', path: './handleidingen?scherm=/offertes', view: 'src/views/HandleidingenView.vue' },
  { name: 'inquiries-shop', path: './aanvragen/aquatechshop', view: 'src/views/aanvragen/AanvragenShopView.vue' },
  { name: 'inquiries-service', path: './aanvragen/aquatechservice', view: 'src/views/aanvragen/AanvragenServiceView.vue' },
  { name: 'inquiry', path: './aanvragen/aquatechshop/0193a1c2-7d4e-7f00-8a00-0000000f0001', view: 'src/views/aanvragen/AanvraagView.vue' },
  { name: 'lessons', path: './aanvragen/geleerd', view: 'src/views/aanvragen/GeleerdView.vue' },
  { name: 'site-figures', path: './websitecijfers', view: 'src/views/websitecijfers/WebsitecijfersView.vue' },
  { name: 'site-figures-google', path: './websitecijfers?deel=google', view: 'src/views/websitecijfers/WebsitecijfersView.vue' },
  { name: 'site-figures-clarity', path: './websitecijfers?deel=clarity', view: 'src/views/websitecijfers/WebsitecijfersView.vue' },
  { name: 'website', path: './website', view: 'src/views/website/WebsiteView.vue' },
  { name: 'website-form', path: './website/projecten/0193a1c2-7d4e-7f00-8a00-0000000f0201', view: 'src/views/website/WebsiteView.vue' },
  { name: 'website-drafts', path: './website/concepten', view: 'src/views/website/WebsiteView.vue' },
  { name: 'website-places', path: './website/concepten/nieuw', view: 'src/views/website/WebsiteView.vue' },
  { name: 'website-photos', path: './website/afbeeldingen', view: 'src/views/website/WebsiteView.vue' },
  { name: 'website-archive', path: './website/archief', view: 'src/views/website/WebsiteView.vue' },
  { name: 'website-seo', path: './website/seo', view: 'src/views/website/WebsiteView.vue' },
  { name: 'website-settings', path: './website/instellingen', view: 'src/views/website/WebsiteView.vue' },
  { name: 'customers', path: './klanten', view: 'src/views/klanten/KlantenView.vue' },
  { name: 'customer-import', path: './klanten/importeren', view: 'src/views/klanten/KlantenImportView.vue' },
  { name: 'customer-sign-ups', path: './klanten/aanmeldingen', view: 'src/views/klanten/NieuweAanmeldingenView.vue' },
  { name: 'customer', path: './klanten/0193a1c2-7d4e-7f00-8a00-0000000d0002', view: 'src/views/klanten/KlantView.vue' },
  { name: 'debtors', path: './debiteuren', view: 'src/views/klanten/DebiteurenView.vue' },
  { name: 'quotes', path: './offertes', view: 'src/views/offertes/OffertesView.vue' },
  { name: 'quote', path: './offertes/0193a1c2-7d4e-7f00-8a00-0000000b0001', view: 'src/views/offertes/OfferteView.vue' },
  { name: 'quote-draft', path: './offertes/0193a1c2-7d4e-7f00-8a00-0000000b0002', view: 'src/views/offertes/OfferteView.vue' },
  { name: 'quote-installation', path: './offertes/0193a1c2-7d4e-7f00-8a00-0000000b0003', view: 'src/views/offertes/OfferteView.vue' },
  { name: 'quote-settings', path: './offertes/instellingen', view: 'src/views/offertes/OfferteInstellingenView.vue' },
  { name: 'supplier-tracking', path: './track#t=e2e-token-e2e-token-e2e-token', view: 'src/views/inkoop/LeverancierTrackView.vue', visitor: 'guest' },
  { name: 'public-quote', path: './offerte#t=e2e-token', view: 'src/views/offertes/OpenbareOfferteView.vue', visitor: 'guest' },
  { name: 'invoices', path: './facturen', view: 'src/views/facturen/FacturenView.vue' },
  { name: 'invoice', path: './facturen/0193a1c2-7d4e-7f00-8a00-0000000a0001', view: 'src/views/facturen/FactuurView.vue' },
  { name: 'invoice-draft', path: './facturen/0193a1c2-7d4e-7f00-8a00-0000000a0002', view: 'src/views/facturen/FactuurView.vue' },
  { name: 'invoice-settings', path: './facturen/instellingen', view: 'src/views/facturen/FactuurInstellingenView.vue' },
  { name: 'installation', path: './installatie', view: 'src/views/werkorders/InstallatieView.vue' },
  { name: 'workorders', path: './werkorders', view: 'src/views/werkorders/WerkordersView.vue' },
  { name: 'workorder', path: './werkorders/0193a1c2-7d4e-7f00-8a00-0000000b0001', view: 'src/views/werkorders/WerkorderView.vue' },
  { name: 'workorder-new', path: './werkorders/nieuw', view: 'src/views/werkorders/WerkorderView.vue' },
  { name: 'project-results', path: './werkorders/resultaten', view: 'src/views/werkorders/ProjectResultatenView.vue' },
  { name: 'timesheet', path: './werkorders/urenstaat', view: 'src/views/werkorders/UrenstaatView.vue' },
  { name: 'planning', path: './planning', view: 'src/views/werkorders/PlanningView.vue' },
  { name: 'klantdossier', path: './klantdossiers/l-aaaaaaaaaaaaaaaa', view: 'src/views/klantdossiers/KlantdossierView.vue' },
  { name: 'portal', path: './portaal', view: 'src/views/portaal/PortaalView.vue', visitor: 'customer' },
  { name: 'portal-quote', path: './portaal/offertes/0193a1c2-7d4e-7f00-8a00-0000000d0001', view: 'src/views/portaal/PortaalOfferteView.vue', visitor: 'customer' },
  { name: 'meldingen', path: './meldingen', view: 'src/views/meldingen/MeldingenView.vue' },
  { name: 'season-reminders', path: './meldingen/seizoensherinneringen', view: 'src/views/meldingen/SeizoensherinneringenView.vue' },
  { name: 'appointment', path: './afspraak#t=e2e-afspraak-token-123456', view: 'src/views/werkorders/AfspraakView.vue', visitor: 'guest' },
  { name: 'users', path: './beheer/gebruikers', view: 'src/views/GebruikersView.vue' },
  { name: 'roles', path: './beheer/rollen', view: 'src/views/RollenView.vue' },
  { name: 'settings', path: './beheer/instellingen', view: 'src/views/InstellingenView.vue' },
  { name: 'modules', path: './beheer/modules', view: 'src/views/ModulesView.vue' },
  { name: 'kpis', path: './beheer/kpis', view: 'src/views/dashboard/KpiInstellingenView.vue' },
  { name: 'theme', path: './beheer/kleuren', view: 'src/views/KleurenView.vue' },
  { name: 'document-layout', path: './beheer/documentopmaak', view: 'src/views/DocumentopmaakView.vue' },
  { name: 'label-templates', path: './beheer/etiketten', view: 'src/views/EtikettenView.vue' },
  { name: 'mail-layout', path: './beheer/mailopmaak', view: 'src/views/MailOpmaakView.vue' },
  { name: 'visma', path: './beheer/koppelingen/visma', view: 'src/views/koppelingen/VismaKoppelingView.vue' },
  { name: 'connect', path: './koppelen?aanvraag=e2e-aanvraag-000000000000000000', view: 'src/views/KoppelenView.vue' },
  { name: 'ai-connector', path: './ai-koppeling', view: 'src/views/AiKoppelingView.vue' },
  { name: 'articles', path: './artikelen/overzicht', view: 'src/views/ArtikelenView.vue' },
  { name: 'article', path: './artikelen/artikel/0193a1c2-7d4e-7f00-8a00-0000000e0006', view: 'src/views/ArtikelView.vue' },
  { name: 'classification', path: './artikelen/indeling', view: 'src/views/IndelingView.vue' },
  { name: 'price-factor', path: './artikelen/prijsfactor', view: 'src/views/PrijsfactorView.vue' },
  { name: 'price-proposals', path: './artikelen/prijzen-na-te-kijken', view: 'src/views/PrijzenNaTeKijkenView.vue' },
  { name: 'freight', path: './inkoop/vracht', view: 'src/views/voorraad/VrachtView.vue' },
  { name: 'import-export', path: './artikelen/import-export', view: 'src/views/ImportExportView.vue' },
  { name: 'stock', path: './artikelen/voorraad', view: 'src/views/voorraad/VoorraadView.vue' },
  { name: 'stock-movements', path: './artikelen/mutaties', view: 'src/views/voorraad/MutatiesView.vue' },
  { name: 'stock-reservations', path: './artikelen/gereserveerd', view: 'src/views/voorraad/GereserveerdView.vue' },
  { name: 'stock-booking', path: './artikelen/voorraad-boeken', view: 'src/views/voorraad/VoorraadBoekenView.vue' },
  { name: 'stock-counts', path: './artikelen/telling', view: 'src/views/voorraad/TellingenView.vue' },
  { name: 'stock-count', path: './artikelen/telling/0193a1c2-7d4e-7f00-8a00-0000000f0001', view: 'src/views/voorraad/TellingView.vue' },
  { name: 'orderpick', path: './orderpick', view: 'src/views/orderpick/OrderpickView.vue' },
  { name: 'orderpick-order', path: './orderpick/0193a1c2-7d4e-7f00-8a00-000000100001', view: 'src/views/orderpick/OrderpickOrderView.vue' },
  { name: 'orderpick-receive', path: './orderpick/ontvangen', view: 'src/views/orderpick/OrderpickReceiveView.vue' },
  { name: 'orderpick-receive-order', path: './orderpick/ontvangen/0193a1c2-7d4e-7f00-8a00-000000100010', view: 'src/views/orderpick/OrderpickReceiveOrderView.vue' },
  { name: 'orderpick-count', path: './orderpick/tellen', view: 'src/views/orderpick/OrderpickCountView.vue' },
  { name: 'orderpick-count-location', path: './orderpick/tellen?locatie=A-01', view: 'src/views/orderpick/OrderpickCountView.vue' },
  { name: 'orders', path: './bestellingen', view: 'src/views/webshop/BestellingenView.vue' },
  { name: 'to-pick', path: './bestellingen/te-picken', view: 'src/views/webshop/TePickenView.vue' },
  { name: 'webshop-backorders', path: './bestellingen/backorders', view: 'src/views/webshop/WebshopBackordersView.vue' },
  { name: 'webshop-report', path: './bestellingen/rapportage', view: 'src/views/webshop/RapportageView.vue' },
  { name: 'webshop-search-misses', path: './bestellingen/zoektermen', view: 'src/views/webshop/ZoektermenView.vue' },
  { name: 'webshop-funnel', path: './bestellingen/funnel', view: 'src/views/webshop/FunnelView.vue' },
  { name: 'order', path: './bestellingen/0193a1c2-7d4e-7f00-8a00-000000150001', view: 'src/views/webshop/BestellingView.vue' },
  { name: 'returns', path: './retouren', view: 'src/views/webshop/RetourenView.vue' },
  { name: 'return', path: './retouren/0193a1c2-7d4e-7f00-8a00-000000120001', view: 'src/views/webshop/RetourView.vue' },
  { name: 'return-approved', path: './retouren/0193a1c2-7d4e-7f00-8a00-000000120002', view: 'src/views/webshop/RetourView.vue' },
  { name: 'dpd', path: './beheer/koppelingen/dpd', view: 'src/views/koppelingen/DpdView.vue' },
  { name: 'microsoft-mail', path: './beheer/koppelingen/microsoft-365', view: 'src/views/koppelingen/MicrosoftMailView.vue' },
  { name: 'microsoft-login', path: './beheer/koppelingen/microsoft-inloggen', view: 'src/views/koppelingen/MicrosoftInloggenView.vue' },
  { name: 'ai-key', path: './beheer/koppelingen/ai-sleutel', view: 'src/views/koppelingen/AiSleutelView.vue' },
  { name: 'site-tokens', path: './beheer/koppelingen/websites', view: 'src/views/koppelingen/WebsitesView.vue' },
  { name: 'mollie', path: './beheer/koppelingen/mollie', view: 'src/views/koppelingen/MollieView.vue' },
  { name: 'backups', path: './beheer/systeem/back-ups', view: 'src/views/BackupsView.vue' },
  { name: 'plan-requests', path: './beheer/aanvragen', view: 'src/views/AanvragenView.vue' },
  { name: 'archive', path: './beheer/systeem/archief', view: 'src/views/ArchiefView.vue' },
  { name: 'logboek', path: './beheer/systeem/logboek', view: 'src/views/LogboekView.vue' },
  { name: 'monitoring', path: './beheer/systeem/bewaking', view: 'src/views/BewakingView.vue' },
  { name: 'payment-schedules', path: './beheer/betaalschemas', view: 'src/views/BetaalschemasView.vue' },
  { name: 'installation-templates', path: './beheer/installatiesjablonen', view: 'src/views/offertes/InstallatiesjablonenView.vue' },
  { name: 'measurement', path: './beheer/koppelingen/google', view: 'src/views/koppelingen/GoogleMetenView.vue' },
  { name: 'route-service', path: './beheer/koppelingen/reistijd', view: 'src/views/koppelingen/ReistijdView.vue' },
  { name: 'suppliers', path: './leveranciers', view: 'src/views/LeveranciersView.vue' },
  { name: 'purchase-orders', path: './inkooporders', view: 'src/views/inkoop/InkoopordersView.vue' },
  { name: 'purchase-order', path: './inkooporders/0193a1c2-7d4e-7f00-8a00-0000000f0001', view: 'src/views/inkoop/InkooporderView.vue' },
  { name: 'purchase-order-new', path: './inkooporders/nieuw?direct=1', view: 'src/views/inkoop/InkooporderView.vue' },
  { name: 'plans', path: './plannen', view: 'src/views/planner/PlannenView.vue' },
  { name: 'sprinklers', path: './beheer/sproeiers', view: 'src/views/planner/SproeiersView.vue' },
  { name: 'shipments', path: './zendingen', view: 'src/views/inkoop/VerzendingenView.vue' },
  { name: 'shipment', path: './zendingen/0193a1c2-7d4e-7f00-8a00-0000000f0021', view: 'src/views/inkoop/VerzendingView.vue' },
  { name: 'purchase-proposal', path: './bestelvoorstel', view: 'src/views/inkoop/BestelvoorstelView.vue' },
  { name: 'quote-follow-up', path: './beheer/instellingen/offerte-opvolging', view: 'src/views/OfferteOpvolgingView.vue' },
  { name: 'captcha', path: './beheer/captcha', view: 'src/views/CaptchaView.vue' },
  { name: 'webshop-content', path: './beheer/webshop/inhoud', view: 'src/views/webshop/WebshopInhoudView.vue' },
  // The page in the editor shows the header and footer of the shop as they are; they are not part of this screen.
  { name: 'webshop-page-editor', path: './beheer/webshop/inhoud/bewerken', view: 'src/views/webshop/PaginaBewerkenView.vue', axeExclude: [['iframe', '.shop-head'], ['iframe', '.shop-foot']] },
  { name: 'webshop-delivery-rules', path: './beheer/webshop/levermethodes', view: 'src/views/webshop/LevermethodesView.vue' },
  { name: 'price-agreements', path: './beheer/prijsafspraken', view: 'src/views/PrijsafsprakenView.vue' },
  { name: 'webshop-shipping', path: './beheer/webshop/verzenden', view: 'src/views/webshop/VerzendenView.vue' },
  { name: 'webshop-payment', path: './beheer/webshop/betalen', view: 'src/views/webshop/BetalenView.vue' },
  { name: 'webshop-returns-settings', path: './beheer/webshop/retouren', view: 'src/views/webshop/RetourInstellingenView.vue' },
  { name: 'webshop-seo', path: './beheer/webshop/zoekmachines', view: 'src/views/webshop/ZoekmachinesView.vue' },
  {
    name: 'set-password',
    path: './wachtwoord-instellen?token=e2e-token&email=nieuw%40example.com',
    view: 'src/views/WachtwoordInstellenView.vue',
    visitor: 'guest',
  },
  // Mobile app (/pwa, Melding: TAK-0036): its own page; the app user has every pwa right.
  { name: 'pwa-start', path: '/pwa/', view: 'src/pwa/views/PwaStartView.vue', visitor: 'app-user' },
  { name: 'pwa-planning', path: '/pwa/planning', view: 'src/pwa/views/PwaPlanningView.vue', visitor: 'app-user' },
  { name: 'pwa-workorders', path: '/pwa/werkbonnen', view: 'src/pwa/views/PwaWorkOrdersView.vue', visitor: 'app-user' },
  { name: 'pwa-workorder', path: '/pwa/werkbonnen/0193a1c2-7d4e-7f00-8a00-0000000b0001', view: 'src/pwa/views/PwaWorkOrderView.vue', visitor: 'app-user' },
  { name: 'pwa-customers', path: '/pwa/klanten', view: 'src/pwa/views/PwaCustomersView.vue', visitor: 'app-user' },
  { name: 'pwa-customer', path: '/pwa/klanten/0193a1c2-7d4e-7f00-8a00-0000000d0002', view: 'src/pwa/views/PwaCustomerView.vue', visitor: 'app-user' },
  { name: 'pwa-inquiries', path: '/pwa/aanvragen', view: 'src/pwa/views/PwaInquiriesView.vue', visitor: 'app-user' },
  { name: 'pwa-inquiry', path: '/pwa/aanvragen/0193a1c2-7d4e-7f00-8a00-0000000f0001', view: 'src/pwa/views/PwaInquiryView.vue', visitor: 'app-user' },
  { name: 'pwa-site-figures', path: '/pwa/websitecijfers', view: 'src/pwa/views/PwaSiteFiguresView.vue', visitor: 'app-user' },
  { name: 'pwa-site-figures-google', path: '/pwa/websitecijfers?deel=google', view: 'src/pwa/views/PwaSiteFiguresView.vue', visitor: 'app-user' },
  { name: 'pwa-site-figures-clarity', path: '/pwa/websitecijfers?deel=clarity', view: 'src/pwa/views/PwaSiteFiguresView.vue', visitor: 'app-user' },
  { name: 'pwa-stock', path: '/pwa/voorraad', view: 'src/pwa/views/PwaStockView.vue', visitor: 'app-user' },
  { name: 'pwa-quote', path: '/pwa/offerte', view: 'src/pwa/views/PwaQuoteView.vue', visitor: 'app-user' },
  { name: 'pwa-notes', path: '/pwa/notities', view: 'src/pwa/views/PwaNotesView.vue', visitor: 'app-user' },
  { name: 'pwa-invoices', path: '/pwa/facturen', view: 'src/pwa/views/PwaInvoicesView.vue', visitor: 'app-user' },
  { name: 'pwa-push', path: '/pwa/meldingen', view: 'src/pwa/views/PwaPushView.vue', visitor: 'app-user' },
  { name: 'pwa-conversation', path: '/pwa/gesprek', view: 'src/pwa/views/PwaConversationView.vue', visitor: 'app-user' },
  { name: 'pwa-article', path: '/pwa/artikelen/0193a1c2-7d4e-7f00-8a00-0000000e0006', view: 'src/pwa/views/PwaArticleView.vue', visitor: 'app-user' },
]

/** Files outside `src/views/` that can change how every screen looks or is tested. */
const sharedPrefixes = ['.github/workflows/e2e.yml', 'src/', 'e2e/', 'public/', 'index.html', 'package.json', 'package-lock.json', 'vite.config.ts', 'playwright.config.ts', 'tsconfig', '.env']

/**
 * On a PR only the changed screens are checked (E2E_CHANGED_FILES, newline separated, paths
 * relative to `frontend/`). A change to shared code (components, styles, router, App.vue,
 * the test setup or dependencies) can affect every screen, so then all screens run.
 * Without the variable (nightly, master) all screens run; set but empty (a PR that does not
 * touch the frontend) runs none.
 */
export function selectScreens(changedFiles: string | undefined, all: Screen[] = screens): Screen[] {
  if (changedFiles === undefined) {
    return all
  }
  const files = changedFiles.split('\n').map((f) => f.trim()).filter((f) => f !== '')
  const screenViews = new Set(all.map((screen) => screen.view))
  const views = files.filter((f) => screenViews.has(f))
  // Anything else under src/views/ (a helper or sub-component next to a view) may affect any screen.
  const shared = files.filter((f) => !screenViews.has(f) && sharedPrefixes.some((p) => f.startsWith(p)))
  if (shared.length > 0) {
    return all
  }
  return all.filter((screen) => views.includes(screen.view))
}
