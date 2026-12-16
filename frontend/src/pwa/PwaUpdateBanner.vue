<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'

import { hasUnsavedInput, serverRelease, type UpdateMoment, watchForUpdate } from './app-update'

/*
 * Updates of the mobile app (Melding: TAK-0036). Like a native app it loads a new release by itself: when it comes
 * back to the foreground, or at the next screen change when the release came while the app was in use. Only when
 * the screen holds unsaved input does a bar ask for the tap, so nothing typed is lost.
 */
const router = useRouter()
const pending = ref(false)
const blocked = ref(false)
let stop: (() => void) | null = null
let stopRouter: (() => void) | null = null

/** Loads the new release now, unless unsaved input would be lost: then the bar asks for a tap. */
function applyWhenClean(): void {
  if (hasUnsavedInput(document)) {
    blocked.value = true
    return
  }
  window.location.reload()
}

/** A new release is live: on return to the foreground load it now, during use wait for the next screen. */
function onUpdate(moment: UpdateMoment): void {
  pending.value = true
  if (moment === 'resume') applyWhenClean()
  else if (hasUnsavedInput(document)) blocked.value = true
}

/** Loads the page again, which brings the new release. */
function refresh(): void {
  window.location.reload()
}

onMounted(() => {
  stop = watchForUpdate(
    { document, setInterval: (handler, timeout) => window.setInterval(handler, timeout), clearInterval: (id) => { window.clearInterval(id) } },
    serverRelease,
    onUpdate,
  )
  // A screen change is a natural moment: the new release opens the screen the user goes to.
  stopRouter = router.afterEach((to, from) => {
    if (pending.value && to.fullPath !== from.fullPath) window.location.reload()
  })
})
onBeforeUnmount(() => {
  stop?.()
  stopRouter?.()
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
