/**
 * Who may open the mobile app (Melding: TAK-0036): a signed-in staff member with mandatory 2FA in order, whose role has the right
 * `mobiel.app`, while the module Mobiele app is on. For showing only: every screen behind it calls the API, which checks
 * the rights itself.
 */
export type PwaAccess = 'login' | 'two-factor' | 'module-off' | 'no-right' | 'ok'

/** The part of /api/me the decision reads (the session keeps it read-only). */
export interface PwaUser {
  readonly two_factor_missing?: boolean
  readonly rights: readonly string[]
  readonly modules?: Readonly<Record<string, boolean>>
}

/** The right a role needs for the mobile app (Beheer > Rollen). */
export const PWA_RIGHT = 'mobiel.app'

/** The module of Beheer > Modules that switches the mobile app on or off. */
export const PWA_MODULE = 'pwa'

/** What the app shows for this user: a sign-in, the 2FA set-up, a "not available" message, or the app itself. */
export function pwaAccess(user: PwaUser | null): PwaAccess {
  if (user === null) return 'login'
  if (user.two_factor_missing) return 'two-factor'
  if (user.modules?.[PWA_MODULE] === false) return 'module-off'
  if (!user.rights.includes(PWA_RIGHT)) return 'no-right'
  return 'ok'
}

/** Sign-in address of the app that brings the user back to this page of the mobile app afterwards. */
export function loginAddress(path: string): string {
  return `/app/inloggen?terug=${encodeURIComponent(path)}`
}
