import type { RouteLocationNormalizedLoaded, RouteLocationNormalized, RouteLocationRaw } from 'vue-router'

import type { AuthFailure } from '@/api/http'

import { can, moduleOn, primeSession, session } from '@/session'

/**
 * Navigation guard (ADR 0013):
 * - routes are private unless `meta.public`; guests go to the sign-in page with a return path;
 * - a signed-in user without confirmed 2FA can only reach the security page (2FA is mandatory);
 * - a signed-in user who opens the sign-in page goes home;
 * - `meta.anyone` is reachable with and without a session (the set-password link from a mail);
 * - `meta.right` needs that right; without it the user goes home before anything of the screen renders;
 * - a screen of a module that is switched off (Beheer > Modules, read from the sidebar) also goes home.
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
  const name = typeof to.name === 'string' ? to.name : null
  // The menu table is its own chunk (not in the main bundle); it loads in parallel with the session (router/index.ts).
  let screenModule = (await import('@/navigation')).moduleOfRoute(name, to.path)
  if (screenModule === null && name !== null) {
    screenModule = (await import('@/beheer-modules')).moduleOfBeheerScreen(name)
  }
  if (screenModule !== null && !moduleOn(screenModule)) {
    return { name: 'home' }
  }
  return true
}

/** The webshop account page: where a customer account goes, because the app refuses it (TAK-0170). */
export const SHOP_ACCOUNT_PATH = '/account/'

/**
 * Where to go when the API refuses a request mid-session (expired session, 2FA or a new password required, customer account).
 * Keeps the UI consistent with the server. Returns null when the current page is already right; for a customer account
 * it leaves the app for the webshop account page and returns null.
 */
export function onAuthFailure(
  reason: AuthFailure,
  current: Pick<RouteLocationNormalizedLoaded, 'name' | 'fullPath'>,
  session: { forget: () => void; markTwoFactorMissing: () => void; leave?: (path: string) => void },
): RouteLocationRaw | null {
  if (reason === 'customer-account') {
    session.forget()
    const leave = session.leave ?? ((path: string) => {
      window.location.replace(path)
    })
    leave(SHOP_ACCOUNT_PATH)
    return null
  }
  if (reason === 'two-factor-required') {
    session.markTwoFactorMissing()
    return current.name === 'security' ? null : { name: 'security' }
  }
  // The profile screen says what to do and offers the password form.
  if (reason === 'password-change-required') return current.name === 'security' ? null : { name: 'security' }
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
    /** Key of a Beheer screen; its code is in the lazy Beheer chunk (screens-beheer.ts). */
    screen?: string
  }
}
