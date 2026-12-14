/**
 * After a new release the screen files have new names. A tab that was open before keeps asking for the old names,
 * the import fails and the click on a link does nothing. One reload of the target address fetches the new files.
 */

const RELOAD_KEY = 'aquatech-chunk-reload'
/** A second failure within this time is a real outage, not a stale tab: no reload loop. */
const RELOAD_WINDOW_MS = 30_000

/** True for the errors browsers give when a lazy-loaded file is gone or could not be fetched. */
export function isStaleChunkError(error: unknown): boolean {
  const message = error instanceof Error ? error.message : String(error)
  return /dynamically imported module|Importing a module script failed|error loading dynamically|Unable to preload/i.test(message)
}

/**
 * Reload the page at `href` once for a stale-chunk error.
 * @param error the navigation error
 * @param href the address the user was going to
 * @param now clock in ms (injected for tests)
 * @param reload performs the reload (injected for tests)
 * @returns true when a reload was started
 */
export function reloadOnStaleChunk(error: unknown, href: string, now: number = Date.now(), reload: (href: string) => void = (target) => {
    window.location.assign(target)
  }): boolean {
  if (!isStaleChunkError(error)) return false
  const last = Number(sessionStorage.getItem(RELOAD_KEY) ?? '0')
  if (now - last < RELOAD_WINDOW_MS) return false
  sessionStorage.setItem(RELOAD_KEY, String(now))
  reload(href)
  return true
}
