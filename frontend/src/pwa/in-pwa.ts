import { onBeforeUnmount, onMounted, shallowRef, watchEffect } from 'vue'
import type { RouteLocationRaw } from 'vue-router'

/**
 * Whether the page is the mobile app (Melding: TAK-0036). The orderpick screens run both on the pc (/app/orderpick)
 * and inside the app; in the app they put their actions in the bar at the bottom (within thumb reach) and refresh by
 * themselves instead of showing a Vernieuwen button. `body.pwa` is set in pwa/index.html.
 */
export function inPwa(): boolean {
  return typeof document !== 'undefined' && document.body.classList.contains('pwa')
}

/** How often a list in the app refreshes itself while it is open. */
export const AUTO_REFRESH_MS = 60 * 1000

/** Runs `load` each time the app comes back to the foreground, so a screen that stayed open shows what came in meanwhile. */
export function useAppReturn(load: () => unknown): void {
  const onVisible = (): void => {
    if (document.visibilityState === 'visible') load()
  }
  onMounted(() => { document.addEventListener('visibilitychange', onVisible) })
  onBeforeUnmount(() => { document.removeEventListener('visibilitychange', onVisible) })
}

/** One main action of a screen, shown in the bar above the tab bar: a link (`to`) or a button (`run`). */
export interface PwaAction {
  label: string
  primary?: boolean
  disabled?: boolean
  to?: RouteLocationRaw
  run?: () => void
}

/**
 * The actions the open screen shows in the action bar (PwaActionBar.vue). A list in a ref instead of a <Teleport>:
 * Teleport would add its runtime code to the shared Vue chunk of the main bundle.
 */
export const pwaActions = shallowRef<readonly PwaAction[]>([])

/**
 * Puts the actions of a screen in the action bar while the screen is open; they follow the screen's state and are
 * removed when the screen closes.
 * @param source returns the actions for the current state (an empty list hides them)
 */
export function usePwaActions(source: () => PwaAction[]): void {
  const stop = watchEffect(() => { pwaActions.value = source() })
  onBeforeUnmount(() => {
    stop()
    pwaActions.value = []
  })
}
