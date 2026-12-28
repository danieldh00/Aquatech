<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import {
  COPY_STORAGE_KEY,
  fetchPlan,
  fetchPlanHistory,
  fetchPlans,
  fetchPlanSnapshot,
  HISTORY_ACTIONS,
  plannerUrl,
  plansPreload,
  purgePlan,
  REVIEW_STATUSES,
  reviewPlan,
  type ArchiveMode,
  type HistoryEntry,
  type PlanRow,
  type ReviewStatus,
} from '@/api/plans'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { loadExcel, XLSX_TYPE } from '@/planner/excel'
import { can, session } from '@/session'
import { saveFile } from '@/utils/save-file'
import type { SortState } from '@/components/ui/sort'
import { choiceField, flagField, idField, rowSortField, textField, useListAddress } from '@/composables/useListAddress'

/**
 * Plannenoverzicht: the own plans, or with plannen.alle every plan of the organisation. Details per plan with opening in
 * the planner, approving (plannen.goedkeuren), the timeline and purging for good (plannen.volledig). Excel export of what is
 * shown. Same screen as plannen/ of the old app.
 */

const AREA_LABELS: Readonly<Record<string, string>> = {
  lawn: 'Gazon', bed: 'Beplanting', hedge: 'Haag', planter: 'Plantenbak', wet: 'Mag nat worden', dry: 'Moet droog blijven',
}

const team = can('plannen.alle')
const approver = can('plannen.goedkeuren')
const admin = can('plannen.volledig+plannen.alle')
const quotes = can('offertes.bewerken')

const plans = ref<PlanRow[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)
const truncated = ref(false)
const notice = ref<string | null>(null)

const search = ref('')
const owner = ref('')
const review = ref<ReviewStatus | ''>('')
const archive = ref<ArchiveMode>('verberg')
const withDeleted = ref(false)
const sort = ref<SortState | undefined>(undefined)

const selected = ref<PlanRow | null>(null)
const detailOpen = ref(false)
const history = ref<HistoryEntry[] | null>(null)
const historyError = ref<string | null>(null)
const busy = ref(false)
const actionError = ref<string | null>(null)
const confirmPurge = ref(false)

const reviewOptions = [{ value: '', label: 'Alle statussen' }, ...REVIEW_STATUSES.map((status) => ({ value: status.value, label: status.label }))]
const archiveOptions = [
  { value: 'verberg', label: 'Zonder archief' },
  { value: 'alleen', label: 'Alleen archief' },
  { value: 'alles', label: 'Alles' },
]

const columns = computed(() => [
  { key: 'title', label: 'Projectnaam' },
  { key: 'address', label: 'Adres' },
  ...(team ? [{ key: 'owner', label: 'Gebruiker' }] : []),
  { key: 'status', label: 'Status' },
  { key: 'lawn', label: 'Gazon m²', align: 'right' as const },
  { key: 'm2', label: 'Totaal m²', align: 'right' as const },
  { key: 'areas', label: 'Vlakken', align: 'right' as const },
  { key: 'sprinklers', label: 'Sproeiers', align: 'right' as const },
  { key: 'zones', label: 'Zones', align: 'right' as const },
  { key: 'created', label: 'Aangemaakt' },
])

const ownerOptions = computed(() => {
  const owners = new Map<string, string>()
  for (const plan of plans.value) if (plan.owner) owners.set(plan.owner.id, plan.owner.displayName)
  return [{ value: '', label: 'Alle gebruikers' }, ...[...owners].sort((left, right) => left[1].localeCompare(right[1], 'nl')).map(([value, label]) => ({ value, label }))]
})

const visible = computed(() => {
  const words = search.value.trim().toLowerCase().split(/\s+/).filter(Boolean)
  return plans.value.filter((plan) => {
    if (owner.value !== '' && plan.owner?.id !== owner.value) return false
    const text = `${plan.title} ${plan.customer} ${plan.address} ${plan.owner?.displayName ?? ''}`.toLowerCase()
    return words.every((word) => text.includes(word))
  })
})

