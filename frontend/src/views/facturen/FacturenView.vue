<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { isAbortError, useLeaveSignal } from '@/composables/useLeaveSignal'
import { ApiError } from '@/api/errors'
import {
  downloadInvoiceExport,
  fetchInvoices,
  fetchMailDraft,
  invoiceDate,
  invoicesPreload,
  markInvoicesExported,
  PER_PAGE,
  saveFile,
  sendInvoice,
  setInvoicePaid,
  STATUS_FILTERS,
  statusTone,
  today,
  type InvoiceListRow,
  type InvoiceStats,
  type StatusFilter,
} from '@/api/invoices'
import { KIND_FILTERS, QUOTE_KIND_LABELS, type QuoteKind } from '@/api/quote-installation'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import type { SortState } from '@/components/ui/sort'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatCents } from '@/utils/money'
import { loadExcel, XLSX_TYPE } from '@/planner/excel'
import { saveFile as saveBlob } from '@/utils/save-file'

import SalesStats from '../sales/SalesStats.vue'
import SalesTabs from '../sales/SalesTabs.vue'
import { INVOICE_SUBTITLE, INVOICE_TABS, INVOICE_TITLE } from './invoice-tabs'
import { can } from '@/session'

import '../sales/sales.css'
import './invoices.css'

/**
 * Facturen (ADR 0050): all invoices and credit notes, newest first, with search, status and period filters, the open
 * amount, and the Excel export for the bookkeeping.
 */

/** Wait after the last keystroke before searching, so typing a name costs one request. */
const SEARCH_DELAY_MS = 300

const router = useRouter()
const route = useRoute()

const invoices = ref<InvoiceListRow[]>([])
const stats = ref<InvoiceStats | null>(null)
const total = ref(0)
const openCents = ref(0)
const loading = ref(true)
const loadError = ref<string | null>(null)
const search = ref('')
/** The filter in the address, so the dashboard can link to a filtered list (`?status=niet_verstuurd`). */
const status = ref<StatusFilter>(STATUS_FILTERS.find((option) => option.value === route.query.status)?.value ?? '')
const salesKind = ref<QuoteKind | ''>('')
const from = ref('')
const to = ref('')
const page = ref(1)
const pageSize = ref(PER_PAGE)
const exportDone = ref<string | null>(null)
const exporting = useSubmit()
const exportFrom = ref('')
const exportTo = ref('')
const exportOnlyNew = ref(true)
const selected = ref<string[]>([])
const bulkBusy = ref(false)
const bulkResult = ref<string | null>(null)
const bulkOpen = ref(false)
const paidOpen = ref(false)
const paidDate = ref(today())
const tab = computed(() => (route.query.tab === 'export' ? 'export' : 'list'))

const columns = [
  { key: 'select', label: '' },
  { key: 'number', label: 'Nummer', sortable: true },
  { key: 'date', label: 'Datum', sortable: true },
  { key: 'customer', label: 'Klant', sortable: true },
  { key: 'kind', label: 'Soort' },
  { key: 'status', label: 'Status', sortable: true },
  { key: 'due', label: 'Vervalt', sortable: true },
  { key: 'excl', label: 'Excl. btw', align: 'right' as const, sortable: true },
  { key: 'total', label: 'Totaal', align: 'right' as const, sortable: true },
  { key: 'sent', label: 'Verstuurd', sortable: true },
  { key: 'books', label: 'Boekhouding' },
]

/** The chosen sort of the table; the server sorts, so a new choice reloads from page 1. */
const sort = ref<SortState | undefined>(undefined)

const cards = computed(() => {
  const figures = stats.value
  if (figures === null) return []
  return [
    { value: formatCents(figures.open_cents), label: `openstaand (${String(figures.open_count)})` },
    { value: formatCents(figures.overdue_cents), label: `over de vervaldatum (${String(figures.overdue_count)})` },
    { value: formatCents(figures.month_excl_cents), label: 'gefactureerd deze maand (excl. btw)' },
    { value: String(figures.draft_count), label: 'concepten' },
  ]
})

