<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchLocations, type LocationSummary } from '@/api/klantdossiers'
import { workOrderDate } from '@/api/workorders'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'

/**
 * Klantdossiers: every installation address with its customers, installations, photos and meldingen. The most recent
 * activity first; a dossier opens on its own screen.
 */
const locations = ref<LocationSummary[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)
const search = ref('')

const columns = [
  { key: 'address', label: 'Adres' },
  { key: 'customers', label: 'Klant' },
  { key: 'installations', label: 'Installaties', align: 'right' as const },
  { key: 'photos', label: "Foto's", align: 'right' as const },
  { key: 'requests', label: 'Meldingen', align: 'right' as const },
  { key: 'completed', label: 'Laatst opgeleverd' },
]

const shown = computed(() => {
  const needle = search.value.trim().toLowerCase()
  if (needle === '') return locations.value
  return locations.value.filter((location) => `${location.address} ${location.customers.join(' ')}`.toLowerCase().includes(needle))
})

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
    </div>

    <UiTable
      :columns="columns"
      :rows="shown"
      :row-key="(location) => location.key"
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
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.stack > * {
  min-width: 0;
}
</style>
