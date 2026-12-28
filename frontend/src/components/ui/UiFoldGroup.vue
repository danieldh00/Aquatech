<script setup lang="ts">
import { provide, useId } from 'vue'

import { FOLD_PARTS } from './fold-parts'

/** Group of a long screen (Melding: TAK-0472): every UiFoldCard below it is one line with a summary that opens on a click. */
const props = defineProps<{
  title: string
  /** The open parts: a reactive set of the screen, several can be open at once. */
  open: Set<string>
}>()

provide(FOLD_PARTS, props.open)
const titleId = useId()
</script>

<template>
  <section
    class="ui-fold-group"
    :aria-labelledby="titleId"
  >
    <h2
      :id="titleId"
      class="ui-fold-group__title"
    >
      {{ title }}
    </h2>
    <slot />
  </section>
</template>

<style scoped>
.ui-fold-group {
  min-width: 0;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  background: var(--color-surface);
}

.ui-fold-group__title {
  margin: 0;
  padding: 12px 16px;
  color: var(--color-text-muted);
  font-size: 14px;
}
</style>
