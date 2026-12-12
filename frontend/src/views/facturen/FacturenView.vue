<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import {
  downloadInvoiceExport,
  fetchInvoices,
  invoiceDate,
  invoicesPreload,
  markInvoicesExported,
  PER_PAGE,
  saveFile,
  STATUS_FILTERS,
  statusTone,
  type InvoiceSummary,
  type StatusFilter,
} from '@/api/invoices'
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
import { useSubmit } from '@/composables/useSubmit'
import { formatCents } from '@/utils/money'

import './invoices.css'

/**
 * Facturen (ADR 0050): all invoices and credit notes, newest first, with search, status and period filters, the open
 * amount, and the Excel export for the bookkeeping.
 */

/** Wait after the last keystroke before searching, so typing a name costs one request. */
const SEARCH_DELAY_MS = 300

const router = useRouter()

const invoices = ref<InvoiceSummary[]>([])
const total = ref(0)
const openCents = ref(0)
const loading = ref(true)
const loadError = ref<string | null>(null)
const search = ref('')
const status = ref<StatusFilter>('')
const from = ref('')
const to = ref('')
const page = ref(1)
const pageSize = ref(PER_PAGE)
const exportDone = ref<string | null>(null)
const exporting = useSubmit()

const columns = [
  { key: 'number', label: 'Nummer' },
  { key: 'customer', label: 'Klant' },
  { key: 'status', label: 'Status' },
  { key: 'due', label: 'Vervalt' },
  { key: 'total', label: 'Totaal', align: 'right' as const },
]

// Only the answer of the newest request counts: an older, slower answer never overwrites a newer search.
let requestNumber = 0

async function load(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const result = await fetchInvoices({ search: search.value, status: status.value, from: from.value, to: to.value, page: page.value, perPage: pageSize.value })
    if (current !== requestNumber) return
    invoices.value = result.data
    total.value = result.total
    openCents.value = result.open_cents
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
watch([status, from, to], () => {
  if (page.value === 1) void load()
  else page.value = 1
})
watch([page, pageSize], () => {
  void load()
})

onMounted(async () => {
  const current = ++requestNumber
  try {
    const firstPage = await invoicesPreload.take()
    if (current !== requestNumber) return
    invoices.value = firstPage.data
    total.value = firstPage.total
    openCents.value = firstPage.open_cents
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    if (current === requestNumber) loading.value = false
  }
})
onBeforeUnmount(() => {
  clearTimeout(searchTimer)
})

async function exportPeriod(): Promise<void> {
  exportDone.value = null
  await exporting.run(async () => {
    saveFile(await downloadInvoiceExport({ from: from.value, to: to.value }))
  })
}

async function markExported(): Promise<void> {
  exportDone.value = null
  const done = await exporting.run(() => markInvoicesExported({ from: from.value, to: to.value }))
  if (done) {
    exportDone.value = 'De facturen in deze periode staan als geëxporteerd.'
    void load()
  }
}
</script>

<template>
  <UiPageHeader
    title="Facturen"
    subtitle="Facturen en creditfacturen. Totalen en btw rekent de server."
  >
    <template #actions>
      <UiButton @click="router.push({ name: 'invoice-settings' })">
        Instellingen
      </UiButton>
      <UiButton
        variant="primary"
        @click="router.push({ name: 'invoice', params: { id: 'nieuw' } })"
      >
        Nieuwe factuur
      </UiButton>
    </template>
  </UiPageHeader>

  <div class="iv-stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De facturen konden niet worden geladen: {{ loadError }}
    </UiAlert>

    <UiCard>
      <UiFormGrid :columns="4">
        <UiField
          v-slot="{ id, describedBy }"
          label="Zoeken"
        >
          <UiInput
            :id="id"
            v-model="search"
            type="search"
            :described-by="describedBy"
            placeholder="Nummer, klant of betreft"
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
            :options="STATUS_FILTERS"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Vanaf"
        >
          <UiInput
            :id="id"
            v-model="from"
            type="date"
            :described-by="describedBy"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Tot en met"
        >
          <UiInput
            :id="id"
            v-model="to"
            type="date"
            :described-by="describedBy"
          />
        </UiField>
      </UiFormGrid>

      <p class="iv-sub">
        Openstaand in deze selectie: <span class="iv-strong">{{ formatCents(openCents) }}</span>
      </p>

      <div
        class="iv-list"
        :aria-busy="loading ? 'true' : 'false'"
      >
        <UiTable
          :columns="columns"
          :rows="invoices"
          :row-key="(invoice) => invoice.id"
          caption="Facturen"
          :empty="loading ? 'Facturen laden…' : 'Geen facturen gevonden.'"
        >
          <template #cell-number="{ row }">
            <RouterLink
              class="iv-name"
              :to="{ name: 'invoice', params: { id: row.id } }"
            >
              {{ row.number ?? 'Concept' }}
            </RouterLink>
            <span class="iv-sub">{{ row.kind_label }} · {{ invoiceDate(row.invoice_date) }}</span>
          </template>
          <template #cell-customer="{ row }">
            <span class="iv-name">{{ row.customer_name || '–' }}</span>
            <span
              v-if="row.reference"
              class="iv-sub"
            >{{ row.reference }}</span>
          </template>
          <template #cell-status="{ row }">
            <UiPill :tone="statusTone(row)">
              {{ row.overdue ? 'Te laat' : row.status_label }}
            </UiPill>
          </template>
          <template #cell-due="{ row }">
            {{ invoiceDate(row.due_date) }}
          </template>
          <template #cell-total="{ row }">
            {{ formatCents(row.total_cents) }}
          </template>
        </UiTable>
        <UiPager
          v-model:page="page"
          v-model:page-size="pageSize"
          :total="total"
        />
      </div>
    </UiCard>

    <UiCard title="Export voor de boekhouding">
      <p class="iv-sub">
        Excel met per factuur de omzet per categorie en grootboekrekening, over de periode hierboven (leeg = alles).
      </p>
      <UiAlert
        v-if="exporting.error.value"
        tone="error"
      >
        {{ exporting.error.value }}
      </UiAlert>
      <UiAlert
        v-if="exportDone"
        tone="success"
      >
        {{ exportDone }}
      </UiAlert>
      <div class="iv-actions">
        <UiButton
          :busy="exporting.busy.value"
          @click="exportPeriod"
        >
          Excel downloaden
        </UiButton>
        <UiButton
          variant="ghost"
          :busy="exporting.busy.value"
          @click="markExported"
        >
          Markeren als geëxporteerd
        </UiButton>
      </div>
    </UiCard>
  </div>
</template>
