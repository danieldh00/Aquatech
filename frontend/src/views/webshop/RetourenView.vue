<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { orderMoment } from '@/api/webshop'
import {
  downloadReturns,
  fetchReturns,
  reasonLabel,
  RETURN_STATUS_LABELS,
  RETURN_STATUSES,
  returnsPreload,
  returnStatusTone,
  RETURNS_PER_PAGE,
  type ReturnStatus,
  type ReturnSummary,
} from '@/api/webshop-returns'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { saveFile } from '@/utils/save-file'
import type { SortState } from '@/components/ui/sort'
import { choiceField, rowSortField, useListAddress } from '@/composables/useListAddress'

import SalesTabs from '../sales/SalesTabs.vue'
import { WEBSHOP_SUBTITLE, webshopTabs, WEBSHOP_TITLE } from './webshop-tabs'

import '../sales/sales.css'
import './web-orders.css'

/**
 * Retouren (ADR 0057): the return requests of webshop customers, newest first, with a status filter. Each row opens
 * the return, where staff decide and complete it.
 */

const returns = ref<ReturnSummary[]>([])
const total = ref(0)
const loading = ref(true)
const loadError = ref<string | null>(null)
const status = ref<ReturnStatus | ''>('')
const page = ref(1)
const pageSize = ref(RETURNS_PER_PAGE)
const sort = ref<SortState | undefined>(undefined)

const statusOptions = [{ value: '', label: 'Alle statussen' }, ...RETURN_STATUSES.map((value) => ({ value, label: RETURN_STATUS_LABELS[value] }))]

const columns = [
  { key: 'number', label: 'Retour' },
  { key: 'order', label: 'Bestelling' },
  { key: 'status', label: 'Status' },
  { key: 'reason', label: 'Reden' },
]

const exporting = useSubmit()

/** Downloads the returns of the chosen status as Excel. */
async function exportReturns(): Promise<void> {
  await exporting.run(async () => {
    const result = await downloadReturns(status.value)
    saveFile(result.blob, result.filename)
  })
}

// Only the answer of the newest request counts: an older, slower answer never overwrites a newer filter.
let requestNumber = 0

async function load(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const result = await fetchReturns({ status: status.value, page: page.value, perPage: pageSize.value })
    if (current !== requestNumber) return
    returns.value = result.data
    total.value = result.total
    loadError.value = null
  } catch (error) {
    if (current !== requestNumber) return
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    if (current === requestNumber) loading.value = false
  }
}

const { filtered } = useListAddress({
  status: choiceField(status, statusOptions),
  sorteer: rowSortField(sort, () => columns),
}, { page, pageSize, load })

onMounted(async () => {
  // The page loaded ahead is the plain first page.
  if (filtered) {
    await load()
    return
  }
  const current = ++requestNumber
  try {
    const firstPage = await returnsPreload.take()
    if (current !== requestNumber) return
    returns.value = firstPage.data
    total.value = firstPage.total
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    if (current === requestNumber) loading.value = false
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
    current="returns"
    :items="webshopTabs()"
  />

  <div class="wo-stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De retouren konden niet worden geladen: {{ loadError }}
    </UiAlert>

    <UiCard>
      <UiFormGrid :columns="3">
        <UiField
          v-slot="{ id, describedBy }"
          label="Status"
        >
          <UiSelect
            :id="id"
            v-model="status"
            :described-by="describedBy"
            :options="statusOptions"
          />
        </UiField>
      </UiFormGrid>
      <UiAlert
        v-if="exporting.error.value"
        tone="error"
      >
        {{ exporting.error.value }}
      </UiAlert>
      <div class="actions">
        <UiButton
          type="button"
          :busy="exporting.busy.value"
          @click="exportReturns"
        >
          Exporteer naar Excel
        </UiButton>
      </div>

      <div
        class="wo-list"
        :aria-busy="loading ? 'true' : 'false'"
      >
        <UiTable
          v-model:row-sort="sort"
          :columns="columns"
          :rows="returns"
          :row-key="(item) => item.id"
          :row-to="(item) => ({ name: 'return', params: { id: item.id } })"
          caption="Retouren"
          :empty="loading ? 'Retouren laden…' : 'Geen retouren gevonden.'"
        >
          <template #cell-number="{ row }">
            <RouterLink
              class="wo-name"
              :to="{ name: 'return', params: { id: row.id } }"
            >
              {{ row.number }}
            </RouterLink>
            <span class="wo-sub">{{ orderMoment(row.created_at) }}</span>
          </template>
          <template #cell-order="{ row }">
            <span class="wo-name">{{ row.order_number }}</span>
            <span class="wo-sub">{{ row.customer_name }}</span>
          </template>
          <template #cell-status="{ row }">
            <UiPill :tone="returnStatusTone(row.status)">
              {{ RETURN_STATUS_LABELS[row.status] }}
            </UiPill>
          </template>
          <template #cell-reason="{ row }">
            {{ reasonLabel(row.reason) }}
          </template>
        </UiTable>
        <UiPager
          v-model:page="page"
          v-model:page-size="pageSize"
          :total="total"
        />
      </div>
    </UiCard>
  </div>
</template>
