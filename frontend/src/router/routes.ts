import type { RouteRecordRaw } from 'vue-router'

import { loadBeheerScreens, screens } from './screens'
import type { BeheerScreenName } from './screens-beheer'

/** Meta of the screens that need the beheer right. */
const beheerMeta = { right: 'beheer' } as const
const voorraadMeta = { right: 'voorraad' } as const
const werkordersMeta = { right: 'werkorders' } as const
const facturenMeta = { right: 'facturen' } as const
const portaalMeta = { right: 'portaal' } as const

/** Beheer screens as [path, route name, screen key]; all need the beheer right. */
const beheerScreens: [string, string, BeheerScreenName][] = [
  ['/meldingen/seizoensherinneringen', 'season-reminders', 'seasonReminders'],
  ['/bestellingen', 'orders', 'orders'],
  ['/bestellingen/te-picken', 'to-pick', 'to-pick'],
  ['/bestellingen/backorders', 'webshop-backorders', 'webshop-backorders'],
  ['/bestellingen/rapportage', 'webshop-report', 'webshop-report'],
  ['/bestellingen/zoektermen', 'webshop-search-misses', 'webshop-search-misses'],
  ['/bestellingen/funnel', 'webshop-funnel', 'webshop-funnel'],
  ['/bestellingen/:id', 'order', 'order'],
  ['/retouren', 'returns', 'returns'],
  ['/retouren/:id', 'return', 'return'],
  ['/beheer/sproeiers', 'sprinklers', 'sprinklers'],
  ['/beheer/koppelingen/dpd', 'dpd', 'dpd'],
  ['/beheer/koppelingen/google-drive', 'google-drive', 'googleDrive'],
  ['/beheer/koppelingen/google-drive/terug', 'google-drive-return', 'googleDriveReturn'],
  ['/beheer/systeem/back-ups', 'backups', 'backups'],
  ['/beheer/systeem/updates', 'system-update', 'system-update'],
  ['/beheer/systeem/ai-kosten', 'ai-usage', 'ai-usage'],
  ['/beheer/beveiliging/auditlog', 'audit', 'audit'],
  ['/beheer/systeem/archief', 'archive', 'archive'],
  ['/beheer/systeem/logboek', 'logboek', 'logboek'],
  ['/beheer/systeem/bewaking', 'monitoring', 'monitoring'],
  ['/beheer/systeem/overname', 'takeover', 'takeover'],
  ['/beheer/gebruikers', 'users', 'users'],
  ['/beheer/rollen', 'roles', 'roles'],
  ['/beheer/aanvragen', 'plan-requests', 'plan-requests'],
  ['/beheer/instellingen', 'settings', 'settings'],
  ['/beheer/modules', 'modules', 'modules'],
  ['/beheer/kpis', 'kpis', 'kpis'],
  ['/beheer/kleuren', 'theme', 'theme'],
  ['/beheer/mailopmaak', 'mail-layout', 'mail-layout'],
  ['/beheer/documentopmaak', 'document-layout', 'document-layout'],
  ['/beheer/etiketten', 'label-templates', 'label-templates'],
  ['/beheer/instellingen/offerte-opvolging', 'quote-follow-up', 'quote-follow-up'],
  ['/beheer/captcha', 'captcha', 'captcha'],
  ['/beheer/webshop/inhoud', 'webshop-content', 'webshop-content'],
  ['/beheer/webshop/levermethodes', 'webshop-delivery-rules', 'webshop-delivery-rules'],
  ['/beheer/webshop/zakelijke-kortingen', 'webshop-category-discounts', 'webshop-category-discounts'],
  ['/beheer/webshop/verzenden', 'webshop-shipping', 'webshop-shipping'],
  ['/beheer/webshop/betalen', 'webshop-payment', 'webshop-payment'],
  ['/beheer/webshop/zoekmachines', 'webshop-seo', 'webshop-seo'],
]
const beheerRoutes: RouteRecordRaw[] = beheerScreens.map(([path, name, screen]) => ({
  path,
  name,
  component: () => loadBeheerScreens().then((all) => all[screen].load()),
  meta: { ...beheerMeta, screen },
}))

