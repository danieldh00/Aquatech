<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchPlans, type PlanRow } from '@/api/plans'
import {
  createQuoteFromPlan,
  extendQuotes,
  fetchMailDraft,
  fetchQuotes,
  PER_PAGE,
  quoteDate,
  quotesPreload,
  restoreQuote,
  sendQuote,
  setQuoteStatus,
  SOURCE_FILTERS,
  STATUS_FILTERS,
  statusTone,
  type ArchiveMode,
  type QuoteStats,
  type QuoteStatusFilter,
  type QuoteSummary,
} from '@/api/quotes'
import { KIND_FILTERS, QUOTE_KIND_LABELS, type QuoteKind } from '@/api/quote-installation'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import type { SortState } from '@/components/ui/sort'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { loadExcel, XLSX_TYPE } from '@/planner/excel'
import { can } from '@/session'
import { formatCents } from '@/utils/money'
import { saveFile } from '@/utils/save-file'

import SalesStats from '../sales/SalesStats.vue'

import '../sales/sales.css'
import './quotes.css'
import { useLeaveSignal } from '@/composables/useLeaveSignal'

/**
 * Offertes (ADR 0070): the quotes, newest first, with the figures above them, search, status filter, archive, bulk
 * actions on a selection, an Excel list and the plan picker for a new quote.
 */

/** Wait after the last keystroke before searching, so typing a name costs one request. */
const SEARCH_DELAY_MS = 300
/** How many quotes may be mailed in one go (the same limit as the mail throttle of the server). */
const MAX_BULK_MAIL = 10

const archiveOptions: { value: ArchiveMode; label: string }[] = [
  { value: 'verberg', label: 'Archief verbergen' },
  { value: 'toon', label: 'Archief ook tonen' },
  { value: 'alleen', label: 'Alleen archief' },
  ...(can('offertes.volledig') ? [{ value: 'verwijderd' as const, label: 'Verwijderd' }] : []),
]

const router = useRouter()
const route = useRoute()
const seesAll = can('offertes.alle')

const quotes = ref<QuoteSummary[]>([])
const stats = ref<QuoteStats | null>(null)
const total = ref(0)
const loading = ref(true)
const loadError = ref<string | null>(null)
const search = ref('')
const status = ref<QuoteStatusFilter>('')
const source = ref<'webshop' | ''>('')
const kind = ref<QuoteKind | ''>('')
const archive = ref<ArchiveMode>('verberg')
const allUsers = ref(false)
const page = ref(1)
const pageSize = ref(PER_PAGE)
const selected = ref<string[]>([])
const bulkBusy = ref(false)
const bulkResult = ref<string | null>(null)
const mailOpen = ref(false)
const exporting = useSubmit()
const startingPlan = useSubmit()

const planOpen = ref(false)
const plans = ref<PlanRow[]>([])
const plansError = ref<string | null>(null)
const plansLoading = ref(false)
const planSearch = ref('')

/** The list shows deleted quotes: those can only be brought back. */
const showsDeleted = computed(() => archive.value === 'verwijderd')

const columns = computed(() => [
  ...(showsDeleted.value ? [] : [{ key: 'select', label: '' }]),
  { key: 'number', label: 'Nummer', sortable: true },
  { key: 'title', label: 'Omschrijving', sortable: true },
  ...(allUsers.value ? [{ key: 'owner', label: 'Gebruiker' }] : []),
  { key: 'kind', label: 'Soort', sortable: true },
  { key: 'status', label: 'Status', sortable: true },
  { key: 'excl', label: 'Excl. btw', align: 'right' as const, sortable: true },
  { key: 'incl', label: 'Incl. btw', align: 'right' as const, sortable: true },
  { key: 'valid', label: 'Geldig tot', sortable: true },
  { key: 'updated', label: 'Laatst gewijzigd', sortable: true },
  ...(showsDeleted.value ? [{ key: 'restore', label: '' }] : []),
])

/** The chosen sort of the table; the server sorts, so a new choice reloads from page 1. */
const sort = ref<SortState | undefined>(undefined)

const cards = computed(() => {
  const figures = stats.value
  if (figures === null) return []
  return [
    { value: String(total.value), label: total.value === 1 ? 'offerte' : 'offertes' },
    { value: formatCents(figures.open_cents), label: `openstaand (${String(figures.open_count)}), excl. btw` },
    { value: formatCents(figures.won_cents), label: `akkoord (${String(figures.won_count)}), excl. btw` },
  ]
})

