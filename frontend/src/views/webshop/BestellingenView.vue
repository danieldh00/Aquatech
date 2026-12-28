<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { deleteOrderDraft, fetchOrderDrafts, type OrderDraftSummary } from '@/api/manualOrders'
import {
  downloadOrdersExcel,
  fetchOrders,
  orderMoment,
  ordersPreload,
  ORDER_STATUSES,
  paymentLabel,
  PER_PAGE,
  ORDER_SOURCES,
  SOURCE_LABELS,
  STATUS_LABELS,
  type OrderSource,
  type OrderStatus,
  type OrderSummary,
} from '@/api/webshop'
import { KIND_FILTERS, QUOTE_KIND_LABELS, type QuoteKind } from '@/api/quote-installation'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatCents } from '@/utils/money'
import { saveFile } from '@/utils/save-file'

import SalesTabs from '../sales/SalesTabs.vue'
import { WEBSHOP_SUBTITLE, webshopTabs, WEBSHOP_TITLE } from './webshop-tabs'
import { can } from '@/session'

import '../sales/sales.css'
import './web-orders.css'

/**
 * Webshopbestellingen (ADR 0046): the orders from the shop, newest first, with search and a status filter.
 * Shipping follows; the old app does it until then. Returns have their own screen, refunds are on the order.
 */

/** Wait after the last keystroke before searching, so typing a name costs one request. */
const SEARCH_DELAY_MS = 300

const orders = ref<OrderSummary[]>([])
const total = ref(0)
const loading = ref(true)
const loadError = ref<string | null>(null)
const search = ref('')
const status = ref<OrderStatus | ''>('')
const source = ref<OrderSource | ''>('')
const salesKind = ref<QuoteKind | ''>('')
const payment = ref<'waiting' | ''>('')
const from = ref('')
const to = ref('')
const page = ref(1)
const pageSize = ref(PER_PAGE)

const statusOptions = [{ value: '', label: 'Alle statussen' }, ...ORDER_STATUSES.map((value) => ({ value, label: STATUS_LABELS[value] }))]
const sourceOptions = [{ value: '', label: 'Alle bronnen' }, ...ORDER_SOURCES.map((value) => ({ value, label: SOURCE_LABELS[value] }))]

const paymentOptions = [{ value: '', label: 'Alle betalingen' }, { value: 'waiting', label: 'Wacht op betaling' }]

const columns = [
  { key: 'number', label: 'Nummer' },
  { key: 'created', label: 'Besteld' },
  { key: 'source', label: 'Bron' },
  { key: 'kind', label: 'Soort' },
  { key: 'customer', label: 'Klant' },
  { key: 'email', label: 'E-mail', right: 'gegevens.klantcontact' },
  { key: 'total', label: 'Totaal', right: 'gegevens.projectbedragen', align: 'right' as const },
  { key: 'status', label: 'Status' },
]

const counts = ref<Record<string, number>>({})
const exporting = useSubmit()
const router = useRouter()
const route = useRoute()

/** Everything the list is filtered on; the Excel export follows the same. */
const filters = computed(() => ({
  search: search.value, status: status.value, source: source.value, salesKind: salesKind.value, waiting: payment.value === 'waiting', from: from.value, to: to.value,
}))
const drafts = ref<OrderDraftSummary[]>([])

/** Loads the saved order concepts; a failure only hides the list, the orders stay usable. */
async function loadDrafts(): Promise<void> {
  try {
    drafts.value = await fetchOrderDrafts()
  } catch {
    drafts.value = []
  }
}

/** Drops one concept and refreshes the list. */
async function dropDraft(id: string): Promise<void> {
  await deleteOrderDraft(id)
  await loadDrafts()
}

/** The line under the filters: "Nieuw: 3 · Verzonden: 10 · Geannuleerd: 1". */
const countsLine = computed(() => ORDER_STATUSES.map((value) => `${STATUS_LABELS[value]}: ${String(counts.value[value] ?? 0)}`).join(' · '))

/** The orders of the current search and status as an Excel file. */
async function exportOrders(): Promise<void> {
  await exporting.run(async () => {
    const file = await downloadOrdersExcel(filters.value)
    saveFile(file.blob, file.filename)
  })
}

/** An order that waits for its payment says so next to the status, and since when: "Vooraf betalen: Open, 3 dagen". */
function waitText(order: OrderSummary): string {
  const days = order.waiting_days ?? null
  if (days === null) return ''
  return `${paymentLabel(order)}, ${days === 0 ? 'vandaag besteld' : days === 1 ? '1 dag' : `${String(days)} dagen`}`
}

// Only the answer of the newest request counts: an older, slower answer never overwrites a newer search.
let requestNumber = 0

