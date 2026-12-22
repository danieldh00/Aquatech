<script setup lang="ts">
import { computed, provide } from 'vue'

import { can } from '@/session'

import { READ_ONLY } from './collapsible-cards'

/**
 * Part of a screen that only someone with `right` may change (ADR 0168). Without it the browser itself disables every
 * field and button inside (a disabled fieldset) and the buttons of the house style disappear, so the same screen
 * serves for viewing. With `note` a line says so. Give the first area of a screen the note, not every card. The API
 * enforces the right itself.
 */
const props = defineProps<{ right: string; note?: boolean }>()

const allowed = computed(() => can(props.right))
provide(READ_ONLY, computed(() => !allowed.value))
</script>

<template>
  <p
    v-if="note && !allowed"
    class="edit-area-note"
    role="note"
  >
    Alleen inzien: je rol mag hier niets wijzigen.
  </p>
  <fieldset
    class="edit-area"
    :disabled="!allowed"
  >
    <slot />
  </fieldset>
</template>

<style scoped>
/* No box of its own: the cards inside keep their place in the grid or flex of the screen. */
.edit-area {
  display: contents;
}

/* What `.stack > *` and the like did before the area came in between: a wide table scrolls, the page does not. */
.edit-area > :slotted(*) {
  min-width: 0;
}

.edit-area:disabled :deep(.ui-button) {
  display: none;
}

.edit-area-note {
  margin: 0;
  padding: 8px 12px;
  border-radius: 6px;
  background: var(--color-bg);
  color: var(--color-text-muted);
}
</style>
