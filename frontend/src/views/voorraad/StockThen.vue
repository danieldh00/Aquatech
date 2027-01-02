<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchStockOnDate, type StockThenPage } from '@/api/stock'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiStats from '@/components/ui/UiStats.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { can } from '@/session'
import { shortDay } from '@/utils/day'
import { formatCents } from '@/utils/money'
import { formatQuantity } from '@/utils/quantity'

/**
 * Artikelen > Voorraad with "Stand op": every article that had stock at the end of that day, archived ones too, with its
 * value then (Melding: TAK-0543). Location, minimum and reservations are only known for now, so they are not here.
 */
const props = defineProps<{ date: string; search: string; category: string; counted: string }>()

/** The page is that of the screen, which keeps it in the address and goes back to 1 for another day or search. */
const page = defineModel<number>('page', { required: true })
const pageSize = defineModel<number>('pageSize', { required: true })

const LOAD_DELAY_MS = 300

const result = ref<StockThenPage | null>(null)
const loading = ref(true)
const loadError = ref<string | null>(null)

const columns = [
  { key: 'code', label: 'Code' },
  { key: 'name', label: 'Omschrijving' },
  { key: 'on_hand', label: 'Op voorraad', align: 'right' as const },
  { key: 'value', label: 'Waarde', right: 'gegevens.inkoopprijzen', align: 'right' as const },
]
const stats = computed(() => (result.value === null ? [] : [
  { label: `Artikelen op ${shortDay(result.value.date)}`, value: String(result.value.total) },
  ...(can('gegevens.inkoopprijzen')
    ? [{ label: result.value.kpis.unknown_articles > 0 ? `Waarde inkoop ${props.counted} (${String(result.value.kpis.unknown_articles)} zonder prijs)` : `Waarde inkoop ${props.counted}`, value: formatCents(result.value.kpis.value_cents) }]
    : []),
]))

let requestNumber = 0

async function load(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const answer = await fetchStockOnDate({ date: props.date, search: props.search, category: props.category, page: page.value, perPage: pageSize.value })
    if (current !== requestNumber) return
    result.value = answer
    loadError.value = null
  } catch (error) {
    if (current !== requestNumber) return
    result.value = null
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    if (current === requestNumber) loading.value = false
  }
}

// Typing a year or a search text changes the question several times: ask once it stands still.
let timer: ReturnType<typeof setTimeout> | undefined
watch(() => [props.date, props.search, props.category], () => {
  clearTimeout(timer)
  timer = setTimeout(() => void load(), LOAD_DELAY_MS)
})
watch([page, pageSize], () => {
  void load()
})
void load()
onBeforeUnmount(() => {
  clearTimeout(timer)
})
</script>

<template>
  <div
    class="then"
    :aria-busy="loading ? 'true' : 'false'"
  >
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De stand kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <UiStats
      v-if="stats.length > 0"
      :items="stats"
    />
    <div>
      <UiTable
        :columns="columns"
        :rows="result?.data ?? []"
        :row-key="(line) => line.article_id"
        caption="Voorraad op datum"
        :empty="loading ? 'Voorraad laden…' : 'Er lag toen niets op voorraad.'"
      >
        <template #cell-name="{ row }">
          {{ row.name }}
          <UiPill
            v-if="row.archived"
            tone="neutral"
          >
            Gearchiveerd
          </UiPill>
        </template>
        <template #cell-on_hand="{ row }">
          {{ formatQuantity(row.on_hand) }} {{ row.unit }}
        </template>
        <template #cell-value="{ row }">
          {{ formatCents(row.value_cents) }}<span v-if="!row.value_complete"> *</span>
        </template>
      </UiTable>
      <UiPager
        v-model:page="page"
        v-model:page-size="pageSize"
        :total="result?.total ?? 0"
        :page-sizes="[25, 50, 100, 200]"
      />
      <p class="muted">
        Stand aan het eind van die dag, inclusief artikelen die nu gearchiveerd zijn.<template v-if="can('gegevens.inkoopprijzen')">
          * Een deel van de voorraad heeft geen inkoopprijs; die telt niet mee in de waarde.
        </template>
      </p>
    </div>
  </div>
</template>

<style scoped>
.then {
  display: grid;
  gap: 16px;
}

.then > * {
  min-width: 0;
}

.muted {
  color: var(--color-text-muted);
}
</style>
