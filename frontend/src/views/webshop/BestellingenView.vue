<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import {
  fetchOrders,
  orderMoment,
  ordersPreload,
  ORDER_STATUSES,
  paymentLabel,
  PER_PAGE,
  shippingLabel,
  STATUS_LABELS,
  type OrderStatus,
  type OrderSummary,
} from '@/api/webshop'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { formatCents } from '@/utils/money'

/**
 * Webshopbestellingen (ADR 0046): the orders from the shop, newest first, with search and a status filter.
 * Shipping, returns and refunds follow; the old app does them until then.
 */

/** Wait after the last keystroke before searching, so typing a name costs one request. */
const SEARCH_DELAY_MS = 300

const orders = ref<OrderSummary[]>([])
const total = ref(0)
const loading = ref(true)
const loadError = ref<string | null>(null)
const search = ref('')
const status = ref<OrderStatus | ''>('')
const page = ref(1)
const pageSize = ref(PER_PAGE)

const statusOptions = [{ value: '', label: 'Alle statussen' }, ...ORDER_STATUSES.map((value) => ({ value, label: STATUS_LABELS[value] }))]

const columns = [
  { key: 'number', label: 'Nummer' },
  { key: 'customer', label: 'Klant' },
  { key: 'status', label: 'Status' },
  { key: 'payment', label: 'Betaling' },
  { key: 'total', label: 'Totaal', align: 'right' as const },
]

// Only the answer of the newest request counts: an older, slower answer never overwrites a newer search.
let requestNumber = 0

async function load(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const result = await fetchOrders({ search: search.value, status: status.value, page: page.value, perPage: pageSize.value })
    if (current !== requestNumber) return
    orders.value = result.data
    total.value = result.total
    loadError.value = null
  } catch (error) {
    if (current !== requestNumber) return
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    if (current === requestNumber) loading.value = false
  }
}

let searchTimer: ReturnType<typeof setTimeout> | undefined

watch(search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    page.value = 1
    void load()
  }, SEARCH_DELAY_MS)
})
watch(status, () => {
  if (page.value === 1) void load()
  else page.value = 1
})
watch([page, pageSize], () => {
  void load()
})

onMounted(async () => {
  const current = ++requestNumber
  try {
    const firstPage = await ordersPreload.take()
    if (current !== requestNumber) return
    orders.value = firstPage.data
    total.value = firstPage.total
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    if (current === requestNumber) loading.value = false
  }
})
onBeforeUnmount(() => {
  clearTimeout(searchTimer)
})

function statusTone(order: OrderSummary): 'neutral' | 'success' | 'warning' | 'danger' | 'info' {
  if (order.status === 'geannuleerd') return 'danger'
  if (order.status === 'verzonden') return 'success'
  return 'info'
}
</script>

<template>
  <UiPageHeader
    title="Bestellingen"
    subtitle="Bestellingen uit de webshop. Verzenden, retouren en terugbetalen doe je voorlopig nog in de huidige app."
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De bestellingen konden niet worden geladen: {{ loadError }}
    </UiAlert>

    <UiCard>
      <UiFormGrid :columns="3">
        <UiField
          v-slot="{ id, describedBy }"
          label="Zoeken"
        >
          <UiInput
            :id="id"
            v-model="search"
            type="search"
            :described-by="describedBy"
            placeholder="Nummer, naam of e-mail"
            autocomplete="off"
          />
        </UiField>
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

      <div
        class="list"
        :aria-busy="loading ? 'true' : 'false'"
      >
        <UiTable
          :columns="columns"
          :rows="orders"
          :row-key="(order) => order.id"
          caption="Bestellingen"
          :empty="loading ? 'Bestellingen laden…' : 'Geen bestellingen gevonden.'"
        >
          <template #cell-number="{ row }">
            <RouterLink
              class="name"
              :to="{ name: 'webshop-order', params: { id: row.id } }"
            >
              {{ row.number }}
            </RouterLink>
            <span class="sub">{{ orderMoment(row.created_at) }}</span>
          </template>
          <template #cell-customer="{ row }">
            <span class="name">{{ row.name }}</span>
            <span class="sub">{{ row.email }}</span>
          </template>
          <template #cell-status="{ row }">
            <UiPill :tone="statusTone(row)">
              {{ STATUS_LABELS[row.status] }}
            </UiPill>
            <span class="sub">{{ shippingLabel(row.shipping_method) }}</span>
          </template>
          <template #cell-payment="{ row }">
            {{ paymentLabel(row) }}
          </template>
          <template #cell-total="{ row }">
            {{ formatCents(row.total_incl_cents) }}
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

.name {
  display: block;
  min-height: 24px;
  font-weight: 600;
  overflow-wrap: anywhere;
}

.sub {
  display: block;
  color: var(--color-text-muted);
  font-size: 0.875rem;
  overflow-wrap: anywhere;
}
</style>
