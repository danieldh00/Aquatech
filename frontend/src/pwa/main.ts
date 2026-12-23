import { createApp } from 'vue'

import { api } from '@/api/http'
import '@/assets/main.css'
import { reloadOnStaleChunk } from '@/utils/stale-chunk'

import { releaseReload } from './app-update'
import PwaApp from './PwaApp.vue'
import { createPwaRouter } from './router'
import { leaveWhenSessionEnds } from './session-end'

/*
 * Entry of the mobile app (Melding: TAK-0036): its own page /pwa/ next to the SPA, with its own bundle, so nothing is
 * added to the main bundle of the app. The service worker only makes the app installable (no offline data).
 */
const router = createPwaRouter()
leaveWhenSessionEnds(api)
// The files of an older release are gone: a tap on a screen that was not opened before loads the app again.
reloadOnStaleChunk(window, router, () => releaseReload.allowed())
createApp(PwaApp).use(router).mount('#app')

// Pinch-zoom is off like in a native app (Melding: TAK-0150): iOS ignores the viewport limits, so the pinch gesture itself is stopped.
for (const gesture of ['gesturestart', 'gesturechange', 'gestureend']) {
  document.addEventListener(gesture, (event) => { event.preventDefault() })
}

if ('serviceWorker' in navigator) {
  window.addEventListener('load', () => {
    void navigator.serviceWorker.register('/pwa/sw.js', { scope: '/pwa/' }).catch(() => undefined)
  })
}
