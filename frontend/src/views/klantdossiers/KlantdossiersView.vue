<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { downloadLocations, fetchLocations, type LocationSummary } from '@/api/klantdossiers'
import { workOrderDate } from '@/api/workorders'
import { useSubmit } from '@/composables/useSubmit'
import { saveFile } from '@/utils/save-file'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'
import type { SortState } from '@/components/ui/sort'
import { choiceField, rowSortField, textField, useListAddress } from '@/composables/useListAddress'

/**
 * Klantdossiers: every installation address with its customers, installations, photos and meldingen. The most recent
 * activity first; a dossier opens on its own screen.
 */
const locations = ref<LocationSummary[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)
const search = ref('')
const view = ref<'locatie' | 'klant'>('locatie')
const viewOptions = [
  { value: 'locatie', label: 'Per locatie' },
  { value: 'klant', label: 'Per klant' },
]
const exporting = useSubmit()

interface CustomerGroup {
  name: string
  locations: LocationSummary[]
  installations: number
  photos: number
  requests: number
}

const customerColumns = [
  { key: 'name', label: 'Klant' },
  { key: 'locations', label: 'Locaties' },
  { key: 'installations', label: 'Installaties', align: 'right' as const },
  { key: 'photos', label: "Foto's", align: 'right' as const },
  { key: 'requests', label: 'Meldingen', align: 'right' as const },
]

const columns = [
  { key: 'address', label: 'Adres' },
  { key: 'customers', label: 'Klant' },
  { key: 'installations', label: 'Installaties', align: 'right' as const },
  { key: 'photos', label: "Foto's", align: 'right' as const },
  { key: 'requests', label: 'Meldingen', align: 'right' as const },
  { key: 'completed', label: 'Laatst opgeleverd' },
]

const sort = ref<SortState | undefined>(undefined)
useListAddress({
  zoek: { ...textField(search), local: true },
  weergave: choiceField(view, viewOptions),
  sorteer: rowSortField(sort, () => [...columns, ...customerColumns]),
})

const shown = computed(() => {
  const needle = search.value.trim().toLowerCase()
  if (needle === '') return locations.value
  return locations.value.filter((location) => `${location.address} ${location.customers.join(' ')}`.toLowerCase().includes(needle))
})

/** The shown locations grouped by customer name (an address with several customers counts for each of them). */
const groups = computed<CustomerGroup[]>(() => {
  const byName = new Map<string, CustomerGroup>()
  for (const location of shown.value) {
    for (const name of location.customers.length > 0 ? location.customers : ['(zonder klant)']) {
      const group = byName.get(name) ?? { name, locations: [], installations: 0, photos: 0, requests: 0 }
      group.locations.push(location)
      group.installations += location.installations
      group.photos += location.photos
      group.requests += location.requests
      byName.set(name, group)
    }
  }
  return [...byName.values()].sort((left, right) => left.name.localeCompare(right.name, 'nl'))
})

async function exportExcel(): Promise<void> {
  await exporting.run(async () => {
    const file = await downloadLocations()
    saveFile(file.blob, file.filename)
  })
}

onMounted(async () => {
  try {
    locations.value = await fetchLocations()
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <UiPageHeader
    title="Klantdossiers"
    subtitle="Alle installaties en foto's per klant en locatie bij elkaar."
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De klantdossiers konden niet worden geladen: {{ loadError }}
    </UiAlert>

    <div class="art-filters">
      <UiInput
        id="kd-search"
        v-model="search"
        class="grow"
        type="search"
        aria-label="Zoeken"
        placeholder="Zoek op adres of klant"
        autocomplete="off"
      />
      <UiSelect
        id="kd-view"
        v-model="view"
        class="auto"
        aria-label="Weergave"
        :options="viewOptions"
      />
      <UiButton
        variant="secondary"
        :disabled="exporting.busy.value"
        @click="exportExcel"
      >
        Exporteer naar Excel
      </UiButton>
    </div>

    <UiTable
      v-if="view === 'locatie'"
      v-model:row-sort="sort"
      :columns="columns"
      :rows="shown"
      :row-key="(location) => location.key"
      :row-to="(location) => ({ name: 'klantdossier', params: { key: location.key } })"
      caption="Klantdossiers"
      :empty="loading ? 'Klantdossiers laden…' : 'Geen dossiers gevonden.'"
    >
      <template #cell-address="{ row }">
        <RouterLink :to="{ name: 'klantdossier', params: { key: row.key } }">
          {{ row.address }}
        </RouterLink>
      </template>
      <template #cell-customers="{ row }">
        {{ row.customers.join(', ') }}
      </template>
      <template #cell-requests="{ row }">
        {{ row.requests }}
        <UiPill
          v-if="row.open_requests > 0"
          tone="warning"
        >
          {{ row.open_requests }} open
        </UiPill>
      </template>
      <template #cell-completed="{ row }">
        {{ row.last_completed_on === '' ? '–' : workOrderDate(row.last_completed_on) }}
      </template>
    </UiTable>

    <UiTable
      v-else
      v-model:row-sort="sort"
      :columns="customerColumns"
      :rows="groups"
      :row-key="(group) => group.name"
      caption="Klantdossiers per klant"
      :empty="loading ? 'Klantdossiers laden…' : 'Geen dossiers gevonden.'"
    >
      <template #cell-locations="{ row }">
        <RouterLink
          v-for="location in row.locations"
          :key="location.key"
          class="kd-place"
          :to="{ name: 'klantdossier', params: { key: location.key } }"
        >
          {{ location.address }}
        </RouterLink>
      </template>
    </UiTable>
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.kd-place {
  display: block;
}

.stack > * {
  min-width: 0;
}
</style>
