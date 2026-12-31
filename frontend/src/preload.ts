import { preloadGeneration } from './preload-generation'

/**
 * Screen data that starts loading together with the screen's code (ADR 0014): the router warms it the moment a
 * navigation starts, the screen takes the same promise when it mounts. Without a warm-up `take` just loads.
 */
export interface Preloaded<T> {
  /** Starts loading unless a usable request is already waiting to be taken. Never throws. */
  warm: () => void
  /** The warmed result (once), otherwise a fresh load. */
  take: () => Promise<T>
}

/** How long an answer waits for its screen; a screen that never opened must not leave old data for the next visit. */
export const PRELOAD_TTL_MS = 10_000

/** @param madeFor What the request depends on; an answer made for something else is not used (on a reload the session comes later). */
export function preloaded<T>(load: () => Promise<T>, madeFor: () => string = () => ''): Preloaded<T> {
  interface Waiting {
    promise: Promise<T>
    generation: number
    madeFor: string
    /** When the answer arrived; null while the request is under way. */
    readyAt: number | null
  }
  let waiting: Waiting | null = null

  function usable(): Waiting | null {
    if (waiting === null || waiting.generation !== preloadGeneration() || waiting.madeFor !== madeFor()) return null
    return waiting.readyAt !== null && Date.now() - waiting.readyAt > PRELOAD_TTL_MS ? null : waiting
  }

  return {
    warm(): void {
      if (usable() !== null) return
      const started: Waiting = { promise: load(), generation: preloadGeneration(), madeFor: madeFor(), readyAt: null }
      waiting = started
      started.promise.then(
        () => {
          started.readyAt = Date.now()
        },
        () => {
          // A screen that already took the promise reports the error; one that opens later asks again.
          if (waiting === started) waiting = null
        },
      )
    },
    take(): Promise<T> {
      const current = usable()?.promise ?? load()
      waiting = null
      return current
    },
  }
}
