import type { ApiClient, AuthFailure } from '@/api/http'
import { forgetUser, refreshSession, session, SHOP_ACCOUNT_PATH } from '@/session'

import { loginAddress, pwaAccess } from './access'

/**
 * The mobile app stays open for days, so its session can end while it is on the screen (Melding: TAK-0393). The first
 * request the server refuses then forgets the user and opens the sign-in of the app, which brings the user back to the
 * same screen.
 */
export function leaveWhenSessionEnds(client: Pick<ApiClient, 'setAuthFailureHandler'>, location: Pick<Location, 'pathname' | 'search' | 'replace'> = window.location): void {
  client.setAuthFailureHandler((reason: AuthFailure) => {
    if (reason !== 'unauthenticated' && reason !== 'customer-account') {
      // Still signed in, but something about the account comes first.
      location.replace('/app/beveiliging')
      return
    }
    forgetUser()
    location.replace(reason === 'customer-account' ? SHOP_ACCOUNT_PATH : loginAddress(location.pathname + location.search))
  })
}

/**
 * Reloads the user while the app is open, for the number of aanvragen to answer. For /api/me "not signed in" is a normal
 * answer, so the handler above does not hear of it; without this the app would stay open without menu or sign-in
 * (Melding: TAK-0665). Without a connection nothing changes.
 */
export async function updateSession(location: Pick<Location, 'pathname' | 'search' | 'replace'> = window.location): Promise<void> {
  try {
    await refreshSession()
  } catch {
    return
  }
  const access = pwaAccess(session.user)
  if (access === 'login') location.replace(loginAddress(location.pathname + location.search))
  if (access === 'two-factor') location.replace('/app/beveiliging')
}