const allSelected = computed(() => quotes.value.length > 0 && quotes.value.every((quote) => selected.value.includes(quote.id)))
const chosen = computed(() => quotes.value.filter((quote) => selected.value.includes(quote.id)))
/** Still open: a draft or a sent quote that is not turned into an order or invoice. */
const isOpen = (quote: QuoteSummary): boolean => (quote.status === 'concept' || quote.status === 'verzonden') && !quote.invoiced
const closable = computed(() => chosen.value.filter(isOpen))
/** Only concepts go out in bulk: a quote that was already sent never mails the customer twice by accident. */
const mailable = computed(() => chosen.value.filter((quote) => quote.status === 'concept'))
const filteredPlans = computed(() => {
  const term = planSearch.value.trim().toLowerCase()
  return plans.value.filter((plan) => term === '' || [plan.title, plan.customer, plan.address, plan.owner?.displayName ?? ''].some((value) => value.toLowerCase().includes(term)))
})

const momentFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'Europe/Amsterdam', dateStyle: 'medium', timeStyle: 'short' })

/** A timestamp of the API as Dutch date and time. */
function moment(value: string | null): string {
  return value === null ? '' : momentFormat.format(new Date(value))
}

/** The pill text: an unanswered quote past its date reads "Verlopen". */
function statusText(quote: QuoteSummary): string {
  if (quote.invoiced) return 'Omgezet'
  if (quote.status === 'concept' && quote.source === 'webshop') return 'Concept – te beoordelen'
  return quote.status === 'verzonden' && quote.expired ? 'Verlopen' : quote.status_label
}

function toggleAll(on: boolean): void {
  selected.value = on ? quotes.value.map((quote) => quote.id) : []
}

function toggle(id: string, on: boolean): void {
  selected.value = on ? [...selected.value, id] : selected.value.filter((other) => other !== id)
}

// Only the answer of the newest request counts: an older, slower answer never overwrites a newer search.
let requestNumber = 0

/** Aborts the loads of this screen when the user leaves it. */
const leaveSignal = useLeaveSignal()

