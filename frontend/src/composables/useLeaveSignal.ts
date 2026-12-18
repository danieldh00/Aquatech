import { onBeforeUnmount } from 'vue'

/**
 * An AbortSignal that aborts when the component goes away (route leave), so a slow GET of a screen the user already
 * left stops instead of filling state nobody sees. Pass it as `signal` to the request.
 */
export function useLeaveSignal(): AbortSignal {
  const controller = new AbortController()
  onBeforeUnmount(() => {
    controller.abort()
  })
  return controller.signal
}

/** Whether an error is the cancelling of a request (an aborted fetch), which is not a failure to show. */
export function isAbortError(error: unknown): boolean {
  return error instanceof DOMException && error.name === 'AbortError'
}
