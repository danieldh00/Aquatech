<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'

import { formatMargin, REVENUE_SOURCES } from '@/api/costing'
import { ApiError } from '@/api/errors'
import { downloadProjectResults, fetchProjectResults, saveResultOwner, type ProjectResults, type ResultRow, type ResultsQuery, type ResultTotals } from '@/api/project-results'
import { fetchStaff, formatHundredths, type StaffMember, workOrderDate } from '@/api/workorders'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiStats from '@/components/ui/UiStats.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatCents } from '@/utils/money'
import { saveFile } from '@/utils/save-file'
import { type PeriodPreset, PERIOD_PRESETS, presetRange } from '@/views/webshop/report-periods'

import './workorders.css'

/**
 * Resultaat per project (Melding: TAK-0357), only for the administrator: revenue, cost and margin of every finished work
 * order, as its nacalculatie says it, grouped by quote, sales order or plan. The server computes and adds up. "Marge per
 * eigen uur" (Melding: TAK-0403) counts the hours of the employee chosen here as owner, for everyone who sees this screen.
 */
const SEARCH_DELAY_MS = 300
const STATUS_OPTIONS = [
  { value: '', label: 'Concept en definitief' },
  { value: 'concept', label: 'Alleen concept' },
  { value: 'definitief', label: 'Alleen definitief' },
]

const initial = presetRange('year') ?? { from: '', to: '' }
const preset = ref<PeriodPreset>('year')
const from = ref(initial.from)
const to = ref(initial.to)
const search = ref('')
const status = ref<ResultsQuery['status']>('')

const results = ref<ProjectResults | null>(null)
const loading = ref(true)
const loadError = ref<string | null>(null)
const exporting = useSubmit()
const staff = ref<StaffMember[]>([])
const savingOwner = useSubmit()

/** A line of the table: a work order, the subtotal of a project with more than one, or the total. */
interface Line {
  key: string
  project: string
  row: ResultRow | null
  label: string
  totals: ResultTotals
}

const lines = computed<Line[]>(() => {
  const value = results.value
  if (value === null || value.count === 0) return []
  const list = value.groups.flatMap((group): Line[] => [
    ...group.rows.map((row, index) => ({ key: row.id, project: index === 0 ? group.label : '', row, label: '', totals: row })),
    ...(group.rows.length > 1 ? [{ key: `sum-${group.key}`, project: '', row: null, label: `Subtotaal ${group.label}`, totals: group.totals }] : []),
  ])
  return [...list, { key: 'total', project: '', row: null, label: 'Totaal', totals: value.totals }]
})

const tiles = computed(() => {
  const value = results.value
  if (value === null) return []
  return [
    { value: value.count, label: 'afgeronde werkorders' },
    { value: formatCents(value.totals.revenue_cents), label: 'opbrengst excl. btw' },
    { value: formatCents(value.totals.cost_cents), label: 'kosten' },
    { value: `${formatCents(value.totals.margin_cents)} (${formatMargin(value.totals.margin_bp)})`, label: 'marge' },
  ]
})

const columns = [
  { key: 'project', label: 'Project', sortable: false },
  { key: 'workorder', label: 'Werkorder', sortable: false },
  { key: 'completed', label: 'Afgerond', sortable: false },
  { key: 'status', label: 'Nacalculatie', sortable: false },
  { key: 'revenue', label: 'Opbrengst', align: 'right' as const, sortable: false },
  { key: 'planned', label: 'Begroot', align: 'right' as const, sortable: false },
  { key: 'cost', label: 'Kosten', align: 'right' as const, sortable: false },
  { key: 'margin', label: 'Marge', align: 'right' as const, sortable: false },
  { key: 'ownhour', label: 'Marge per eigen uur', align: 'right' as const, sortable: false },
]

function query(): ResultsQuery {
  return { from: from.value, to: to.value, search: search.value, status: status.value }
}

let timer: ReturnType<typeof setTimeout> | undefined
// Only the answer of the newest request counts.
let requestNumber = 0

async function load(): Promise<void> {
  clearTimeout(timer)
  const current = ++requestNumber
  loading.value = true
  try {
    const found = await fetchProjectResults(query())
    if (current !== requestNumber) return
    results.value = found
    loadError.value = null
  } catch (error) {
    if (current === requestNumber) loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    if (current === requestNumber) loading.value = false
  }
}

watch(preset, (value) => {
  const range = presetRange(value)
  if (range === null) return
  from.value = range.from
  to.value = range.to
})
watch([from, to, status], () => void load(), { immediate: true })
watch(search, () => {
  clearTimeout(timer)
  timer = setTimeout(() => void load(), SEARCH_DELAY_MS)
})
onBeforeUnmount(() => { clearTimeout(timer) })

// Someone who no longer plans stays in the list while he is the choice.
const ownerOptions = computed(() => {
  const owner = results.value?.owner ?? null
  const known = staff.value.map((member) => ({ value: member.id, label: member.name }))
  if (owner !== null && !known.some((option) => option.value === owner.id)) known.push({ value: owner.id, label: owner.name })
  return [{ value: '', label: 'Niemand gekozen' }, ...known]
})

