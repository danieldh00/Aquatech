<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { downloadSearchMisses, fetchSearchMisses, type SearchMisses } from '@/api/webshop-insights'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { saveFile } from '@/utils/save-file'
import type { SortState } from '@/components/ui/sort'
import { rowSortField, useListAddress } from '@/composables/useListAddress'

import SalesTabs from '../sales/SalesTabs.vue'
import { WEBSHOP_SUBTITLE, webshopTabs, WEBSHOP_TITLE } from './webshop-tabs'

import '../sales/sales.css'
import './web-orders.css'

/** Webshopbestellingen > Zoektermen: what visitors searched for without finding anything, the most searched first. */

const data = ref<SearchMisses | null>(null)
const loading = ref(true)
const loadError = ref<string | null>(null)
const exporting = useSubmit()

const rows = computed(() => data.value?.items ?? [])
const countLine = computed(() => (rows.value.length === 0 ? '' : `${String(rows.value.length)} termen`))

const columns = [
  { key: 'term', label: 'Zoekterm' },
  { key: 'hits', label: 'Keer gezocht', align: 'right' as const },
  { key: 'first', label: 'Eerste keer', sortKey: 'first_at' },
  { key: 'last', label: 'Laatste keer', sortKey: 'last_at' },
]

const sort = ref<SortState | undefined>(undefined)
useListAddress({ sorteer: rowSortField(sort, () => columns) })

/** A date like "22 okt 2026". */
function day(iso: string): string {
  return new Date(iso).toLocaleDateString('nl-NL', { dateStyle: 'medium', timeZone: 'Europe/Amsterdam' })
}

/** The terms as an Excel file. */
async function exportExcel(): Promise<void> {
  await exporting.run(async () => {
    const file = await downloadSearchMisses()
    saveFile(file.blob, file.filename)
  })
}

onMounted(async () => {
  try {
    data.value = await fetchSearchMisses()
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <UiPageHeader
    :title="WEBSHOP_TITLE"
    :subtitle="WEBSHOP_SUBTITLE"
  />
  <SalesTabs
    label="Webshopbestellingen"
    current="search-misses"
    :items="webshopTabs()"
  />

  <UiAlert
    v-if="loadError"
    tone="error"
  >
    Kan de zoektermen niet laden: {{ loadError }}
  </UiAlert>
  <UiAlert
    v-if="exporting.error.value"
    tone="error"
  >
    {{ exporting.error.value }}
  </UiAlert>

  <div class="sl-filters">
    <UiButton
      :disabled="rows.length === 0"
      :busy="exporting.busy.value"
      @click="exportExcel"
    >
      Exporteer naar Excel
    </UiButton>
    <span class="wo-note">{{ countLine }}</span>
  </div>
  <p class="wo-note">
    Wat bezoekers in de webshop zochten zonder iets te vinden, de meest gezochte eerst. Handig om te zien welk artikel ontbreekt of welk woord een synoniem nodig heeft. Alleen de term wordt bewaard (nooit wie zocht), en na {{ data?.max_age_days ?? 90 }} dagen zonder nieuwe zoekopdracht verdwijnt hij.
  </p>

  <div :aria-busy="loading ? 'true' : 'false'">
    <UiTable
      v-model:row-sort="sort"
      :columns="columns"
      :rows="rows"
      :row-key="(row) => row.term"
      caption="Zoektermen zonder resultaat"
      :empty="loading ? 'Zoektermen laden…' : 'Nog geen zoektermen zonder resultaat: bezoekers vonden tot nu toe wat ze zochten.'"
    >
      <template #cell-first="{ row }">
        {{ day(row.first_at) }}
      </template>
      <template #cell-last="{ row }">
        {{ day(row.last_at) }}
      </template>
    </UiTable>
  </div>
</template>
