<script setup lang="ts">
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'

import { useWorkOrderEditorContext } from './useWorkOrderEditor'

/** Opslaan at the bottom of the window while something is not saved, so it is within reach from every part, also a closed one. */
const { changed, isConflict, reload, reloadNotice, save, saving, unreadableFields } = useWorkOrderEditorContext()
</script>

<template>
  <div
    v-if="changed || unreadableFields.size > 0 || saving.error.value"
    class="wo-save"
    data-layout-ignore
  >
    <UiAlert
      v-if="saving.error.value"
      tone="error"
    >
      {{ saving.error.value }}
      <UiButton
        v-if="isConflict"
        variant="ghost"
        @click="reload"
      >
        Opnieuw laden
      </UiButton>
    </UiAlert>
    <UiAlert
      v-if="reloadNotice && changed"
      tone="info"
    >
      {{ reloadNotice }}
    </UiAlert>
    <div
      v-if="changed || unreadableFields.size > 0"
      class="wo-save__row"
    >
      <span>Wijzigingen nog niet opgeslagen</span>
      <UiButton
        variant="primary"
        :busy="saving.busy.value"
        @click="save"
      >
        Opslaan
      </UiButton>
    </div>
  </div>
</template>

<style scoped>
.wo-save {
  position: sticky;
  bottom: 0;
  z-index: 5;
  display: grid;
  gap: 8px;
  margin-top: 16px;
  padding: 10px 16px;
  border: 1px solid var(--color-border-strong);
  border-radius: var(--radius-md) var(--radius-md) 0 0;
  background: var(--color-surface);
  box-shadow: 0 -4px 16px var(--color-shadow);
}

.wo-save__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px 16px;
}
</style>
