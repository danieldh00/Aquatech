<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import NavIcon from '@/components/NavIcon.vue'
import { can, moduleOn, session } from '@/session'

import { screensFor, type PwaScreen } from './pwa-screens'

/*
 * Bottom tab bar of the mobile app (Melding: TAK-0036): the only navigation, like a native app. Start first, then the
 * main screens the user's role and the modules allow. "Gesprek vastleggen" is reached from the Start screen. The bar
 * stays small (owner's wish): at most MAX_TABS places; with more screens the last place is "Meer", which opens the rest
 * as a list just above the bar.
 */
const MAX_TABS = 5
/** Shorter label for a tab where the screen's own name does not fit. */
const TAB_LABELS: Record<string, string> = { '/inkooporders': 'Inkoop' }

/** Label under the tab icon. */
function labelOf(tab: PwaScreen): string {
  return TAB_LABELS[tab.to] ?? tab.label
}
const HIDDEN_TABS = new Set(['/gesprek'])

/** Recomputed when the session changes, so another user never sees the previous user's tabs. */
const screens = computed<PwaScreen[]>(() => (session.user === null ? [] : screensFor(can, moduleOn).filter((screen) => !HIDDEN_TABS.has(screen.to))))
const tabs = computed(() => (screens.value.length > MAX_TABS ? screens.value.slice(0, MAX_TABS - 1) : screens.value))
const more = computed(() => (screens.value.length > MAX_TABS ? screens.value.slice(MAX_TABS - 1) : []))
const moreOpen = ref(false)
const route = useRoute()
/** "Meer" looks active while one of its screens is open. */
const moreActive = computed(() => more.value.some((screen) => route.path === screen.to || route.path.startsWith(`${screen.to}/`)))

watch(() => route.fullPath, () => { moreOpen.value = false })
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
    <button
      v-if="more.length > 0"
      type="button"
      class="pwa-tab"
      :class="{ 'is-active': moreActive }"
      :aria-expanded="moreOpen"
      @click="moreOpen = !moreOpen"
    >
      <NavIcon name="module" />
      <span class="pwa-tab-label">Meer</span>
    </button>
  </nav>
  <div
    v-if="moreOpen"
    class="pwa-more"
  >
    <button
      class="pwa-more-backdrop"
      type="button"
      aria-label="Sluiten"
      tabindex="-1"
      @click="moreOpen = false"
    />
    <nav
      class="pwa-more-list"
      aria-label="Meer"
    >
      <RouterLink
        v-for="screen in more"
        :key="screen.to"
        :to="screen.to"
        class="pwa-more-item"
      >
        <NavIcon :name="screen.icon" />
        <span>{{ screen.label }}</span>
      </RouterLink>
    </nav>
  </div>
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
  font-family: inherit;
  background: none;
  border: 0;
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
.pwa-tab.router-link-exact-active,
.pwa-tab.is-active {
  color: #fff;
  background: var(--at-navy);
  box-shadow: 0 2px 8px rgb(23 47 94 / 35%);
}

.pwa-tab:focus-visible {
  outline: 2px solid var(--at-teal);
  outline-offset: -2px;
}
.pwa-more {
  position: fixed;
  inset: 0;
  z-index: 31;
}

.pwa-more-backdrop {
  position: absolute;
  inset: 0;
  background: transparent;
  border: 0;
}

/* The rest of the screens in a list just above the bar, within thumb reach. */
.pwa-more-list {
  position: absolute;
  right: 12px;
  bottom: calc(84px + env(safe-area-inset-bottom));
  display: flex;
  flex-direction: column;
  min-width: 200px;
  padding: 6px;
  background: var(--color-surface);
  border: 1px solid var(--color-border);
  border-radius: 18px;
  box-shadow: 0 8px 28px var(--color-popup-shadow);
}

.pwa-more-item {
  display: flex;
  gap: 12px;
  align-items: center;
  min-height: 48px;
  padding: 0 12px;
  font-weight: 600;
  color: var(--color-text);
  text-decoration: none;
  border-radius: 12px;
}

.pwa-more-item.router-link-active {
  color: var(--color-inverse-text);
  background: var(--color-inverse-bg);
}
</style>
