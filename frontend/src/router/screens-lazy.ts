import { api } from '@/api/http'

import type { Screen, ScreenName } from './screens'

/**
 * The part of the screen table that lives in the main bundle. The table itself (`screens.ts`: a long list of lazy
 * imports with the preload map of Vite) is a chunk of its own, so it stays out of the main bundle; it loads next to
 * the session check. The first data of the main screens starts from here, so it is not delayed by that chunk.
 */

/** GET paths of the first data of a screen, keyed by route name; fetched at once when a signed-in user navigates. */
export const earlyData: Readonly<Record<string, readonly string[]>> = {
  home: ['/api/status'],
  portal: ['/api/portal', '/api/portal/invoices', '/api/portal/requests'],
  meldingen: ['/api/service-requests?open=1'],
  visma: ['/api/visma'],
  news: ['/api/news'],
  plans: ['/api/plans?all=1'],
}

/** The table of the screens; its chunk loads when the first navigation starts. */
export function loadScreens(): Promise<Record<ScreenName, Screen>> {
  return import('./screens').then((module) => module.screens)
}

/** The table of the Beheer screens; its chunk loads when the first Beheer screen is opened. */
export function loadBeheerScreens(): Promise<(typeof import('./screens-beheer'))['beheerScreens']> {
  return import('./screens-beheer').then((area) => area.beheerScreens)
}

/**
 * Starts loading a screen's data and code the moment a navigation starts (ADR 0014). The data of the main screens
 * leaves from here at once; the code and the other warm-ups follow when the screen table has loaded.
 * @param name route name
 * @param isPublic whether the route is public (no data is loaded for those)
 * @param beheerKey key of a Beheer screen (route meta `screen`)
 */
export function warmScreen(name: unknown, isPublic: boolean, beheerKey?: string): void {
  if (!isPublic && typeof name === 'string' && Object.prototype.hasOwnProperty.call(earlyData, name)) {
    for (const path of earlyData[name] ?? []) api.prefetch(path)
  }
  void import('./screens').then((module) => { module.warmScreenCode(name, isPublic, beheerKey) }).catch(() => undefined)
}
