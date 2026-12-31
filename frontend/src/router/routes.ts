import type { Component } from 'vue'
import type { RouteRecordRaw } from 'vue-router'

import { loadBeheerScreens, loadScreens } from './screens-lazy'
import type { ScreenName } from './screens'
import type { BeheerScreenName } from './screens-beheer'

/**
 * Loader of a screen's code. The table of screens (a long list of lazy imports with their preload map) is a chunk of its
 * own, so the main bundle only holds the paths; it loads next to the session check, before the screen is needed.
 */
function screenLoader(name: ScreenName): () => Promise<{ default: Component }> {
  return () => loadScreens().then((all) => all[name].load())
}

const werkordersMeta = { right: 'werkorders.inzien' } as const
const facturenMeta = { right: 'facturen.inzien' } as const
const portaalMeta = { right: 'portaal' } as const

/** Beheer and webshop screens as [path, route name, screen key, right], or [path, name, right] when the screen key equals the name. */
const beheerScreens: ([string, BeheerScreenName, string] | [string, string, BeheerScreenName, string])[] = [
  ['/meldingen/seizoensherinneringen', 'season-reminders', 'seasonReminders', 'instellingen.inzien'],
  ['/bestellingen', 'orders', 'verkooporders.inzien'],
  ['/bestellingen/te-picken', 'to-pick', 'verkooporders.inzien'],
  ['/bestellingen/backorders', 'webshop-backorders', 'verkooporders.inzien'],
  ['/bestellingen/rapportage', 'webshop-report', 'rapportages.inzien+gegevens.projectbedragen'],
  ['/bestellingen/zoektermen', 'webshop-search-misses', 'rapportages.inzien'],
  ['/bestellingen/funnel', 'webshop-funnel', 'rapportages.inzien'],
  ['/bestellingen/nieuw', 'order-new', 'verkooporders.bewerken'],
  ['/bestellingen/:id', 'order', 'verkooporders.inzien'],
  ['/retouren', 'returns', 'verkooporders.inzien'],
  ['/retouren/:id', 'return', 'verkooporders.inzien'],
  ['/beheer/sproeiers', 'sprinklers', 'plannen.inzien+instellingen.inzien'],
  ['/beheer/koppelingen/dpd', 'dpd', 'instellingen.inzien'],
  ['/beheer/koppelingen/go-express', 'go-express', 'goExpress', 'instellingen.inzien'],
  ['/beheer/koppelingen/scheepsvolging', 'ais-stream', 'aisStream', 'instellingen.inzien'],
  ['/beheer/koppelingen/google', 'measurement', 'instellingen.inzien'],
  ['/beheer/koppelingen/reistijd', 'route-service', 'instellingen.inzien'],
  ['/beheer/koppelingen/microsoft-365', 'microsoft-mail', 'microsoftMail', 'instellingen.inzien'],
  ['/beheer/koppelingen/microsoft-inloggen', 'microsoft-login', 'instellingen.inzien'],
  ['/beheer/koppelingen/ai-sleutel', 'ai-key', 'aiKey', 'instellingen.inzien'],
  ['/beheer/koppelingen/mollie', 'mollie', 'instellingen.inzien'],
  ['/beheer/koppelingen/websites', 'site-tokens', 'beheer'],
  ['/beheer/koppelingen/google-drive/terug', 'google-drive-return', 'googleDriveReturn', 'systeem.inzien'],
  ['/beheer/systeem/back-ups', 'backups', 'systeem.inzien'],
  ['/beheer/systeem/updates', 'system-update', 'systeem.inzien'],
  ['/beheer/systeem/ai-kosten', 'ai-usage', 'instellingen.inzien'],
  ['/beheer/beveiliging/auditlog', 'audit', 'systeem.inzien'],
  ['/beheer/systeem/archief', 'archive', 'systeem.inzien'],
  ['/beheer/systeem/logboek', 'logboek', 'systeem.inzien'],
  ['/beheer/systeem/bewaking', 'monitoring', 'systeem.inzien'],
  ['/beheer/gebruikers', 'users', 'beheer'],
  ['/beheer/rollen', 'roles', 'beheer'],
  ['/beheer/aanvragen', 'plan-requests', 'plannen.volledig+plannen.alle'],
  ['/beheer/instellingen', 'settings', 'instellingen.inzien'],
  ['/beheer/modules', 'modules', 'instellingen.inzien'],
  ['/beheer/kpis', 'kpis', 'instellingen.inzien'],
  ['/beheer/kleuren', 'theme', 'instellingen.inzien'],
  ['/beheer/mailopmaak', 'mail-layout', 'instellingen.inzien'],
  ['/beheer/documentopmaak', 'document-layout', 'instellingen.inzien'],
  ['/beheer/etiketten', 'label-templates', 'artikelen.inzien+instellingen.inzien'],
  ['/beheer/instellingen/offerte-opvolging', 'quote-follow-up', 'instellingen.inzien'],
  ['/beheer/installatiesjablonen', 'installation-templates', 'offertes.inzien+instellingen.inzien'],
  ['/beheer/betaalschemas', 'payment-schedules', 'offertes.inzien+instellingen.inzien'],
  ['/beheer/captcha', 'captcha', 'instellingen.inzien'],
  ['/beheer/webshop/inhoud', 'webshop-content', 'webshop.inzien'],
  ['/beheer/webshop/inhoud/bewerken/:slug?', 'webshop-page-editor', 'webshop.bewerken'],
  ['/beheer/webshop/levermethodes', 'webshop-delivery-rules', 'instellingen.inzien'],
  ['/beheer/prijsafspraken', 'price-agreements', 'instellingen.inzien'],
  ['/beheer/locaties', 'warehouse-locations', 'voorraad.volledig'],
  ['/beheer/specificaties', 'spec-attributes', 'artikelen.volledig'],
  ['/klanten/aanmeldingen', 'customer-sign-ups', 'instellingen.inzien'],
  ['/beheer/webshop/verzenden', 'webshop-shipping', 'instellingen.inzien'],
  ['/beheer/webshop/betalen', 'webshop-payment', 'instellingen.inzien'],
  ['/beheer/webshop/retouren', 'webshop-returns-settings', 'instellingen.inzien'],
  ['/beheer/webshop/zoekmachines', 'webshop-seo', 'webshop.inzien'],
]
const beheerRoutes: RouteRecordRaw[] = beheerScreens.map((entry) => {
  const [path, name] = entry
  const screen = entry.length === 4 ? entry[2] : entry[1]
  return {
    path,
    name,
    component: () => loadBeheerScreens().then((all) => all[screen].load()),
    meta: { right: entry.length === 4 ? entry[3] : entry[2], screen },
  }
})

