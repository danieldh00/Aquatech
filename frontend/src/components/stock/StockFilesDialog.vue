<script setup lang="ts">
import { ref, useTemplateRef } from 'vue'

import type { FileBlock, FileOwner, PendingFile } from '@/api/stockFiles'
import { askConfirm } from '@/components/ui/ask-confirm'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'

import StockFiles from './StockFiles.vue'

/** The files of one line in a list (Melding: TAK-0677). Says on closing whether something changed, so the list can count again. */
defineProps<{ title: string; owner: FileOwner; blocks?: readonly FileBlock[]; start?: readonly PendingFile[] }>()
const emit = defineEmits<{ close: [changed: boolean] }>()
const changed = ref(false)
const panel = useTemplateRef('panel')

async function close(): Promise<void> {
  if (panel.value?.waiting() === true && !(await askConfirm({ title: 'Sluiten zonder bewaren?', text: 'Er staan gekozen bestanden klaar die nog niet bewaard zijn.', confirm: 'Sluiten zonder bewaren', cancel: 'Terug', danger: true }))) return
  emit('close', changed.value)
}
</script>

<template>
  <UiDialog
    open
    wide
    :title="title"
    @update:open="emit('close', changed)"
  >
    <StockFiles
      ref="panel"
      :owner="owner"
      :blocks="blocks"
      :start="start"
      @changed="changed = true"
    />
    <template #actions>
      <UiButton
        data-test="files-close"
        @click="close"
      >
        Sluiten
      </UiButton>
    </template>
  </UiDialog>
</template>
