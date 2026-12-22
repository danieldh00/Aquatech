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

/** Meta of the screens that need the beheer right. */
const beheerMeta = { right: 'beheer' } as const
const voorraadMeta = { right: 'voorraad' } as const
const werkordersMeta = { right: 'werkorders' } as const
const facturenMeta = { right: 'facturen' } as const
const portaalMeta = { right: 'portaal' } as const

/** Beheer screens as [path, route name, screen key], or [path, name] when the screen key equals the name; all need the beheer right. */
const beheerScreens: ([string, BeheerScreenName] | [string, string, BeheerScreenName])[] = [
  ['/meldingen/seizoensherinneringen', 'season-reminders', 'seasonReminders'],
  ['/bestellingen', 'orders'],
  ['/bestellingen/te-picken', 'to-pick'],
  ['/bestellingen/backorders', 'webshop-backorders'],
  ['/bestellingen/rapportage', 'webshop-report'],
  ['/bestellingen/zoektermen', 'webshop-search-misses'],
  ['/bestellingen/funnel', 'webshop-funnel'],
  ['/bestellingen/nieuw', 'order-new'],
  ['/bestellingen/:id', 'order'],
  ['/retouren', 'returns'],
  ['/retouren/:id', 'return'],
  ['/beheer/sproeiers', 'sprinklers'],
  ['/beheer/koppelingen/dpd', 'dpd'],
  ['/beheer/koppelingen/go-express', 'go-express', 'goExpress'],
  ['/beheer/koppelingen/scheepsvolging', 'ais-stream', 'aisStream'],
  ['/beheer/koppelingen/microsoft-365', 'microsoft-mail', 'microsoftMail'],
  ['/beheer/koppelingen/ai-sleutel', 'ai-key', 'aiKey'],
  ['/beheer/koppelingen/mollie', 'mollie'],
  ['/beheer/koppelingen/google-drive/terug', 'google-drive-return', 'googleDriveReturn'],
  ['/beheer/systeem/back-ups', 'backups'],
  ['/beheer/systeem/updates', 'system-update'],
  ['/beheer/systeem/ai-kosten', 'ai-usage'],
  ['/beheer/beveiliging/auditlog', 'audit'],
  ['/beheer/systeem/archief', 'archive'],
  ['/beheer/systeem/logboek', 'logboek'],
  ['/beheer/systeem/bewaking', 'monitoring'],
  ['/beheer/systeem/overname', 'takeover'],
  ['/beheer/gebruikers', 'users'],
  ['/beheer/rollen', 'roles'],
  ['/beheer/aanvragen', 'plan-requests'],
  ['/beheer/plannen', 'beheer-plans'],
  ['/beheer/instellingen', 'settings'],
  ['/beheer/modules', 'modules'],
  ['/beheer/kpis', 'kpis'],
  ['/beheer/kleuren', 'theme'],
  ['/beheer/mailopmaak', 'mail-layout'],
  ['/beheer/documentopmaak', 'document-layout'],
  ['/beheer/etiketten', 'label-templates'],
  ['/beheer/instellingen/offerte-opvolging', 'quote-follow-up'],
  ['/beheer/captcha', 'captcha'],
  ['/beheer/webshop/inhoud', 'webshop-content'],
  ['/beheer/webshop/levermethodes', 'webshop-delivery-rules'],
  ['/beheer/webshop/zakelijke-kortingen', 'webshop-category-discounts'],
  ['/beheer/prijsafspraken', 'price-agreements'],
  ['/beheer/locaties', 'warehouse-locations'],
  ['/beheer/specificaties', 'spec-attributes'],
  ['/klanten/aanmeldingen', 'customer-sign-ups'],
  ['/beheer/webshop/verzenden', 'webshop-shipping'],
  ['/beheer/webshop/betalen', 'webshop-payment'],
  ['/beheer/webshop/zoekmachines', 'webshop-seo'],
]
const beheerRoutes: RouteRecordRaw[] = beheerScreens.map((entry) => {
  const [path, name] = entry
  const screen = entry.length === 3 ? entry[2] : entry[1]
  return {
    path,
    name,
    component: () => loadBeheerScreens().then((all) => all[screen].load()),
    meta: { ...beheerMeta, screen },
  }
})

/** Voorraad screens as [path, route name, screen key], or [path, name] when the screen key equals the name. */
const voorraadScreens: ([string, ScreenName] | [string, string, ScreenName])[] = [
  ['/artikelen/overzicht', 'articles'],
  ['/artikelen/artikel/:id', 'article'],
  ['/artikelen/indeling', 'classification'],
  ['/artikelen/import-export', 'import-export', 'importExport'],
  ['/artikelen/samenvoegen', 'merge-articles', 'mergeArticles'],
  ['/artikelen/omzetten', 'convert-codes', 'convertCodes'],
  ['/artikelen/prijsfactor', 'price-factor'],
  ['/artikelen/prijzen-na-te-kijken', 'price-proposals'],
  ['/inkoop/vracht', 'freight'],
  ['/artikelen/voorraad', 'stock'],
  ['/artikelen/mutaties', 'stock-movements'],
  ['/artikelen/gereserveerd', 'stock-reservations'],
  ['/artikelen/backorders', 'backorders'],
  ['/artikelen/voorraad-boeken', 'stock-booking'],
  ['/artikelen/telling', 'stock-counts'],
  ['/artikelen/telling/:id', 'stock-count'],
  ['/leveranciers', 'suppliers'],
  ['/inkooporders', 'purchase-orders'],
  ['/inkooporders/:id', 'purchase-order'],
  ['/zendingen', 'shipments'],
  ['/zendingen/:id', 'shipment'],
  ['/bestelvoorstel', 'purchase-proposal'],
]
const voorraadRoutes: RouteRecordRaw[] = voorraadScreens.map((entry) => ({ path: entry[0], name: entry[1], component: screenLoader(entry.length === 3 ? entry[2] : entry[1]), meta: voorraadMeta }))

