import { createRouter, createWebHistory } from 'vue-router'

/**
 * Screens of the mobile app (Melding: TAK-0036) under /pwa/. Each screen is lazy, so opening the app loads only the
 * start screen. Everything else of the backoffice opens the app's own screens through the ☰ menu.
 */
export const pwaRoutes = [
  { path: '/', name: 'pwa-start', component: () => import('./views/PwaStartView.vue') },
  { path: '/inkooporders', name: 'pwa-orders', component: () => import('./views/PwaOrdersView.vue') },
  { path: '/inkooporders/:id', name: 'pwa-order', component: () => import('./views/PwaOrderView.vue'), props: true },
  { path: '/:rest(.*)*', redirect: { name: 'pwa-start' } },
]

export function createPwaRouter() {
  return createRouter({ history: createWebHistory('/pwa/'), routes: pwaRoutes })
}