const stats = computed(() => ({
  count: visible.value.length,
  inReview: visible.value.filter((plan) => plan.review.status === 'ter_controle').length,
  m2: visible.value.reduce((sum, plan) => sum + plan.summary.totalM2, 0),
  lawn: visible.value.reduce((sum, plan) => sum + (plan.summary.m2ByType.lawn ?? 0), 0),
  sprinklers: visible.value.reduce((sum, plan) => sum + plan.summary.sprinklers, 0),
  owners: new Set(visible.value.flatMap((plan) => (plan.owner ? [plan.owner.id] : []))).size,
}))

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : error instanceof Error ? error.message : 'Onbekende fout'
}

function when(iso: string | null): string {
  return iso === null ? '–' : new Date(iso).toLocaleString('nl-NL', { dateStyle: 'medium', timeStyle: 'short' })
}

function number(value: number): string {
  return value.toLocaleString('nl-NL', { maximumFractionDigits: 1 })
}

function statusLabel(status: string): string {
  return REVIEW_STATUSES.find((item) => item.value === status)?.label ?? status
}

function statusTone(status: string): 'neutral' | 'warning' | 'success' {
  return status === 'goedgekeurd' ? 'success' : status === 'ter_controle' ? 'warning' : 'neutral'
}

function isOwn(plan: PlanRow): boolean {
  return plan.owner === null || plan.owner.id === session.user?.id
}

let requestNumber = 0

async function load(first = false): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  loadError.value = null
  try {
    const query = { all: team, review: review.value, archive: archive.value, deleted: admin && withDeleted.value }
    const result = first && team && review.value === '' && archive.value === 'verberg' && !withDeleted.value ? await plansPreload.take() : await fetchPlans(query)
    if (current !== requestNumber) return
    plans.value = result.items
    truncated.value = result.truncated
  } catch (error) {
    if (current === requestNumber) loadError.value = errorText(error)
  } finally {
    if (current === requestNumber) loading.value = false
  }
}

onMounted(() => void load(true))
useListAddress({
  zoek: { ...textField(search), local: true },
  gebruiker: { ...idField(owner), local: true },
  status: choiceField(review, reviewOptions),
  archief: choiceField(archive, archiveOptions),
  verwijderd: flagField(withDeleted),
  sorteer: rowSortField(sort, () => columns.value),
}, { load: () => load() })

/** Whether this plan is (still) the one in the details: an answer can come when another one is open. */
function isSelected(plan: PlanRow): boolean {
  return selected.value?.id === plan.id
}

async function showDetail(plan: PlanRow): Promise<void> {
  selected.value = plan
  actionError.value = null
  confirmPurge.value = false
  history.value = null
  historyError.value = null
  detailOpen.value = true
  if (!admin) return
  try {
    const entries = await fetchPlanHistory(plan.id)
    if (isSelected(plan)) history.value = entries
  } catch (error) {
    if (isSelected(plan)) historyError.value = errorText(error)
  }
}

/** Opens the plan in the planner: an own plan, or as approver; otherwise (or on request) a copy. */
async function openPlan(plan: PlanRow, copy = false): Promise<void> {
  if (!copy && (isOwn(plan) || approver)) {
    window.location.assign(plannerUrl(plan.id))
    return
  }
  busy.value = true
  try {
    const full = await fetchPlan(plan.id)
    sessionStorage.setItem(COPY_STORAGE_KEY, JSON.stringify(full.data))
    window.location.assign(plannerUrl(null))
  } catch (error) {
    actionError.value = `Kan het plan niet openen: ${errorText(error)}`
  } finally {
    busy.value = false
  }
}

