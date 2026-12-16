/**
 * Whether the page is the mobile app (Melding: TAK-0036). The orderpick screens run both on the pc (/app/orderpick)
 * and inside the app; in the app they put their actions in the bar at the bottom (within thumb reach) and refresh by
 * themselves instead of showing a Vernieuwen button. `body.pwa` is set in pwa/index.html.
 */
export function inPwa(): boolean {
  return typeof document !== 'undefined' && document.body.classList.contains('pwa')
}

/** Where a screen of the app teleports its main actions: the bar right above the tab bar. */
export const ACTION_SLOT = '#pwa-action-slot'

/** How often a list in the app refreshes itself while it is open. */
export const AUTO_REFRESH_MS = 60 * 1000
