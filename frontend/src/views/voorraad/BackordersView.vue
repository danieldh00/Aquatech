<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { backordersPreload, type BackorderLine } from '@/api/orderpick'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiTable from '@/components/ui/UiTable.vue'
import type { SortState } from '@/components/ui/sort'
import { rowSortField, useListAddress } from '@/composables/useListAddress'

/**
 * Artikelen > Backorders: open lines of webshop orders that were shipped in part or stayed behind at a pick, with the
 * pieces still to ship, what is ready now and the last reason.
 */

const rows = ref<BackorderLine[]>([])
const truncated = ref(false)
const loading = ref(true)
const loadError = ref<string | null>(null)

const columns = [
  { key: 'order_number', label: 'Bestelling' },
  { key: 'code', label: 'Code' },
  { key: 'name', label: 'Omschrijving' },
  { key: 'ordered', label: 'Besteld', align: 'right' as const },
  { key: 'shipped', label: 'Geleverd', align: 'right' as const },
  { key: 'remaining', label: 'Backorder', align: 'right' as const },
  { key: 'ready', label: 'Nu leverbaar', align: 'right' as const },
  { key: 'reason', label: 'Reden' },
]

const reasons: Record<string, string> = {
  onvoldoende_voorraad: 'Onvoldoende voorraad',
  voorraad_klopte_niet: 'Voorraad klopte niet',
}

const sort = ref<SortState | undefined>(undefined)
useListAddress({ sorteer: rowSortField(sort, () => columns) })

onMounted(async () => {
  try {
    const result = await backordersPreload.take()
    rows.value = result.data
    truncated.value = result.truncated
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <UiPageHeader
    title="Backorders"
    subtitle="Regels van gedeeltelijk geleverde bestellingen die nog moeten volgen."
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De backorders konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <UiAlert
      v-if="truncated"
      tone="info"
    >
      Alleen de oudste backorders staan in de lijst.
    </UiAlert>

    <UiCard>
      <div :aria-busy="loading ? 'true' : 'false'">
        <UiTable
          v-model:row-sort="sort"
          :columns="columns"
          :rows="rows"
          :row-key="(row) => `${row.order_id}-${row.code}`"
          caption="Backorders"
          :empty="loading ? 'Backorders laden…' : 'Er zijn geen backorders.'"
        >
          <template #cell-reason="{ row }">
            {{ row.reason === null ? '–' : (reasons[row.reason] ?? row.reason) }}
          </template>
        </UiTable>
      </div>
    </UiCard>
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}
</style>
