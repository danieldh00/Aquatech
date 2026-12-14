import { createRouter, createWebHistory, type RouteLocationNormalized } from 'vue-router'

import { api } from '@/api/http'
import { forgetUser, markTwoFactorMissing, primeSession } from '@/session'

import { reloadOnStaleChunk } from './chunk-reload'
import { authGuard, onAuthFailure } from './guard'
import { legacyItemLink } from './legacy-links'
import { routes } from './routes'
import { warmScreen } from './screens'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes,
})

// Parallel start (ADR 0014): session, screen code and screen data leave together; the guard then waits for the session.
// A warmed request can be refused before the navigation it belongs to has finished; the return path is then the screen
// the user was going to, not the one being left.
let heading: RouteLocationNormalized | null = null

// Old-app links `<module>/?id=<uuid>` (mails, bookmarks) go to the item address first.
router.beforeEach(legacyItemLink)
router.beforeEach((to) => {
  heading = to
  void primeSession()
  warmScreen(to.name, to.meta.public === true, to.meta.screen)
  return true
})
router.beforeEach(authGuard)
router.afterEach(() => {
  heading = null
})
router.onError((error, to) => {
  reloadOnStaleChunk(error, router.resolve(to).href)
})
window.addEventListener('vite:preloadError', (event) => {
  event.preventDefault()
  reloadOnStaleChunk(new Error('Unable to preload'), window.location.href)
})
api.setAuthFailureHandler((reason) => {
  const target = onAuthFailure(reason, heading ?? router.currentRoute.value, { forget: forgetUser, markTwoFactorMissing })
  if (target !== null) void router.replace(target)
})

export default router