onMounted(async () => {
  try {
    staff.value = await fetchStaff()
  } catch (error) {
    savingOwner.error.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})

async function chooseOwner(userId: string): Promise<void> {
  if (await savingOwner.run(() => saveResultOwner(userId === '' ? null : userId))) await load()
}

async function exportExcel(): Promise<void> {
  await exporting.run(async () => {
    const file = await downloadProjectResults(query())
    saveFile(file.blob, file.filename)
  })
}
</script>

<template>
  <UiPageHeader
    title="Resultaat per project"
    subtitle="Wat elke afgeronde klus heeft opgebracht en gekost, volgens de nacalculatie. Bedragen excl. btw."
  >
    <template #actions>
      <UiButton
        :busy="exporting.busy.value"
        @click="exportExcel"
      >
        Exporteer naar Excel
      </UiButton>
    </template>
  </UiPageHeader>

  <div class="wo-stack">
    <div class="wo-results__filters">
      <UiField
        v-slot="{ id }"
        label="Zoeken"
      >
        <UiInput
          :id="id"
          v-model="search"
          type="search"
          autocomplete="off"
          placeholder="Nummer, klant, titel of offerte"
        />
      </UiField>
      <UiField
        v-slot="{ id }"
        label="Periode"
      >
        <UiSelect
          :id="id"
          v-model="preset"
          :options="PERIOD_PRESETS"
        />
      </UiField>
      <UiField
        v-slot="{ id }"
        label="Afgerond vanaf"
      >
        <UiInput
          :id="id"
          v-model="from"
          type="date"
          @change="preset = 'custom'"
        />
      </UiField>
      <UiField
        v-slot="{ id }"
        label="Tot en met"
      >
        <UiInput
          :id="id"
          v-model="to"
          type="date"
          @change="preset = 'custom'"
        />
      </UiField>
      <UiField
        v-slot="{ id }"
        label="Nacalculatie"
      >
        <UiSelect
          :id="id"
          v-model="status"
          :options="STATUS_OPTIONS"
        />
      </UiField>
      <UiField
        v-if="results"
        v-slot="{ id }"
        label="Eigen uren van"
      >
        <UiSelect
          :id="id"
          :model-value="results.owner?.id ?? ''"
          :options="ownerOptions"
          :disabled="savingOwner.busy.value"
          @update:model-value="chooseOwner"
        />
      </UiField>
    </div>
    <UiAlert
      v-if="loadError ?? savingOwner.error.value ?? exporting.error.value"
      tone="error"
    >
      {{ loadError ?? savingOwner.error.value ?? exporting.error.value }}
    </UiAlert>
    <UiAlert
      v-if="results?.truncated"
      tone="warning"
    >
      Alleen de laatste {{ results.count }} werkorders zijn meegeteld. Kies een kortere periode.
    </UiAlert>
    <UiStats
      v-if="results"
      :items="tiles"
      label="KPI's van de projecten"
    />
    <p
      v-if="results"
      class="wo-sub"
    >
      {{ results.owner === null
        ? 'Kies bij "Eigen uren van" wie de eigenaar is; dan staat hier per project ook de marge per eigen uur.'
        : `Marge per eigen uur: wat er per uur van ${results.owner.name} overblijft, zonder de kosten van die uren zelf. Reistijd telt mee.` }}
    </p>
    <UiTable
      :columns="columns"
      :rows="lines"
      :row-key="(line) => line.key"
      :row-class="(line) => line.row === null ? 'wo-results__sum' : undefined"
      caption="Resultaat per project"
      :empty="loading ? 'Laden…' : 'Geen afgeronde werkorders in deze periode.'"
    >
      <template #cell-project="{ row }">
        <span class="wo-name">{{ row.project }}</span>
      </template>
      <template #cell-workorder="{ row }">
        <template v-if="row.row">
          <RouterLink :to="{ name: 'workorder', params: { id: row.row.id } }">
            {{ row.row.number }}
          </RouterLink>
          <span class="wo-plain wo-results__text">{{ row.row.customer_name || '–' }}</span>
          <span class="wo-sub wo-results__text">{{ row.row.title }}</span>
        </template>
        <template v-else>
          {{ row.label }}
        </template>
      </template>
      <template #cell-completed="{ row }">
        {{ row.row ? workOrderDate(row.row.completed_on) : '' }}
      </template>
      <template #cell-status="{ row }">
        <template v-if="row.row">
          <UiPill :tone="row.row.status === 'definitief' ? 'success' : 'warning'">
            {{ row.row.status === 'definitief' ? 'Definitief' : 'Concept' }}
          </UiPill>
          <span
            v-if="!row.row.complete"
            class="wo-sub"
          >kostprijs ontbreekt</span>
        </template>
      </template>
      <template #cell-revenue="{ row }">
        {{ formatCents(row.totals.revenue_cents) }}
        <span
          v-if="row.row"
          class="wo-sub"
        >{{ REVENUE_SOURCES[row.row.revenue_source] ?? row.row.revenue_source }}</span>
      </template>
      <template #cell-planned="{ row }">
        {{ formatCents(row.totals.planned_cost_cents) }}
      </template>
      <template #cell-cost="{ row }">
        {{ formatCents(row.totals.cost_cents) }}
      </template>
      <template #cell-margin="{ row }">
        <span :class="{ 'wo-costing__loss': row.totals.margin_cents < 0 }">{{ formatCents(row.totals.margin_cents) }}</span>
        <span class="wo-sub">{{ formatMargin(row.totals.margin_bp) }}</span>
      </template>
      <template #cell-ownhour="{ row }">
        <template v-if="row.totals.margin_per_own_hour_cents === null">
          –
        </template>
        <template v-else>
          <span :class="{ 'wo-costing__loss': row.totals.margin_per_own_hour_cents < 0 }">{{ formatCents(row.totals.margin_per_own_hour_cents) }}</span>
          <span class="wo-sub">{{ formatHundredths(row.totals.own_hours_hundredths) }} uur</span>
        </template>
      </template>
    </UiTable>
  </div>
</template>

<style scoped>
.wo-results__filters {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 170px), 1fr));
  gap: 12px;
}

.wo-results__text {
  max-width: 220px;
  white-space: normal;
}

:deep(.wo-results__sum) {
  font-weight: 700;
  background: var(--color-column);
}
</style>