const voorraadScreens: [string, string, keyof typeof screens][] = [
  ['/artikelen/overzicht', 'articles', 'articles'],
  ['/artikelen/artikel/:id', 'article', 'article'],
  ['/artikelen/indeling', 'classification', 'classification'],
  ['/artikelen/import-export', 'import-export', 'importExport'],
  ['/artikelen/samenvoegen', 'merge-articles', 'mergeArticles'],
  ['/artikelen/omzetten', 'convert-codes', 'convertCodes'],
  ['/artikelen/prijsfactor', 'price-factor', 'price-factor'],
  ['/inkoop/vracht', 'freight', 'freight'],
  ['/artikelen/voorraad', 'stock', 'stock'],
  ['/artikelen/mutaties', 'stock-movements', 'stock-movements'],
  ['/artikelen/gereserveerd', 'stock-reservations', 'stock-reservations'],
  ['/artikelen/backorders', 'backorders', 'backorders'],
  ['/artikelen/telling', 'stock-counts', 'stock-counts'],
  ['/artikelen/telling/:id', 'stock-count', 'stock-count'],
  ['/leveranciers', 'suppliers', 'suppliers'],
  ['/inkooporders', 'purchase-orders', 'purchase-orders'],
  ['/inkooporders/:id', 'purchase-order', 'purchase-order'],
  ['/zendingen', 'shipments', 'shipments'],
  ['/zendingen/:id', 'shipment', 'shipment'],
  ['/bestelvoorstel', 'purchase-proposal', 'purchase-proposal'],
]
const voorraadRoutes: RouteRecordRaw[] = voorraadScreens.map(([path, name, screen]) => ({ path, name, component: screens[screen].load, meta: voorraadMeta }))

const werkordersScreens: [string, string, keyof typeof screens][] = [
  ['/klantdossiers', 'klantdossiers', 'klantdossiers'],
  ['/klantdossiers/:key', 'klantdossier', 'klantdossier'],
  ['/werkorders', 'workorders', 'workOrders'],
  ['/werkorders/urenstaat', 'timesheet', 'timesheet'],
  ['/meldingen', 'meldingen', 'meldingen'],
  ['/werkorders/:id', 'workorder', 'workOrder'],
]
const werkordersRoutes: RouteRecordRaw[] = werkordersScreens.map(([path, name, screen]) => ({ path, name, component: screens[screen].load, meta: werkordersMeta }))

const facturenScreens: [string, string, keyof typeof screens][] = [
  ['/debiteuren', 'debtors', 'debtors'],
  ['/facturen', 'invoices', 'invoices'],
  ['/facturen/instellingen', 'invoice-settings', 'invoiceSettings'],
  ['/facturen/:id', 'invoice', 'invoice'],
  ['/beheer/koppelingen/visma/terug', 'visma-return', 'vismaReturn'],
]
const facturenRoutes: RouteRecordRaw[] = facturenScreens.map(([path, name, screen]) => ({ path, name, component: screens[screen].load, meta: facturenMeta }))

const portaalScreens: [string, string, keyof typeof screens][] = [
  ['/portaal', 'portal', 'portal'],
  ['/portaal/offertes/:id', 'portal-quote', 'portalQuote'],
]
const portaalRoutes: RouteRecordRaw[] = portaalScreens.map(([path, name, screen]) => ({ path, name, component: screens[screen].load, meta: portaalMeta }))

