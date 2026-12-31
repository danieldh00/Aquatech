<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { RouterLink, useRouter } from 'vue-router'

import { heldBackText } from '@/api/archief'
import { ApiError } from '@/api/errors'
import { can } from '@/session'
import { saveFile } from '@/utils/save-file'
import {
  archiveWorkOrders,
  downloadWorkOrderList,
  fetchDeletedWorkOrders,
  fetchWorkOrders,
  linkWorkOrderCustomers,
  restoreWorkOrder,
  STATUS_LABELS,
  WORK_ORDER_STATUSES,
  type WorkOrderCounts,
  PER_PAGE,
  statusTone,
  workOrderDate,
  workOrdersPreload,
  type ArchiveMode,
  type StatusFilter,
  type WorkOrderItem,
} from '@/api/workorders'
import { KIND_FILTERS, QUOTE_KIND_LABELS } from '@/api/quote-installation'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import type { SortState } from '@/components/ui/sort'
import UiTable from '@/components/ui/UiTable.vue'

import './workorders.css'
import { useLeaveSignal } from '@/composables/useLeaveSignal'
import { choiceField, flagField, rowSortField, textField, useListAddress } from '@/composables/useListAddress'
import { partKindField, usePartKind } from '@/composables/usePartKind'

/**
 * Werkorders (ADR 0080): the work orders, open ones first by planned date, with search, status and "only mine".
 */

const router = useRouter()

const workOrders = ref<WorkOrderItem[]>([])
const total = ref(0)
const loading = ref(true)
const loadError = ref<string | null>(null)
const search = ref('')
const status = ref<StatusFilter>('open_all')
const salesKind = usePartKind()
const mine = ref(false)
const includeFinished = ref(false)
const unlinkedOnly = ref(false)
const archive = ref<ArchiveMode>('verberg')
const selected = ref<Set<string>>(new Set())
const counts = ref<WorkOrderCounts | null>(null)
const trash = ref<WorkOrderItem[] | null>(null)
const notice = ref<string | null>(null)
const page = ref(1)
const pageSize = ref(PER_PAGE)

/** Same list as the old app: open ones first, then every single status. */
const STATUS_OPTIONS = [
  { value: 'open_all', label: 'Openstaand' },
  ...WORK_ORDER_STATUSES.map((value) => ({ value, label: STATUS_LABELS[value] })),
]

const baseColumns = [
  { key: 'number', label: 'Nummer', sortable: true },
  { key: 'customer', label: 'Klant en klus', sortable: true },
  { key: 'planned', label: 'Gepland', sortable: true },
  { key: 'assignee', label: 'Uitvoerder', sortable: true },
  { key: 'kind', label: 'Soort' },
  { key: 'status', label: 'Status', sortable: true },
  { key: 'progress', label: 'Voortgang', sortable: true },
  { key: 'hours', label: 'Uren', align: 'right' as const, sortable: true },
  { key: 'updated', label: 'Laatst gewijzigd', sortable: true },
]

const sort = ref<SortState | undefined>(undefined)

/** The value a column sorts on. */
function sortValue(item: WorkOrderItem, key: string): string | number {
  switch (key) {
    case 'number': return item.number
    case 'customer': return item.customer_name ?? ''
    case 'planned': return item.planned_date ?? ''
    case 'assignee': return item.assignee_name ?? ''
    case 'status': return item.status_label
    case 'progress': return item.progress.pct
    case 'hours': return item.logged.minutes
    default: return item.updated_at ?? ''
  }
}

/** The loaded page in the chosen order (like the old app: numbers and dates start high, text starts A-Z). */
const sorted = computed(() => {
  const current = sort.value
  if (!current) return workOrders.value
  const factor = current.direction === 'asc' ? 1 : -1
  return [...workOrders.value].sort((left, right) => {
    const a = sortValue(left, current.key)
    const b = sortValue(right, current.key)
    return (typeof a === 'number' && typeof b === 'number' ? a - b : String(a).localeCompare(String(b), 'nl')) * factor
  })
})

const canPlan = can('planning.bewerken')
const canLink = can('klanten.bewerken+werkorders.bewerken')
const canArchive = can('systeem.volledig')
const ARCHIVE_OPTIONS = [
  { value: 'verberg', label: 'Archief verbergen' },
  { value: 'toon', label: 'Archief ook tonen' },
  { value: 'alleen', label: 'Alleen archief' },
]

const columns = computed(() => (canArchive ? [{ key: 'select', label: 'Kies' }, ...baseColumns] : baseColumns))

