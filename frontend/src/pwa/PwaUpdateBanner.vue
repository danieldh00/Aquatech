<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'

import { type InputTracker, releaseReload, serverRelease, trackInput, type UpdateMoment, watchForUpdate, watchServiceWorker } from './app-update'

/*
 * Updates of the mobile app (Melding: TAK-0036). Like a native app it loads a new release by itself: when it comes
 * back to the foreground, or at the next screen change when the release came while the app was in use. Only when the
 * user typed, chose or ticked something on the current screen does a bar ask for the tap, so nothing is lost.
 */
const router = useRouter()
const pending = ref(false)
const blocked = ref(false)
let stop: (() => void) | null = null
let stopRouter: (() => void) | null = null
let stopWorker: (() => void) | null = null
let input: InputTracker | null = null

/** Whether the user changed something on this screen that a reload would lose. */
function unsaved(): boolean {
  return input?.dirty() ?? false
}

/** Loads the new release now, unless unsaved input would be lost: then the bar asks for a tap. */
function applyWhenClean(): void {
  if (unsaved()) {
    blocked.value = true
    return
  }
  window.location.reload()
}

/** A new release is live: on return to the foreground load it now, during use wait for the next screen. */
function onUpdate(moment: UpdateMoment): void {
  pending.value = true
  if (moment === 'resume') applyWhenClean()
  else if (unsaved()) blocked.value = true
}

/** The release came while the app was in use: coming back to the foreground is the next good moment. */
function onVisible(): void {
  if (pending.value && document.visibilityState === 'visible') applyWhenClean()
}

/** A file of the old release is gone: reload, or show the bar when typed input would be lost. */
function mayReload(): boolean {
  if (unsaved()) blocked.value = true
  return !unsaved()
}

/** Loads the page again, which brings the new release. */
function refresh(): void {
  window.location.reload()
}

onMounted(() => {
  input = trackInput(document)
  releaseReload.allowed = mayReload
  document.addEventListener('visibilitychange', onVisible)
  stop = watchForUpdate(
    { document, setInterval: (handler, timeout) => window.setInterval(handler, timeout), clearInterval: (id) => { window.clearInterval(id) } },
    serverRelease,
    onUpdate,
  )
  // The app opened from the service worker's copy while a newer release is live: load it like on a resume.
  stopWorker = watchServiceWorker('serviceWorker' in navigator ? navigator.serviceWorker : undefined, onUpdate)
  // A screen change is a natural moment: the new release opens the screen the user goes to.
  stopRouter = router.afterEach((to, from) => {
    // A search text in the address is no screen change.
    if (to.path === from.path) return
    if (pending.value) window.location.reload()
    else input?.reset()
  })
})
onBeforeUnmount(() => {
  releaseReload.allowed = () => true
  document.removeEventListener('visibilitychange', onVisible)
  stop?.()
  stopRouter?.()
  stopWorker?.()
  input?.stop()
})
</script>

<template>
  <button
    v-if="blocked"
    type="button"
    class="pwa-update"
    role="status"
    @click="refresh"
  >
    Er is een nieuwe versie. Tik om te vernieuwen.
  </button>
</template>

<style scoped>
.pwa-update {
  width: 100%;
  min-height: 44px;
  padding: 10px 14px;
  border: 0;
  border-radius: var(--radius-sm);
  background: var(--color-inverse-bg);
  color: var(--color-inverse-text);
  font: inherit;
  font-weight: 700;
  text-align: left;
  cursor: pointer;
}
</style>
