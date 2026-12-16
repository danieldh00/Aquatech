import { createApp } from 'vue'

import '@/assets/main.css'

import PwaApp from './PwaApp.vue'
import { createPwaRouter } from './router'

/*
 * Entry of the mobile app (Melding: TAK-0036): its own page /pwa/ next to the SPA, with its own bundle, so nothing is
 * added to the main bundle of the app. The service worker only makes the app installable (no offline data).
 */
createApp(PwaApp).use(createPwaRouter()).mount('#app')

if ('serviceWorker' in navigator) {
  window.addEventListener('load', () => {
    void navigator.serviceWorker.register('/pwa/sw.js', { scope: '/pwa/' }).catch(() => undefined)
  })
}
