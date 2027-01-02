<script setup lang="ts">
import { computed } from 'vue'

import UiAlert from '@/components/ui/UiAlert.vue'
import { can, moduleOn } from '@/session'
import WebsitecijfersView from '@/views/websitecijfers/WebsitecijfersView.vue'

import { screenAllowed } from '../pwa-screens'

/** Websitecijfers in the mobile app (Melding: TAK-0665): the screen of the pc itself, without its links to other pc screens. */
const allowed = computed(() => screenAllowed('/websitecijfers', can, moduleOn))
</script>

<template>
  <UiAlert
    v-if="!allowed"
    tone="warning"
  >
    Je rol heeft geen toegang tot de websitecijfers in de mobiele app.
  </UiAlert>
  <div
    v-else
    class="figures"
  >
    <WebsitecijfersView />
  </div>
</template>

<style scoped>
.figures {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

/*
 * A table of figures is wider than a phone. Here every row is a block: the page or search on top and each figure below it
 * with the name of its column (`data-label` of UiTable), so nothing scrolls sideways.
 */
.figures :deep(.ui-table),
.figures :deep(.ui-table tbody) {
  display: block;
}

.figures :deep(.ui-table thead) {
  display: none;
}

.figures :deep(.ui-table tbody tr) {
  display: block;
  padding: 10px 12px;
  border-bottom: 1px solid var(--color-border);
}

.figures :deep(.ui-table tbody tr:last-child) {
  border-bottom: 0;
}

.figures :deep(.ui-table tbody tr > td) {
  position: static;
  display: flex;
  gap: 12px;
  justify-content: space-between;
  width: auto;
  max-width: none;
  padding: 2px 0;
  overflow: visible;
  overflow-wrap: anywhere;
  white-space: normal;
  background: none;
  border: 0;
  box-shadow: none;
}

.figures :deep(.ui-table tbody tr > td:first-child) {
  /* UiTable keeps the first column in view on a phone, with a heavier selector. */
  max-width: none !important;
  font-weight: 600;
  box-shadow: none !important;
}

.figures :deep(.ui-table tbody tr > td:not(:first-child))::before {
  color: var(--color-text-muted);
  content: attr(data-label);
}
</style>
