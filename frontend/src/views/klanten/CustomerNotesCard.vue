<script setup lang="ts">
import { ref } from 'vue'

import { ApiError } from '@/api/errors'
import { handleCustomerNote, type CustomerNote } from '@/api/customerNotes'
import { momentLabel } from '@/api/klanten'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { can } from '@/session'

/**
 * The notes about a customer on the customer card (Melding: TAK-0343): when, kind, text, who wrote it, who it is for and
 * the status, with Afhandelen on an open note. The notes are written in the mobile app.
 */
defineProps<{ notes: CustomerNote[] }>()
const emit = defineEmits<{ handled: [note: CustomerNote] }>()

const columns = [
  { key: 'created_at', label: 'Wanneer' },
  { key: 'kind_label', label: 'Soort' },
  { key: 'body', label: 'Notitie' },
  { key: 'author_name', label: 'Van' },
  { key: 'for_name', label: 'Voor' },
  { key: 'status_label', label: 'Status' },
  { key: 'action', label: '', sortable: false },
]
const busy = ref<string | null>(null)
const failure = ref('')

async function handle(note: CustomerNote): Promise<void> {
  busy.value = note.id
  failure.value = ''
  try {
    emit('handled', await handleCustomerNote(note.id))
  } catch (error) {
    failure.value = error instanceof ApiError ? error.userMessage : 'Afhandelen is niet gelukt.'
  }
  busy.value = null
}
</script>

<template>
  <UiCard title="Klantnotities">
    <UiAlert
      v-if="failure"
      tone="error"
    >
      {{ failure }}
    </UiAlert>
    <UiTable
      :columns="columns"
      :rows="notes"
      :row-key="(row) => row.id"
      caption="Klantnotities"
      empty="Nog geen notities. Ze worden in de mobiele app gemaakt."
    >
      <template #cell-created_at="{ row }">
        {{ momentLabel(row.created_at) }}
      </template>
      <template #cell-author_name="{ row }">
        {{ row.author_name ?? '–' }}
      </template>
      <template #cell-for_name="{ row }">
        {{ row.for_name ?? '–' }}
      </template>
      <template #cell-status_label="{ row }">
        <UiPill :tone="row.status === 'nieuw' ? 'warning' : 'neutral'">
          {{ row.status_label }}
        </UiPill>
      </template>
      <template #cell-action="{ row }">
        <UiButton
          v-if="row.status === 'nieuw' && can('klanten.bewerken')"
          :busy="busy === row.id"
          @click="handle(row)"
        >
          Afhandelen
        </UiButton>
      </template>
    </UiTable>
  </UiCard>
</template>
