<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'

import NavIcon from '@/components/NavIcon.vue'
import { can, moduleOn, session } from '@/session'

import { inquiriesToAnswer, placeScreens, screensFor, type PwaScreen } from './pwa-screens'

/*
 * Bottom tab bar of the mobile app (Melding: TAK-0036): Start first, then the first screens the user's role and the
 * modules allow. The bar stays small (owner's wish); every other screen is a tile on Start and nothing is in both
 * (Melding: TAK-0691).
 */
/** Shorter label for a tab where the screen's own name does not fit. */
const TAB_LABELS: Record<string, string> = { '/inkooporders': 'Inkoop' }

/** Label under the tab icon. */
function labelOf(tab: PwaScreen): string {
  return TAB_LABELS[tab.to] ?? tab.label
}

/** Recomputed when the session changes, so another user never sees the previous user's tabs. */
const tabs = computed(() => (session.user === null ? [] : placeScreens(screensFor(can, moduleOn)).bar))
const toAnswer = computed(() => inquiriesToAnswer(session.user))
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
      <span
        v-if="tab.to === '/aanvragen' && toAnswer > 0"
        class="pwa-tab-count"
      >{{ toAnswer }}<span class="hidden-label"> te beantwoorden</span></span>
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
  position: relative;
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

/* A number at the icon, for what waits for an answer. */
.pwa-tab-count {
  position: absolute;
  top: 2px;
  left: calc(50% + 6px);
  min-width: 18px;
  padding: 0 5px;
  font-size: 11px;
  font-weight: 700;
  line-height: 18px;
  color: var(--color-inverse-text);
  text-align: center;
  background: var(--color-danger);
  border-radius: 9px;
}
</style>
