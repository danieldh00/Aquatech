/**
 * Whether work waits for a connection on this device. A file of its own, so the shell of the app can ask this
 * without loading the queue itself (queue.ts).
 */
export const QUEUE_PREFIX = 'aquatech_wachtrij_'
/** Fired on the window when work joins a queue, so the shell loads the list of what waits. */
export const QUEUE_EVENT = 'aquatech-wachtrij'

export function anythingQueued(): boolean {
  try {
    return Object.keys(localStorage).some((key) => key.startsWith(QUEUE_PREFIX) && localStorage.getItem(key) !== '[]')
  } catch {
    // No storage (private mode, blocked): nothing can wait.
    return false
  }
}
