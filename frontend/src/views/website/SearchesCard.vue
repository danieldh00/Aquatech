<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchSearches, type PageSearches } from '@/api/website-seo'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { can } from '@/session'

import SeoSuggest from './SeoSuggest.vue'

/**
 * The searches of Google that belong to this page, and a proposal of AI that answers them better. It loads after the form: Google can take
 * a few seconds. Without searches there is no card.
 */
const props = defineProps<{ kind: string, id: string, search: string }>()
const emit = defineEmits<{ fill: [field: string, text: string], add: [field: string, html: string] }>()

const searches = ref<PageSearches | null>(null)
const error = ref<string | null>(null)

/** The one that the user came for goes first. */
const rows = computed(() => [...searches.value?.rows ?? []]
  .sort((a, b) => Number(b.name === props.search) - Number(a.name === props.search))
  .map((row) => ({ ...row, lacking: row.missing.join(', ') || '–' })))
const columns = [
  { key: 'name', label: 'Zoekopdracht' },
  { key: 'impressions', label: 'Vertoningen', align: 'right' as const },
  { key: 'position', label: 'Positie', align: 'right' as const },
  { key: 'lacking', label: 'Nog niet op de pagina' },
]
const shown = (value: number): string => value.toLocaleString('nl-NL', { maximumFractionDigits: 1 })

onMounted(async () => {
  try {
    searches.value = await fetchSearches(props.kind, props.id)
  } catch (problem) {
    error.value = problem instanceof ApiError ? problem.userMessage : 'Onbekende fout'
  }
})
</script>

<template>
  <UiCard
    v-if="searches || error"
    :title="searches ? `Zoekopdrachten in Google (${searches.total})` : 'Zoekopdrachten in Google'"
  >
    <UiAlert
      v-if="error"
      tone="error"
    >
      {{ error }}
    </UiAlert>
    <details
      v-if="searches"
      :open="search !== ''"
    >
      <summary>Waarop deze pagina gevonden wordt</summary>
      <div class="searches">
        <p class="searches-note">
          Zoekopdrachten van de laatste vier weken die bij deze pagina horen. Een woord dat nog niet op de pagina staat hoort er alleen op als het klopt.
          <template v-if="searches.total > rows.length">
            Je ziet de {{ rows.length }} meest vertoonde.
          </template>
        </p>
        <UiTable
          :columns="columns"
          :rows="rows"
          :row-key="(row) => row.name"
          caption="Zoekopdrachten van deze pagina"
        >
          <template #cell-name="{ row }">
            <component
              :is="row.name === search ? 'strong' : 'span'"
              class="searches-name"
            >
              {{ row.name }}
            </component>
            <span
              v-if="row.elsewhere"
              class="searches-note searches-name"
            >Google toont nu een andere pagina</span>
          </template>
          <template #cell-impressions="{ row }">
            {{ shown(row.impressions) }}
          </template>
          <template #cell-position="{ row }">
            {{ shown(row.position) }}
          </template>
        </UiTable>
        <SeoSuggest
          v-if="can('website.bewerken')"
          :id="id"
          :kind="kind"
          :ready="searches.ai"
          :searches="{ search, fields: searches.fields }"
          @fill="(field, text) => emit('fill', field, text)"
          @add="(field, html) => emit('add', field, html)"
        />
        <p class="searches-note">
          Google leest een pagina pas na dagen of weken opnieuw. Een betere tekst helpt, maar een plek hoger is nooit zeker.
        </p>
      </div>
    </details>
  </UiCard>
</template>

<style scoped>
.searches {
  display: grid;
  margin-top: 8px;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
}

.searches p {
  margin: 0;
}

.searches-note {
  color: var(--color-text-muted);
}

.searches-name {
  display: block;
  min-width: 9em;
  white-space: normal;
  overflow-wrap: anywhere;
}

summary {
  padding: 4px 0;
  cursor: pointer;
}
</style>