async function toggleApproval(plan: PlanRow): Promise<void> {
  const approve = plan.review.status !== 'goedgekeurd'
  busy.value = true
  actionError.value = null
  try {
    plan.review = await reviewPlan(plan, approve)
    notice.value = approve ? `"${plan.title}" is goedgekeurd.` : `De goedkeuring van "${plan.title}" is ingetrokken.`
    if (admin) {
      const entries = await fetchPlanHistory(plan.id)
      if (isSelected(plan)) history.value = entries
    }
  } catch (error) {
    // The plan changed after it was opened: show what is stored now before anyone approves it.
    if (error instanceof ApiError && error.code === 'plan_changed') {
      await load()
      const newest = plans.value.find((row) => row.id === plan.id)
      if (newest !== undefined && isSelected(plan)) await showDetail(newest)
    }
    actionError.value = errorText(error)
  } finally {
    busy.value = false
  }
}

async function purge(plan: PlanRow): Promise<void> {
  if (!confirmPurge.value) {
    confirmPurge.value = true
    return
  }
  busy.value = true
  try {
    await purgePlan(plan.id)
    detailOpen.value = false
    notice.value = `"${plan.title}" is definitief gewist.`
    await load()
  } catch (error) {
    actionError.value = errorText(error)
  } finally {
    busy.value = false
    confirmPurge.value = false
  }
}

/** Opens the planner with an empty plan. */
function openNewPlan(): void {
  window.location.assign('/app/beregening/')
}

/** Starts a quote from an approved plan (the quote screen reads ?plan=). */
function openQuote(plan: PlanRow): void {
  window.location.assign(`/app/offertes/?plan=${encodeURIComponent(plan.id)}`)
}

/** Opens one step of the timeline as a copy (a new plan; the original stays as it is). */
async function openSnapshot(plan: PlanRow, entry: HistoryEntry): Promise<void> {
  busy.value = true
  try {
    sessionStorage.setItem(COPY_STORAGE_KEY, JSON.stringify(await fetchPlanSnapshot(plan.id, entry.id)))
    window.location.assign(plannerUrl(null))
  } catch (error) {
    actionError.value = `Kan deze versie niet openen: ${errorText(error)}`
  } finally {
    busy.value = false
  }
}

const exporting = ref(false)

/** The plans that are shown, as an Excel workbook. */
async function exportExcel(): Promise<void> {
  exporting.value = true
  try {
    const ExcelJS = await loadExcel()
    const workbook = new ExcelJS.Workbook()
    const sheet = workbook.addWorksheet('Plannen')
    sheet.columns = [
      { header: 'Plan', width: 32 }, { header: 'Klant', width: 24 }, { header: 'Adres', width: 32 },
      ...(team ? [{ header: 'Gebruiker', width: 22 }] : []),
      { header: 'Status', width: 14 }, { header: 'Vlakken', width: 9 }, { header: 'm²', width: 9 }, { header: 'Sproeiers', width: 10 },
      { header: 'Zones', width: 8 }, { header: 'Aangemaakt', width: 18 }, { header: 'Gewijzigd', width: 18 },
    ]
    sheet.getRow(1).font = { bold: true }
    sheet.views = [{ state: 'frozen', ySplit: 1 }]
    for (const plan of visible.value) {
      sheet.addRow([
        plan.title, plan.customer, plan.address, ...(team ? [plan.owner?.displayName ?? ''] : []),
        statusLabel(plan.review.status), plan.summary.areas, plan.summary.totalM2, plan.summary.sprinklers, plan.summary.zones,
        plan.createdAt === null ? '' : new Date(plan.createdAt), plan.updatedAt === null ? '' : new Date(plan.updatedAt),
      ])
    }
    const buffer = await workbook.xlsx.writeBuffer()
    saveFile(new Blob([buffer], { type: XLSX_TYPE }), `plannen-${new Date().toISOString().slice(0, 10)}.xlsx`)
  } catch (error) {
    loadError.value = errorText(error)
  } finally {
    exporting.value = false
  }
}
</script>

