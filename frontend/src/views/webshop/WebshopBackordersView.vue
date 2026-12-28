<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchBackorders, type BackorderLine } from '@/api/orderpick'
import { orderMoment } from '@/api/webshop'
import BackorderSupplierOrders from '@/components/purchasing/BackorderSupplierOrders.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { can } from '@/session'
import { loadExcel, XLSX_TYPE } from '@/planner/excel'
import { saveFile } from '@/utils/save-file'
import type { SortState } from '@/components/ui/sort'
import { rowSortField, useListAddress } from '@/composables/useListAddress'

import SalesTabs from '../sales/SalesTabs.vue'
import { WEBSHOP_SUBTITLE, webshopTabs, WEBSHOP_TITLE } from './webshop-tabs'

import '../sales/sales.css'
import './web-orders.css'

/**
 * Webshopbestellingen > Backorders: the open lines of orders that are not (all) deliverable yet, per line with ordered,
 * shipped, deliverable now and backorder, plus an Excel export, as the old tab. The API has no customer name or
 * expected date here yet (orderpick data stays free of customer data).
 */

const rows = ref<BackorderLine[]>([])
const truncated = ref(false)
const loading = ref(true)
const loadError = ref<string | null>(null)

const columns = [
  { key: 'order', label: 'Bestelling' },
  { key: 'article', label: 'Artikel' },
  { key: 'ordered', label: 'Besteld', align: 'right' as const },
  { key: 'shipped', label: 'Geleverd', align: 'right' as const },
  { key: 'ready', label: 'Leverbaar', align: 'right' as const },
  { key: 'remaining', label: 'Backorder', align: 'right' as const },
  { key: 'status', label: 'Status' },
]

const sort = ref<SortState | undefined>(undefined)
useListAddress({ sorteer: rowSortField(sort, () => columns) })

const countLine = computed(() => (rows.value.length === 0 ? '' : `${String(new Set(rows.value.map((row) => row.order_id)).size)} bestellingen · ${String(rows.value.length)} regels`))

/** Writes the backorder lines to an Excel file, one row per line. */
async function exportExcel(): Promise<void> {
  try {
    const ExcelJS = await loadExcel()
    const workbook = new ExcelJS.Workbook()
    const sheet = workbook.addWorksheet('Backorders')
    sheet.columns = [
      { header: 'Bestelling', key: 'order', width: 16 },
      { header: 'Besteld op', key: 'at', width: 18 },
      { header: 'Artikelnummer', key: 'code', width: 18 },
      { header: 'Omschrijving', key: 'name', width: 40 },
      { header: 'Eenheid', key: 'unit', width: 9 },
      { header: 'Besteld', key: 'ordered', width: 9 },
      { header: 'Geleverd', key: 'shipped', width: 9 },
      { header: 'Leverbaar', key: 'ready', width: 10 },
      { header: 'Backorder', key: 'remaining', width: 10 },
    ]
    for (const row of rows.value) {
      sheet.addRow({ order: row.order_number, at: orderMoment(row.ordered_at), code: row.code, name: row.name, unit: row.unit, ordered: row.ordered, shipped: row.shipped, ready: row.ready, remaining: row.remaining })
    }
    sheet.getRow(1).font = { bold: true }
    const buffer = await workbook.xlsx.writeBuffer()
    saveFile(new Blob([buffer], { type: XLSX_TYPE }), `backorders_${new Date().toISOString().slice(0, 10)}.xlsx`)
  } catch (error) {
    loadError.value = error instanceof Error ? error.message : 'Exporteren mislukt'
  }
}

onMounted(async () => {
  try {
    const result = await fetchBackorders()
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
    :title="WEBSHOP_TITLE"
    :subtitle="WEBSHOP_SUBTITLE"
  />
  <SalesTabs
    label="Webshopbestellingen"
    current="backorders"
    :items="webshopTabs()"
  />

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
    Alleen de oudste bestellingen staan in de lijst.
  </UiAlert>

  <div class="sl-filters">
    <UiButton
      :disabled="rows.length === 0"
      @click="exportExcel"
    >
      Exporteer naar Excel
    </UiButton>
    <span class="wo-note">{{ countLine }}</span>
  </div>
  <p class="wo-note">
    Open bestellingen met artikelen die nog niet (allemaal) leverbaar zijn. De voorraad gaat eerst naar de oudste bestelling. Zodra er voorraad binnenkomt, staat de bestelling in Te picken.
  </p>

  <div :aria-busy="loading ? 'true' : 'false'">
    <UiTable
      v-model:row-sort="sort"
      :columns="columns"
      :rows="rows"
      :row-key="(row) => `${row.order_id}-${row.code}`"
      :row-to="(row) => ({ name: 'order', params: { id: row.order_id } })"
      caption="Backorders"
      :empty="loading ? 'Backorders laden…' : 'Geen backorders: alles wat besteld is, is leverbaar.'"
    >
      <template #cell-order="{ row }">
        <RouterLink :to="{ name: 'order', params: { id: row.order_id } }">
          {{ row.order_number }}
        </RouterLink>
        <span class="wo-sub">{{ orderMoment(row.ordered_at) }}</span>
      </template>
      <template #cell-article="{ row }">
        {{ row.name }}
        <span class="wo-sub">{{ row.code }}</span>
      </template>
      <template #cell-remaining="{ row }">
        <b>{{ row.remaining }}</b>
      </template>
      <template #cell-status="{ row }">
        <UiPill :tone="row.ready > 0 ? 'success' : 'warning'">
          {{ row.ready > 0 ? 'Kan (deels) mee' : 'Wacht op voorraad' }}
        </UiPill>
      </template>
    </UiTable>
  </div>

  <BackorderSupplierOrders v-if="can('inkoop.inzien')" />
</template>
