<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'

import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'

import { markInstallTipSeen, platformOf, showInstallTip } from './install-tip'

/*
 * First open of the mobile app in the browser (Melding: TAK-0036): how to put it on the home screen, so it opens as
 * an app without the browser bar. Where the browser offers its own install prompt (Android Chrome), a button opens it.
 */
interface InstallPromptEvent extends Event {
  prompt: () => Promise<void>
}

const visible = ref(showInstallTip(window))
const platform = platformOf(navigator.userAgent, navigator.maxTouchPoints)
const installEvent = ref<InstallPromptEvent | null>(null)

/** Keeps the browser's install prompt for the button instead of the browser's own mini bar. */
function onBeforeInstall(event: Event): void {
  event.preventDefault()
  installEvent.value = event as InstallPromptEvent
}

/** Hides the tip for good. */
function close(): void {
  markInstallTipSeen(window.localStorage)
  visible.value = false
}

/** Opens the install prompt of the browser; the tip is done either way. */
async function install(): Promise<void> {
  const event = installEvent.value
  installEvent.value = null
  if (event !== null) await event.prompt()
  close()
}

onMounted(() => { window.addEventListener('beforeinstallprompt', onBeforeInstall); })
onBeforeUnmount(() => { window.removeEventListener('beforeinstallprompt', onBeforeInstall); })
</script>

<template>
  <UiCard
    v-if="visible"
    title="Zet de app op je beginscherm"
    class="pwa-install"
  >
    <ol v-if="platform === 'ios'">
      <li>Open deze pagina in Safari.</li>
      <li>Tik onderin op Delen (het vierkantje met het pijltje omhoog).</li>
      <li>Kies <strong>Zet op beginscherm</strong> en tik op <strong>Voeg toe</strong>.</li>
      <li>Open AquaTech voortaan met het icoon op je beginscherm.</li>
    </ol>
    <ol v-else>
      <li>Open deze pagina in Chrome.</li>
      <li>Tik rechtsboven op het menu (⋮).</li>
      <li>Kies <strong>App installeren</strong> of <strong>Toevoegen aan startscherm</strong>.</li>
      <li>Open AquaTech voortaan met het icoon op je startscherm.</li>
    </ol>
    <div class="pwa-install-actions">
      <UiButton
        v-if="installEvent !== null"
        variant="primary"
        @click="install"
      >
        Installeren
      </UiButton>
      <UiButton @click="close">
        Begrepen
      </UiButton>
    </div>
  </UiCard>
</template>

<style scoped>
.pwa-install ol {
  margin: 0 0 12px;
  padding-left: 20px;
}

.pwa-install li + li {
  margin-top: 4px;
}

.pwa-install-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
