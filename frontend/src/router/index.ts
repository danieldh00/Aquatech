import { createRouter, createWebHistory, type RouteLocationNormalized } from 'vue-router'

import { api } from '@/api/http'
import { forgetUser, markTwoFactorMissing, primeSession } from '@/session'

import { reloadOnStaleChunk } from './chunk-reload'
import { authGuard, onAuthFailure } from './guard'
import { routes } from './routes'
import { warmScreen } from './screens-lazy'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes,
})

// Parallel start (ADR 0014): session, screen code and screen data leave together; the guard then waits for the session.
// A warmed request can be refused before the navigation it belongs to has finished; the return path is then the screen
// the user was going to, not the one being left.
let heading: RouteLocationNormalized | null = null

// Old-app links `<module>/?id=<uuid>` (mails, bookmarks) go to the item address first.
// The checker is its own small chunk: only a navigation with an `id` query needs it.
router.beforeEach((to) => (typeof to.query.id === 'string' ? import('./legacy-links').then((links) => links.legacyItemLink(to)) : true))
router.beforeEach((to, from) => {
  heading = to
  void primeSession()
  void import('@/navigation').catch(() => undefined)
  // Other filters on the open screen load nothing ahead, and a filtered list does not start with the plain first page.
  if (to.name !== from.name) warmScreen(to.name, to.meta.public === true || Object.keys(to.query).length > 0, to.meta.screen)
  return true
})
router.beforeEach(authGuard)
router.afterEach(() => {
  heading = null
})
router.onError((error, to) => {
  reloadOnStaleChunk(error, router.resolve(to).href)
})
api.setAuthFailureHandler((reason) => {
  const target = onAuthFailure(reason, heading ?? router.currentRoute.value, { forget: forgetUser, markTwoFactorMissing })
  if (target !== null) void router.replace(target)
})

export default router
