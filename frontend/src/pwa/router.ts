import { createRouter, createWebHistory } from 'vue-router'

/** The start screen, also the placeholder of the routes that leave for the app itself. */
const PwaStartView = () => import('./views/PwaStartView.vue')

/** Leaves the mobile app for a screen of the app itself (a full page load); the navigation inside stops. */
function toApp(address: string): false {
  window.location.assign(address)
  return false
}

/**
 * Screens of the mobile app (Melding: TAK-0036) under /pwa/. Each screen is lazy, so opening the app loads only the
 * start screen. Everything else of the backoffice opens the app's own screens through the ☰ menu.
 */
export const pwaRoutes = [
  { path: '/', name: 'pwa-start', component: PwaStartView },
  { path: '/inkooporders', name: 'pwa-orders', component: () => import('./views/PwaOrdersView.vue') },
  // Also the share target of the installed app: Android "Delen" from WhatsApp opens /pwa/gesprek?text=….
  { path: '/gesprek', name: 'pwa-conversation', component: () => import('./views/PwaConversationView.vue') },
  { path: '/inkooporders/:id', name: 'pwa-order', component: () => import('./views/PwaOrderView.vue'), props: true },
  { path: '/artikelen/:id', name: 'pwa-article', component: () => import('./views/PwaArticleView.vue'), props: true },
  // Ontvangst reuses the receipt screens of the orderpick app; they link by the names of the app's own routes, so
  // those names live here too. Picken and Tellen stay in the app itself (a full page load to /app/).
  { path: '/ontvangst', name: 'orderpick-receive', component: () => import('./views/PwaReceiveView.vue'), props: { screen: 'list' } },
  { path: '/ontvangst/:id', name: 'orderpick-receive-order', component: () => import('./views/PwaReceiveView.vue'), props: { screen: 'order' } },
  { path: '/picken', name: 'orderpick', component: PwaStartView, beforeEnter: () => toApp('/app/orderpick') },
  { path: '/tellen', name: 'orderpick-count', component: PwaStartView, beforeEnter: () => toApp('/app/orderpick/tellen') },
  { path: '/:rest(.*)*', redirect: { name: 'pwa-start' } },
]

export function createPwaRouter() {
  return createRouter({ history: createWebHistory('/pwa/'), routes: pwaRoutes })
}
