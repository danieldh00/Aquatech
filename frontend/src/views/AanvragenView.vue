<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { emptyPlanRequestFilters, downloadPlanRequests, fetchPlanRequests, type PlanRequest, type PlanRequestFilters } from '@/api/aanvragen'
import { moment } from '@/api/backups'
import { ApiError } from '@/api/errors'
import { COPY_STORAGE_KEY, fetchPlanSnapshot, HISTORY_ACTIONS, plannerUrl } from '@/api/plans'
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
import { saveFile } from '@/utils/save-file'
import type { SortState } from '@/components/ui/sort'
import { choiceField, dayField, idField, rowSortField, useListAddress } from '@/composables/useListAddress'

/**
 * Beheer > Aanvragen: what everyone did with plans (created, changed, deleted, offered for review, approved), also of
 * plans that are deleted or purged. A step with a copy of the drawing can be opened as a copy in the planner. Read
 * only, export to Excel. Opens filtered on one user with `?user=`.
 */

const requests = ref<PlanRequest[]>([])
const total = ref(0)
const loading = ref(true)
const loadError = ref<string | null>(null)
const filters = ref<PlanRequestFilters>({ ...emptyPlanRequestFilters })
/** The filters of the last search; paging and export use these, not what is typed since. */
const applied = ref<PlanRequestFilters>({ ...filters.value })
const page = ref(1)
const pageSize = ref(50)
const sort = ref<SortState | undefined>(undefined)
const exporting = useSubmit()
const opening = useSubmit()
let requestNumber = 0

const columns = [
  { key: 'updated', label: 'Laatst bijgewerkt', width: 'medium' as const },
  { key: 'user', label: 'Gebruiker', width: 'medium' as const },
  { key: 'action', label: 'Actie', width: 'medium' as const },
  { key: 'plan', label: 'Plan' },
  { key: 'customer', label: 'Klant' },
  { key: 'address', label: 'Adres' },
  { key: 'areas', label: 'Vlakken', align: 'right' as const, width: 'small' as const },
  { key: 'm2', label: 'm²', align: 'right' as const, width: 'small' as const },
  { key: 'sprinklers', label: 'Sproeiers', align: 'right' as const, width: 'small' as const },
  { key: 'zones', label: 'Zones', align: 'right' as const, width: 'small' as const },
  { key: 'open', label: '', width: 'medium' as const },
]

const actionOptions = [
  { value: '', label: 'Alle acties' },
  ...Object.entries(HISTORY_ACTIONS).map(([value, label]) => ({ value, label })),
]

function actionTone(action: string): 'danger' | 'success' | 'warning' | 'neutral' {
  if (action === 'verwijderd') return 'danger'
  if (action === 'goedgekeurd') return 'success'
  if (action === 'ter_controle' || action === 'heropend') return 'warning'
  return 'neutral'
}

function count(value: number | undefined): string {
  return value === undefined ? '–' : String(value)
}

function squareMetres(value: number | undefined): string {
  return value === undefined ? '–' : value.toLocaleString('nl-NL', { maximumFractionDigits: 1 })
}

async function load(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const result = await fetchPlanRequests(applied.value, page.value, pageSize.value)
    if (current !== requestNumber) return
    requests.value = result.data
    total.value = result.total
    loadError.value = null
  } catch (error) {
    if (current !== requestNumber) return
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    if (current === requestNumber) loading.value = false
  }
}

function search(): void {
  const again = JSON.stringify(applied.value) === JSON.stringify(filters.value)
  applied.value = { ...filters.value }
  // Another filter loads by itself; the same one again shows what is new.
  if (again && page.value === 1) void load()
  else page.value = 1
}

async function exportExcel(): Promise<void> {
  await exporting.run(async () => {
    const file = await downloadPlanRequests(applied.value)
    saveFile(file.blob, file.filename)
  })
}

/** Opens the drawing of this step as a copy in the planner (a new plan; the original stays as it is). */
async function openCopy(row: PlanRequest): Promise<void> {
  await opening.run(async () => {
    sessionStorage.setItem(COPY_STORAGE_KEY, JSON.stringify(await fetchPlanSnapshot(row.plan_id, row.id)))
    window.location.assign(plannerUrl(null))
  })
}

