/**
 * When the mobile app shows how to put it on the home screen (Melding: TAK-0036): on the first open in the browser,
 * until the user taps "Begrepen". Opened from the home screen (standalone) it never shows. Which steps depend on the
 * phone: iPhone/iPad (Safari's Delen menu) or the rest (Chrome's menu, or the install button the browser offers).
 */
export const INSTALL_TIP_KEY = 'aquatech_pwa_install_tip_seen'

export type InstallPlatform = 'ios' | 'other'

/** True when the app already runs from the home screen. */
export function runsAsApp(win: Pick<Window, 'matchMedia' | 'navigator'>): boolean {
  const iosStandalone = (win.navigator as Navigator & { standalone?: boolean }).standalone === true
  return iosStandalone || (typeof win.matchMedia === 'function' && win.matchMedia('(display-mode: standalone)').matches)
}

/** iPhone and iPad (iPadOS reports itself as a Mac with touch). */
export function platformOf(userAgent: string, maxTouchPoints: number): InstallPlatform {
  if (/iPhone|iPad|iPod/.test(userAgent)) return 'ios'
  if (/Macintosh/.test(userAgent) && maxTouchPoints > 1) return 'ios'
  return 'other'
}

/** Whether the tip shows: not yet seen and not already on the home screen. */
export function showInstallTip(win: Pick<Window, 'matchMedia' | 'navigator' | 'localStorage'>): boolean {
  if (runsAsApp(win)) return false
  try {
    return win.localStorage.getItem(INSTALL_TIP_KEY) === null
  } catch {
    return true
  }
}

/** Remembers that the user has seen the tip. */
export function markInstallTipSeen(storage: Storage): void {
  try {
    storage.setItem(INSTALL_TIP_KEY, new Date().toISOString())
  } catch {
    // Private mode without storage: the tip shows again next time, nothing breaks.
  }
}
