<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { momentLabel } from '@/api/klanten'
import { fetchSiteFigures, PERIODS, type Period, type SiteFigures } from '@/api/site-figures'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiStats from '@/components/ui/UiStats.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { choiceField, useListAddress } from '@/composables/useListAddress'

import StaafGrafiek from './StaafGrafiek.vue'

/** Visitors, requests and search results of aquatechservice.nl (Melding: TAK-0628, ADR 0195). The website counts and sends them. */
const SITE = 'https://aquatechservice.nl'
/** Without a new figure this long, the website no longer reaches the Hub. */
const LATE_MS = 6 * 3_600_000

const data = ref<SiteFigures | null>(null)
const loadError = ref<string | null>(null)
const period = ref<string>('28')
const periodLabels: Record<Period, string> = { 7: '7 dagen', 28: '4 weken', 91: '13 weken', 364: '52 weken' }
const periodOptions = PERIODS.map((value) => ({ value, label: periodLabels[value] }))
useListAddress({ periode: choiceField(period, periodOptions) })

const visits = computed(() => data.value?.visits?.figures[period.value as Period] ?? null)
const search = computed(() => data.value?.search?.figures ?? null)
const late = computed(() => {
  const sent = data.value?.visits?.sent_at ?? null
  return sent !== null && Date.now() - Date.parse(sent) > LATE_MS
})

const number = (value: number | null | undefined): string => (value === null || value === undefined ? '–' : value.toLocaleString('nl-NL'))
const decimal = (value: number): string => value.toLocaleString('nl-NL', { minimumFractionDigits: 1, maximumFractionDigits: 1 })
const percent = (part: number, whole: number): string => (whole === 0 ? '–' : `${decimal((part / whole) * 100)}%`)
const compared = (label: string, before: string): string => (before === '–' ? label : `${label} · ${before} in de periode ervoor`)

const tiles = computed(() => {
  const shown = visits.value
  if (shown === null) return []
  return [
    { value: number(shown.now.requests), label: compared('Aanvragen', number(shown.before?.requests)) },
    { value: number(shown.now.visits), label: compared('Bezoeken', number(shown.before?.visits)) },
    { value: number(shown.now.views), label: compared("Bekeken pagina's", number(shown.before?.views)) },
    { value: number(shown.contact.phone), label: 'Klikken op bellen' },
    { value: number(shown.contact.whatsapp), label: 'Klikken op WhatsApp' },
  ]
})
const searchTiles = computed(() => {
  const found = search.value
  if (found === null) return []
  const { now, before } = found
  return [
    { value: number(now.clicks), label: compared('Klikken', number(before.clicks)) },
    { value: number(now.impressions), label: compared('Vertoningen', number(before.impressions)) },
    { value: percent(now.clicks, now.impressions), label: compared('Klikt door', percent(before.clicks, before.impressions)) },
    { value: now.impressions === 0 ? '–' : decimal(now.position), label: compared('Gemiddelde positie', before.impressions === 0 ? '–' : decimal(before.position)) },
  ]
})
const bars = computed(() => (visits.value?.bars ?? []).map((bar) => ({ ...bar, name: bar.from === bar.until ? bar.from : `${bar.from} t/m ${bar.until}` })))
const charts = computed(() => [
  { title: 'Aanvragen', tone: 'green' as const, bars: bars.value.map((bar) => ({ name: bar.from, value: bar.requests })) },
  { title: 'Bezoeken', tone: 'navy' as const, bars: bars.value.map((bar) => ({ name: bar.from, value: bar.visits })) },
])

const right = 'right' as const
const pageColumns = [{ key: 'path', label: 'Pagina' }, { key: 'views', label: 'Bekeken', align: right }, { key: 'visits', label: 'Hier binnengekomen', align: right }]
const sourceColumns = [{ key: 'label', label: 'Herkomst' }, { key: 'visits', label: 'Bezoeken', align: right }, { key: 'requests', label: 'Aanvragen', align: right }]
const barColumns = [{ key: 'name', label: 'Datum', sortable: false }, { key: 'requests', label: 'Aanvragen', align: right }, { key: 'visits', label: 'Bezoeken', align: right }]
const foundColumns = (name: string) => [
  { key: 'name', label: name }, { key: 'clicks', label: 'Klikken', align: right }, { key: 'impressions', label: 'Vertoningen', align: right }, { key: 'position', label: 'Positie', align: right },
]

