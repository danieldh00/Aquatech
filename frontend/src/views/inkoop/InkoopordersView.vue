<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'

import { isAbortError, useLeaveSignal } from '@/composables/useLeaveSignal'
import { ApiError } from '@/api/errors'
import {
  downloadOrderExport,
  fetchOrders,
  formatDate,
  formatQuantity,
  handDocumentToNewOrder,
  ORDER_STATUSES,
  ORDERS_PER_PAGE,
  ordersPreload,
  ORIGIN_LABELS,
  STATUS_LABELS,
  type OrderFilter,
  type OrderSummary,
} from '@/api/purchasing'
import { trackingStatus } from '@/api/parcels'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { formatCents } from '@/utils/money'
import { saveFile } from '@/utils/save-file'

import { statusTone } from './order-status'
import { useSupplierOptions } from './supplier-options'
import { can } from '@/session'
import type { SortState } from '@/components/ui/sort'
import { choiceField, dayField, flagField, idField, rowSortField, textField, useListAddress } from '@/composables/useListAddress'

/**
 * Inkoop > Inkooporders: the purchase orders, filtered and paged on the server. Open (concept, besteld, deels
 * ontvangen) is the default; a receipt without an order starts from here too.
 */

const router = useRouter()

const orders = ref<OrderSummary[]>([])
const total = ref(0)
const loading = ref(true)
const loadError = ref<string | null>(null)

const status = ref<OrderFilter>('open')
const supplierId = ref('')
const receiptsOnly = ref(false)
const dateFrom = ref('')
const dateTo = ref('')
const exporting = ref(false)
const search = ref('')
const page = ref(1)
const pageSize = ref(ORDERS_PER_PAGE)
const sort = ref<SortState | undefined>(undefined)

const { options: supplierChoices, load: loadSuppliers } = useSupplierOptions()

const statusOptions = [
  { value: 'open', label: 'Open' },
  ...ORDER_STATUSES.map((value) => ({ value, label: STATUS_LABELS[value] })),
  { value: 'alle', label: 'Alle statussen' },
]

const columns = [
  { key: 'number', label: 'Nummer' },
  { key: 'supplier', label: 'Leverancier' },
  { key: 'status', label: 'Status' },
  { key: 'origin', label: 'Herkomst' },
  { key: 'created', label: 'Aangemaakt' },
  { key: 'expected', label: 'Verwacht', sortKey: 'expected_on' },
  { key: 'tracking', label: 'Track & trace' },
  { key: 'lines', label: 'Regels', align: 'right' as const },
  { key: 'total', label: 'Totaal', right: 'gegevens.inkoopprijzen', align: 'right' as const },
  { key: 'open', label: 'Nog open', align: 'right' as const },
]

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

/** The filters as the list and the Excel export send them. */
function filterQuery(): { status: OrderFilter; supplierId: string; origin?: 'ontvangst'; from: string; to: string; search: string } {
  return {
    status: status.value,
    supplierId: supplierId.value,
    ...(receiptsOnly.value ? { origin: 'ontvangst' as const } : {}),
    from: dateFrom.value,
    to: dateTo.value,
    search: search.value,
  }
}

/** Downloads the orders of the current filters as an Excel file. */
async function exportExcel(): Promise<void> {
  exporting.value = true
  try {
    const file = await downloadOrderExport(filterQuery())
    saveFile(file.blob, file.filename)
    loadError.value = null
  } catch (error) {
    loadError.value = errorText(error)
  } finally {
    exporting.value = false
  }
}

let requestNumber = 0

const leaveSignal = useLeaveSignal()

async function load(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const result = await fetchOrders({ ...filterQuery(), page: page.value, perPage: pageSize.value }, undefined, leaveSignal)
    if (current !== requestNumber) return
    orders.value = result.data
    total.value = result.total
    loadError.value = null
  } catch (error) {
    if (current !== requestNumber || isAbortError(error)) return
    loadError.value = errorText(error)
  } finally {
    if (current === requestNumber) loading.value = false
  }
}

const { filtered } = useListAddress({
  zoek: textField(search),
  status: choiceField(status, statusOptions),
  leverancier: idField(supplierId),
  ontvangsten: flagField(receiptsOnly),
  van: dayField(dateFrom),
  tot: dayField(dateTo),
  sorteer: rowSortField(sort, () => columns),
}, { page, pageSize, load })

onMounted(async () => {
  loadSuppliers().catch(() => undefined)
  // The page loaded ahead is the plain first page.
  if (filtered) {
    await load()
    return
  }
  const current = ++requestNumber
  try {
    const firstPage = await ordersPreload.take()
    if (current !== requestNumber) return
    orders.value = firstPage.data
    total.value = firstPage.total
  } catch (error) {
    loadError.value = errorText(error)
  } finally {
    if (current === requestNumber) loading.value = false
  }
})

const documentInput = ref<HTMLInputElement | null>(null)

