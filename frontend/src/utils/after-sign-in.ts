import type { Router } from 'vue-router'

import { refreshSession } from '@/session'

import { safeRedirect } from './safe-redirect'

/**
 * Opens the app after a sign-in (password or Microsoft): loads the session that now exists and goes to the page the
 * person came for. Errors of /api/me are thrown, so the screen can show them instead of staying silent.
 * @param back the page asked for before the sign-in; anything outside the app is ignored
 */
export async function openAfterSignIn(router: Router, back: unknown): Promise<void> {
  const user = await refreshSession()
  const target = user?.two_factor_enabled === false ? '/beveiliging' : safeRedirect(back)
  // The planner is its own page next to the SPA (ADR 0077): a full page load, not a route.
  if (target === '/beregening' || target.startsWith('/beregening/')) {
    window.location.assign(`/app${target}`)
    return
  }
  // The mobile app lives at /pwa/, outside the SPA (Melding: TAK-0036): also a full page load.
  if (target === '/pwa' || target.startsWith('/pwa/')) {
    window.location.assign(`/pwa${target.slice('/pwa'.length)}`)
    return
  }
  await router.replace(target)
}
