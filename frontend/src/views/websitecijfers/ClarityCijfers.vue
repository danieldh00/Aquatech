<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchClarityFigures, type ClarityFigures } from '@/api/website-figures'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiStats from '@/components/ui/UiStats.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { inPwa } from '@/pwa/in-pwa'

import { minutes, number, opensWebsite, pageName, percent } from './figures'

/** Where visitors get stuck, from the figures of Microsoft Clarity that the Hub keeps every night. */
const props = defineProps<{ days: string }>()

const data = ref<ClarityFigures | null>(null)
const loadError = ref<string | null>(null)

const tiles = computed(() => {
  const site = data.value?.site ?? null
  if (site === null) return []
  const share = (label: string, visits: number) => ({ value: number(visits), label: `${label} · ${percent(visits, site.sessions)} van de bezoeken` })
  return [
    { value: number(site.sessions), label: 'Opgenomen bezoeken · alleen wie cookies accepteert' },
    { value: minutes(site.seconds), label: 'Actieve tijd · minuten per bezoek, gemiddeld' },
    share('Kliks zonder effect', site.dead_clicks),
    share('Geïrriteerde kliks', site.rage_clicks),
    share('Meteen terug', site.quick_backs),
    share('Fout op de pagina', site.errors),
  ]
})
const rows = computed(() => (data.value?.pages ?? []).map((page) => ({ ...page, name: pageName(page.path) })))
const right = 'right' as const
const columns = [
  { key: 'name', label: 'Pagina' },
  { key: 'sessions', label: 'Bezoeken', align: right },
  { key: 'seconds', label: 'Actieve tijd', align: right },
  { key: 'scroll', label: 'Gescrold', align: right },
  { key: 'dead_clicks', label: 'Klik zonder effect', align: right },
  { key: 'rage_clicks', label: 'Geïrriteerd', align: right },
  { key: 'quick_backs', label: 'Meteen terug', align: right },
  { key: 'errors', label: 'Fout', align: right },
]

watch(() => props.days, async (days) => {
  loadError.value = null
  try {
    const next = await fetchClarityFigures(days)
    // Another period may have been chosen meanwhile.
    if (days === props.days) data.value = next
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
}, { immediate: true })
</script>

<template>
  <UiAlert
    v-if="loadError"
    tone="error"
  >
    De cijfers van Clarity konden niet worden geladen: {{ loadError }}
  </UiAlert>
  <p
    v-else-if="data === null"
    aria-busy="true"
  >
    Cijfers laden…
  </p>
  <template v-else>
    <UiAlert v-if="!data.connected">
      Clarity is nog niet gekoppeld.
      <RouterLink
        v-if="opensWebsite()"
        to="/website/instellingen"
      >
        Koppelen bij Website &gt; Instellingen
      </RouterLink>
    </UiAlert>
    <UiAlert
      v-else-if="data.error"
      tone="error"
    >
      {{ data.error }}
    </UiAlert>
    <UiAlert v-else-if="data.since === null">
      Clarity is gekoppeld. De eerste cijfers staan er na middernacht.
    </UiAlert>
    <template v-if="data.since !== null">
      <p class="clarity-note">
        Tot en met gisteren, bewaard sinds {{ data.since }}.
      </p>
      <UiStats
        :items="tiles"
        label="Waar bezoekers vastlopen"
      />
      <UiCard title="Per pagina">
        <UiTable
          :columns="columns"
          :rows="rows"
          :row-key="(row) => row.path"
          caption="Clarity-cijfers per pagina"
          empty="Nog geen bezoeken in deze periode."
        >
          <template #cell-name="{ row }">
            <span class="clarity-page">{{ row.name }}</span>
          </template>
          <template #cell-seconds="{ row }">
            {{ minutes(row.seconds) }}
          </template>
          <template #cell-scroll="{ row }">
            {{ row.scroll === null ? '–' : percent(row.scroll, 1) }}
          </template>
        </UiTable>
        <p class="clarity-note">
          De laatste vier {{ inPwa() ? 'cijfers' : 'kolommen' }} zijn het aantal bezoeken waarin dat gebeurde. Een bezoek aan meerdere pagina's staat bij elke pagina.
        </p>
      </UiCard>
    </template>
    <UiCard title="Opnames en heatmaps">
      <p>
        Clarity geeft opnames en heatmaps niet door aan andere systemen. Die bekijk je
        <a
          :href="data.url"
          target="_blank"
          rel="noopener noreferrer"
        >in Clarity zelf</a>.
      </p>
    </UiCard>
  </template>
</template>

<style scoped>
p {
  margin: 0;
}

.clarity-note {
  color: var(--color-text-muted);
}

.clarity-page {
  display: block;
  min-width: 9em;
  white-space: normal;
  overflow-wrap: anywhere;
}
</style>
