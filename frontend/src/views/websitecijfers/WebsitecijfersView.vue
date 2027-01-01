<script setup lang="ts">
import { computed, defineAsyncComponent, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { momentLabel } from '@/api/klanten'
import { fetchSiteFigures, PERIODS, type Period, type SiteFigures } from '@/api/site-figures'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiStats from '@/components/ui/UiStats.vue'
import UiTable from '@/components/ui/UiTable.vue'
import UiTabs from '@/components/ui/UiTabs.vue'
import { choiceField, useListAddress } from '@/composables/useListAddress'

import EigenTellingen from './EigenTellingen.vue'
import { barName, compared, decimal, number, percent, position } from './figures'
import StaafGrafiek from './StaafGrafiek.vue'

/**
 * Visitors, requests and search results of aquatechservice.nl (Melding: TAK-0628, TAK-0635). Until this Hub shows the website, the website
 * sends them (ADR 0195). After that the Hub counts, and Google and Clarity have a tab of their own (ADR 0196).
 */
const GoogleCijfers = defineAsyncComponent(() => import('./GoogleCijfers.vue'))
const ClarityCijfers = defineAsyncComponent(() => import('./ClarityCijfers.vue'))
const TABS = [['bezoek', 'Bezoek'], ['google', 'Google'], ['clarity', 'Clarity']] as const
type Tab = (typeof TABS)[number][0]

const SITE = 'https://aquatechservice.nl'
/** Without a new figure this long, the website no longer reaches the Hub. */
const LATE_MS = 6 * 3_600_000

const data = ref<SiteFigures | null>(null)
const loadError = ref<string | null>(null)
const period = ref<string>('28')
const periodLabels: Record<Period, string> = { 7: '7 dagen', 28: '4 weken', 91: '13 weken', 364: '52 weken' }
const periodOptions = PERIODS.map((value) => ({ value, label: periodLabels[value] }))
const tab = ref<Tab>('bezoek')
useListAddress({ periode: choiceField(period, periodOptions), deel: choiceField(tab, TABS.map(([value]) => ({ value }))) })

const here = computed(() => data.value?.here === true)
const shown = computed<Tab>(() => (here.value ? tab.value : 'bezoek'))

const visits = computed(() => data.value?.visits?.figures[period.value as Period] ?? null)
const search = computed(() => data.value?.search?.figures ?? null)
const late = computed(() => {
  const sent = data.value?.visits?.sent_at ?? null
  return sent !== null && Date.now() - Date.parse(sent) > LATE_MS
})

const tiles = computed(() => {
  const figures = visits.value
  if (figures === null) return []
  const { now, before, contact } = figures
  return [
    { value: number(now.requests), label: compared('Aanvragen', number(before?.requests)) },
    { value: number(now.visits), label: compared('Bezoeken', number(before?.visits)) },
    { value: number(now.views), label: compared("Bekeken pagina's", number(before?.views)) },
    ...(figures.rate === undefined ? [] : [{ value: figures.rate === null ? '–' : percent(figures.rate, 1), label: 'Aanvragen per bezoek' }]),
    // With cards of their own these do not have to be here.
    ...(figures.clicks ? [] : [{ value: number(contact.phone), label: 'Klikken op bellen' }, { value: number(contact.whatsapp), label: 'Klikken op WhatsApp' }]),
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
    { value: position(now.position), label: compared('Gemiddelde positie', position(before.position)) },
  ]
})
const bars = computed(() => (visits.value?.bars ?? []).map((bar) => ({ ...bar, name: barName(bar) })))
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
  <UiTabs
    v-if="here"
    label="Soorten cijfers"
    :tabs="TABS"
    :current="shown"
    @choose="tab = $event"
  />
  <GoogleCijfers v-if="shown === 'google'" />
  <template v-else-if="visits">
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
      <span
        v-if="shown === 'bezoek'"
        class="muted"
      >{{ visits.from }} tot en met {{ visits.until }}, bijgewerkt op {{ momentLabel(data?.visits?.sent_at ?? null) }}</span>
    </div>
    <ClarityCijfers
      v-if="shown === 'clarity'"
      :days="period"
    />
  </template>
  <template v-if="visits && shown === 'bezoek'">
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
    <EigenTellingen
      v-if="visits.clicks && visits.cookies"
      :clicks="visits.clicks"
      :cookies="visits.cookies"
    />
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
  <UiAlert v-else-if="visits && !here">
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
