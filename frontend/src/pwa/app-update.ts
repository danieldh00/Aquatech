import { fetchRelease } from '@/api/status'

/*
 * New release in the mobile app (Melding: TAK-0036). A phone keeps an installed app open in the background, so it
 * keeps running the code it opened with. The app remembers the release it started with and asks the server again
 * when it comes back to the foreground and every few minutes. Like a native app it then updates itself without asking:
 * at once when it comes back to the foreground, otherwise at the next screen change; only unsaved input holds it back.
 */

/** When the new release was noticed: on return to the foreground, or by the timer while the app was in use. */
export type UpdateMoment = 'resume' | 'timer'

/** How often the app checks while it stays in the foreground. */
export const UPDATE_CHECK_MS = 10 * 60 * 1000

/** What the watcher needs from the page, so the tests can give their own. */
export interface UpdateWatchTarget {
  document: Pick<Document, 'visibilityState' | 'addEventListener' | 'removeEventListener'>
  setInterval: (handler: () => void, timeout: number) => number
  clearInterval: (id: number) => void
}

/**
 * Starts watching for a new release.
 *
 * @param target the page (document, timers)
 * @param release reads the release the server runs now; null when it cannot be read (no connection)
 * @param onUpdate called once when the server runs another release than the one the app started with, with the moment
 * @returns a function that stops watching
 */
export function watchForUpdate(
  target: UpdateWatchTarget,
  release: () => Promise<string | null>,
  onUpdate: (moment: UpdateMoment) => void,
): () => void {
  let started: string | null = null
  const state = { done: false }

  /** Asks the server for its release and compares it with the first answer. */
  async function check(moment: UpdateMoment): Promise<void> {
    if (state.done) return
    const current = await release()
    if (current === null || isDone()) return
    if (started === null) {
      started = current
      return
    }
    if (current !== started) {
      state.done = true
      onUpdate(moment)
    }
  }

  /** Whether watching has ended, read fresh after an await. */
  function isDone(): boolean {
    return state.done
  }

  /** Checks again when the app comes back to the foreground. */
  function onVisible(): void {
    if (target.document.visibilityState === 'visible') void check('resume')
  }

  void check('timer')
  target.document.addEventListener('visibilitychange', onVisible)
  const timer = target.setInterval(() => { void check('timer') }, UPDATE_CHECK_MS)

  return () => {
    state.done = true
    target.document.removeEventListener('visibilitychange', onVisible)
    target.clearInterval(timer)
  }
}

/** Message of the service worker (public/pwa/sw.js): the app opened from an older copy of a page than the one now live. */
export const NEW_BUILD_MESSAGE = 'aquatech-pwa-new-build'

/**
 * Listens to the service worker: when the app opened from its last copy and a new release is live, it says so.
 *
 * @param container the page's service worker container (absent in a browser without service workers)
 * @param onUpdate called once with 'resume': like a return to the foreground, the new release loads at once
 * @returns a function that stops listening
 */
export function watchServiceWorker(
  container: Pick<ServiceWorkerContainer, 'addEventListener' | 'removeEventListener'> | undefined,
  onUpdate: (moment: UpdateMoment) => void,
): () => void {
  if (container === undefined) return () => undefined
  let done = false
  const onMessage = (event: MessageEvent<unknown>): void => {
    const data = event.data
    if (done || typeof data !== 'object' || data === null || (data as { type?: unknown }).type !== NEW_BUILD_MESSAGE) return
    done = true
    onUpdate('resume')
  }
  container.addEventListener('message', onMessage)
  return () => { container.removeEventListener('message', onMessage) }
}

/** The release the server runs now, or null when it cannot be read. */
export async function serverRelease(): Promise<string | null> {
  try {
    return await fetchRelease()
  } catch {
    return null
  }
}

/** Keeps track of whether the user typed or chose something on the current screen. */
export interface InputTracker {
  /** True after the user changed a field, choice or box since the last reset. */
  dirty: () => boolean
  /** Starts fresh, at a new screen. */
  reset: () => void
  /** Stops listening. */
  stop: () => void
}

/**
 * Follows the user's own input on the page: an `input` or `change` event is something typed, chosen or ticked. Values
 * a screen fills in itself (a date of today, a loaded order) fire no event, so they do not count.
 *
 * @param target the document to listen on
 * @returns the tracker
 */
export function trackInput(target: Pick<Document, 'addEventListener' | 'removeEventListener'>): InputTracker {
  let changed = false
  const onInput = (): void => { changed = true }
  target.addEventListener('input', onInput, true)
  target.addEventListener('change', onInput, true)
  return {
    dirty: () => changed,
    reset: () => { changed = false },
    stop: () => {
      target.removeEventListener('input', onInput, true)
      target.removeEventListener('change', onInput, true)
    },
  }
}

/** Whether the app may reload by itself now; the update bar answers for the input on the screen once it is there. */
export const releaseReload: { allowed: () => boolean } = { allowed: () => true }
