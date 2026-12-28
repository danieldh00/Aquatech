<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { moment } from '@/api/backups'
import { ApiError } from '@/api/errors'
import { downloadLog, emptyLogFilters, fetchLog, LOG_LEVELS, LOG_SOURCES, type LogFilters, type LogLine } from '@/api/logboek'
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
 * Beheer > Systeem > Logboeken, tab Logboek: errors, slow requests, failed jobs and monitoring lines. A line is found by its error
 * code or request id. Passwords, keys, e-mail addresses and IBANs are never stored. Read only, export to Excel.
 */

const lines = ref<LogLine[]>([])
const total = ref(0)
const loading = ref(true)
const loadError = ref<string | null>(null)
const filters = ref<LogFilters>({ ...emptyLogFilters })
/** The filters of the last search; paging and export use these, not what is typed since. */
const applied = ref<LogFilters>({ ...emptyLogFilters })
const page = ref(1)
const pageSize = ref(50)
const sort = ref<SortState | undefined>(undefined)
const exporting = useSubmit()
let requestNumber = 0

const columns = [
  { key: 'at', label: 'Tijdstip', width: 'medium' as const },
  { key: 'level', label: 'Niveau', width: 'small' as const },
  { key: 'source', label: 'Bron', width: 'medium' as const },
  { key: 'message', label: 'Melding' },
  { key: 'duration', label: 'Duur', sortKey: 'duration_ms', align: 'right' as const, width: 'small' as const },
]

const levelOptions = [{ value: '', label: 'Alles' }, ...LOG_LEVELS]
const sourceOptions = [{ value: '', label: 'Alle bronnen' }, ...LOG_SOURCES]

function levelTone(level: string): 'danger' | 'warning' | 'neutral' {
  return level === 'error' ? 'danger' : level === 'warn' ? 'warning' : 'neutral'
}

function labelOf(options: readonly { value: string; label: string }[], value: string): string {
  return options.find((option) => option.value === value)?.label ?? value
}

async function load(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const result = await fetchLog(applied.value, page.value, pageSize.value)
    if (current !== requestNumber) return
    lines.value = result.data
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
    const file = await downloadLog(applied.value)
    saveFile(file.blob, file.filename)
  })
}

/** One filter of the last search as a value of its own; from the address it goes into the form too. */
const part = (name: keyof LogFilters) => computed({
  get: () => applied.value[name],
  set: (text: string) => {
    applied.value = { ...applied.value, [name]: text }
    filters.value = { ...filters.value, [name]: text }
  },
})
useListAddress({
  zoek: idField(part('q')),
  niveau: choiceField(part('level'), levelOptions),
  bron: choiceField(part('source'), sourceOptions),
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
    title="Logboek"
    subtitle="Fouten, trage verzoeken, mislukte taken en bewakingsmeldingen. Elke foutmelding in de app noemt een foutcode of verzoek-id: zoek die hier om te zien wat er gebeurde. Wachtwoorden, sleutels, e-mailadressen en IBAN's worden nooit bewaard. De bewaartermijn stel je in bij Instellingen."
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      Het logboek kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <UiAlert
      v-if="exporting.error.value"
      tone="error"
    >
      {{ exporting.error.value }}
    </UiAlert>
    <UiCard title="Logboek">
      <form
        novalidate
        @submit.prevent="search"
      >
        <UiFormGrid>
          <UiField
            v-slot="{ id, describedBy }"
            label="Niveau"
          >
            <UiSelect
              :id="id"
              v-model="filters.level"
              :described-by="describedBy"
              :options="levelOptions"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Bron"
          >
            <UiSelect
              :id="id"
              v-model="filters.source"
              :described-by="describedBy"
              :options="sourceOptions"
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
            class="span-2"
            label="Zoeken"
          >
            <UiInput
              :id="id"
              v-model="filters.q"
              type="search"
              :described-by="describedBy"
              placeholder="Foutcode, verzoek-id of tekst"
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
        :rows="lines"
        :row-key="(row: LogLine) => row.id"
        caption="Logboek"
        :empty="loading ? 'Laden…' : 'Geen regels gevonden.'"
      >
        <template #cell-at="{ row }">
          {{ moment(row.logged_at) }}
        </template>
        <template #cell-level="{ row }">
          <UiPill :tone="levelTone(row.level)">
            {{ labelOf(LOG_LEVELS, row.level) }}
          </UiPill>
        </template>
        <template #cell-source="{ row }">
          {{ labelOf(LOG_SOURCES, row.source) }}
        </template>
        <template #cell-message="{ row }">
          {{ row.message }}
          <span
            v-if="row.error_id"
            class="muted code"
          >foutcode {{ row.error_id }}</span>
          <span
            v-if="row.request_id"
            class="muted code"
          >verzoek {{ row.request_id }}</span>
        </template>
        <template #cell-duration="{ row }">
          {{ row.duration_ms === null ? '–' : `${String(row.duration_ms)} ms` }}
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

.muted {
  color: var(--color-text-muted);
}

.code {
  display: block;
  font-size: 0.8125rem;
}
</style>