onMounted(async () => {
  try {
    data.value = await fetchSiteFigures()
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
})
</script>

<template>
  <UiPageHeader
    title="Websitecijfers"
    subtitle="Bezoekers, aanvragen en zoekresultaten van aquatechservice.nl. De website telt zelf, zonder cookies."
  />
  <UiAlert
    v-if="loadError"
    tone="error"
  >
    De cijfers konden niet worden geladen: {{ loadError }}
  </UiAlert>
  <p
    v-else-if="data === null"
    aria-busy="true"
  >
    Cijfers laden…
  </p>
  <UiAlert v-else-if="data.visits === null">
    De website heeft nog geen cijfers gestuurd. Dat gebeurt vanzelf elk uur, zodra de website aan de Hub is gekoppeld (Beheer > Koppelingen > Websites).
  </UiAlert>
  <template v-if="visits">
    <UiAlert
      v-if="late"
      tone="warning"
    >
      De website heeft al een tijd geen nieuwe cijfers gestuurd. Dit zijn de laatste.
    </UiAlert>
    <div class="period">
      <UiSelect
        id="websitecijfers-periode"
        v-model="period"
        aria-label="Periode"
        :options="periodOptions"
      />
      <span class="muted">{{ visits.from }} tot en met {{ visits.until }}, bijgewerkt op {{ momentLabel(data?.visits?.sent_at ?? null) }}</span>
    </div>
    <UiStats
      :items="tiles"
      label="Bezoekers en aanvragen"
    />
    <div class="pair">
      <UiCard
        v-for="chart in charts"
        :key="chart.title"
        :title="chart.title"
      >
        <StaafGrafiek
          :label="`${chart.title} per periode`"
          :bars="chart.bars"
          :tone="chart.tone"
        />
      </UiCard>
      <UiCard title="Best bekeken pagina's">
        <UiTable
          :columns="pageColumns"
          :rows="visits.pages"
          :row-key="(row) => row.path"
          caption="Best bekeken pagina's"
          empty="Nog geen bezoeken geteld."
        >
          <template #cell-path="{ row }">
            <a
              class="path"
              :href="`${SITE}${row.path}`"
              target="_blank"
              rel="noopener"
            >{{ row.path === '/' ? 'Startpagina' : row.path }}</a>
          </template>
        </UiTable>
      </UiCard>
      <UiCard title="Waar bezoekers vandaan komen">
        <UiTable
          :columns="sourceColumns"
          :rows="visits.sources"
          :row-key="(row) => row.label"
          caption="Waar bezoekers vandaan komen"
          empty="Nog geen bezoeken geteld."
        />
      </UiCard>
    </div>
    <UiCard title="Per dag of periode">
      <details>
        <summary>Aanvragen en bezoeken als tabel</summary>
        <UiTable
          :columns="barColumns"
          :rows="bars"
          :row-key="(row) => row.name"
          caption="Aanvragen en bezoeken per periode"
        >
          <template #cell-requests="{ row }">
            {{ row.requests ?? 'Niet geteld' }}
          </template>
          <template #cell-visits="{ row }">
            {{ row.visits ?? 'Niet geteld' }}
          </template>
        </UiTable>
      </details>
    </UiCard>
  </template>
  <template v-if="search">
    <h2>In Google</h2>
    <p class="muted">
      Uit Google Search Console, {{ search.from }} tot en met {{ search.until }}. Google loopt een paar dagen achter en laat zoekopdrachten van maar een paar mensen weg.
    </p>
    <UiStats
      :items="searchTiles"
      label="Zoekresultaten"
    />
    <div class="pair">
      <UiCard title="Waarop ze je vinden">
        <UiTable
          :columns="foundColumns('Zoekopdracht')"
          :rows="search.queries"
          :row-key="(row) => row.name"
          caption="Zoekopdrachten"
          empty="Google heeft nog geen zoekopdrachten."
        >
          <template #cell-position="{ row }">
            {{ decimal(row.position) }}
          </template>
        </UiTable>
      </UiCard>
      <UiCard title="Pagina's in Google">
        <UiTable
          :columns="foundColumns('Pagina')"
          :rows="search.pages"
          :row-key="(row) => row.name"
          caption="Pagina's in Google"
          empty="Google heeft nog geen pagina's."
        >
          <template #cell-position="{ row }">
            {{ decimal(row.position) }}
          </template>
        </UiTable>
      </UiCard>
    </div>
  </template>
  <UiAlert v-else-if="visits">
    Er zijn nog geen cijfers van Google. Die komen vanzelf als Search Console in het beheer van de website is gekoppeld.
  </UiAlert>
</template>

<style scoped>
.period {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 14px;
  align-items: center;
}

.period :deep(select) {
  width: auto;
}

.pair {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr));
  gap: 16px;
  align-items: start;
}

.path {
  padding: 4px 0;
  display: block;
  min-width: 9em;
  white-space: normal;
  overflow-wrap: anywhere;
}

.muted {
  color: var(--color-text-muted);
}

h2 {
  margin: 8px 0 0;
}

summary {
  margin-bottom: 10px;
  cursor: pointer;
}
</style>