async function load(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const result = await fetchOrders({ ...filters.value, page: page.value, perPage: pageSize.value })
    if (current !== requestNumber) return
    orders.value = result.data
    total.value = result.total
    counts.value = result.counts ?? counts.value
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
watch([status, source, salesKind, payment, from, to], () => {
  if (page.value === 1) void load()
  else page.value = 1
})
watch([page, pageSize], () => {
  void load()
})

/** The dashboard opens the list on what waits for its payment. */
function applyPaymentQuery(): void {
  payment.value = route.query.betaling === 'wacht' ? 'waiting' : ''
}
watch(() => route.query.betaling, applyPaymentQuery)

onMounted(async () => {
  void loadDrafts()
  applyPaymentQuery()
  // The filter that was just set loads the list itself.
  if (payment.value !== '') return
  const current = ++requestNumber
  try {
    const firstPage = await ordersPreload.take()
    if (current !== requestNumber) return
    orders.value = firstPage.data
    total.value = firstPage.total
    counts.value = firstPage.counts ?? {}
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
  if (order.status === 'werkorder') return 'info'
  return 'info'
}
</script>

<template>
  <UiPageHeader
    :title="WEBSHOP_TITLE"
    :subtitle="WEBSHOP_SUBTITLE"
  />
  <SalesTabs
    label="Webshopbestellingen"
    current="orders"
    :items="webshopTabs()"
  />

  <UiAlert
    v-if="loadError"
    tone="error"
  >
    De bestellingen konden niet worden geladen: {{ loadError }}
  </UiAlert>
  <UiAlert
    v-if="exporting.error.value"
    tone="error"
  >
    {{ exporting.error.value }}
  </UiAlert>

  <div class="sl-filters">
    <UiSelect
      id="wo-status"
      v-model="status"
      class="auto"
      aria-label="Status"
      :options="statusOptions"
    />
    <UiSelect
      id="wo-source"
      v-model="source"
      class="auto"
      aria-label="Bron"
      :options="sourceOptions"
    />
    <UiSelect
      id="wo-kind"
      v-model="salesKind"
      class="auto"
      aria-label="Soort"
      :options="KIND_FILTERS"
    />
    <UiSelect
      id="wo-payment"
      v-model="payment"
      class="auto"
      aria-label="Betaling"
      :options="paymentOptions"
    />
    <label for="wo-from">Van
      <UiInput
        id="wo-from"
        v-model="from"
        class="auto"
        type="date"
      />
    </label>
    <label for="wo-to">Tot en met
      <UiInput
        id="wo-to"
        v-model="to"
        class="auto"
        type="date"
      />
    </label>
    <UiInput
      id="wo-search"
      v-model="search"
      class="grow"
      type="search"
      aria-label="Zoeken"
      placeholder="Zoek op nummer, naam, e-mail of offertenummer"
      autocomplete="off"
    />
    <UiButton
      v-if="can('verkooporders.bewerken')"
      variant="primary"
      @click="router.push({ name: 'order-new' })"
    >
      + Nieuwe bestelling
    </UiButton>
    <UiButton
      :busy="exporting.busy.value"
      @click="exportOrders"
    >
      Exporteer naar Excel
    </UiButton>
  </div>
  <p class="wo-note">
    Bestellingen uit de eigen webshop (startpagina /). Een nieuwe bestelling reserveert de voorraad; <i>Verzonden</i> boekt de artikelen af, <i>Annuleren</i> geeft de reservering vrij. Betalen gaat op rekening of online via Mollie; een online bestelling kan pas verzonden worden als hij betaald is.
  </p>
  <ul
    v-if="drafts.length > 0"
    class="wo-note"
    aria-label="Concepten"
  >
    <li
      v-for="draft in drafts"
      :key="draft.id"
    >
      Concept: <RouterLink :to="{ name: 'order-new', query: { concept: draft.id } }">{{ draft.title }}</RouterLink>
      <UiButton
        v-if="can('verkooporders.bewerken')"
        variant="ghost"
        @click="dropDraft(draft.id)"
      >
        Weggooien
      </UiButton>
    </li>
  </ul>
  <p class="wo-note">
    {{ countsLine }}
  </p>

  <div :aria-busy="loading ? 'true' : 'false'">
    <UiTable
      :columns="columns"
      :rows="orders"
      :row-key="(order) => order.id"
      :row-to="(order) => ({ name: 'order', params: { id: order.id } })"
      caption="Bestellingen"
      :empty="loading ? 'Bestellingen laden…' : 'Geen bestellingen.'"
    >
      <template #cell-number="{ row }">
        <RouterLink :to="{ name: 'order', params: { id: row.id } }">
          {{ row.number }}
        </RouterLink>
      </template>
      <template #cell-created="{ row }">
        {{ orderMoment(row.created_at) }}
      </template>
      <template #cell-kind="{ row }">
        {{ row.sales_kind ? QUOTE_KIND_LABELS[row.sales_kind] : '' }}
      </template>
      <template #cell-source="{ row }">
        {{ SOURCE_LABELS[row.source] }}
      </template>
      <template #cell-customer="{ row }">
        {{ row.name }}
      </template>
      <template #cell-email="{ row }">
        {{ row.email }}
      </template>
      <template #cell-total="{ row }">
        {{ formatCents(row.total_incl_cents) }}
      </template>
      <template #cell-status="{ row }">
        <UiPill :tone="statusTone(row)">
          {{ STATUS_LABELS[row.status] }}
        </UiPill>
        <span
          v-if="waitText(row)"
          class="wo-sub wo-wait"
        >{{ waitText(row) }}</span>
      </template>
    </UiTable>
    <UiPager
      v-model:page="page"
      v-model:page-size="pageSize"
      :total="total"
      simple
    />
  </div>
</template>