/** One filter of the last search as a value of its own; from the address it goes into the form too. */
const part = (name: keyof PlanRequestFilters) => computed({
  get: () => applied.value[name],
  set: (text: string) => {
    applied.value = { ...applied.value, [name]: text }
    filters.value = { ...filters.value, [name]: text }
  },
})
useListAddress({
  zoek: idField(part('q')),
  actie: choiceField(part('action'), actionOptions),
  user: idField(part('user')),
  van: dayField(part('from')),
  tot: dayField(part('to')),
  sorteer: rowSortField(sort, () => columns),
}, { page, pageSize, load })

onMounted(() => {
  void load()
})
</script>

<template>
  <UiPageHeader
    title="Aanvragen"
    subtitle="Wat gebruikers met plannen deden: aangemaakt, gewijzigd, verwijderd, ter controle aangeboden of goedgekeurd, ook van plannen die inmiddels weg zijn. Wijzigingen van dezelfde gebruiker binnen 30 minuten staan als één regel. Een stap met een kopie van de tekening open je als kopie in de planner; het plan van de gebruiker blijft ongewijzigd."
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De aanvragen konden niet worden geladen: {{ loadError }}
    </UiAlert>
    <UiAlert
      v-if="exporting.error.value"
      tone="error"
    >
      {{ exporting.error.value }}
    </UiAlert>
    <UiAlert
      v-if="opening.error.value"
      tone="error"
    >
      De kopie kon niet worden geopend: {{ opening.error.value }}
    </UiAlert>
    <UiCard title="Aanvragen">
      <form
        novalidate
        @submit.prevent="search"
      >
        <UiFormGrid>
          <UiField
            v-slot="{ id, describedBy }"
            label="Actie"
          >
            <UiSelect
              :id="id"
              v-model="filters.action"
              :described-by="describedBy"
              :options="actionOptions"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Van"
          >
            <UiInput
              :id="id"
              v-model="filters.from"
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
              v-model="filters.to"
              type="date"
              :described-by="describedBy"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Zoeken"
          >
            <UiInput
              :id="id"
              v-model="filters.q"
              type="search"
              :described-by="describedBy"
              placeholder="Plan, klant of adres"
              autocomplete="off"
            />
          </UiField>
          <div class="full actions">
            <UiButton
              variant="primary"
              type="submit"
            >
              Zoeken
            </UiButton>
            <UiButton
              :busy="exporting.busy.value"
              @click="exportExcel"
            >
              Exporteer naar Excel
            </UiButton>
          </div>
        </UiFormGrid>
      </form>
      <UiTable
        v-model:row-sort="sort"
        :columns="columns"
        :rows="requests"
        :row-key="(row: PlanRequest) => row.id"
        caption="Aanvragen"
        :empty="loading ? 'Laden…' : 'Nog geen aanvragen gevonden.'"
      >
        <template #cell-updated="{ row }">
          {{ row.updated_at === null ? '–' : moment(row.updated_at) }}
        </template>
        <template #cell-user="{ row }">
          {{ row.user === null ? '–' : row.user.displayName }}
        </template>
        <template #cell-action="{ row }">
          <UiPill :tone="actionTone(row.action)">
            {{ HISTORY_ACTIONS[row.action] ?? row.action }}
          </UiPill>
        </template>
        <template #cell-plan="{ row }">
          {{ row.title }}
          <UiPill
            v-if="row.plan_deleted && row.action !== 'verwijderd'"
            tone="neutral"
          >
            plan verwijderd
          </UiPill>
        </template>
        <template #cell-areas="{ row }">
          {{ count(row.summary.areas) }}
        </template>
        <template #cell-m2="{ row }">
          {{ squareMetres(row.summary.totalM2) }}
        </template>
        <template #cell-sprinklers="{ row }">
          {{ count(row.summary.sprinklers) }}
        </template>
        <template #cell-zones="{ row }">
          {{ count(row.summary.zones) }}
        </template>
        <template #cell-open="{ row }">
          <UiButton
            v-if="row.has_snapshot"
            :busy="opening.busy.value"
            :aria-label="`Kopie openen: ${row.title}`"
            @click="openCopy(row)"
          >
            Kopie openen
          </UiButton>
        </template>
      </UiTable>
      <UiPager
        v-model:page="page"
        v-model:page-size="pageSize"
        :total="total"
      />
    </UiCard>
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
