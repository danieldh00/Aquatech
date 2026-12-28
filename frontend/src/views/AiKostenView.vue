<script setup lang="ts">
import { computed, onMounted, ref, type Ref } from 'vue'

import { downloadAiUsage, fetchAiUsage, type AiUsage, type AiUsageGroup } from '@/api/aiUsage'
import { moment } from '@/api/backups'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiStats from '@/components/ui/UiStats.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { saveFile } from '@/utils/save-file'
import type { SortState } from '@/components/ui/sort'
import { dayField, type ListField, rowSortField, useListAddress } from '@/composables/useListAddress'

/**
 * Beheer > Systeem > AI-kosten: use and cost of the requests to the AI service for a period, per function, model and
 * user, plus the separate requests and an Excel export. The cost is the one logged with each request.
 */

const usage = ref<AiUsage | null>(null)
const loadError = ref<string | null>(null)
const from = ref('')
const to = ref('')
const page = ref(1)
const pageSize = ref(25)
const sort = ref<SortState | undefined>(undefined)
const exporting = useSubmit()
let requestNumber = 0

const euro = new Intl.NumberFormat('nl-NL', { style: 'currency', currency: 'EUR', minimumFractionDigits: 2, maximumFractionDigits: 4 })
const whole = new Intl.NumberFormat('nl-NL')

const groupColumns = [
  { key: 'label', label: 'Naam' },
  { key: 'requests', label: 'Verzoeken', align: 'right' as const, width: 'small' as const },
  { key: 'tokens', label: 'Tokens (in / uit)', align: 'right' as const, width: 'medium' as const },
  { key: 'cost', label: 'Kosten', align: 'right' as const, width: 'small' as const },
]
const requestColumns = [
  { key: 'at', label: 'Moment', width: 'medium' as const },
  { key: 'user', label: 'Gebruiker', width: 'medium' as const },
  { key: 'feature', label: 'Functie' },
  { key: 'model', label: 'Model', width: 'medium' as const },
  { key: 'tokens', label: 'Tokens (in / uit)', align: 'right' as const, width: 'medium' as const },
  { key: 'cost', label: 'Kosten', align: 'right' as const, width: 'small' as const },
]

const stats = computed(() => {
  const total = usage.value?.total
  return [
    { value: total ? euro.format(total.cost_eur) : '–', label: 'Kosten' },
    { value: total ? whole.format(total.requests) : '–', label: 'Verzoeken' },
    { value: total ? whole.format(total.input_tokens) : '–', label: 'Invoertokens' },
    { value: total ? whole.format(total.output_tokens) : '–', label: 'Uitvoertokens' },
  ]
})

function groupKey(row: AiUsageGroup): string {
  return row.key
}

async function load(): Promise<void> {
  const current = ++requestNumber
  try {
    const result = await fetchAiUsage({ from: from.value, to: to.value, page: page.value, perPage: pageSize.value })
    if (current !== requestNumber) return
    usage.value = result
    // An empty date is filled in by the server.
    if (from.value === '') {
      filledIn.value.from = result.from
      from.value = result.from
    }
    if (to.value === '') {
      filledIn.value.to = result.to
      to.value = result.to
    }
    loadError.value = null
  } catch (error) {
    if (current !== requestNumber) return
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
}

async function exportExcel(): Promise<void> {
  await exporting.run(async () => {
    const file = await downloadAiUsage({ from: from.value, to: to.value })
    saveFile(file.blob, file.filename)
  })
}

/** The dates the server filled in: those are the start, not a choice of the user. */
const filledIn = ref({ from: '', to: '' })
/** A date of the period; empty in the address as long as it is the one of the server. */
function periodDay(value: Ref<string>, name: 'from' | 'to'): ListField {
  const day = dayField(value)
  return {
    ...day,
    read: () => (value.value === filledIn.value[name] ? '' : value.value),
    write: (text) => {
      value.value = text === '' ? filledIn.value[name] : text
    },
  }
}

useListAddress({ van: periodDay(from, 'from'), tot: periodDay(to, 'to'), sorteer: rowSortField(sort, () => requestColumns) }, { page, pageSize, load })

onMounted(() => {
  void load()
})
</script>

<template>
  <UiPageHeader
    title="AI-kosten"
    subtitle="Verbruik en kosten van AI-verzoeken per periode, functie, model en gebruiker. De kosten staan bij elk verzoek vast op het tarief van die dag."
  >
    <template #actions>
      <UiButton
        variant="secondary"
        :busy="exporting.busy.value"
        @click="exportExcel"
      >
        Exporteer naar Excel
      </UiButton>
    </template>
  </UiPageHeader>

  <div class="stack">
    <UiAlert
      v-if="loadError || exporting.error.value"
      tone="error"
    >
      {{ loadError ?? exporting.error.value }}
    </UiAlert>
    <UiCard>
      <UiFormGrid :columns="2">
        <UiField
          v-slot="{ id, describedBy }"
          label="Van"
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
    </UiCard>
    <UiStats :items="stats" />
    <template v-if="usage">
      <UiCard title="Per functie">
        <UiTable
          :columns="groupColumns"
          :rows="usage.by_feature"
          :row-key="groupKey"
          caption="Kosten per functie"
          empty="Geen verzoeken in deze periode."
        >
          <template #cell-tokens="{ row }">
            {{ whole.format(row.input_tokens) }} / {{ whole.format(row.output_tokens) }}
          </template>
          <template #cell-cost="{ row }">
            {{ euro.format(row.cost_eur) }}
          </template>
        </UiTable>
      </UiCard>
      <UiCard title="Per model">
        <UiTable
          :columns="groupColumns"
          :rows="usage.by_model"
          :row-key="groupKey"
          caption="Kosten per model"
          empty="Geen verzoeken in deze periode."
        >
          <template #cell-tokens="{ row }">
            {{ whole.format(row.input_tokens) }} / {{ whole.format(row.output_tokens) }}
          </template>
          <template #cell-cost="{ row }">
            {{ euro.format(row.cost_eur) }}
          </template>
        </UiTable>
      </UiCard>
      <UiCard title="Per gebruiker">
        <UiTable
          :columns="groupColumns"
          :rows="usage.by_user"
          :row-key="groupKey"
          caption="Kosten per gebruiker"
          empty="Geen verzoeken in deze periode."
        >
          <template #cell-tokens="{ row }">
            {{ whole.format(row.input_tokens) }} / {{ whole.format(row.output_tokens) }}
          </template>
          <template #cell-cost="{ row }">
            {{ euro.format(row.cost_eur) }}
          </template>
        </UiTable>
      </UiCard>
      <UiCard title="Verzoeken">
        <UiTable
          v-model:row-sort="sort"
          :columns="requestColumns"
          :rows="usage.requests.data"
          :row-key="(row) => row.id"
          caption="Losse AI-verzoeken"
          empty="Geen verzoeken in deze periode."
        >
          <template #cell-at="{ row }">
            {{ moment(row.at) }}
          </template>
          <template #cell-user="{ row }">
            {{ row.user ?? '–' }}
          </template>
          <template #cell-tokens="{ row }">
            {{ whole.format(row.input_tokens) }} / {{ whole.format(row.output_tokens) }}
          </template>
          <template #cell-cost="{ row }">
            {{ euro.format(row.cost_eur) }}
          </template>
        </UiTable>
        <UiPager
          v-model:page="page"
          v-model:page-size="pageSize"
          :total="usage.requests.total"
        />
      </UiCard>
    </template>
  </div>
</template>
