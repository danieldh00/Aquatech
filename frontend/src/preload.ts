/**
 * Screen data that starts loading together with the screen's code (ADR 0014): the router warms it the moment a
 * navigation starts, the screen takes the same promise when it mounts. Without a warm-up `take` just loads.
 */
export interface Preloaded<T> {
  /** Starts loading unless a request is already waiting to be taken. Never throws. */
  warm: () => void
  /** The warmed result (once), otherwise a fresh load. */
  take: () => Promise<T>
}

export function preloaded<T>(load: () => Promise<T>): Preloaded<T> {
  let pending: Promise<T> | null = null

  return {
    warm(): void {
      if (pending !== null) return
      pending = load()
      // The screen reports the error when it takes the promise; here it must not become an unhandled rejection.
      pending.catch(() => undefined)
    },
    take(): Promise<T> {
      const current = pending ?? load()
      pending = null
      return current
    },
  }
}
