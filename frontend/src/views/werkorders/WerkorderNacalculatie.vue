<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { downloadCosting, fetchCosting, REVENUE_SOURCES, type Costing } from '@/api/costing'
import { formatHundredths } from '@/api/workorders'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatCents } from '@/utils/money'
import { saveFile } from '@/utils/save-file'

/**
 * Nacalculatie of a work order (ADR 0084): the budget next to what was booked and invoiced, with cost and margin.
 * Only for the right `nacalculatie`; purchase prices are in it, so it never shows elsewhere.
 */
const props = defineProps<{ workOrderId: string }>()

const costing = ref<Costing | null>(null)
const loadError = ref<string | null>(null)
const exporting = useSubmit()

const summaryColumns = [
  { key: 'label', label: 'Post' },
  { key: 'budget', label: 'Begroot', align: 'right' as const },
  { key: 'actual', label: 'Werkelijk', align: 'right' as const },
  { key: 'diff', label: 'Verschil', align: 'right' as const },
]

const materialColumns = [
  { key: 'article', label: 'Artikel' },
  { key: 'planned', label: 'Begroot', align: 'right' as const },
  { key: 'used', label: 'Verbruikt', align: 'right' as const },
  { key: 'value', label: 'Waarde', align: 'right' as const },
  { key: 'cost', label: 'Kosten', align: 'right' as const },
]

interface SummaryRow {
  key: string
  label: string
  budget: string
  actual: string
  diff: string
}

const summary = computed<SummaryRow[]>(() => {
  const value = costing.value
  if (value === null) return []
  const money = (key: string, label: string, budget: number, actual: number): SummaryRow => ({
    key, label, budget: formatCents(budget), actual: formatCents(actual), diff: formatCents(actual - budget),
  })
  const rows: SummaryRow[] = [
    {
      key: 'hours', label: 'Uren',
      budget: formatHundredths(value.labour.planned_hundredths), actual: formatHundredths(value.labour.actual_hundredths),
      diff: formatHundredths(value.labour.diff_hundredths),
    },
    money('labour', `Arbeid (${formatCents(value.labour.rate_cents)} per uur)`, value.budget.labour_cents, value.actual.labour_cents),
    money('materials', 'Materiaal', value.budget.materials_cents, value.actual.materials_cents),
  ]
  if (value.budget.other_cents !== 0) rows.push(money('other', 'Overig', value.budget.other_cents, value.actual.other_cents))
  if (value.has_discount) {
    rows.push(money('discount', value.discount_note !== '' ? `Korting (${value.discount_note})` : 'Korting', -value.budget.discount_cents, -value.actual.discount_cents))
  }
  rows.push(money('net', 'Netto excl. btw', value.budget.net_cents, value.actual.net_cents))
  return rows
})

const marginText = computed(() => {
  const value = costing.value
  if (value === null) return ''
  const pct = value.margin_bp === null ? '' : ` (${new Intl.NumberFormat('nl-NL', { maximumFractionDigits: 1 }).format(value.margin_bp / 100)}%)`
  return `${formatCents(value.margin_cents)}${pct}`
})

async function load(): Promise<void> {
  try {
    costing.value = await fetchCosting(props.workOrderId)
    loadError.value = null
  } catch {
    loadError.value = 'De nacalculatie kon niet worden geladen.'
  }
}

async function exportExcel(): Promise<void> {
  await exporting.run(async () => {
    const file = await downloadCosting(props.workOrderId)
    saveFile(file.blob, file.filename)
  })
}

onMounted(load)
</script>

<template>
  <UiCard title="Nacalculatie">
    <template #actions>
      <span
        v-if="costing"
        class="wo-costing__head"
        :class="{ 'wo-costing__loss': costing.margin_cents < 0 }"
      >Marge {{ marginText }}</span>
      <UiButton
        variant="secondary"
        :disabled="exporting.busy.value"
        @click="load"
      >
        Vernieuwen
      </UiButton>
      <UiButton
        variant="secondary"
        :disabled="costing === null || exporting.busy.value"
        @click="exportExcel"
      >
        Excel
      </UiButton>
    </template>
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      {{ loadError }}
    </UiAlert>
    <UiAlert
      v-if="exporting.error.value"
      tone="error"
    >
      {{ exporting.error.value }}
    </UiAlert>
    <template v-if="costing">
      <p class="wo-sub">
        Begroting uit {{ costing.quote ? `offerte ${costing.quote.number}` : 'de werkorder' }}. Bedragen excl. btw.
      </p>
      <UiTable
        :columns="summaryColumns"
        :rows="summary"
        :row-key="(row) => row.key"
        caption="Begroot en werkelijk"
      />
      <dl class="wo-costing">
        <dt>Kosten</dt>
        <dd>{{ formatCents(costing.cost.total_cents) }} <span class="wo-sub">arbeid {{ formatCents(costing.cost.labour_cents) }}, materiaal {{ formatCents(costing.cost.materials_cents) }}</span></dd>
        <dt>Opbrengst</dt>
        <dd>
          {{ formatCents(costing.revenue_cents) }} <span class="wo-sub">{{ REVENUE_SOURCES[costing.revenue_source] ?? costing.revenue_source }}<template v-if="costing.invoiced.numbers.length"> ({{ costing.invoiced.numbers.join(', ') }})</template></span>
        </dd>
        <dt>Marge</dt>
        <dd :class="{ 'wo-costing__loss': costing.margin_cents < 0 }">
          {{ marginText }}
        </dd>
      </dl>
      <details class="wo-costing__materials">
        <summary>Materiaal per artikel ({{ costing.materials.length }})</summary>
      <UiTable
        :columns="materialColumns"
        :rows="costing.materials"
        :row-key="(row) => `${row.code}|${row.description}`"
        caption="Materiaal"
        empty="Geen materiaal begroot of verbruikt."
      >
        <template #cell-article="{ row }">
          <span class="wo-name">{{ row.description }}<template v-if="row.extra"> (extra)</template></span>
          <span class="wo-sub">{{ row.code }}</span>
        </template>
        <template #cell-planned="{ row }">
          {{ formatHundredths(row.planned_hundredths) }} {{ row.unit }}
        </template>
        <template #cell-used="{ row }">
          {{ formatHundredths(row.used_hundredths) }} {{ row.unit }}
        </template>
        <template #cell-value="{ row }">
          {{ formatCents(row.used_cents) }}
        </template>
        <template #cell-cost="{ row }">
          {{ formatCents(row.used_cost_cents) }}
        </template>
      </UiTable>
      </details>
      <UiAlert
        v-for="warning in costing.warnings"
        :key="warning"
        tone="warning"
      >
        {{ warning }}
      </UiAlert>
    </template>
  </UiCard>
</template>
