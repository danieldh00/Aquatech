<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'

import { ApiError } from '@/api/errors'
import { downloadSalesReport, fetchSalesReport, type SalesReportData } from '@/api/webshop-report'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiStats from '@/components/ui/UiStats.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatCents } from '@/utils/money'
import { saveFile } from '@/utils/save-file'
import type { SortState } from '@/components/ui/sort'
import { choiceField, rowSortField, useListAddress } from '@/composables/useListAddress'

import SalesTabs from '../sales/SalesTabs.vue'
import { type PeriodPreset, PERIOD_PRESETS, periodField, presetRange } from './report-periods'
import { WEBSHOP_SUBTITLE, webshopTabs, WEBSHOP_TITLE } from './webshop-tabs'

import '../sales/sales.css'
import './web-orders.css'
import './web-report.css'

/**
 * Webshopbestellingen > Rapportage: revenue excl. VAT of the shipped lines, FIFO purchase value, gross profit and margin
 * per period, article and category, as the old tab. A line without a known purchase price is shown as unknown, never
 * guessed (the margin counts only the revenue whose price is known).
 */

const TOP = 10
const intervalOptions = [
  { value: '', label: 'Automatisch' },
  { value: 'day', label: 'Per dag' },
  { value: 'week', label: 'Per week' },
  { value: 'month', label: 'Per maand' },
]

const initial = presetRange('year') ?? { from: '', to: '' }
const preset = ref<PeriodPreset>('year')
const from = ref(initial.from)
const to = ref(initial.to)
const interval = ref('')
const sort = ref<SortState | undefined>(undefined)
const report = ref<SalesReportData | null>(null)
const loading = ref(true)
const loadError = ref<string | null>(null)
let requestId = 0

const exporting = useSubmit()

/** Downloads the report of the current period as Excel. */
async function exportReport(): Promise<void> {
  await exporting.run(async () => {
    const file = await downloadSalesReport(query())
    saveFile(file.blob, file.filename)
  })
}

/** The current period and interval as the API query. */
function query(): { from: string; to: string; interval: 'day' | 'week' | 'month' | '' } {
  return { from: from.value, to: to.value, interval: interval.value as 'day' | 'week' | 'month' | '' }
}

/** Loads the report; a slower older answer never replaces a newer one. */
async function load(): Promise<void> {
  if (from.value === '' || to.value === '') return
  const current = ++requestId
  loading.value = true
  loadError.value = null
  try {
    const result = await fetchSalesReport(query())
    if (current === requestId) report.value = result
  } catch (error) {
    if (current === requestId) loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    if (current === requestId) loading.value = false
  }
}

watch(preset, (value) => {
  const range = presetRange(value)
  if (range === null) return
  from.value = range.from
  to.value = range.to
})
const itemColumns = [
  { key: 'item', label: 'Artikel', sortKey: 'name' },
  { key: 'category', label: 'Categorie' },
  { key: 'qty', label: 'Aantal', align: 'right' as const },
  { key: 'revenue', label: 'Omzet', sortKey: 'revenue_cents', align: 'right' as const },
  { key: 'cost', label: 'Inkoop', right: 'gegevens.inkoopprijzen', align: 'right' as const },
  { key: 'profit', label: 'Brutowinst', sortKey: 'profit_cents', align: 'right' as const },
  { key: 'margin', label: 'Marge', right: 'gegevens.marges', align: 'right' as const },
]

useListAddress({
  periode: periodField(preset, from, to),
  interval: choiceField(interval, intervalOptions),
  sorteer: rowSortField(sort, () => itemColumns),
}, { load })

onMounted(() => void load())

/** A euro amount, or a dash when there is nothing to show. */
function euro(cents: number): string {
  return formatCents(cents)
}

function pct(value: number | null): string {
  return value === null ? '–' : `${value.toFixed(1).replace('.', ',')}%`
}

function quantity(value: number): string {
  return value.toLocaleString('nl-NL', { maximumFractionDigits: 3 })
}

const tiles = computed(() => {
  const totals = report.value?.totals
  const stock = report.value?.stock
  return [
    { value: totals ? euro(totals.revenue_cents) : '–', label: totals ? `Omzet artikelen (excl. btw) · ${String(totals.orders)} bestellingen` : 'Omzet artikelen (excl. btw)' },
    { value: totals ? euro(totals.cost_cents) : '–', label: 'Inkoopwaarde (FIFO)' },
    { value: totals ? euro(totals.profit_cents) : '–', label: 'Brutowinst' },
    { value: totals ? pct(totals.margin_pct) : '–', label: 'Marge' },
    { value: stock ? euro(stock.value_cents) : '–', label: 'Voorraadwaarde nu (FIFO)' },
  ]
})

