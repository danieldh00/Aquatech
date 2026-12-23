<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink, useRouter } from 'vue-router'

import { pwaActions } from './in-pwa'

/*
 * Action bar of the mobile app (Melding: TAK-0036, thumb reach option A): right above the tab bar, so the back arrow
 * and the main actions of a screen are within reach of the thumb. A screen puts its actions here with usePwaActions
 * (in-pwa.ts); the start screen has no bar.
 */
const router = useRouter()
/** A screen without actions gets only a small round back button, not a wide empty bar. */
const bare = computed(() => pwaActions.value.length === 0)
/** With four actions a phone has no room for equal widths and wide padding: each button then takes what its text needs. */
const crowded = computed(() => pwaActions.value.length > 3)

/** Back to the previous screen, or to the start screen when the app was opened straight on this one. */
function goBack(): void {
  if (window.history.state?.back) router.back()
  else void router.push('/')
}
</script>

<template>
  <div
    class="pwa-actionbar"
    :class="{ 'pwa-actionbar--bare': bare, 'pwa-actionbar--crowded': crowded }"
    role="toolbar"
    aria-label="Acties"
  >
    <button
      class="pwa-actionbar-back"
      type="button"
      title="Terug"
      aria-label="Terug"
      @click="goBack"
    >
      <svg
        class="ico"
        viewBox="0 0 24 24"
        aria-hidden="true"
      >
        <path d="M15 5l-7 7 7 7" />
      </svg>
    </button>
    <div class="pwa-actionbar-slot">
      <template
        v-for="action in pwaActions"
        :key="action.label"
      >
        <RouterLink
          v-if="action.to !== undefined"
          :class="['pwa-action', { 'pwa-action--primary': action.primary }]"
          :to="action.to"
        >
          {{ action.label }}
        </RouterLink>
        <button
          v-else
          type="button"
          :class="['pwa-action', { 'pwa-action--primary': action.primary }]"
          :disabled="action.disabled"
          @click="action.run?.()"
        >
          {{ action.label }}
        </button>
      </template>
    </div>
  </div>
</template>

<style scoped>
.pwa-actionbar {
  position: fixed;
  right: 12px;
  bottom: calc(84px + env(safe-area-inset-bottom));
  left: 12px;
  z-index: 29;
  display: flex;
  gap: 8px;
  align-items: center;
  max-width: 696px;
  margin: 0 auto;
  padding: 6px;
  background: var(--color-surface);
  border: 1px solid var(--color-border);
  border-radius: 26px;
  box-shadow: 0 6px 20px var(--color-popup-shadow);
}

/* No actions: no pill, only the round back button floating bottom left; the row itself lets taps through. */
.pwa-actionbar--bare {
  right: auto;
  left: 12px;
  margin: 0;
  padding: 0;
  pointer-events: none;
  background: none;
  border: 0;
  box-shadow: none;
}

.pwa-actionbar--bare .pwa-actionbar-slot {
  display: none;
}

.pwa-actionbar--bare .pwa-actionbar-back {
  pointer-events: auto;
  background: var(--color-surface);
  border: 1px solid var(--color-border);
  box-shadow: 0 6px 20px var(--color-popup-shadow);
}

.pwa-actionbar-back {
  display: grid;
  flex: none;
  place-items: center;
  width: 44px;
  height: 44px;
  color: var(--color-text);
  background: var(--color-bg);
  border: 0;
  border-radius: 50%;
}

.pwa-actionbar-back .ico {
  width: 22px;
  height: 22px;
  fill: none;
  stroke: currentcolor;
  stroke-width: 2.4;
  stroke-linecap: round;
  stroke-linejoin: round;
}

.pwa-actionbar-slot {
  display: flex;
  flex: 1;
  gap: 8px;
  justify-content: flex-end;
  min-width: 0;
}

/* Every action in the bar: a full-height, rounded button that shares the width (one action fills it). */
.pwa-actionbar-slot .pwa-action {
  display: inline-flex;
  flex: 1 1 0;
  align-items: center;
  justify-content: center;
  min-width: 0;
  min-height: 44px;
  padding: 0 14px;
  overflow: hidden;
  font: inherit;
  font-size: 15px;
  font-weight: 600;
  color: var(--color-text);
  text-align: center;
  text-decoration: none;
  text-overflow: ellipsis;
  white-space: nowrap;
  background: var(--color-bg);
  border: 1px solid var(--color-border-strong);
  border-radius: 22px;
  cursor: pointer;
}

/* More than three actions: tight enough for a phone of 360 px, also in the wider font that shows before the house font. */
.pwa-actionbar--crowded,
.pwa-actionbar--crowded .pwa-actionbar-slot {
  gap: 4px;
}

.pwa-actionbar--crowded .pwa-action {
  flex: 1 1 auto;
  padding: 0 2px;
  font-size: 14px;
}

.pwa-actionbar-slot .pwa-action--primary {
  color: var(--color-inverse-text);
  background: var(--color-inverse-bg);
  border-color: var(--color-inverse-bg);
}

.pwa-actionbar-slot .pwa-action:disabled {
  cursor: default;
  opacity: 0.6;
}
</style>
