import type { ApiClient, AuthFailure } from '@/api/http'
import { SHOP_ACCOUNT_PATH } from '@/router/guard'
import { forgetUser } from '@/session'

import { loginAddress } from './access'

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