const allSelected = computed(() => invoices.value.length > 0 && invoices.value.every((invoice) => selected.value.includes(invoice.id)))
const chosen = computed(() => invoices.value.filter((invoice) => selected.value.includes(invoice.id)))
/** A final, unpaid invoice the customer does not have yet, by mail or on paper: the bulk mail skips everything else. */
const mailable = (invoice: InvoiceListRow): boolean => invoice.status === 'definitief' && invoice.sent_at === null && invoice.handed_over_at === null
/** Most invoices one bulk mail sends, like the quotes overview. */
const MAX_BULK_MAIL = 10
const sendable = computed(() => chosen.value.filter(mailable))
/** Only final, unpaid invoices can be marked as paid; a credit note is settled in another way. */
const payable = computed(() => chosen.value.filter((invoice) => invoice.kind === 'factuur' && invoice.status === 'definitief'))
const payableCents = computed(() => payable.value.reduce((sum, invoice) => sum + invoice.open_cents, 0))

const amsterdamDay = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Europe/Amsterdam' })

/** Day of a timestamp ("2026-12-01T09:00:00Z") in Amsterdam time as ISO date, so 00:30 local never shows the day before. */
function isoDay(value: string): string {
  return amsterdamDay.format(new Date(value))
}

/** Day of a timestamp as Dutch text. */
function day(value: string | null): string {
  return value === null ? '' : invoiceDate(isoDay(value))
}

function toggleAll(on: boolean): void {
  selected.value = on ? invoices.value.map((invoice) => invoice.id) : []
}

function toggle(id: string, on: boolean): void {
  selected.value = on ? [...selected.value, id] : selected.value.filter((other) => other !== id)
}

// Only the answer of the newest request counts: an older, slower answer never overwrites a newer search.
let requestNumber = 0

const leaveSignal = useLeaveSignal()

