import { ref } from 'vue'

/**
 * Whether the server is being updated right now (the update timer swaps the containers every 15 minutes at most).
 * The API client switches it on when a request meets the gap (502/503/504 or a proxy page instead of JSON) and a
 * poll of `/up` switches it off again as soon as the app answers. `UpdateNotice.vue` shows it.
 */
export const updating = ref(false)

const POLL_MS = 3000
let timer: ReturnType<typeof setTimeout> | null = null

/** True when the app answers its health route with 2xx. Never throws. */
async function appIsUp(): Promise<boolean> {
  try {
    const response = await fetch('/up', { cache: 'no-store', credentials: 'same-origin' })
    return response.ok // Laravel's /up answers a small HTML page; the proxy's gap answers 502
  } catch {
    return false
  }
}

/** Marks the update as running and starts polling until the app is back. Calling it again while running does nothing. */
export function markUpdating(): void {
  updating.value = true
  if (timer !== null) return
  const poll = (): void => {
    timer = setTimeout(() => {
      void appIsUp().then((up) => {
        if (up) {
          markRecovered()
        } else {
          poll()
        }
      })
    }, POLL_MS)
  }
  poll()
}

/** The app answered again: hides the notice and stops the poll. */
export function markRecovered(): void {
  updating.value = false
  if (timer !== null) {
    clearTimeout(timer)
    timer = null
  }
}