/**
 * Screens as [path, route name, screen key, right], or [path, name, right] when the screen key equals
 * the name. A right may hold `a|b` (one of them) and `a+b` (both), see `can` in session.ts. The router ranks paths itself, so the order is free.
 */
const rightScreens: ([string, ScreenName, string] | [string, string, ScreenName, string])[] = [
  ['/klanten', 'customers', 'klanten.inzien'],
  ['/klanten/importeren', 'customer-import', 'customerImport', 'klanten.volledig'],
  ['/klanten/notities', 'customer-notes', 'customerNotes', 'klanten.inzien'],
  ['/klanten/:id', 'customer', 'klanten.inzien'],
  ['/aanvragen/aquatechshop', 'inquiries-shop', 'inquiriesShop', 'klanten.inzien'],
  ['/aanvragen/aquatechservice', 'inquiries-service', 'inquiriesService', 'klanten.inzien'],
  ['/aanvragen/:site(aquatechshop|aquatechservice)/:id', 'inquiry', 'klanten.inzien'],
  ['/offertes', 'quotes', 'offertes.inzien'],
  ['/offertes/instellingen', 'quote-settings', 'quoteSettings', 'offertes.inzien'],
  ['/offertes/:id', 'quote', 'offertes.inzien'],
  ['/klantdossiers', 'klantdossiers', 'werkorders.inzien'],
  ['/klantdossiers/:key', 'klantdossier', 'werkorders.inzien'],
  ['/installatie', 'installation', 'werkorders.inzien|planning.inzien|plannen.inzien'],
  ['/werkorders', 'workorders', 'workOrders', 'werkorders.inzien'],
  ['/werkorders/urenstaat', 'timesheet', 'werkorders.inzien'],
  ['/werkorders/resultaten', 'project-results', 'projectResults', 'gegevens.nacalculatie'],
  ['/meldingen', 'meldingen', 'werkorders.inzien'],
  ['/werkorders/:id', 'workorder', 'workOrder', 'werkorders.inzien'],
  ['/debiteuren', 'debtors', 'facturen.inzien'],
  ['/facturen', 'invoices', 'facturen.inzien'],
  ['/facturen/instellingen', 'invoice-settings', 'invoiceSettings', 'facturen.inzien'],
  ['/facturen/:id', 'invoice', 'facturen.inzien'],
  ['/beheer/koppelingen/visma/terug', 'visma-return', 'vismaReturn', 'facturen.volledig'],
  ['/portaal', 'portal', 'portaal'],
  ['/portaal/offertes/:id', 'portal-quote', 'portalQuote', 'portaal'],
  ['/planning', 'planning', 'planning.inzien'],
  ['/plannen', 'plans', 'plannen.inzien'],
  ['/orderpick', 'orderpick', 'magazijn.inzien'],
  ['/orderpick/ontvangen', 'orderpick-receive', 'voorraad.bewerken'],
  ['/orderpick/ontvangen/:id', 'orderpick-receive-order', 'voorraad.bewerken'],
  ['/orderpick/tellen', 'orderpick-count', 'magazijn.inzien|voorraad.inzien'],
  ['/orderpick/:id', 'orderpick-order', 'magazijn.inzien'],
  ['/artikelen/overzicht', 'articles', 'artikelen.inzien'],
  ['/artikelen/artikel/:id', 'article', 'artikelen.inzien'],
  ['/artikelen/indeling', 'classification', 'artikelen.inzien'],
  ['/artikelen/import-export', 'import-export', 'importExport', 'artikelen.importexport'],
  ['/artikelen/samenvoegen', 'merge-articles', 'mergeArticles', 'artikelen.volledig'],
  ['/artikelen/omzetten', 'convert-codes', 'convertCodes', 'artikelen.volledig'],
  ['/artikelen/prijsfactor', 'price-factor', 'artikelen.inzien+gegevens.inkoopprijzen'],
  ['/artikelen/prijzen-na-te-kijken', 'price-proposals', 'artikelen.inzien+gegevens.inkoopprijzen'],
  ['/inkoop/vracht', 'freight', 'voorraad.inzien+gegevens.inkoopprijzen'],
  ['/artikelen/voorraad', 'stock', 'voorraad.inzien'],
  ['/artikelen/mutaties', 'stock-movements', 'voorraad.inzien'],
  ['/artikelen/gereserveerd', 'stock-reservations', 'voorraad.inzien'],
  ['/artikelen/backorders', 'backorders', 'voorraad.inzien'],
  ['/artikelen/voorraad-boeken', 'stock-booking', 'voorraad.bewerken'],
  ['/artikelen/telling', 'stock-counts', 'voorraad.inzien'],
  ['/artikelen/telling/:id', 'stock-count', 'voorraad.inzien'],
  ['/leveranciers', 'suppliers', 'inkoop.inzien'],
  ['/inkooporders', 'purchase-orders', 'inkoop.inzien'],
  ['/inkooporders/:id', 'purchase-order', 'inkoop.inzien'],
  ['/zendingen', 'shipments', 'inkoop.inzien'],
  ['/zendingen/:id', 'shipment', 'inkoop.inzien|verkooporders.inzien'],
  ['/bestelvoorstel', 'purchase-proposal', 'inkoop.inzien'],
]
const rightRoutes: RouteRecordRaw[] = rightScreens.map((entry) => {
  const screen = entry.length === 4 ? entry[2] : entry[1]
  return { path: entry[0], name: entry[1], component: screenLoader(screen), meta: { right: entry.length === 4 ? entry[3] : entry[2] } }
})