/** A picked supplier document starts a new order that reads it. */
function onDocumentPicked(event: Event): void {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (file === undefined) return
  handDocumentToNewOrder(file)
  void router.push({ name: 'purchase-order', params: { id: 'nieuw' } })
}
</script>

<template>
  <UiPageHeader
    title="Inkooporders"
    subtitle="Bestellingen bij leveranciers, van concept tot ontvangst."
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De inkooporders konden niet worden geladen: {{ loadError }}
    </UiAlert>

    <div class="art-filters">
      <UiInput
        id="io-search"
        v-model="search"
        class="grow"
        type="search"
        aria-label="Zoeken"
        placeholder="Ordernummer of referentie"
        autocomplete="off"
      />
      <UiSelect
        id="io-status"
        class="auto"
        aria-label="Status"
        :model-value="status"
        :options="statusOptions"
        @update:model-value="status = $event as OrderFilter"
      />
      <UiSelect
        id="io-supplier"
        v-model="supplierId"
        class="auto"
        aria-label="Leverancier"
        :options="[{ value: '', label: 'Alle leveranciers' }, ...supplierChoices]"
      />
      <UiInput
        id="io-from"
        v-model="dateFrom"
        class="auto"
        type="date"
        aria-label="Van"
      />
      <UiInput
        id="io-to"
        v-model="dateTo"
        class="auto"
        type="date"
        aria-label="Tot en met"
      />
      <label class="chk">
        <input
          v-model="receiptsOnly"
          type="checkbox"
        >
        Alleen ontvangstbonnen
      </label>
      <span class="spacer" />
      <UiButton
        v-if="can('gegevens.inkoopprijzen')"
        :busy="exporting"
        title="Excel met de getoonde orders en een overzicht per leverancier"
        @click="exportExcel"
      >
        Exporteer naar Excel
      </UiButton>
      <UiButton
        v-if="can('inkoop.bewerken+gegevens.inkoopprijzen')"
        title="Leest een PDF of foto van een offerte, orderbevestiging, pakbon of factuur van een leverancier met AI"
        @click="documentInput?.click()"
      >
        Inlezen uit document
      </UiButton>
      <input
        ref="documentInput"
        type="file"
        accept="application/pdf,image/jpeg,image/png,image/webp"
        hidden
        @change="onDocumentPicked"
      >
      <UiButton
        v-if="can('inkoop.bewerken')"
        @click="router.push({ name: 'purchase-order', params: { id: 'nieuw' }, query: { direct: '1' } })"
      >
        Ontvangst zonder order
      </UiButton>
      <UiButton
        v-if="can('inkoop.bewerken')"
        variant="primary"
        @click="router.push({ name: 'purchase-order', params: { id: 'nieuw' } })"
      >
        + Inkooporder
      </UiButton>
    </div>

      <div
        class="list"
        :aria-busy="loading ? 'true' : 'false'"
      >
        <UiTable
          v-model:row-sort="sort"
          :columns="columns"
          :rows="orders"
          :row-key="(order) => order.id"
          :row-to="(order) => ({ name: 'purchase-order', params: { id: order.id } })"
          caption="Inkooporders"
          :empty="loading ? 'Inkooporders laden…' : 'Geen inkooporders gevonden.'"
        >
          <template #cell-number="{ row }">
            <RouterLink :to="{ name: 'purchase-order', params: { id: row.id } }">
              {{ row.number }}
            </RouterLink>
          </template>
          <template #cell-supplier="{ row }">
            {{ row.supplier.name }}
          </template>
          <template #cell-status="{ row }">
            <UiPill :tone="statusTone(row.status)">
              {{ STATUS_LABELS[row.status] }}
            </UiPill>
          </template>
          <template #cell-origin="{ row }">
            {{ ORIGIN_LABELS[row.origin] }}
          </template>
          <template #cell-created="{ row }">
            {{ formatDate(row.created_at) }}
          </template>
          <template #cell-expected="{ row }">
            {{ formatDate(row.expected_on) }}
          </template>
          <template #cell-tracking="{ row }">
            <template v-if="row.tracking">
              {{ trackingStatus(row.tracking.status) }}<span
                v-if="row.tracking.expected_on"
                class="expected"
              >verwacht {{ formatDate(row.tracking.expected_on) }}</span>
            </template>
            <template v-else>
              –
            </template>
          </template>
          <template #cell-lines="{ row }">
            {{ row.line_count }}
          </template>
          <template #cell-total="{ row }">
            {{ formatCents(row.total_cents) }}
          </template>
          <template #cell-open="{ row }">
            {{ formatQuantity(row.open_quantity) }}
          </template>
        </UiTable>
        <UiPager
          v-model:page="page"
          v-model:page-size="pageSize"
          :total="total"
        />
      </div>
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.expected {
  display: block;
  font-size: 0.85rem;
  color: var(--color-text-muted);
}

.list {
  margin-top: 10px;
}

.check {
  display: flex;
  gap: 8px;
  align-items: center;
  min-height: var(--target-min);
}

.stack > * {
  min-width: 0;
}
</style>
