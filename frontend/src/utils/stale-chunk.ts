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
 * a second failure within a minute is left to the normal error handling.
 */
export function reloadOnStaleChunk(target: Window, router: Router): void {
  const reload = (): void => {
    const last = Number(target.sessionStorage.getItem(RELOAD_KEY) ?? '0')
    if (Date.now() - last < 60_000) return
    target.sessionStorage.setItem(RELOAD_KEY, String(Date.now()))
    target.location.reload()
  }
  target.addEventListener('vite:preloadError', (event) => {
    event.preventDefault()
    reload()
  })
  router.onError((error) => {
    if (isStaleChunkError(error)) reload()
  })
}