/** All routes of the app, apart from the router itself so the planner page can resolve paths without the guards. */
export const routes: RouteRecordRaw[] = [
  { path: '/', name: 'home', component: screens.home.load },
  { path: '/inloggen', name: 'login', component: screens.login.load, meta: { public: true } },
  { path: '/eerste-start', name: 'first-start', component: screens.firstStart.load, meta: { public: true } },
  // Address of the old app's sign-in page (bookmarks), so signing in works as before (ADR 0085).
  { path: '/login', redirect: (to) => ({ name: 'login', query: to.query }) },
  { path: '/beveiliging', name: 'security', component: screens.security.load },
  { path: '/profiel', redirect: { name: 'security' } },
  { path: '/nieuws', name: 'news', component: screens.news.load },
  { path: '/klanten', name: 'customers', component: screens.customers.load, meta: { right: 'klanten' } },
  { path: '/klanten/importeren', name: 'customer-import', component: screens.customerImport.load, meta: { right: 'klanten' } },
  { path: '/klanten/:id', name: 'customer', component: screens.customer.load, meta: { right: 'klanten' } },
  { path: '/offertes', name: 'quotes', component: screens.quotes.load, meta: { right: 'offertes' } },
  { path: '/offertes/instellingen', name: 'quote-settings', component: screens.quoteSettings.load, meta: { right: 'offertes' } },
  { path: '/offertes/:id', name: 'quote', component: screens.quote.load, meta: { right: 'offertes' } },
  { path: '/offerte', name: 'public-quote', component: screens.publicQuote.load, meta: { public: true, anyone: true } },
  // Links of the old app (ADR 0070): same token in the fragment, new page.
  { path: '/openbaar/offerte.html', redirect: (to) => ({ path: '/offerte', hash: to.hash }) },
  ...facturenRoutes,
  ...werkordersRoutes,
  { path: '/planning', name: 'planning', component: screens.planning.load, meta: { right: 'planning' } },
  { path: '/afspraak', name: 'appointment', component: screens.appointment.load, meta: { public: true, anyone: true } },
  // Links of the old app (ADR 0081): same token in the fragment, new page.
  { path: '/openbaar/afspraak.html', redirect: (to) => ({ path: '/afspraak', hash: to.hash }) },
  ...portaalRoutes,
  // Old app opens these as windows over Mijn portaal: the former pages redirect to that window.
  { path: '/portaal/werkorders/:id', name: 'portal-workorder', redirect: (to) => ({ name: 'portal', hash: `#wo=${String(to.params.id)}` }), meta: portaalMeta },
  { path: '/portaal/meldingen/nieuw', name: 'portal-melding-new', redirect: (to) => ({ name: 'portal', query: to.query, hash: '#melden' }), meta: portaalMeta },
  { path: '/portaal/meldingen/:id', name: 'portal-melding', redirect: (to) => ({ name: 'portal', hash: `#melding=${String(to.params.id)}` }), meta: portaalMeta },
  { path: '/portaal/locaties/:key', name: 'portal-location', redirect: (to) => ({ name: 'portal', hash: `#locatie=${String(to.params.key)}` }), meta: portaalMeta },
  ...beheerRoutes,
  { path: '/meldingen/:id', name: 'melding', redirect: (to) => ({ name: 'meldingen', hash: `#melding=${String(to.params.id)}` }), meta: werkordersMeta },
  { path: '/facturen/visma', name: 'visma', component: screens.visma.load, props: { view: 'status' }, meta: facturenMeta },
  { path: '/beheer/koppelingen/visma', name: 'visma-settings', component: screens.visma.load, props: { view: 'settings' }, meta: facturenMeta },
  { path: '/orderpick', name: 'orderpick', component: screens.orderpick.load, meta: { right: 'orderpick' } },
  { path: '/orderpick/ontvangen', name: 'orderpick-receive', component: screens['orderpick-receive'].load, meta: { right: 'orderpick' } },
  { path: '/orderpick/ontvangen/:id', name: 'orderpick-receive-order', component: screens['orderpick-receive-order'].load, meta: { right: 'orderpick' } },
  { path: '/orderpick/tellen', name: 'orderpick-count', component: screens['orderpick-count'].load, meta: { right: 'orderpick' } },
  { path: '/orderpick/:id', name: 'orderpick-order', component: screens['orderpick-order'].load, meta: { right: 'orderpick' } },
  { path: '/plannen', name: 'plans', component: screens.plans.load, meta: { right: 'plannen' } },
  { path: '/koppelen', name: 'connect', component: screens.connect.load },
  // Under Beheer > Koppelingen like the old app (AI-koppeling (MCP)); the old address keeps working.
  { path: '/beheer/koppelingen/ai-koppeling', name: 'ai-connector', component: screens.aiConnector.load },
  { path: '/ai-koppeling', redirect: { name: 'ai-connector' } },
  { path: '/ai-rapport/:token', name: 'ai-report', component: screens.aiReport.load },
  ...voorraadRoutes,
  { path: '/wachtwoord-instellen', name: 'set-password', component: screens.setPassword.load, meta: { public: true, anyone: true } },
]
