<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'

/**
 * A "Filters" button with a count badge that opens a small popover for the checkbox filters of a list.
 * Put the checkboxes in the default slot; pass how many are active as `count`.
 */
defineProps<{ count: number; label?: string }>()

const root = ref<HTMLDetailsElement | null>(null)

/** Closes the popover when a click lands outside it. */
function closeOnOutside(event: MouseEvent): void {
  if (root.value?.open && event.target instanceof Node && !root.value.contains(event.target)) root.value.open = false
}

/** Closes the popover on Escape. */
function closeOnEscape(event: KeyboardEvent): void {
  if (event.key === 'Escape' && root.value?.open) root.value.open = false
}

onMounted(() => {
  document.addEventListener('click', closeOnOutside)
  document.addEventListener('keydown', closeOnEscape)
})
onBeforeUnmount(() => {
  document.removeEventListener('click', closeOnOutside)
  document.removeEventListener('keydown', closeOnEscape)
})
</script>

<template>
  <details
    ref="root"
    class="ui-filter-menu"
  >
    <summary class="ui-filter-menu__button">
      {{ label ?? 'Filters' }}
      <span
        v-if="count > 0"
        class="ui-filter-menu__badge"
        :aria-label="`${String(count)} actief`"
      >{{ count }}</span>
    </summary>
    <div class="ui-filter-menu__panel">
      <slot />
    </div>
  </details>
</template>

<style scoped>
.ui-filter-menu {
  position: relative;
}

.ui-filter-menu__button {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 40px;
  padding: 0 12px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: var(--color-surface);
  color: var(--color-text);
  cursor: pointer;
  list-style: none;
}

.ui-filter-menu__button::-webkit-details-marker {
  display: none;
}

.ui-filter-menu__button::after {
  content: '▾';
}

.ui-filter-menu__badge {
  padding: 0 7px;
  border-radius: 999px;
  background: var(--at-navy, #172f5e);
  color: #fff;
  font-size: 12px;
}

.ui-filter-menu__panel {
  position: absolute;
  z-index: 20;
  top: calc(100% + 4px);
  left: 0;
  display: grid;
  gap: 4px;
  min-width: 240px;
  padding: 8px 12px;
  border: 1px solid var(--color-border);
  border-radius: 8px;
  background: var(--color-surface);
  box-shadow: 0 6px 18px rgb(0 0 0 / 15%);
}

/* Narrow screens: the panel opens inline under the button, so it can never run outside the viewport. */
@media (max-width: 640px) {
  .ui-filter-menu {
    flex: 1 1 100%;
  }

  .ui-filter-menu__panel {
    position: static;
    margin-top: 4px;
    min-width: 0;
    box-shadow: none;
  }
}
</style>