const bucketLabels: Record<'day' | 'week' | 'month', string> = { day: 'dag', week: 'week', month: 'maand' }
/** Series of the chart. Without the right on purchase prices or margins the server leaves those amounts out (NaN), so that series is not drawn. */
const SERIES = [
  { kind: 'revenue', field: 'revenue_cents', label: 'Omzet' },
  { kind: 'cost', field: 'cost_cents', label: 'Inkoop' },
  { kind: 'profit', field: 'profit_cents', label: 'Brutowinst' },
] as const
const shownSeries = computed(() => SERIES.filter((entry) => !Number.isNaN(report.value?.totals[entry.field] ?? 0)))
const profitKnown = computed(() => shownSeries.value.some((entry) => entry.kind === 'profit'))
const chartTitle = computed(() => {
  const names = shownSeries.value.map((entry, index) => (index === 0 ? entry.label : entry.label.toLowerCase()))
  return `${names.join(', ').replace(/, ([^,]+)$/, ' en $1')} per ${bucketLabels[report.value?.interval ?? 'month']}`
})

/** Short label under a bar: day/month number, month name for months. */
function bucketLabel(start: string): string {
  const [year, month, day] = start.split('-').map(Number)
  const date = new Date(year ?? 1970, (month ?? 1) - 1, day ?? 1)
  if (report.value?.interval === 'month') return date.toLocaleDateString('nl-NL', { month: 'short', year: '2-digit' })
  return date.toLocaleDateString('nl-NL', { day: 'numeric', month: 'short' })
}

const CHART = { width: 720, height: 220, left: 8, bottom: 26, top: 8 }
const bars = computed(() => {
  const series = report.value?.series ?? []
  const shown = shownSeries.value
  const max = Math.max(1, ...series.flatMap((entry) => shown.map(({ field }) => entry[field])))
  const plotHeight = CHART.height - CHART.bottom - CHART.top
  const slot = (CHART.width - CHART.left * 2) / Math.max(1, series.length)
  const barWidth = Math.max(1, Math.min(18, (slot - 4) / shown.length))
  return series.map((entry, index) => {
    const x = CHART.left + index * slot + (slot - barWidth * shown.length) / 2
    const make = (cents: number, offset: number, kind: string): { x: number; y: number; width: number; height: number; kind: string } => {
      const height = (Math.max(0, cents) / max) * plotHeight
      return { x: x + offset * barWidth, y: CHART.top + plotHeight - height, width: barWidth - 1, height, kind }
    }
    return {
      key: entry.start,
      label: bucketLabel(entry.start),
      labelX: CHART.left + index * slot + slot / 2,
      title: `${bucketLabel(entry.start)}: ${shown.map(({ field, label }) => `${label.toLowerCase()} ${euro(entry[field])}`).join(', ')}`,
      rects: shown.map(({ field, kind }, place) => make(entry[field], place, kind)),
    }
  })
})
/** Every n-th label so the axis stays readable with many buckets. */
const labelStep = computed(() => Math.max(1, Math.ceil(bars.value.length / 12)))

function share(value: number, rows: readonly { profit_cents: number }[]): number {
  const max = Math.max(1, ...rows.map((row) => Math.abs(row.profit_cents)))
  return Math.min(100, (Math.abs(value) / max) * 100)
}

const topItems = computed(() => (report.value?.items ?? []).slice(0, TOP))
const topCategories = computed(() => (report.value?.categories ?? []).slice(0, TOP))
</script>