<template>
  <UiPageHeader
    :title="team ? 'Alle plannen' : 'Mijn plannen'"
    :subtitle="team ? 'Alle plannen van alle gebruikers. Klik op een plan voor de details en de historie van de aanvragen.' : 'Je eigen beregeningsplannen. Klik op een plan voor de details.'"
  />

  <div class="stack">
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De plannen konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <UiAlert
      v-if="truncated"
      tone="warning"
    >
      Alleen de 2000 laatst gewijzigde plannen staan in de lijst. Filter op status of archief om oudere plannen te vinden.
    </UiAlert>

    <dl
      v-if="plans.length > 0"
      class="kpis"
    >
      <div class="kpi">
        <dt>plannen</dt>
        <dd>{{ stats.count }}</dd>
      </div>
      <div class="kpi">
        <dt>m² gazon</dt>
        <dd>{{ number(stats.lawn) }}</dd>
      </div>
      <div class="kpi">
        <dt>m² in totaal</dt>
        <dd>{{ number(stats.m2) }}</dd>
      </div>
      <div class="kpi">
        <dt>sproeiers</dt>
        <dd>{{ stats.sprinklers }}</dd>
      </div>
      <div
        v-if="team"
        class="kpi"
      >
        <dt>gebruikers</dt>
        <dd>{{ stats.owners }}</dd>
      </div>
      <div class="kpi">
        <dt>ter controle</dt>
        <dd>{{ stats.inReview }}</dd>
      </div>
    </dl>

    <div class="plans-box">
      <div class="filters">
        <UiInput
          v-model="search"
          type="search"
          class="f-search"
          aria-label="Zoeken"
          placeholder="Zoek op projectnaam, klant of adres"
          autocomplete="off"
        />
        <UiSelect
          v-if="team"
          v-model="owner"
          class="f-select"
          aria-label="Gebruiker"
          :options="ownerOptions"
        />
        <UiSelect
          :model-value="review"
          class="f-select"
          aria-label="Status"
          :options="reviewOptions"
          @update:model-value="review = $event as ReviewStatus | ''"
        />
        <label
          v-if="admin"
          class="check"
        ><input
          v-model="withDeleted"
          type="checkbox"
        > Ook verwijderde plannen</label>
        <UiButton v-if="can('plannen.bewerken')" variant="primary" @click="openNewPlan">
          Nieuw plan
        </UiButton>
        <UiButton
          :busy="exporting"
          @click="exportExcel"
        >
          Exporteer naar Excel
        </UiButton>
      </div>
      <div class="filters">
        <label class="archive">Archief
          <UiSelect
            :model-value="archive"
            class="f-select"
            aria-label="Archief"
            :options="archiveOptions"
            @update:model-value="archive = $event as ArchiveMode"
          />
        </label>
      </div>

      <div :aria-busy="loading ? 'true' : 'false'">
        <UiTable
          v-model:row-sort="sort"
          :columns="columns"
          :rows="visible"
          :row-key="(plan) => plan.id"
          caption="Plannen"
          :empty="loading ? 'Plannen laden…' : plans.length === 0 ? 'Nog geen plannen. Een plan verschijnt hier zodra je in de beregeningsplanner een vlak tekent.' : 'Geen plannen gevonden.'"
        >
          <template #cell-title="{ row }">
            <button
              type="button"
              class="link"
              @click="showDetail(row)"
            >
              {{ row.title }}
            </button>
            <UiPill
              v-if="row.deletedAt"
              tone="danger"
            >
              Verwijderd
            </UiPill>
            <span
              v-if="row.customer"
              class="muted line"
            >{{ row.customer }}</span>
          </template>
          <template #cell-address="{ row }">
            {{ row.address || '–' }}
          </template>
          <template #cell-owner="{ row }">
            {{ row.owner?.displayName ?? 'Zonder account' }}
          </template>
          <template #cell-status="{ row }">
            <UiPill :tone="statusTone(row.review.status)">
              {{ statusLabel(row.review.status) }}
            </UiPill>
            <span
              v-if="row.owner === null"
              class="muted line"
            >zonder account</span>
          </template>
          <template #cell-lawn="{ row }">
            {{ number(row.summary.m2ByType.lawn ?? 0) }}
          </template>
          <template #cell-m2="{ row }">
            {{ number(row.summary.totalM2) }}
          </template>
          <template #cell-areas="{ row }">
            {{ row.summary.areas }}
          </template>
          <template #cell-sprinklers="{ row }">
            {{ row.summary.sprinklers }}
          </template>
          <template #cell-zones="{ row }">
            {{ row.summary.zones }}
          </template>
          <template #cell-created="{ row }">
            {{ when(row.createdAt) }}
          </template>
        </UiTable>
        <p class="muted count">
          {{ visible.length }} van {{ plans.length }} plannen
        </p>
      </div>
    </div>
  </div>

  <UiDialog
    v-model:open="detailOpen"
    :title="selected?.title ?? 'Plan'"
  >
    <div
      v-if="selected"
      class="stack"
    >
      <UiAlert
        v-if="actionError"
        tone="error"
      >
        {{ actionError }}
      </UiAlert>
      <dl class="details">
        <dt>Klant</dt>
        <dd>{{ selected.customer || '–' }}</dd>
        <dt>Adres</dt>
        <dd>{{ selected.address || '–' }}</dd>
        <template v-if="selected.owner">
          <dt>Gebruiker</dt>
          <dd>{{ selected.owner.displayName }}</dd>
        </template>
        <dt>Status</dt>
        <dd>
          <UiPill :tone="statusTone(selected.review.status)">
            {{ statusLabel(selected.review.status) }}
          </UiPill>
          <span v-if="selected.review.via === 'tekening' || selected.review.via === 'openbaar'"> ingediend zonder account</span>
          <span v-if="selected.review.status === 'goedgekeurd' && selected.review.reviewedBy"> door {{ selected.review.reviewedBy }} op {{ when(selected.review.reviewedAt) }}</span>
          <span v-if="selected.review.status === 'ter_controle' && selected.review.requestedAt"> sinds {{ when(selected.review.requestedAt) }}</span>
        </dd>
        <template v-if="selected.review.question">
          <dt>Vraag</dt>
          <dd class="wrap">
            {{ selected.review.question }}
          </dd>
        </template>
        <dt>Vlakken</dt>
        <dd>{{ selected.summary.areas }} ({{ number(selected.summary.totalM2) }} m²)</dd>
        <template v-if="Object.keys(selected.summary.m2ByType).length > 0">
          <dt>Per soort</dt>
          <dd>
            <span
              v-for="(value, type) in selected.summary.m2ByType"
              :key="type"
              class="line"
            >{{ AREA_LABELS[type] ?? type }}: {{ number(value) }} m²</span>
          </dd>
        </template>
        <dt>Sproeiers</dt>
        <dd>{{ selected.summary.sprinklers }}</dd>
        <dt>Zones</dt>
        <dd>{{ selected.summary.zones }}</dd>
        <dt>Aangemaakt</dt>
        <dd>{{ when(selected.createdAt) }}</dd>
        <dt>Laatst gewijzigd</dt>
        <dd>{{ when(selected.updatedAt) }}</dd>
        <template v-if="selected.deletedAt">
          <dt>Verwijderd</dt>
          <dd>{{ when(selected.deletedAt) }}</dd>
        </template>
      </dl>

      <section
        v-if="admin"
        class="history"
        aria-label="Historie"
      >
        <h3>Historie</h3>
        <p
          v-if="historyError"
          class="muted"
        >
          De historie kon niet worden geladen: {{ historyError }}
        </p>
        <p
          v-else-if="history === null"
          class="muted"
        >
          Laden…
        </p>
        <p
          v-else-if="history.length === 0"
          class="muted"
        >
          Geen historie.
        </p>
        <ul
          v-else
          class="timeline"
        >
          <li
            v-for="entry in history"
            :key="entry.id"
          >
            <UiPill>{{ HISTORY_ACTIONS[entry.action] ?? entry.action }}</UiPill>
            {{ entry.user?.displayName ?? '' }} · {{ entry.title }}
            <span class="muted line">{{ when(entry.createdAt) }}<template v-if="entry.updatedAt !== entry.createdAt"> – {{ when(entry.updatedAt) }}</template>
              · {{ entry.summary.areas ?? 0 }} vlakken, {{ entry.summary.sprinklers ?? 0 }} sproeiers</span>
            <UiButton
              v-if="entry.hasSnapshot"
              variant="ghost"
              :disabled="busy"
              @click="openSnapshot(selected, entry)"
            >
              Als kopie openen
            </UiButton>
          </li>
        </ul>
      </section>
    </div>
    <template #actions>
      <template v-if="selected && !selected.deletedAt">
        <UiButton
          variant="primary"
          :disabled="busy"
          @click="openPlan(selected)"
        >
          {{ isOwn(selected) || approver ? (selected.review.status === 'ter_controle' && approver ? 'Controleren in de planner' : 'Openen in de planner') : 'Kopie openen in de planner' }}
        </UiButton>
        <UiButton
          v-if="!isOwn(selected) && approver"
          :disabled="busy"
          @click="openPlan(selected, true)"
        >
          Kopie openen
        </UiButton>
        <UiButton
          v-if="approver"
          :busy="busy"
          @click="toggleApproval(selected)"
        >
          {{ selected.review.status === 'goedgekeurd' ? 'Goedkeuring intrekken' : 'Goedkeuren' }}
        </UiButton>
        <UiButton
          v-if="quotes && selected.review.status === 'goedgekeurd'"
          @click="openQuote(selected)"
        >
          Offerte maken
        </UiButton>
      </template>
      <UiButton
        v-if="selected && admin"
        :variant="confirmPurge ? 'danger' : 'secondary'"
        :busy="busy"
        @click="purge(selected)"
      >
        {{ confirmPurge ? 'Ja, definitief wissen' : 'Definitief wissen' }}
      </UiButton>
    </template>
    <p
      v-if="confirmPurge"
      class="muted"
    >
      Het plan en de kopieën en klantgegevens in de historie worden gewist. Dit kan niet ongedaan worden gemaakt; oude back-ups bevatten het plan nog tot ze verlopen.
    </p>
  </UiDialog>
