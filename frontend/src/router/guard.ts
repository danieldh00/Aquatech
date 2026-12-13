import type { RouteLocationNormalizedLoaded, RouteLocationNormalized, RouteLocationRaw } from 'vue-router'

import type { AuthFailure } from '@/api/http'

import { can, primeSession, session } from '@/session'

/**
 * Navigation guard (ADR 0013):
 * - routes are private unless `meta.public`; guests go to the sign-in page with a return path;
 * - a signed-in user without confirmed 2FA can only reach the security page (2FA is mandatory);
 * - a signed-in user who opens the sign-in page goes home;
 * - `meta.anyone` is reachable with and without a session (the set-password link from a mail);
 * - `meta.right` needs that right; without it the user goes home before anything of the screen renders.
 * The backend enforces the same rules; this guard only keeps the UI consistent.
 */
export async function authGuard(to: RouteLocationNormalized): Promise<true | RouteLocationRaw> {
  if (!session.loaded) {
    try {
      await primeSession()
    } catch {
      // API unreachable: show the requested page; its own API calls will report the error.
      return true
    }
  }
  const user = session.user
  if (to.meta.anyone === true) {
    return true
  }
  if (user === null) {
    return to.meta.public === true ? true : { name: 'login', query: { terug: to.fullPath } }
  }
  if (to.meta.public === true) {
    return { name: 'home' }
  }
  if (!user.two_factor_enabled && to.name !== 'security') {
    return { name: 'security' }
  }
  if (to.meta.right !== undefined && !can(to.meta.right)) {
    return { name: 'home' }
  }
  return startPageOf(to, user.start_page ?? '')
}

const START_DONE = 'aquatech_start_page_done'

/** The first visit of the overview in a tab goes to the start page of Mijn profiel, once per tab (like the old app). */
function startPageOf(to: RouteLocationNormalized, startPage: string): true | RouteLocationRaw {
  if (to.name !== 'home' || startPage === '' || !/^[a-z0-9-]{1,40}$/.test(startPage)) return true
  try {
    if (sessionStorage.getItem(START_DONE) !== null) return true
    sessionStorage.setItem(START_DONE, '1')
  } catch {
    return true
  }
  return { path: `/${startPage}` }
}

/**
 * Where to go when the API refuses a request mid-session (expired session, 2FA required).
 * Keeps the UI consistent with the server. Returns null when the current page is already right.
 */
export function onAuthFailure(
  reason: AuthFailure,
  current: Pick<RouteLocationNormalizedLoaded, 'name' | 'fullPath'>,
  session: { forget: () => void; markTwoFactorMissing: () => void },
): RouteLocationRaw | null {
  if (reason === 'two-factor-required') {
    session.markTwoFactorMissing()
    return current.name === 'security' ? null : { name: 'security' }
  }
  session.forget()
  // Several parallel requests can fail; once on the login page, keep the first return path.
  return current.name === 'login' ? null : { name: 'login', query: { terug: current.fullPath } }
}

declare module 'vue-router' {
  interface RouteMeta {
    /** Reachable without signing in. */
    public?: boolean
    /** Reachable with and without a session; also no 2FA redirect. Use together with `public` (no data warm-up). */
    anyone?: boolean
    /** Right the user's role needs for this screen (ADR 0020). */
    right?: string
  }
}