/** All routes of the app, apart from the router itself so the planner page can resolve paths without the guards. */
export const routes: RouteRecordRaw[] = [
  { path: '/', name: 'home', component: screenLoader('home') },
  { path: '/inloggen', name: 'login', component: screenLoader('login'), meta: { public: true } },
  { path: '/microsoft', name: 'microsoft-return', component: screenLoader('microsoftReturn'), meta: { public: true, anyone: true } },
  { path: '/eerste-start', name: 'first-start', component: screenLoader('firstStart'), meta: { public: true } },
  // Address of the old app's sign-in page (bookmarks), so signing in works as before (ADR 0085).
  { path: '/login', redirect: (to) => ({ name: 'login', query: to.query }) },
  { path: '/beveiliging', name: 'security', component: screenLoader('security') },
  { path: '/profiel', redirect: { name: 'security' } },
  // Screens removed from Beheer (Melding: TAK-0469): bookmarks land on what replaced them.
  { path: '/beheer/plannen', redirect: { name: 'plans' } },
  { path: '/beheer/webshop/zakelijke-kortingen', redirect: { name: 'price-agreements' } },
  { path: '/beheer/systeem/overname', redirect: { name: 'beheer' } },
  // The Google Drive connection moved into Back-ups (TAK-0316); the callback path /beheer/koppelingen/google-drive/terug stays (registered at Google).
  { path: '/beheer/koppelingen/google-drive', redirect: { name: 'backups', hash: '#drive' } },
  { path: '/nieuws', name: 'news', component: screenLoader('news') },
  { path: '/handleidingen', name: 'guides', component: screenLoader('guides') },
  { path: '/offerte', name: 'public-quote', component: screenLoader('publicQuote'), meta: { public: true, anyone: true } },
  // Links of the old app (ADR 0070): same token in the fragment, new page.
  { path: '/openbaar/offerte.html', redirect: (to) => ({ path: '/offerte', hash: to.hash }) },
  { path: '/afspraak', name: 'appointment', component: screenLoader('appointment'), meta: { public: true, anyone: true } },
  // Links of the old app (ADR 0081): same token in the fragment, new page.
  { path: '/openbaar/afspraak.html', redirect: (to) => ({ path: '/afspraak', hash: to.hash }) },
  // Old app opens these as windows over Mijn portaal: the former pages redirect to that window.
  { path: '/portaal/werkorders/:id', name: 'portal-workorder', redirect: (to) => ({ name: 'portal', hash: `#wo=${String(to.params.id)}` }), meta: portaalMeta },
  { path: '/portaal/meldingen/nieuw', name: 'portal-melding-new', redirect: (to) => ({ name: 'portal', query: to.query, hash: '#melden' }), meta: portaalMeta },
  { path: '/portaal/meldingen/:id', name: 'portal-melding', redirect: (to) => ({ name: 'portal', hash: `#melding=${String(to.params.id)}` }), meta: portaalMeta },
  { path: '/portaal/locaties/:key', name: 'portal-location', redirect: (to) => ({ name: 'portal', hash: `#locatie=${String(to.params.key)}` }), meta: portaalMeta },
  // The menu entry Beheer: the first screen of Beheer this user may open.
  { path: '/beheer', name: 'beheer', component: screenLoader('home'), beforeEnter: () => import('@/beheer-menu').then((menu) => menu.firstBeheerScreen()) },
  ...beheerRoutes,
  ...rightRoutes,
  { path: '/meldingen/:id', name: 'melding', redirect: (to) => ({ name: 'meldingen', hash: `#melding=${String(to.params.id)}` }), meta: werkordersMeta },
  { path: '/facturen/visma', name: 'visma', component: screenLoader('visma'), props: { view: 'status' }, meta: facturenMeta },
  { path: '/beheer/koppelingen/visma', name: 'visma-settings', component: screenLoader('visma'), props: { view: 'settings' }, meta: { right: 'facturen.volledig' } },
  { path: '/koppelen', name: 'connect', component: screenLoader('connect') },
  // Under Beheer > Koppelingen like the old app (AI-koppeling (MCP)); the old address keeps working.
  { path: '/beheer/koppelingen/ai-koppeling', name: 'ai-connector', component: screenLoader('aiConnector') },
  { path: '/ai-koppeling', redirect: { name: 'ai-connector' } },
  { path: '/ai-rapport/:token', name: 'ai-report', component: screenLoader('aiReport') },
  { path: '/wachtwoord-instellen', name: 'set-password', component: screenLoader('setPassword'), meta: { public: true, anyone: true } },
  // nginx hands every address under /app/ to the SPA (the old app is gone, Melding: TAK-0201): an unknown one, such as
  // a bookmark of an old app page, opens the start page instead of an empty screen.
  { path: '/:pathMatch(.*)*', redirect: { name: 'home' } },
]
