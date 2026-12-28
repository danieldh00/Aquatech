<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { fetchInbox, handleCustomerNote, type CustomerNote, type CustomerNoteCounts, type InboxFilter } from '@/api/customerNotes'
import { ApiError } from '@/api/errors'
import { momentLabel } from '@/api/klanten'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { can, refreshSession } from '@/session'
import type { SortState } from '@/components/ui/sort'
import { choiceField, rowSortField, useListAddress } from '@/composables/useListAddress'

/**
 * Klanten > Notities (Melding: TAK-0343): the inbox of the notes colleagues wrote about customers in the mobile app,
 * with the filters Voor mij, Alle open and Afgehandeld, and Afhandelen on an open note. A row opens the customer card.
 */
const filter = ref<InboxFilter>('mine')
const notes = ref<CustomerNote[]>([])
const counts = ref<CustomerNoteCounts>({ mine: 0, open: 0 })
const loading = ref(true)
const failure = ref('')
const busy = ref<string | null>(null)

const filters: { key: InboxFilter; label: (counts: CustomerNoteCounts) => string }[] = [
  { key: 'mine', label: (value) => `Voor mij (${String(value.mine)})` },
  { key: 'open', label: (value) => `Alle open (${String(value.open)})` },
  { key: 'handled', label: () => 'Afgehandeld' },
]
const columns = [
  { key: 'created_at', label: 'Wanneer' },
  { key: 'customer_name', label: 'Klant' },
  { key: 'kind_label', label: 'Soort' },
  { key: 'body', label: 'Notitie' },
  { key: 'author_name', label: 'Van' },
  { key: 'for_name', label: 'Voor' },
  { key: 'status_label', label: 'Status' },
  { key: 'action', label: '', sortable: false },
]

const sort = ref<SortState | undefined>(undefined)
useListAddress({ toon: choiceField(filter, filters.map(({ key }) => ({ value: key }))), sorteer: rowSortField(sort, () => columns) }, { load })

async function load(): Promise<void> {
  loading.value = true
  failure.value = ''
  try {
    const inbox = await fetchInbox(filter.value)
    notes.value = inbox.notes
    counts.value = inbox.counts
  } catch (error) {
    failure.value = error instanceof ApiError ? error.userMessage : 'De notities konden niet worden geladen.'
  }
  loading.value = false
}

async function handle(note: CustomerNote): Promise<void> {
  busy.value = note.id
  failure.value = ''
  try {
    await handleCustomerNote(note.id)
    await load()
    // The counter in the menu follows.
    void refreshSession()
  } catch (error) {
    failure.value = error instanceof ApiError ? error.userMessage : 'Afhandelen is niet gelukt.'
  }
  busy.value = null
}

onMounted(() => {
  void load()
})
</script>

<template>
  <UiPageHeader
    title="Klantnotities"
    subtitle="Notities over klanten uit de mobiele app"
  />
  <UiAlert
    v-if="failure"
    tone="error"
  >
    {{ failure }}
  </UiAlert>
  <UiCard>
    <div
      class="filters"
      role="group"
      aria-label="Filter"
    >
      <UiButton
        v-for="item in filters"
        :key="item.key"
        :variant="filter === item.key ? 'primary' : 'secondary'"
        :aria-pressed="filter === item.key"
        @click="filter = item.key"
      >
        {{ item.label(counts) }}
      </UiButton>
    </div>
    <p
      v-if="loading"
      aria-busy="true"
    >
      Laden…
    </p>
    <UiTable
      v-else
      v-model:row-sort="sort"
      :columns="columns"
      :rows="notes"
      :row-key="(row) => row.id"
      :row-to="(row) => ({ name: 'customer', params: { id: row.customer_id } })"
      caption="Klantnotities"
      :empty="filter === 'handled' ? 'Nog niets afgehandeld.' : 'Geen open notities.'"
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

<style scoped>
.filters {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 16px;
}
</style>