</template>

<style scoped>
.stack {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.kpis {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
  gap: 12px;
  margin: 0;
}

.kpi {
  display: flex;
  flex-direction: column-reverse;
  padding: 12px 16px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  background: var(--color-surface);
}

.kpi dt {
  color: var(--color-text-muted);
}

.kpi dd {
  margin: 0;
  color: var(--color-primary, var(--at-navy));
  font-size: 1.6rem;
  font-weight: 700;
}

.filters {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  align-items: center;
  margin-bottom: 12px;
}

.f-search {
  flex: 1 1 240px;
  width: auto;
}

.f-select {
  flex: 0 1 200px;
  width: auto;
}

.check {
  display: flex;
  gap: 8px;
  align-items: center;
}

.check input {
  flex: none;
  width: 24px;
  height: 24px;
}

.archive {
  display: flex;
  gap: 8px;
  align-items: center;
  color: var(--color-text-muted);
}

.plans-box {
  min-width: 0;
  overflow-x: auto;
}

.link {
  min-height: 24px;
  padding: 0;
  border: 0;
  background: none;
  color: var(--color-text);
  font: inherit;
  font-weight: 600;
  text-align: left;
  cursor: pointer;
}

.muted {
  color: var(--color-text-muted);
}

.line {
  display: block;
}

.count {
  margin: 8px 0 0;
  font-size: 0.85rem;
}

.details {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 6px 16px;
  margin: 0;
}

.details dt {
  color: var(--color-text-muted);
}

.details dd {
  margin: 0;
}

.wrap {
  white-space: pre-wrap;
}

.history h3 {
  margin: 0 0 8px;
  font-size: 1rem;
}

.timeline {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

@media (max-width: 700px) {
  .kpis {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .details {
    grid-template-columns: 1fr;
  }

  .details dd {
    margin-bottom: 6px;
  }
}
</style>
