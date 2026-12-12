<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import {
  fetchOrders,
  formatDate,
  formatQuantity,
  ORDER_STATUSES,
  ORDERS_PER_PAGE,
  ordersPreload,
  ORIGIN_LABELS,
  STATUS_LABELS,
  type OrderFilter,
  type OrderSummary,
} from '@/api/purchasing'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { formatCents } from '@/utils/money'

import { statusTone } from './order-status'
import { useSupplierOptions } from './supplier-options'

/**
 * Inkoop > Inkooporders: the purchase orders, filtered and paged on the server. Open (concept, besteld, deels
 * ontvangen) is the default; a receipt without an order starts from here too.
 */

const SEARCH_DELAY_MS = 300

const router = useRouter()

const orders = ref<OrderSummary[]>([])
const total = ref(0)
const loading = ref(true)
const loadError = ref<string | null>(null)

const status = ref<OrderFilter>('open')
const supplierId = ref('')
const search = ref('')
const page = ref(1)
const pageSize = ref(ORDERS_PER_PAGE)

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
  { key: 'expected', label: 'Verwacht' },
  { key: 'lines', label: 'Regels', align: 'right' as const },
  { key: 'total', label: 'Totaal', align: 'right' as const },
  { key: 'open', label: 'Nog open', align: 'right' as const },
]

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

let requestNumber = 0

async function load(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const result = await fetchOrders({ status: status.value, supplierId: supplierId.value, search: search.value, page: page.value, perPage: pageSize.value })
    if (current !== requestNumber) return
    orders.value = result.data
    total.value = result.total
    loadError.value = null
  } catch (error) {
    if (current !== requestNumber) return
    loadError.value = errorText(error)
  } finally {
    if (current === requestNumber) loading.value = false
  }
}

/** A changed filter starts at page 1; when already there, load directly. */
function reloadFromStart(): void {
  if (page.value !== 1) {
    page.value = 1
    return
  }
  void load()
}

let searchTimer: ReturnType<typeof setTimeout> | undefined

watch(search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(reloadFromStart, SEARCH_DELAY_MS)
})
watch([status, supplierId], reloadFromStart)
watch([page, pageSize], () => {
  void load()
})

onMounted(async () => {
  const current = ++requestNumber
  loadSuppliers().catch(() => undefined)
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
onBeforeUnmount(() => {
  clearTimeout(searchTimer)
})
</script>

<template>
  <UiPageHeader
    title="Inkooporders"
    subtitle="Bestellingen bij leveranciers, van concept tot ontvangst."
  >
    <template #actions>
      <UiButton @click="router.push({ name: 'purchase-order', params: { id: 'nieuw' }, query: { direct: '1' } })">
        Ontvangst zonder order
      </UiButton>
      <UiButton
        variant="primary"
        @click="router.push({ name: 'purchase-order', params: { id: 'nieuw' } })"
      >
        Nieuwe inkooporder
      </UiButton>
    </template>
  </UiPageHeader>

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De inkooporders konden niet worden geladen: {{ loadError }}
    </UiAlert>

    <UiCard>
      <UiFormGrid :columns="3">
        <UiField
          v-slot="{ id, describedBy }"
          label="Status"
        >
          <UiSelect
            :id="id"
            :model-value="status"
            :described-by="describedBy"
            :options="statusOptions"
            @update:model-value="status = $event as OrderFilter"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Leverancier"
        >
          <UiSelect
            :id="id"
            v-model="supplierId"
            :described-by="describedBy"
            :options="[{ value: '', label: 'Alle leveranciers' }, ...supplierChoices]"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Zoeken"
        >
          <UiInput
            :id="id"
            v-model="search"
            type="search"
            :described-by="describedBy"
            placeholder="Ordernummer of referentie"
            autocomplete="off"
          />
        </UiField>
      </UiFormGrid>

      <div
        class="list"
        :aria-busy="loading ? 'true' : 'false'"
      >
        <UiTable
          :columns="columns"
          :rows="orders"
          :row-key="(order) => order.id"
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
    </UiCard>
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.list {
  margin-top: 16px;
}
</style>
