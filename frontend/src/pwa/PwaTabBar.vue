<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'

import NavIcon from '@/components/NavIcon.vue'
import { can, moduleOn, session } from '@/session'

import { screensFor, type PwaScreen } from './pwa-screens'

/*
 * Bottom tab bar of the mobile app (Melding: TAK-0036): the only navigation, like a native app. Start first, then the
 * main screens the user's role and the modules allow. "Gesprek vastleggen" is reached from the Start screen, so five
 * tabs fit on the narrowest phone.
 */
/** Shorter label for a tab where the screen's own name does not fit. */
const TAB_LABELS: Record<string, string> = { '/inkooporders': 'Inkoop' }

/** Label under the tab icon. */
function labelOf(tab: PwaScreen): string {
  return TAB_LABELS[tab.to] ?? tab.label
}
const HIDDEN_TABS = new Set(['/gesprek'])

/** Recomputed when the session changes, so another user never sees the previous user's tabs. */
const tabs = computed<PwaScreen[]>(() => (session.user === null ? [] : screensFor(can, moduleOn).filter((screen) => !HIDDEN_TABS.has(screen.to))))
</script>

<template>
  <nav
    class="pwa-tabs"
    aria-label="Hoofdmenu"
  >
    <RouterLink
      v-for="tab in tabs"
      :key="tab.to"
      :to="tab.to"
      class="pwa-tab"
      :class="{ 'pwa-tab-start': tab.to === '/' }"
      :title="tab.label"
    >
      <NavIcon :name="tab.icon" />
      <span class="pwa-tab-label">{{ labelOf(tab) }}</span>
    </RouterLink>
  </nav>
</template>

<style scoped>
/* Floating "liquid glass" bar: rounded, translucent, blurs the content behind it. Solid colour where blur is missing. */
.pwa-tabs {
  position: fixed;
  bottom: calc(10px + env(safe-area-inset-bottom));
  left: 50%;
  z-index: 30;
  width: max-content;
  max-width: calc(100% - 24px);
  transform: translateX(-50%);
  display: flex;
  gap: 2px;
  padding: 5px;
  background: rgb(255 255 255 / 96%);
  border: 1px solid rgb(255 255 255 / 70%);
  border-radius: 26px;
  box-shadow:
    0 8px 28px rgb(23 47 94 / 22%),
    inset 0 1px 0 rgb(255 255 255 / 80%);
  -webkit-user-select: none;
  user-select: none;
}

@supports (backdrop-filter: blur(1px)) or (-webkit-backdrop-filter: blur(1px)) {
  .pwa-tabs {
    background: rgb(255 255 255 / 62%);
    -webkit-backdrop-filter: blur(22px) saturate(180%);
    backdrop-filter: blur(22px) saturate(180%);
  }
}

.pwa-tab {
  display: flex;
  flex: 0 1 auto;
  min-width: 60px;
  flex-direction: column;
  gap: 2px;
  align-items: center;
  justify-content: center;
  min-height: 52px;
  padding: 6px 4px;
  font-size: 10.5px;
  font-weight: 600;
  color: var(--color-text);
  text-decoration: none;
  border-radius: 21px;
}

.pwa-tab-label {
  max-width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

/* The current screen is a navy pill with white icon and label (contrast well above AA). */
.pwa-tab.router-link-active:not(.pwa-tab-start),
.pwa-tab.router-link-exact-active {
  color: #fff;
  background: var(--at-navy);
  box-shadow: 0 2px 8px rgb(23 47 94 / 35%);
}

.pwa-tab:focus-visible {
  outline: 2px solid var(--at-teal);
  outline-offset: -2px;
}
</style>