/**
 * Screens behind one right as [path, route name, screen key, right], or [path, name, right] when the screen key equals
 * the name. The router ranks paths itself, so the order is free.
 */
const rightScreens: ([string, ScreenName, string] | [string, string, ScreenName, string])[] = [
  ['/klanten', 'customers', 'klanten'],
  ['/klanten/importeren', 'customer-import', 'customerImport', 'klanten'],
  ['/klanten/notities', 'customer-notes', 'customerNotes', 'klanten'],
  ['/klanten/:id', 'customer', 'klanten'],
  ['/offertes', 'quotes', 'offertes'],
  ['/offertes/instellingen', 'quote-settings', 'quoteSettings', 'offertes'],
  ['/offertes/:id', 'quote', 'offertes'],
  ['/klantdossiers', 'klantdossiers', 'werkorders'],
  ['/klantdossiers/:key', 'klantdossier', 'werkorders'],
  ['/werkorders', 'workorders', 'workOrders', 'werkorders'],
  ['/werkorders/urenstaat', 'timesheet', 'werkorders'],
  ['/meldingen', 'meldingen', 'werkorders'],
  ['/werkorders/:id', 'workorder', 'workOrder', 'werkorders'],
  ['/debiteuren', 'debtors', 'facturen'],
  ['/facturen', 'invoices', 'facturen'],
  ['/facturen/instellingen', 'invoice-settings', 'invoiceSettings', 'facturen'],
  ['/facturen/:id', 'invoice', 'facturen'],
  ['/beheer/koppelingen/visma/terug', 'visma-return', 'vismaReturn', 'facturen'],
  ['/portaal', 'portal', 'portaal'],
  ['/portaal/offertes/:id', 'portal-quote', 'portalQuote', 'portaal'],
  ['/planning', 'planning', 'planning'],
  ['/plannen', 'plans', 'plannen'],
  ['/orderpick', 'orderpick', 'orderpick'],
  ['/orderpick/ontvangen', 'orderpick-receive', 'orderpick'],
  ['/orderpick/ontvangen/:id', 'orderpick-receive-order', 'orderpick'],
  ['/orderpick/tellen', 'orderpick-count', 'orderpick'],
  ['/orderpick/:id', 'orderpick-order', 'orderpick'],
]
const rightRoutes: RouteRecordRaw[] = rightScreens.map((entry) => {
  const screen = entry.length === 4 ? entry[2] : entry[1]
  return { path: entry[0], name: entry[1], component: screenLoader(screen), meta: { right: entry.length === 4 ? entry[3] : entry[2] } }
})

/** All routes of the app, apart from the router itself so the planner page can resolve paths without the guards. */
export const routes: RouteRecordRaw[] = [
  { path: '/', name: 'home', component: screenLoader('home') },
  { path: '/inloggen', name: 'login', component: screenLoader('login'), meta: { public: true } },
  { path: '/eerste-start', name: 'first-start', component: screenLoader('firstStart'), meta: { public: true } },
  // Address of the old app's sign-in page (bookmarks), so signing in works as before (ADR 0085).
  { path: '/login', redirect: (to) => ({ name: 'login', query: to.query }) },
  { path: '/beveiliging', name: 'security', component: screenLoader('security') },
  { path: '/profiel', redirect: { name: 'security' } },
  // The Google Drive connection moved into Back-ups (TAK-0316); the callback path /beheer/koppelingen/google-drive/terug stays (registered at Google).
  { path: '/beheer/koppelingen/google-drive', redirect: { name: 'backups', hash: '#drive' } },
  { path: '/nieuws', name: 'news', component: screenLoader('news') },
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
  ...beheerRoutes,
  ...rightRoutes,
  { path: '/meldingen/:id', name: 'melding', redirect: (to) => ({ name: 'meldingen', hash: `#melding=${String(to.params.id)}` }), meta: werkordersMeta },
  { path: '/facturen/visma', name: 'visma', component: screenLoader('visma'), props: { view: 'status' }, meta: facturenMeta },
  { path: '/beheer/koppelingen/visma', name: 'visma-settings', component: screenLoader('visma'), props: { view: 'settings' }, meta: facturenMeta },
  { path: '/koppelen', name: 'connect', component: screenLoader('connect') },
  // Under Beheer > Koppelingen like the old app (AI-koppeling (MCP)); the old address keeps working.
  { path: '/beheer/koppelingen/ai-koppeling', name: 'ai-connector', component: screenLoader('aiConnector') },
  { path: '/ai-koppeling', redirect: { name: 'ai-connector' } },
  { path: '/ai-rapport/:token', name: 'ai-report', component: screenLoader('aiReport') },
  ...voorraadRoutes,
  { path: '/wachtwoord-instellen', name: 'set-password', component: screenLoader('setPassword'), meta: { public: true, anyone: true } },
  // nginx hands every address under /app/ to the SPA (the old app is gone, Melding: TAK-0201): an unknown one, such as
  // a bookmark of an old app page, opens the start page instead of an empty screen.
  { path: '/:pathMatch(.*)*', redirect: { name: 'home' } },
]