/** The five tiles of the old overview. */
const tiles = computed(() => {
  const value = counts.value
  if (value === null) return []
  return [
    { count: value.open, label: 'nieuw, nog niet gepland' },
    { count: value.gepland, label: 'gepland' },
    { count: value.soon, label: 'de komende 7 dagen' },
    { count: value.bezig, label: 'in uitvoering' },
    { count: value.gereed, label: 'gereed' },
  ]
})

/** The status the server gets: "Ook gereed en geannuleerd" widens the open list to all statuses. */
function statusQuery(): StatusFilter {
  return status.value === 'open_all' && includeFinished.value ? '' : status.value
}

function currentQuery() {
  return { search: search.value, status: statusQuery(), mine: mine.value, unlinked: unlinkedOnly.value, archive: archive.value, salesKind: salesKind.value }
}

// Only the answer of the newest request counts.
let requestNumber = 0

/** Aborts the loads of this screen when the user leaves it. */
const leaveSignal = useLeaveSignal()

async function load(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const result = await fetchWorkOrders({ ...currentQuery(), page: page.value, perPage: pageSize.value }, undefined, leaveSignal)
    if (current !== requestNumber) return
    workOrders.value = result.data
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

const { filtered } = useListAddress({
  zoek: textField(search),
  status: choiceField(status, STATUS_OPTIONS),
  soort: partKindField(salesKind),
  mijn: flagField(mine),
  ook_gereed: flagField(includeFinished),
  zonder_klant: flagField(unlinkedOnly),
  archief: choiceField(archive, ARCHIVE_OPTIONS),
  sorteer: rowSortField(sort, () => baseColumns),
}, { page, pageSize, load })
watch([status, salesKind, mine, includeFinished, unlinkedOnly, archive], () => {
  selected.value = new Set()
})

onMounted(async () => {
  // The page loaded ahead is the plain first page.
  if (filtered) {
    await load()
    return
  }
  const current = ++requestNumber
  try {
    const firstPage = await workOrdersPreload.take()
    if (current !== requestNumber) return
    workOrders.value = firstPage.data
    total.value = firstPage.total
    counts.value = firstPage.counts ?? null
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    if (current === requestNumber) loading.value = false
  }
})

/** "13 dec 2026"; empty when the work order has no date. */
function plannedDay(workOrder: WorkOrderItem): string {
  return workOrder.planned_date === null ? '' : workOrderDate(workOrder.planned_date)
}

/** "08:00–16:30 uur · 2 dagen". */
function plannedTimes(workOrder: WorkOrderItem): string {
  if (!workOrder.start_time) return ''
  const range = workOrder.end_time ? `${workOrder.start_time}–${workOrder.end_time}` : workOrder.start_time
  return `${range} uur${workOrder.days > 1 ? ` · ${String(workOrder.days)} dagen` : ''}`
}

const APPOINTMENT_LABELS: Record<string, { label: string; tone: 'info' | 'success' | 'danger' }> = {
  wacht: { label: 'Aangeboden aan klant', tone: 'info' },
  bevestigd: { label: 'Bevestigd door klant', tone: 'success' },
  ander_moment: { label: 'Klant vraagt ander moment', tone: 'danger' },
}

/** Hours as in the old list: "32,25 u". */
function hoursText(value: number): string {
  return `${String(value).replace('.', ',')} u`
}

function updatedText(value: string | null): string {
  return value === null ? '' : new Date(value).toLocaleString('nl-NL', { dateStyle: 'medium', timeStyle: 'short' })
}

async function exportList(): Promise<void> {
  try {
    const file = await downloadWorkOrderList(currentQuery())
    saveFile(file.blob, file.filename)
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Exporteren mislukt'
  }
}

async function linkByName(): Promise<void> {
  try {
    const result = await linkWorkOrderCustomers()
    notice.value = result.linked > 0
      ? `${String(result.linked)} werkorder(s) gekoppeld. ${String(result.ambiguous)} met meerdere klanten van dezelfde naam, ${String(result.unmatched)} zonder passende klant: die koppel je zelf in de werkorder.`
      : 'Geen werkorder gevonden met een eenduidige klantnaam. Koppel ze zelf in de werkorder.'
    await load()
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Koppelen mislukt'
  }
}

/** Ticks or unticks one row for archiving. */
function toggleSelected(id: string): void {
  const next = new Set(selected.value)
  if (next.has(id)) next.delete(id)
  else next.add(id)
  selected.value = next
}

/** Archives (or restores) the ticked work orders and reloads the list. */
async function archiveSelected(restore: boolean): Promise<void> {
  try {
    const result = await archiveWorkOrders([...selected.value], restore)
    const held = result.held_back ?? 0
    const open = result.skipped - held
    notice.value = restore
      ? `${String(result.changed)} werkorder(s) teruggehaald uit het archief.`
      : `${String(result.changed)} werkorder(s) gearchiveerd.${held > 0 ? ` ${heldBackText(held)}` : ''}${open > 0 ? ` ${String(open)} overgeslagen: alleen werkorders met status Gereed of Geannuleerd kunnen in het archief.` : ''}`
    selected.value = new Set()
    await load()
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Archiveren mislukt'
  }
}

async function toggleTrash(): Promise<void> {
  if (trash.value !== null) {
    trash.value = null
    return
  }
  try {
    trash.value = (await fetchDeletedWorkOrders()).data
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'De prullenbak kon niet worden geladen'
  }
}

async function restore(id: string): Promise<void> {
  try {
    await restoreWorkOrder(id)
    trash.value = (await fetchDeletedWorkOrders()).data
    await load()
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Terugzetten mislukt'
  }
}
</script>

<template>
  <section class="wo-intro">
    <h1>Werkorders</h1>
    <p>
      Maak een werkorder van een geaccordeerde offerte of een bestelling, of begin met een lege: het uitvoeringsplan met werkstappen en uren, de zone-indeling uit het plan en de materiaallijst.
      Plan de klus in, wijs hem toe en vink af wat klaar is.
    </p>
  </section>

  <div class="wo-stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De werkorders konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <UiAlert
      v-if="notice"
      tone="info"
    >
      {{ notice }}
    </UiAlert>

    <div
      v-if="tiles.length"
      class="wo-tiles"
    >
      <div
        v-for="tile in tiles"
        :key="tile.label"
        class="wo-tile"
      >
        <b>{{ tile.count }}</b>
        <span>{{ tile.label }}</span>
      </div>
    </div>

    <div class="wo-filters">
      <UiInput
        id="wo-search"
        v-model="search"
        type="search"
        aria-label="Zoeken"
        placeholder="Zoek op nummer, klant, adres, offerte of bestelling"
        autocomplete="off"
      />
      <UiSelect
        id="wo-status"
        v-model="status"
        aria-label="Status"
        :options="STATUS_OPTIONS"
      />
      <UiSelect
        id="wo-kind"
        v-model="salesKind"
        aria-label="Soort"
        :options="KIND_FILTERS"
      />
      <UiSelect
        v-if="canArchive"
        id="wo-archive"
        v-model="archive"
        aria-label="Archief"
        :options="ARCHIVE_OPTIONS"
      />
      <label class="wo-check">
        <input
          v-model="mine"
          type="checkbox"
        >
        Alleen aan mij toegewezen
      </label>
      <label class="wo-check">
        <input
          v-model="includeFinished"
          type="checkbox"
        >
        Ook gereed en geannuleerd
      </label>
      <label
        v-if="(counts?.unlinked ?? 0) > 0"
        class="wo-check"
      >
        <input
          v-model="unlinkedOnly"
          type="checkbox"
        >
        Alleen zonder klantrecord ({{ counts?.unlinked }})
      </label>
    </div>
    <div class="wo-buttons">
      <UiButton
        v-if="(counts?.unlinked ?? 0) > 0 && canLink"
        title="Koppelt werkorders aan een klant als de naam precies bij één klant past"
        @click="linkByName"
      >
        Koppel op naam
      </UiButton>
      <UiButton
        v-if="can('werkorders.bewerken')"
        variant="primary"
        @click="router.push({ name: 'workorder', params: { id: 'nieuw' } })"
      >
        + Nieuwe werkorder
      </UiButton>
      <UiButton
        v-if="canPlan"
        title="Verwijderde werkorders bekijken en terugzetten"
        @click="toggleTrash"
      >
        Prullenbak
      </UiButton>
      <template v-if="canArchive && selected.size > 0">
        <span class="wo-plain">{{ selected.size }} geselecteerd</span>
        <UiButton
          v-if="archive !== 'alleen'"
          @click="archiveSelected(false)"
        >
          Archiveren
        </UiButton>
        <UiButton
          v-if="archive !== 'verberg'"
          @click="archiveSelected(true)"
        >
          Terughalen
        </UiButton>
      </template>
      <UiButton @click="exportList">
        Exporteer naar Excel
      </UiButton>
      <UiButton @click="router.push({ name: 'timesheet' })">
        Urenstaat
      </UiButton>
      <UiButton v-if="can('planning.inzien')" @click="router.push({ name: 'planning' })">
        Planning
      </UiButton>
    </div>

    <div
      class="wo-list"
      :aria-busy="loading ? 'true' : 'false'"
    >
      <UiTable
        v-model:sort="sort"
        :columns="columns"
        :rows="sorted"
        :row-key="(workOrder) => workOrder.id"
        :row-to="(workOrder) => ({ name: 'workorder', params: { id: workOrder.id } })"
        caption="Werkorders"
        :empty="loading ? 'Werkorders laden…' : 'Geen werkorders gevonden.'"
      >
        <template #cell-select="{ row }">
          <input
            type="checkbox"
            class="wo-select"
            :checked="selected.has(row.id)"
            :aria-label="`Kies ${row.number}`"
            @change="toggleSelected(row.id)"
          >
        </template>
        <template #cell-number="{ row }">
          <RouterLink
            class="wo-name"
            :to="{ name: 'workorder', params: { id: row.id } }"
          >
            {{ row.number }}
          </RouterLink>
          <span
            v-if="row.quote_number || row.web_order_number"
            class="wo-sub"
          >{{ [row.quote_number, row.web_order_number].filter(Boolean).join(' · ') }}</span>
        </template>
        <template #cell-customer="{ row }">
          <span class="wo-plain">{{ row.customer_name || '–' }}</span>
          <span
            v-if="!row.customer_id && row.status !== 'gereed' && row.status !== 'geannuleerd'"
            class="wo-unlinked"
          >Niet gekoppeld</span>
          <UiPill v-if="row.archived">
            Archief
          </UiPill>
          <span class="wo-sub">{{ row.title }}</span>
          <span
            v-if="row.address"
            class="wo-sub"
          >{{ row.address }}</span>
        </template>
        <template #cell-planned="{ row }">
          <template v-if="row.planned_date !== null">
            <span class="wo-plain">{{ plannedDay(row) }}</span>
            <span
              v-if="plannedTimes(row)"
              class="wo-sub"
            >{{ plannedTimes(row) }}</span>
            <UiPill
              v-if="row.appointment_state && APPOINTMENT_LABELS[row.appointment_state]"
              :tone="APPOINTMENT_LABELS[row.appointment_state]?.tone"
            >
              {{ APPOINTMENT_LABELS[row.appointment_state]?.label }}
            </UiPill>
          </template>
          <span
            v-else
            class="wo-sub"
          >Nog niet</span>
        </template>
        <template #cell-assignee="{ row }">
          {{ row.assignee_name || '–' }}
        </template>
        <template #cell-kind="{ row }">
          {{ row.sales_kind ? QUOTE_KIND_LABELS[row.sales_kind] : '' }}
        </template>
        <template #cell-status="{ row }">
          <UiPill :tone="statusTone(row.status)">
            {{ row.status_label }}
          </UiPill>
        </template>
        <template #cell-progress="{ row }">
          <span
            class="wo-bar"
            :title="`${row.progress.done} van ${row.progress.steps} stappen klaar`"
          ><span :style="{ width: `${row.progress.pct}%` }" /></span>
          <span class="wo-sub">{{ row.progress.done }}/{{ row.progress.steps }} stappen</span>
        </template>
        <template #cell-hours="{ row }">
          {{ hoursText(row.progress.hours) }}
          <span
            v-if="row.logged.minutes > 0"
            class="wo-sub"
          >{{ hoursText(row.logged.minutes / 60) }} geboekt</span>
        </template>
        <template #cell-updated="{ row }">
          {{ updatedText(row.updated_at) }}
        </template>
      </UiTable>
      <UiPager
        v-model:page="page"
        v-model:page-size="pageSize"
        :total="total"
      />
    </div>

    <UiCard v-if="trash !== null">
      <h2>Prullenbak</h2>
      <p class="wo-sub">
        Verwijderde werkorders. Terugzetten brengt de werkorder en zijn voorraadreservering terug.
      </p>
      <p v-if="trash.length === 0">
        De prullenbak is leeg.
      </p>
      <UiTable
        v-else
        :columns="[{ key: 'number', label: 'Nummer' }, { key: 'customer_name', label: 'Klant' }, { key: 'title', label: 'Titel' }, { key: 'quote_number', label: 'Offerte' }, { key: 'deleted', label: '' }]"
        :rows="trash"
        :row-key="(workOrder) => workOrder.id"
        caption="Prullenbak"
      >
        <template #cell-deleted="{ row }">
          <UiButton @click="restore(row.id)">
            Terugzetten
          </UiButton>
        </template>
      </UiTable>
    </UiCard>
  </div>
</template>
