import { createRouter, createWebHistory } from 'vue-router'

/**
 * Screens of the mobile app (Melding: TAK-0036) under /pwa/. Each screen is lazy, so opening the app loads only the
 * start screen. The app has only these screens; nothing opens the pc screens of /app/.
 */
const warehouse = () => import('./views/PwaWarehouseView.vue')

export const pwaRoutes = [
  { path: '/', name: 'pwa-start', component: () => import('./views/PwaStartView.vue') },
  { path: '/planning', name: 'pwa-planning', component: () => import('./views/PwaPlanningView.vue') },
  { path: '/werkbonnen', name: 'pwa-workorders', component: () => import('./views/PwaWorkOrdersView.vue') },
  { path: '/werkbonnen/:id', name: 'pwa-workorder', component: () => import('./views/PwaWorkOrderView.vue'), props: true },
  { path: '/klanten', name: 'pwa-customers', component: () => import('./views/PwaCustomersView.vue') },
  { path: '/klanten/:id', name: 'pwa-customer', component: () => import('./views/PwaCustomerView.vue'), props: true },
  { path: '/klanten/:id/notitie', name: 'pwa-customer-note', component: () => import('./views/PwaCustomerNoteView.vue'), props: true },
  // A push notification about an aanvraag opens it here (InquiryPush.php).
  { path: '/aanvragen', name: 'pwa-inquiries', component: () => import('./views/PwaInquiriesView.vue') },
  { path: '/aanvragen/:id', name: 'pwa-inquiry', component: () => import('./views/PwaInquiryView.vue'), props: true },
  { path: '/websitecijfers', name: 'pwa-site-figures', component: () => import('./views/PwaSiteFiguresView.vue') },
  { path: '/voorraad', name: 'pwa-stock', component: () => import('./views/PwaStockView.vue') },
  { path: '/offerte', name: 'pwa-quote', component: () => import('./views/PwaQuoteView.vue') },
  { path: '/notities', name: 'pwa-notes', component: () => import('./views/PwaNotesView.vue') },
  { path: '/facturen', name: 'pwa-invoices', component: () => import('./views/PwaInvoicesView.vue') },
  { path: '/facturen/:id', name: 'pwa-invoice', component: () => import('./views/PwaInvoiceView.vue'), props: true },
  { path: '/inkooporders', name: 'pwa-orders', component: () => import('./views/PwaOrdersView.vue') },
  // Also the share target of the installed app: Android "Delen" from WhatsApp opens /pwa/gesprek?text=….
  { path: '/gesprek', name: 'pwa-conversation', component: () => import('./views/PwaConversationView.vue') },
  { path: '/inkooporders/:id', name: 'pwa-order', component: () => import('./views/PwaOrderView.vue'), props: true },
  { path: '/artikelen/:id', name: 'pwa-article', component: () => import('./views/PwaArticleView.vue'), props: true },
  // Push notifications on this phone and the choices of the user (Melding: TAK-0146), from the account popup.
  { path: '/meldingen', name: 'pwa-push', component: () => import('./views/PwaPushView.vue') },
  // Magazijn reuses the screens of the orderpick app; they link by the names of the app's own routes, so those names
  // live here too.
  { path: '/picken', name: 'orderpick', component: warehouse, props: { screen: 'pick' } },
  { path: '/picken/:id', name: 'orderpick-order', component: warehouse, props: { screen: 'pick-order' } },
  { path: '/ontvangst', name: 'orderpick-receive', component: warehouse, props: { screen: 'receive' } },
  { path: '/ontvangst/:id', name: 'orderpick-receive-order', component: warehouse, props: { screen: 'receive-order' } },
  { path: '/tellen', name: 'orderpick-count', component: warehouse, props: { screen: 'count' } },
  { path: '/:rest(.*)*', redirect: { name: 'pwa-start' } },
]

export function createPwaRouter() {
  const router = createRouter({ history: createWebHistory('/pwa/'),
    routes: pwaRoutes,
    // Every screen opens at the top, like in an app (the page used to keep the scroll of the previous screen).
    // eslint-disable-next-line @typescript-eslint/no-deprecated -- the experimental replacement is not stable yet
    scrollBehavior: (_to, _from, saved) => saved ?? { top: 0 },
  })
  // The screen scrolls inside `.app-main` (the page itself never moves), so it is that scroller that goes back to the top.
  router.afterEach(() => {
    document.querySelector('.app-main')?.scrollTo({ top: 0 })
  })
  return router
}