<template>
  <UiPageHeader
    :title="WEBSHOP_TITLE"
    :subtitle="WEBSHOP_SUBTITLE"
  />
  <SalesTabs
    label="Webshopbestellingen"
    current="report"
    :items="webshopTabs()"
  />

  <div class="sl-filters">
    <UiSelect
      id="wr-preset"
      v-model="preset"
      class="auto"
      aria-label="Periode"
      :options="PERIOD_PRESETS"
    />
    <label for="wr-from">Van
      <UiInput
        id="wr-from"
        v-model="from"
        type="date"
        @update:model-value="preset = 'custom'"
      />
    </label>
    <label for="wr-to">Tot en met
      <UiInput
        id="wr-to"
        v-model="to"
        type="date"
        @update:model-value="preset = 'custom'"
      />
    </label>
    <label for="wr-interval">Grafiek
      <UiSelect
        id="wr-interval"
        v-model="interval"
        class="auto"
        :options="intervalOptions"
      />
    </label>
    <span class="spacer" />
    <UiButton
      :busy="exporting.busy.value"
      @click="exportReport"
    >
      Exporteer naar Excel
    </UiButton>
  </div>
  <p class="wo-note">
    Omzet en inkoop van de verzonden artikelen in de gekozen periode, exclusief btw. De inkoopwaarde komt uit de voorraadlagen (FIFO); een afgeboekt artikel zonder bekende inkoopprijs telt als onbekend en doet niet mee in winst en marge.
  </p>

  <UiAlert
    v-if="loadError"
    tone="error"
  >
    De rapportage kon niet worden geladen: {{ loadError }}
  </UiAlert>
  <UiAlert
    v-if="exporting.error.value"
    tone="error"
  >
    {{ exporting.error.value }}
  </UiAlert>
  <UiAlert
    v-if="report && report.totals.unknown_qty > 0"
    tone="warning"
  >
    Van {{ quantity(report.totals.unknown_qty) }} verzonden stuks is de inkoopprijs niet bekend. Die tellen niet mee in inkoopwaarde, winst en marge.
  </UiAlert>
  <UiAlert
    v-if="report?.truncated"
    tone="info"
  >
    De periode is te groot voor één overzicht: alleen de eerste regels zijn meegeteld. Kies een kortere periode.
  </UiAlert>

  <div :aria-busy="loading ? 'true' : 'false'">
    <UiStats
      :items="tiles"
      label="KPI's van de rapportage"
    />

    <section class="wr-block">
      <h2>{{ chartTitle }}</h2>
      <p
        v-if="!report || report.series.length === 0"
        class="wo-note"
      >
        {{ loading ? 'Rapportage laden…' : 'Geen verzonden bestellingen in deze periode.' }}
      </p>
      <template v-else>
        <svg
          class="wr-chart"
          :viewBox="`0 0 ${CHART.width} ${CHART.height}`"
          role="img"
          :aria-label="chartTitle"
        >
          <g
            v-for="(bar, index) in bars"
            :key="bar.key"
          >
            <title>{{ bar.title }}</title>
            <rect
              v-for="rect in bar.rects"
              :key="rect.kind"
              :class="`wr-bar wr-bar--${rect.kind}`"
              :x="rect.x"
              :y="rect.y"
              :width="rect.width"
              :height="rect.height"
            />
            <text
              v-if="index % labelStep === 0"
              class="wr-axis"
              :x="bar.labelX"
              :y="CHART.height - 8"
              text-anchor="middle"
            >{{ bar.label }}</text>
          </g>
        </svg>
        <ul class="wr-legend">
          <li
            v-for="entry in shownSeries"
            :key="entry.kind"
          >
            <span :class="`wr-dot wr-dot--${entry.kind}`" />{{ entry.label }}
          </li>
        </ul>
      </template>
    </section>

    <div
      v-if="profitKnown"
      class="wr-split"
    >
      <section class="wr-block">
        <h2>Artikelen met de meeste brutowinst</h2>
        <p
          v-if="topItems.length === 0"
          class="wo-note"
        >
          Geen gegevens.
        </p>
        <ul
          v-else
          class="wr-hbars"
        >
          <li
            v-for="row in topItems"
            :key="row.code"
          >
            <span class="wr-hbar-name">{{ row.name }} <span class="wo-muted">{{ row.code }}</span></span>
            <span class="wr-hbar-track"><span
              class="wr-hbar-fill"
              :style="{ width: `${String(share(row.profit_cents, topItems))}%` }"
            /></span>
            <span class="wr-hbar-value">{{ euro(row.profit_cents) }}</span>
          </li>
        </ul>
      </section>
      <section class="wr-block">
        <h2>Brutowinst per categorie</h2>
        <p
          v-if="topCategories.length === 0"
          class="wo-note"
        >
          Geen gegevens.
        </p>
        <ul
          v-else
          class="wr-hbars"
        >
          <li
            v-for="row in topCategories"
            :key="row.name"
          >
            <span class="wr-hbar-name">{{ row.name }}</span>
            <span class="wr-hbar-track"><span
              class="wr-hbar-fill"
              :style="{ width: `${String(share(row.profit_cents, topCategories))}%` }"
            /></span>
            <span class="wr-hbar-value">{{ euro(row.profit_cents) }}</span>
          </li>
        </ul>
      </section>
    </div>

    <section class="wr-block">
      <h2>Alle artikelen</h2>
      <UiTable
        v-model:row-sort="sort"
        :columns="itemColumns"
        :rows="report?.items ?? []"
        :row-key="(row) => row.code"
        caption="Alle artikelen"
        :empty="loading ? 'Rapportage laden…' : 'Geen verzonden artikelen in deze periode.'"
      >
        <template #cell-item="{ row }">
          {{ row.name }}
          <span class="wo-sub">{{ row.code }}</span>
        </template>
        <template #cell-qty="{ row }">
          {{ quantity(row.qty) }}
        </template>
        <template #cell-revenue="{ row }">
          {{ euro(row.revenue_cents) }}
        </template>
        <template #cell-cost="{ row }">
          {{ row.unknown_qty > 0 && row.cost_cents === 0 ? 'onbekend' : euro(row.cost_cents) }}
        </template>
        <template #cell-profit="{ row }">
          {{ row.known_revenue_cents === 0 ? '–' : euro(row.profit_cents) }}
        </template>
        <template #cell-margin="{ row }">
          {{ pct(row.margin_pct) }}
        </template>
      </UiTable>
    </section>
  </div>
</template>
