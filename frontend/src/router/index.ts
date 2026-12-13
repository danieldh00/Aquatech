import { createRouter, createWebHistory, type RouteLocationNormalized } from 'vue-router'

import { api } from '@/api/http'
import { forgetUser, markTwoFactorMissing, primeSession } from '@/session'

import { authGuard, onAuthFailure } from './guard'
import { screens, warmScreen } from './screens'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    { path: '/', name: 'home', component: screens.home.load },
    { path: '/inloggen', name: 'login', component: screens.login.load, meta: { public: true } },
    // Address of the old app's sign-in page (bookmarks), so signing in works as before (ADR 0085).
    { path: '/login', redirect: (to) => ({ name: 'login', query: to.query }) },
    { path: '/beveiliging', name: 'security', component: screens.security.load },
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
    { path: '/debiteuren', name: 'debtors', component: screens.debtors.load, meta: { right: 'facturen' } },
    { path: '/klantdossiers', name: 'klantdossiers', component: screens.klantdossiers.load, meta: { right: 'werkorders' } },
    { path: '/klantdossiers/:key', name: 'klantdossier', component: screens.klantdossier.load, meta: { right: 'werkorders' } },
    { path: '/werkorders', name: 'workorders', component: screens.workOrders.load, meta: { right: 'werkorders' } },
    { path: '/werkorders/urenstaat', name: 'timesheet', component: screens.timesheet.load, meta: { right: 'werkorders' } },
    { path: '/planning', name: 'planning', component: screens.planning.load, meta: { right: 'planning' } },
    { path: '/afspraak', name: 'appointment', component: screens.appointment.load, meta: { public: true, anyone: true } },
    // Links of the old app (ADR 0081): same token in the fragment, new page.
    { path: '/openbaar/afspraak.html', redirect: (to) => ({ path: '/afspraak', hash: to.hash }) },
    { path: '/portaal', name: 'portal', component: screens.portal.load, meta: { right: 'portaal' } },
    // Old app opens these as windows over Mijn portaal: the former pages redirect to that window.
    { path: '/portaal/werkorders/:id', name: 'portal-workorder', redirect: (to) => ({ name: 'portal', hash: `#wo=${String(to.params.id)}` }), meta: { right: 'portaal' } },
    { path: '/portaal/offertes/:id', name: 'portal-quote', component: screens.portalQuote.load, meta: { right: 'portaal' } },
    { path: '/portaal/meldingen/nieuw', name: 'portal-melding-new', redirect: (to) => ({ name: 'portal', query: to.query, hash: '#melden' }), meta: { right: 'portaal' } },
    { path: '/portaal/meldingen/:id', name: 'portal-melding', redirect: (to) => ({ name: 'portal', hash: `#melding=${String(to.params.id)}` }), meta: { right: 'portaal' } },
    { path: '/portaal/locaties/:key', name: 'portal-location', redirect: (to) => ({ name: 'portal', hash: `#locatie=${String(to.params.key)}` }), meta: { right: 'portaal' } },
    { path: '/meldingen', name: 'meldingen', component: screens.meldingen.load, meta: { right: 'werkorders' } },
    { path: '/meldingen/seizoensherinneringen', name: 'season-reminders', component: screens.seasonReminders.load, meta: { right: 'beheer' } },
    { path: '/meldingen/:id', name: 'melding', redirect: (to) => ({ name: 'meldingen', hash: `#melding=${String(to.params.id)}` }), meta: { right: 'werkorders' } },
    { path: '/werkorders/:id', name: 'workorder', component: screens.workOrder.load, meta: { right: 'werkorders' } },
    { path: '/facturen', name: 'invoices', component: screens.invoices.load, meta: { right: 'facturen' } },
    { path: '/facturen/instellingen', name: 'invoice-settings', component: screens.invoiceSettings.load, meta: { right: 'facturen' } },
    { path: '/facturen/:id', name: 'invoice', component: screens.invoice.load, meta: { right: 'facturen' } },
    { path: '/beheer/koppelingen/visma', name: 'visma', component: screens.visma.load, meta: { right: 'facturen' } },
    { path: '/beheer/koppelingen/visma/terug', name: 'visma-return', component: screens.vismaReturn.load, meta: { right: 'facturen' } },
    { path: '/bestellingen', name: 'orders', component: screens.orders.load, meta: { right: 'beheer' } },
    { path: '/bestellingen/:id', name: 'order', component: screens.order.load, meta: { right: 'beheer' } },
    { path: '/retouren', name: 'returns', component: screens.returns.load, meta: { right: 'beheer' } },
    { path: '/retouren/:id', name: 'return', component: screens.return.load, meta: { right: 'beheer' } },
    { path: '/orderpick', name: 'orderpick', component: screens.orderpick.load, meta: { right: 'orderpick' } },
    { path: '/orderpick/:id', name: 'orderpick-order', component: screens['orderpick-order'].load, meta: { right: 'orderpick' } },
    { path: '/plannen', name: 'plans', component: screens.plans.load, meta: { right: 'plannen' } },
    { path: '/beheer/sproeiers', name: 'sprinklers', component: screens.sprinklers.load, meta: { right: 'beheer' } },
    { path: '/beheer/koppelingen/dpd', name: 'dpd', component: screens.dpd.load, meta: { right: 'beheer' } },
    { path: '/beheer/koppelingen/google-drive', name: 'google-drive', component: screens.googleDrive.load, meta: { right: 'beheer' } },
    { path: '/beheer/koppelingen/google-drive/terug', name: 'google-drive-return', component: screens.googleDriveReturn.load, meta: { right: 'beheer' } },
    { path: '/beheer/systeem/back-ups', name: 'backups', component: screens.backups.load, meta: { right: 'beheer' } },
    { path: '/beheer/systeem/ai-kosten', name: 'ai-usage', component: screens['ai-usage'].load, meta: { right: 'beheer' } },
    { path: '/beheer/beveiliging/auditlog', name: 'audit', component: screens.audit.load, meta: { right: 'beheer' } },
    { path: '/beheer/systeem/bewaking', name: 'monitoring', component: screens.monitoring.load, meta: { right: 'beheer' } },
    { path: '/beheer/systeem/overname', name: 'takeover', component: screens.takeover.load, meta: { right: 'beheer' } },
    { path: '/beheer/gebruikers', name: 'users', component: screens.users.load, meta: { right: 'beheer' } },
    { path: '/beheer/rollen', name: 'roles', component: screens.roles.load, meta: { right: 'beheer' } },
    { path: '/beheer/instellingen', name: 'settings', component: screens.settings.load, meta: { right: 'beheer' } },
    { path: '/beheer/modules', name: 'modules', component: screens.modules.load, meta: { right: 'beheer' } },
    { path: '/beheer/kpis', name: 'kpis', component: screens.kpis.load, meta: { right: 'beheer' } },
    { path: '/beheer/kleuren', name: 'theme', component: screens.theme.load, meta: { right: 'beheer' } },
    { path: '/beheer/mailopmaak', name: 'mail-layout', component: screens['mail-layout'].load, meta: { right: 'beheer' } },
    { path: '/beheer/documentopmaak', name: 'document-layout', component: screens['document-layout'].load, meta: { right: 'beheer' } },
    { path: '/beheer/etiketten', name: 'label-templates', component: screens['label-templates'].load, meta: { right: 'beheer' } },
    { path: '/beheer/captcha', name: 'captcha', component: screens.captcha.load, meta: { right: 'beheer' } },
    { path: '/beheer/webshop/levermethodes', name: 'webshop-delivery-rules', component: screens['webshop-delivery-rules'].load, meta: { right: 'beheer' } },
    { path: '/beheer/webshop/zakelijke-kortingen', name: 'webshop-category-discounts', component: screens['webshop-category-discounts'].load, meta: { right: 'beheer' } },
    { path: '/beheer/webshop/verzenden', name: 'webshop-shipping', component: screens['webshop-shipping'].load, meta: { right: 'beheer' } },
    { path: '/beheer/webshop/zoekmachines', name: 'webshop-seo', component: screens['webshop-seo'].load, meta: { right: 'beheer' } },
    { path: '/koppelen', name: 'connect', component: screens.connect.load },
    { path: '/ai-koppeling', name: 'ai-connector', component: screens.aiConnector.load },
    { path: '/ai-rapport/:token', name: 'ai-report', component: screens.aiReport.load },
    { path: '/artikelen/overzicht', name: 'articles', component: screens.articles.load, meta: { right: 'voorraad' } },
    { path: '/artikelen/artikel/:id', name: 'article', component: screens.article.load, meta: { right: 'voorraad' } },
    { path: '/artikelen/indeling', name: 'classification', component: screens.classification.load, meta: { right: 'voorraad' } },
    { path: '/artikelen/import-export', name: 'import-export', component: screens.importExport.load, meta: { right: 'voorraad' } },
    { path: '/artikelen/prijsfactor', name: 'price-factor', component: screens['price-factor'].load, meta: { right: 'voorraad' } },
    { path: '/inkoop/vracht', name: 'freight', component: screens.freight.load, meta: { right: 'voorraad' } },
    { path: '/artikelen/voorraad', name: 'stock', component: screens.stock.load, meta: { right: 'voorraad' } },
    { path: '/artikelen/mutaties', name: 'stock-movements', component: screens['stock-movements'].load, meta: { right: 'voorraad' } },
    { path: '/artikelen/gereserveerd', name: 'stock-reservations', component: screens['stock-reservations'].load, meta: { right: 'voorraad' } },
    { path: '/artikelen/backorders', name: 'backorders', component: screens.backorders.load, meta: { right: 'voorraad' } },
    { path: '/artikelen/telling', name: 'stock-counts', component: screens['stock-counts'].load, meta: { right: 'voorraad' } },
    { path: '/artikelen/telling/:id', name: 'stock-count', component: screens['stock-count'].load, meta: { right: 'voorraad' } },
    { path: '/leveranciers', name: 'suppliers', component: screens.suppliers.load, meta: { right: 'voorraad' } },
    { path: '/inkooporders', name: 'purchase-orders', component: screens['purchase-orders'].load, meta: { right: 'voorraad' } },
    { path: '/inkooporders/:id', name: 'purchase-order', component: screens['purchase-order'].load, meta: { right: 'voorraad' } },
    { path: '/bestelvoorstel', name: 'purchase-proposal', component: screens['purchase-proposal'].load, meta: { right: 'voorraad' } },
    { path: '/wachtwoord-instellen', name: 'set-password', component: screens.setPassword.load, meta: { public: true, anyone: true } },
  ],
})

// Parallel start (ADR 0014): session, screen code and screen data leave together; the guard then waits for the session.
// A warmed request can be refused before the navigation it belongs to has finished; the return path is then the screen
// the user was going to, not the one being left.
let heading: RouteLocationNormalized | null = null

router.beforeEach((to) => {
  heading = to
  void primeSession()
  warmScreen(to.name, to.meta.public === true)
  return true
})
router.beforeEach(authGuard)
router.afterEach(() => {
  heading = null
})
api.setAuthFailureHandler((reason) => {
  const target = onAuthFailure(reason, heading ?? router.currentRoute.value, { forget: forgetUser, markTwoFactorMissing })
  if (target !== null) void router.replace(target)
})

export default router
