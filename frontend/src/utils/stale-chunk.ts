import type { Router } from 'vue-router'

/** Session key that remembers the reload for one stale file, so a file that is really gone never loops. */
const RELOAD_KEY = 'aquatech-stale-chunk-reload'

/** True for the errors a browser gives when a lazy-loaded file of an older release no longer exists. */
export function isStaleChunkError(error: unknown): boolean {
  const message = error instanceof Error ? error.message : String(error)
  return /Failed to fetch dynamically imported module|error loading dynamically imported module|Importing a module script failed|Unable to preload CSS/i.test(message)
}

/**
 * After a release the files of the old build are gone: a tab that stayed open asks for a chunk that no longer exists and
 * shows a blank page until Ctrl+F5 (TAK-0138). This reloads once so the browser takes the new index.html (served no-cache);
 * a second failure within a minute is left to the normal error handling. `mayReload` can refuse the reload, for example
 * because typed input would be lost.
 */
export function reloadOnStaleChunk(target: Window, router: Router, mayReload: () => boolean = () => true): void {
  /** Reloads unless it already did a moment ago; false when the guard blocked it. */
  const reload = (): boolean => {
    if (!mayReload()) return false
    try {
      const last = Number(target.sessionStorage.getItem(RELOAD_KEY) ?? '0')
      if (Date.now() - last < 60_000) return false
      target.sessionStorage.setItem(RELOAD_KEY, String(Date.now()))
    } catch {
      // Storage is blocked (private mode): reload anyway; a real missing file is left to the browser.
    }
    target.location.reload()
    return true
  }
  target.addEventListener('vite:preloadError', (event) => {
    // Only a handled error is silenced; a repeat inside the minute stays visible.
    if (reload()) event.preventDefault()
  })
  router.onError((error) => {
    if (isStaleChunkError(error)) reload()
  })
}
