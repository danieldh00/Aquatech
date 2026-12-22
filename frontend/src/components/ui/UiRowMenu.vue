<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'

/**
 * The ⋯ action menu of a table row: a small button that opens a list of actions (buttons in the default slot). The
 * panel is placed fixed under the button, so the scrolling wrapper of UiTable never clips it; it closes on a choice,
 * an outside click, Escape, scrolling and resizing (Melding: TAK-0339).
 */
defineProps<{
  /** Screen reader name of the button, for example "Acties voor ART-1". */
  label: string
}>()

const root = ref<HTMLDetailsElement | null>(null)
const panel = ref<HTMLElement | null>(null)

function close(): void {
  if (root.value?.open) root.value.open = false
}

/** Puts the panel under the button, right-aligned to it, or above it when there is no room below. */
function place(): void {
  const details = root.value
  const box = panel.value
  if (!details?.open || !box) return
  const button = details.querySelector('summary')?.getBoundingClientRect()
  if (!button) return
  const below = button.bottom + 4
  const height = box.offsetHeight
  const top = below + height > window.innerHeight && button.top - 4 - height > 0 ? button.top - 4 - height : below
  // CSSOM, not a style attribute: the CSP allows only stylesheets (as UiTextarea sets its height).
  box.style.top = `${String(Math.round(top))}px`
  box.style.left = `${String(Math.round(Math.max(8, button.right - box.offsetWidth)))}px`
}

/** A click outside the menu, or on one of its actions, closes it. */
function closeOnClick(event: MouseEvent): void {
  if (!root.value?.open || !(event.target instanceof Element)) return
  const choice = panel.value?.contains(event.target) === true && event.target.closest('button') !== null
  if (choice || !root.value.contains(event.target)) close()
}

function closeOnEscape(event: KeyboardEvent): void {
  if (event.key === 'Escape') close()
}

/** A fixed panel would stay behind while the page or the table scrolls. */
function closeOnScroll(event: Event): void {
  if (root.value?.open && !(event.target instanceof Node && panel.value?.contains(event.target))) close()
}

onMounted(() => {
  document.addEventListener('click', closeOnClick)
  document.addEventListener('keydown', closeOnEscape)
  document.addEventListener('scroll', closeOnScroll, true)
  window.addEventListener('resize', close)
})
onBeforeUnmount(() => {
  document.removeEventListener('click', closeOnClick)
  document.removeEventListener('keydown', closeOnEscape)
  document.removeEventListener('scroll', closeOnScroll, true)
  window.removeEventListener('resize', close)
})
</script>

<template>
  <details
    ref="root"
    class="ui-row-menu"
    @toggle="place"
  >
    <summary
      class="ui-row-menu__button"
      :aria-label="label"
    >
      ⋯
    </summary>
    <div
      ref="panel"
      class="ui-row-menu__panel"
      data-layout-ignore
    >
      <slot />
    </div>
  </details>
</template>

<style scoped>
.ui-row-menu__button {
  display: inline-flex;
  min-width: 36px;
  min-height: 32px;
  align-items: center;
  justify-content: center;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: var(--color-surface);
  color: var(--color-text);
  cursor: pointer;
  list-style: none;
}

.ui-row-menu__button::-webkit-details-marker {
  display: none;
}

.ui-row-menu__button:hover {
  border-color: var(--color-accent);
}

.ui-row-menu__panel {
  position: fixed;
  z-index: 50;
  display: grid;
  min-width: 150px;
  padding: 4px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  background: var(--color-surface);
  box-shadow: 0 6px 18px var(--color-shadow);
}

.ui-row-menu__panel :slotted(button) {
  min-height: 32px;
  padding: 8px 10px;
  border: 0;
  border-radius: 6px;
  background: none;
  color: var(--color-text);
  font: inherit;
  text-align: left;
  white-space: nowrap;
  cursor: pointer;
}

.ui-row-menu__panel :slotted(button:hover:not(:disabled)) {
  background: var(--at-green-soft);
}

.ui-row-menu__panel :slotted(button:disabled) {
  color: var(--color-text-muted);
  cursor: default;
}
</style>