async function load(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const result = await fetchQuotes({ search: search.value, status: status.value, source: source.value, kind: kind.value, archive: archive.value, all: allUsers.value, sort: sort.value, page: page.value }, undefined, leaveSignal)
    if (current !== requestNumber) return
    quotes.value = result.data
    total.value = result.total
    stats.value = result.stats
    selected.value = []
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
watch([status, source, kind, archive, allUsers, sort], () => {
  if (page.value === 1) void load()
  else page.value = 1
})
watch(page, () => {
  void load()
})

/** A link of the dashboard opens the list on a filter (`?status=`), over all users as the task counts them. */
function applyStatusQuery(): boolean {
  const wanted = STATUS_FILTERS.find((option) => option.value !== '' && option.value === route.query.status)
  if (wanted === undefined || (wanted.value === status.value && allUsers.value === seesAll)) return false
  status.value = wanted.value
  allUsers.value = seesAll
  return true
}

watch(() => route.query.status, applyStatusQuery)

onMounted(async () => {
  const planId = route.query.plan
  if (typeof planId === 'string' && planId !== '') {
    await startFromPlan(planId)
    return
  }
  if (applyStatusQuery()) return
  const current = ++requestNumber
  try {
    const firstPage = await quotesPreload.take()
    if (current !== requestNumber) return
    quotes.value = firstPage.data
    total.value = firstPage.total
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

/** Makes a concept quote from a plan and opens it (the planner's "Offerte maken" lands here with `?plan=`). */
async function startFromPlan(planId: string): Promise<void> {
  const created: { id?: string } = {}
  await startingPlan.run(async () => {
    created.id = (await createQuoteFromPlan(planId)).id
  })
  if (created.id) {
    await router.replace({ name: 'quote', params: { id: created.id } })
    return
  }
  loading.value = false
  await router.replace({ name: 'quotes' })
  await load()
}

async function openPlanPicker(): Promise<void> {
  planOpen.value = true
  planSearch.value = ''
  plansError.value = null
  plansLoading.value = true
  try {
    plans.value = (await fetchPlans({ all: allUsers.value })).items
  } catch (error) {
    plansError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    plansLoading.value = false
  }
}

async function pickPlan(plan: PlanRow): Promise<void> {
  planOpen.value = false
  await startFromPlan(plan.id)
}

/** The selected quotes, or without a selection all rows on this page, as an Excel file. */
async function exportList(): Promise<void> {
  const rows = chosen.value.length > 0 ? chosen.value : quotes.value
  await exporting.run(async () => {
    const ExcelJS = await loadExcel()
    const workbook = new ExcelJS.Workbook()
    const sheet = workbook.addWorksheet('Offertes')
    sheet.columns = [
      { header: 'Nummer', width: 16 }, { header: 'Omschrijving', width: 40 }, { header: 'Klant', width: 28 },
      ...(allUsers.value ? [{ header: 'Gebruiker', width: 20 }] : []),
      { header: 'Soort', width: 12 }, { header: 'Status', width: 12 }, { header: 'Excl. btw', width: 14 }, { header: 'Incl. btw', width: 14 },
      { header: 'Geldig tot', width: 13 }, { header: 'Aangemaakt', width: 18 }, { header: 'Laatst gewijzigd', width: 18 },
    ]
    sheet.getRow(1).font = { bold: true }
    sheet.views = [{ state: 'frozen', ySplit: 1 }]
    for (const quote of rows) {
      sheet.addRow([
        quote.number, quote.title ?? '', quote.customer_name, ...(allUsers.value ? [quote.owner?.name ?? ''] : []), QUOTE_KIND_LABELS[quote.kind], statusText(quote),
        quote.excl_cents / 100, quote.total_cents / 100, quote.valid_until ?? '', moment(quote.created_at), moment(quote.updated_at),
      ])
    }
    saveFile(new Blob([await workbook.xlsx.writeBuffer()], { type: XLSX_TYPE }), `offertes_${new Date().toISOString().slice(0, 10)}.xlsx`)
  })
}

/** Mails every selected concept quote with the proposal for the mail; a quote without address is skipped. */
async function mailSelected(): Promise<void> {
  mailOpen.value = false
  bulkBusy.value = true
  bulkResult.value = null
  let done = 0
  const skipped: string[] = []
  for (const quote of mailable.value) {
    try {
      const draft = await fetchMailDraft(quote.id)
      if (draft.to === null || draft.to === '') {
        skipped.push(`${quote.number}: geen e-mailadres`)
        continue
      }
      await sendQuote(quote.id, { to: draft.to, subject: draft.subject, text: draft.text })
      done += 1
    } catch (error) {
      skipped.push(`${quote.number}: ${error instanceof ApiError ? error.userMessage : 'mislukt'}`)
    }
  }
  bulkBusy.value = false
  bulkResult.value = `${String(done)} ${done === 1 ? 'offerte' : 'offertes'} verstuurd${skipped.length > 0 ? `; overgeslagen: ${skipped.join('; ')}` : ''}`
  await load()
}

/** Makes every open selected quote valid for the usual number of days from today. */
async function extendSelected(): Promise<void> {
  bulkBusy.value = true
  bulkResult.value = null
  try {
    const { extended, skipped } = await extendQuotes(closable.value.map((quote) => quote.id))
    bulkResult.value = `${String(extended)} ${extended === 1 ? 'offerte' : 'offertes'} verlengd${skipped.length > 0 ? `; al beantwoord en overgeslagen: ${skipped.join(', ')}` : ''}`
  } catch (error) {
    bulkResult.value = `Verlengen is niet gelukt: ${error instanceof ApiError ? error.userMessage : 'onbekende fout'}`
  }
  bulkBusy.value = false
  await load()
}

/** Brings a deleted quote back. */
async function restore(quote: QuoteSummary): Promise<void> {
  bulkBusy.value = true
  bulkResult.value = null
  try {
    await restoreQuote(quote.id)
    bulkResult.value = `Offerte ${quote.number} is teruggehaald. De oude link naar de klant werkt niet meer; maak zo nodig een nieuwe.`
  } catch (error) {
    bulkResult.value = `Terughalen van ${quote.number} is niet gelukt: ${error instanceof ApiError ? error.userMessage : 'onbekende fout'}`
  }
  bulkBusy.value = false
  await load()
}

/** Closes every open selected quote as rejected. */
async function closeSelected(): Promise<void> {
  bulkBusy.value = true
  bulkResult.value = null
  let done = 0
  const skipped: string[] = []
  for (const quote of closable.value) {
    try {
      await setQuoteStatus(quote.id, 'afgewezen')
      done += 1
    } catch (error) {
      skipped.push(`${quote.number}: ${error instanceof ApiError ? error.userMessage : 'mislukt'}`)
    }
  }
  bulkBusy.value = false
  bulkResult.value = `${String(done)} ${done === 1 ? 'offerte' : 'offertes'} afgesloten als afgewezen${skipped.length > 0 ? `; overgeslagen: ${skipped.join('; ')}` : ''}`
  await load()
}
</script>

<template>
  <UiPageHeader
    title="Offertes"
    subtitle="Bouw een offerte op uit een beregeningsplan: de stuklijst en de arbeid worden overgenomen, daarna pas je prijzen, teksten en klantgegevens aan."
  />

  <UiAlert
    v-if="loadError"
    tone="error"
  >
    De offertes konden niet worden geladen: {{ loadError }}
  </UiAlert>
  <UiAlert
    v-if="startingPlan.error.value"
    tone="error"
  >
    {{ startingPlan.error.value }}
  </UiAlert>

  <SalesStats :items="cards" />

  <div class="sl-filters">
    <UiInput
      id="q-search"
      v-model="search"
      class="grow"
      type="search"
      aria-label="Zoeken"
      placeholder="Zoek op nummer, klant of omschrijving"
      autocomplete="off"
    />
    <UiSelect
      id="q-status"
      v-model="status"
      class="auto"
      aria-label="Status"
      :options="STATUS_FILTERS"
    />
    <UiSelect
      id="q-source"
      v-model="source"
      class="auto"
      aria-label="Bron"
      :options="SOURCE_FILTERS"
    />
    <UiSelect
      id="q-kind"
      v-model="kind"
      class="auto"
      aria-label="Soort"
      :options="KIND_FILTERS"
    />
    <label
      v-if="seesAll"
      class="qt-check"
    >
      <input
        v-model="allUsers"
        class="sl-check"
        type="checkbox"
      >
      Van alle gebruikers
    </label>
    <UiButton
      v-if="can('offertes.bewerken+plannen.inzien')"
      variant="primary"
      :busy="startingPlan.busy.value"
      @click="openPlanPicker"
    >
      Nieuwe offerte uit plan
    </UiButton>
    <UiButton v-if="can('offertes.bewerken')" @click="router.push({ name: 'quote', params: { id: 'nieuw' } })">
      Lege offerte
    </UiButton>
    <UiButton v-if="can('instellingen.inzien')" @click="router.push({ name: 'quote-settings' })">
      Bedrijfsgegevens
    </UiButton>
    <UiButton
      :busy="exporting.busy.value"
      @click="exportList"
    >
      {{ chosen.length > 0 ? `Exporteer selectie (${String(chosen.length)}) naar Excel` : 'Exporteer naar Excel' }}
    </UiButton>
    <UiSelect
      id="q-archive"
      v-model="archive"
      class="auto"
      aria-label="Archief"
      :options="archiveOptions"
    />
  </div>

  <div
    v-if="selected.length > 0"
    class="sl-bulk"
  >
    <b>{{ selected.length }} geselecteerd</b>
    <UiButton
      v-if="can('offertes.versturen')"
      class="small"
      variant="primary"
      :disabled="mailable.length === 0 || mailable.length > MAX_BULK_MAIL"
      :busy="bulkBusy"
      @click="mailOpen = true"
    >
      {{ mailable.length > MAX_BULK_MAIL ? `Versturen per e-mail (max. ${String(MAX_BULK_MAIL)})` : `Versturen per e-mail (${String(mailable.length)})` }}
    </UiButton>
    <UiButton
      v-if="can('offertes.bewerken')"
      class="small"
      :disabled="closable.length === 0"
      :busy="bulkBusy"
      @click="extendSelected"
    >
      Geldigheid verlengen ({{ closable.length }})
    </UiButton>
    <UiButton
      v-if="can('offertes.bewerken')"
      class="small"
      :disabled="closable.length === 0"
      :busy="bulkBusy"
      @click="closeSelected"
    >
      Afsluiten als afgewezen ({{ closable.length }})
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
      :rows="quotes"
      :row-key="(quote) => quote.id"
      :row-to="showsDeleted ? undefined : (quote) => ({ name: 'quote', params: { id: quote.id } })"
      caption="Offertes"
      :empty="loading ? 'Offertes laden…' : showsDeleted ? 'Geen verwijderde offertes.' : status ? 'Geen offertes met deze status.' : 'Nog geen offertes. Kies Nieuwe offerte uit plan om de stuklijst van een beregeningsplan over te nemen.'"
    >
      <template #head-select>
        <input
          class="sl-check"
          type="checkbox"
          aria-label="Alle zichtbare offertes selecteren"
          :checked="allSelected"
          @change="toggleAll(($event.target as HTMLInputElement).checked)"
        >
      </template>
      <template #cell-select="{ row }">
        <input
          class="sl-check"
          type="checkbox"
          :aria-label="`Offerte ${row.number} selecteren`"
          :checked="selected.includes(row.id)"
          @change="toggle(row.id, ($event.target as HTMLInputElement).checked)"
        >
      </template>
      <template #cell-restore="{ row }">
        <UiButton
          v-if="row.deleted_at"
          class="small"
          :busy="bulkBusy"
          :aria-label="`Offerte ${row.number} terughalen`"
          @click="restore(row)"
        >
          Terughalen
        </UiButton>
      </template>
      <template #cell-number="{ row }">
        <template v-if="row.deleted_at">
          {{ row.number }}
        </template>
        <RouterLink
          v-else
          class="sl-name"
          :to="{ name: 'quote', params: { id: row.id } }"
        >
          {{ row.number }}
        </RouterLink>
      </template>
      <template #cell-title="{ row }">
        <span class="sl-wrap">{{ row.title ?? '' }}</span>
        <span
          v-if="row.customer_name"
          class="qt-sub sl-wrap"
        >{{ row.customer_name }}</span>
      </template>
      <template #cell-owner="{ row }">
        {{ row.owner?.name ?? '–' }}
      </template>
      <template #cell-kind="{ row }">
        {{ QUOTE_KIND_LABELS[row.kind] }}
      </template>
      <template #cell-status="{ row }">
        <UiPill :tone="statusTone(row)">
          {{ statusText(row) }}
        </UiPill>
        <span
          v-if="row.status === 'verzonden' && row.viewed_at"
          class="qt-sub"
        >bekeken</span>
        <span
          v-if="row.source === 'webshop'"
          class="qt-sub"
        >Webshop-aanvraag</span>
        <span
          v-if="row.archived_at"
          class="qt-sub"
        >Gearchiveerd</span>
      </template>
      <template #cell-excl="{ row }">
        {{ formatCents(row.excl_cents) }}
      </template>
      <template #cell-incl="{ row }">
        {{ formatCents(row.total_cents) }}
      </template>
      <template #cell-valid="{ row }">
        {{ quoteDate(row.valid_until) }}
      </template>
      <template #cell-updated="{ row }">
        {{ moment(row.updated_at) }}
      </template>
    </UiTable>
    <UiPager
      v-model:page="page"
      v-model:page-size="pageSize"
      :total="total"
      :page-sizes="[PER_PAGE]"
      unit="offertes"
      simple
    />
  </div>

  <UiDialog
    v-model:open="mailOpen"
    title="Offertes versturen"
  >
    <p>
      {{ mailable.length }} {{ mailable.length === 1 ? 'concept-offerte' : 'concept-offertes' }} nu per e-mail versturen aan de klant? Elke klant krijgt het standaardbericht met de link om de offerte te bekijken en akkoord te geven.
      Offertes zonder geldig e-mailadres worden overgeslagen.
    </p>
    <template #actions>
      <UiButton @click="mailOpen = false">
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
    v-model:open="planOpen"
    title="Offerte uit een plan"
  >
    <p class="qt-sub">
      Kies het beregeningsplan. De stuklijst (materialen) en een schatting van de arbeid worden als regels overgenomen; alles is daarna aan te passen.
    </p>
    <UiInput
      id="pp-search"
      v-model="planSearch"
      type="search"
      aria-label="Zoek op projectnaam of klant"
      placeholder="Zoek op projectnaam of klant"
      autocomplete="off"
    />
    <UiAlert
      v-if="plansError"
      tone="error"
    >
      {{ plansError }}
    </UiAlert>
    <p
      v-if="plansLoading"
      class="qt-sub"
    >
      Laden…
    </p>
    <p
      v-else-if="filteredPlans.length === 0"
      class="qt-sub"
    >
      {{ plans.length > 0 ? 'Geen plannen gevonden.' : 'Nog geen plannen. Teken eerst een tuin in de beregeningsplanner.' }}
    </p>
    <ul class="qt-picks">
      <li
        v-for="plan in filteredPlans"
        :key="plan.id"
      >
        <button
          type="button"
          class="qt-pick"
          :disabled="plan.review.status !== 'goedgekeurd'"
          :title="plan.review.status === 'goedgekeurd' ? undefined : 'Nog niet goedgekeurd'"
          @click="pickPlan(plan)"
        >
          <b>{{ plan.title }}</b>
          <span
            v-if="plan.review.status !== 'goedgekeurd'"
            class="qt-sub"
          >{{ plan.review.status === 'ter_controle' ? 'Ter controle' : 'Concept' }}: eerst goedkeuren</span>
          <span class="qt-sub">{{ [plan.customer, plan.address].filter(Boolean).join(' · ') || 'Geen klant ingevuld' }}</span>
          <span class="qt-sub">{{ plan.summary.sprinklers }} sproeiers · {{ plan.summary.zones }} zones · {{ Math.round(plan.summary.totalM2) }} m²</span>
        </button>
      </li>
    </ul>
    <template #actions>
      <UiButton @click="planOpen = false">
        Sluiten
      </UiButton>
    </template>
  </UiDialog>
</template>