async function load(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const result = await fetchInvoices({ search: search.value, status: status.value, salesKind: salesKind.value, from: from.value, to: to.value, sort: sort.value, page: page.value, perPage: pageSize.value }, undefined, leaveSignal)
    if (current !== requestNumber) return
    invoices.value = result.data
    total.value = result.total
    openCents.value = result.open_cents
    stats.value = result.stats
    selected.value = []
    loadError.value = null
  } catch (error) {
    if (current !== requestNumber || isAbortError(error)) return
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
// A link to a filtered list while this list is already open (the bell) only changes the address.
watch(() => route.query.status, (value) => {
  const linked = STATUS_FILTERS.find((option) => option.value === value)
  if (linked !== undefined) status.value = linked.value
})
watch([status, salesKind, from, to, sort], () => {
  if (page.value === 1) void load()
  else page.value = 1
})
watch([page, pageSize], () => {
  void load()
})

onMounted(async () => {
  if (status.value !== '') {
    await load()
    return
  }
  const current = ++requestNumber
  try {
    const firstPage = await invoicesPreload.take()
    if (current !== requestNumber) return
    invoices.value = firstPage.data
    total.value = firstPage.total
    openCents.value = firstPage.open_cents
    stats.value = firstPage.stats
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    if (current === requestNumber) loading.value = false
  }
})
onBeforeUnmount(() => {
  clearTimeout(searchTimer)
})

type ExportPeriod = Parameters<typeof downloadInvoiceExport>[0]
/** The last downloaded file, its period and moment: only its invoices can be marked as exported. */
const exported = ref<{ period: ExportPeriod, at: string } | null>(null)
watch([exportFrom, exportTo, exportOnlyNew], () => {
  exported.value = null
})

async function exportPeriod(): Promise<void> {
  exportDone.value = null
  await exporting.run(async () => {
    const period = { from: exportFrom.value, to: exportTo.value, onlyNew: exportOnlyNew.value }
    const file = await downloadInvoiceExport(period)
    saveFile(file)
    exported.value = file.exportedAt === null ? null : { period, at: file.exportedAt }
  })
}

async function markExported(): Promise<void> {
  const file = exported.value
  if (file === null) return
  exportDone.value = null
  const done = await exporting.run(() => markInvoicesExported(file.period, file.at))
  if (done) {
    exported.value = null
    exportDone.value = 'De facturen uit het gedownloade bestand staan als geëxporteerd.'
    void load()
  }
}

/** The selected invoices, or without a selection all rows on this page, as an Excel file. */
async function exportList(): Promise<void> {
  const rows = chosen.value.length > 0 ? chosen.value : invoices.value
  await exporting.run(async () => {
    const ExcelJS = await loadExcel()
    const workbook = new ExcelJS.Workbook()
    const sheet = workbook.addWorksheet('Facturen')
    sheet.columns = [
      { header: 'Nummer', width: 16 }, { header: 'Datum', width: 12 }, { header: 'Klant', width: 30 }, { header: 'Status', width: 12 },
      { header: 'Vervalt', width: 12 }, { header: 'Excl. btw', width: 14 }, { header: 'Totaal', width: 14 }, { header: 'Verstuurd', width: 12 }, { header: 'Soort', width: 12 },
    ]
    sheet.getRow(1).font = { bold: true }
    sheet.views = [{ state: 'frozen', ySplit: 1 }]
    for (const invoice of rows) {
      sheet.addRow([
        invoice.number ?? 'Concept', invoice.invoice_date, invoice.customer_name, invoice.status_label, invoice.due_date,
        invoice.excl_cents / 100, invoice.total_cents / 100, invoice.sent_at === null ? '' : isoDay(invoice.sent_at),
        invoice.sales_kind === undefined ? '' : QUOTE_KIND_LABELS[invoice.sales_kind],
      ])
    }
    saveBlob(new Blob([await workbook.xlsx.writeBuffer()], { type: XLSX_TYPE }), `facturen_${new Date().toISOString().slice(0, 10)}.xlsx`)
  })
}

/** Runs one action per invoice and reports how many went well and which were skipped; the action returns a reason to skip. */
async function bulk(rows: InvoiceListRow[], result: string, action: (invoice: InvoiceListRow) => Promise<string | null>): Promise<void> {
  bulkBusy.value = true
  bulkResult.value = null
  let done = 0
  const skipped: string[] = []
  for (const invoice of rows) {
    let reason: string | null
    try {
      reason = await action(invoice)
    } catch (error) {
      reason = error instanceof ApiError ? error.userMessage : 'mislukt'
    }
    if (reason === null) done += 1
    else skipped.push(`${invoice.number ?? 'concept'}: ${reason}`)
  }
  bulkBusy.value = false
  bulkResult.value = `${String(done)} ${done === 1 ? 'factuur' : 'facturen'} ${result}${skipped.length > 0 ? `; overgeslagen: ${skipped.join('; ')}` : ''}`
  await load()
}

/** Mails every selected invoice that can still be sent, with the proposal for the mail (address, subject and text). */
async function mailSelected(): Promise<void> {
  bulkOpen.value = false
  await bulk(sendable.value, 'verstuurd', async (invoice) => {
    const draft = await fetchMailDraft(invoice.id)
    if (draft.to === null || draft.to === '') return 'geen e-mailadres'
    await sendInvoice(invoice.id, { to: draft.to, subject: draft.subject, text: draft.text })
    return null
  })
}

/** Marks every selected open invoice as paid on one date, for example from a bank statement. */
async function paySelected(): Promise<void> {
  paidOpen.value = false
  const date = paidDate.value
  await bulk(payable.value, 'op betaald gezet', async (invoice) => {
    await setInvoicePaid(invoice.id, true, date)
    return null
  })
}
</script>

<template>
  <UiPageHeader
    :title="INVOICE_TITLE"
    :subtitle="INVOICE_SUBTITLE"
  />
  <SalesTabs
    label="Facturen"
    :current="tab"
    :items="INVOICE_TABS"
  />

  <UiAlert
    v-if="loadError"
    tone="error"
  >
    De facturen konden niet worden geladen: {{ loadError }}
  </UiAlert>

  <SalesStats :items="cards" />

  <template v-if="tab === 'list'">
    <div class="sl-filters">
      <UiSelect
        id="f-status"
        v-model="status"
        class="auto"
        aria-label="Status"
        :options="STATUS_FILTERS"
      />
      <UiSelect
        id="f-kind"
        v-model="salesKind"
        class="auto"
        aria-label="Soort"
        :options="KIND_FILTERS"
      />
      <label>Van
        <UiInput
          id="f-from"
          v-model="from"
          class="auto"
          type="date"
        />
      </label>
      <label>Tot en met
        <UiInput
          id="f-to"
          v-model="to"
          class="auto"
          type="date"
        />
      </label>
      <UiInput
        id="f-search"
        v-model="search"
        class="grow"
        type="search"
        aria-label="Zoeken"
        placeholder="Zoek op nummer, klant of betreft"
        autocomplete="off"
      />
      <span class="spacer" />
      <UiButton
        :busy="exporting.busy.value"
        @click="exportList"
      >
        Exporteer naar Excel
      </UiButton>
      <UiButton
        v-if="can('facturen.bewerken')"
        variant="primary"
        @click="router.push({ name: 'invoice', params: { id: 'nieuw' } })"
      >
        + Losse factuur
      </UiButton>
    </div>

    <div
      v-if="selected.length > 0"
      class="sl-bulk"
    >
      <b>{{ selected.length }} geselecteerd</b>
      <UiButton
        v-if="can('facturen.bewerken')"
        class="small"
        variant="primary"
        :disabled="sendable.length === 0 || sendable.length > MAX_BULK_MAIL"
        :busy="bulkBusy"
        @click="bulkOpen = true"
      >
        {{ sendable.length > MAX_BULK_MAIL ? `Versturen per e-mail (max. ${String(MAX_BULK_MAIL)})` : `Versturen per e-mail (${String(sendable.length)})` }}
      </UiButton>
      <UiButton
        v-if="can('facturen.bewerken')"
        class="small"
        :disabled="payable.length === 0"
        :busy="bulkBusy"
        @click="paidOpen = true"
      >
        Betaald op … ({{ payable.length }})
      </UiButton>
      <UiButton
        class="small"
        variant="ghost"
        :disabled="bulkBusy"
        @click="selected = []"
      >
        Selectie wissen
      </UiButton>
      <span class="sl-bulk-hint">Exporteren naar Excel gebruikt dan alleen de selectie.</span>
    </div>
    <UiAlert
      v-if="bulkResult"
      tone="info"
    >
      {{ bulkResult }}
    </UiAlert>
    <UiAlert
      v-if="exporting.error.value"
      tone="error"
    >
      {{ exporting.error.value }}
    </UiAlert>

    <div :aria-busy="loading ? 'true' : 'false'">
      <UiTable
        v-model:sort="sort"
        :columns="columns"
        :rows="invoices"
        :row-key="(invoice) => invoice.id"
        :row-to="(invoice) => ({ name: 'invoice', params: { id: invoice.id } })"
        caption="Facturen"
        :empty="loading ? 'Facturen laden…' : 'Geen facturen gevonden.'"
      >
        <template #head-select>
          <input
            class="sl-check"
            type="checkbox"
            aria-label="Alle zichtbare facturen selecteren"
            :checked="allSelected"
            @change="toggleAll(($event.target as HTMLInputElement).checked)"
          >
        </template>
        <template #cell-select="{ row }">
          <input
            class="sl-check"
            type="checkbox"
            :aria-label="`Factuur ${row.number ?? 'concept'} selecteren`"
            :checked="selected.includes(row.id)"
            @change="toggle(row.id, ($event.target as HTMLInputElement).checked)"
          >
        </template>
        <template #cell-number="{ row }">
          <RouterLink
            class="sl-name"
            :to="{ name: 'invoice', params: { id: row.id } }"
          >
            {{ row.number ?? 'Concept' }}
          </RouterLink>
          <span
            v-if="row.kind === 'credit'"
            class="sl-tag sl-tag--credit"
          >Credit</span>
          <span
            v-if="row.source === 'webshop'"
            class="sl-tag"
          >Webshop</span>
        </template>
        <template #cell-date="{ row }">
          {{ invoiceDate(row.invoice_date) }}
        </template>
        <template #cell-customer="{ row }">
          <span class="sl-wrap">{{ row.customer_name || '–' }}</span>
        </template>
        <template #cell-kind="{ row }">
          {{ row.sales_kind ? QUOTE_KIND_LABELS[row.sales_kind] : '' }}
        </template>
        <template #cell-status="{ row }">
          <UiPill :tone="statusTone(row)">
            {{ row.overdue ? 'Over de vervaldatum' : row.status_label }}
          </UiPill>
          <span
            v-if="row.reminder"
            class="sl-row-note"
            :title="`${row.reminder.title} verstuurd op ${day(row.reminder.sent_at)}`"
          >{{ row.reminder.title }}</span>
        </template>
        <template #cell-due="{ row }">
          {{ invoiceDate(row.due_date) }}
        </template>
        <template #cell-excl="{ row }">
          <span :class="{ 'sl-neg': row.excl_cents < 0 }">{{ formatCents(row.excl_cents) }}</span>
        </template>
        <template #cell-total="{ row }">
          <b :class="{ 'sl-neg': row.total_cents < 0 }">{{ formatCents(row.total_cents) }}</b>
        </template>
        <template #cell-sent="{ row }">
          <span
            v-if="row.send_error"
            class="sl-fail"
            :title="row.send_error"
          >mislukt</span>
          <template v-else-if="row.sent_at">
            {{ day(row.sent_at) }}
          </template>
          <template v-else-if="row.handed_over_at">
            Op papier
          </template>
          <span
            v-else
            class="sl-muted"
          >–</span>
        </template>
        <template #cell-books="{ row }">
          <template v-if="row.visma?.synced">
            Visma {{ row.visma.number ?? '' }}
          </template>
          <span
            v-else-if="row.visma?.error"
            class="sl-fail"
            :title="row.visma.error"
          >Visma mislukt</span>
          <template v-else-if="row.exported_at">
            {{ day(row.exported_at) }}
          </template>
          <span
            v-else
            class="sl-muted"
          >–</span>
        </template>
      </UiTable>
      <UiPager
        v-model:page="page"
        v-model:page-size="pageSize"
        :total="total"
        unit="facturen"
        simple
      />
    </div>

    <UiDialog
      v-model:open="bulkOpen"
      title="Facturen versturen"
    >
      <p>
        {{ sendable.length }} {{ sendable.length === 1 ? 'factuur' : 'facturen' }} nu per e-mail versturen aan de klant, met de PDF als bijlage?
        Facturen zonder e-mailadres worden overgeslagen. Al eerder verstuurde facturen worden niet opnieuw gestuurd.
      </p>
      <template #actions>
        <UiButton @click="bulkOpen = false">
          Annuleren
        </UiButton>
        <UiButton
          variant="primary"
          @click="mailSelected"
        >
          Versturen
        </UiButton>
      </template>
    </UiDialog>

    <UiDialog
      v-model:open="paidOpen"
      title="Facturen op betaald zetten"
    >
      <p>
        {{ payable.length }} openstaande {{ payable.length === 1 ? 'factuur' : 'facturen' }}, samen <b>{{ formatCents(payableCents) }}</b>.
        <template v-if="payable.length < chosen.length">
          Concepten, creditfacturen en al betaalde facturen in je selectie worden overgeslagen.
        </template>
      </p>
      <UiField
        v-slot="{ id }"
        label="Betaald op"
      >
        <UiInput
          :id="id"
          v-model="paidDate"
          type="date"
        />
      </UiField>
      <template #actions>
        <UiButton @click="paidOpen = false">
          Annuleren
        </UiButton>
        <UiButton
          variant="primary"
          :disabled="paidDate === ''"
          @click="paySelected"
        >
          Op betaald zetten
        </UiButton>
      </template>
    </UiDialog>
  </template>

  <UiCard
    v-else
    title="Export voor Visma eAccounting"
  >
    <p class="iv-sub">
      Een Excel-bestand met per factuur per omzetcategorie één regel (grootboekrekening, btw-tarief, bedrag excl. en incl. btw), plus een blad met de facturen, de totalen per categorie en de debiteuren. Alleen definitieve en betaalde facturen; concepten tellen niet mee.
    </p>
    <div class="sl-filters">
      <label>Factuurdatum van
        <UiInput
          id="x-from"
          v-model="exportFrom"
          class="auto"
          type="date"
        />
      </label>
      <label>tot en met
        <UiInput
          id="x-to"
          v-model="exportTo"
          class="auto"
          type="date"
        />
      </label>
      <label class="iv-check"><input
        v-model="exportOnlyNew"
        type="checkbox"
      > Alleen nog niet geëxporteerd</label>
    </div>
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
        v-if="can('facturen.boekhouding')"
        variant="primary"
        :busy="exporting.busy.value"
        @click="exportPeriod"
      >
        Exporteer naar Excel
      </UiButton>
      <UiButton
        v-if="can('facturen.boekhouding')"
        variant="ghost"
        :disabled="exported === null"
        :title="exported === null ? 'Download eerst de Excel van deze periode' : undefined"
        :busy="exporting.busy.value"
        @click="markExported"
      >
        Markeren als geëxporteerd
      </UiButton>
    </div>
  </UiCard>
</template>
