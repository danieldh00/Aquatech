<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import {
  acceptPriceProposals,
  dismissPriceProposals,
  fetchPriceProposals,
  type PriceProposalRow,
} from '@/api/articles'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { sortRows, type SortState } from '@/components/ui/sort'
import { useSubmit } from '@/composables/useSubmit'
import { formatCents } from '@/utils/money'
import { can } from '@/session'
import { rowSortField, useListAddress } from '@/composables/useListAddress'

/**
 * Artikelen > Prijzen na te kijken (Melding: TAK-0165): articles on "Kostprijs × factor" whose factor price differs
 * from the sale price. The sale price never changes by itself: per row or for a selection Overnemen sets the proposed
 * price, Negeren keeps the price and hides the proposal until the Kostprijs or factor changes again.
 */

const rows = ref<PriceProposalRow[]>([])
const loaded = ref(false)
/** The server left rows out (more than its limit); handling some brings the rest in. */
const truncated = ref(false)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)
const selected = ref<string[]>([])
const acting = useSubmit()

/** The server takes at most this many articles at once (PriceProposals::MAX_IDS). */
const PORTION = 1000

const columns = [
  { key: 'pick', label: 'Kies' },
  { key: 'code', label: 'Code', sortable: true, sortKey: 'code' },
  { key: 'name', label: 'Omschrijving', sortable: true, sortKey: 'name' },
  { key: 'cost', label: 'Kostprijs', right: 'gegevens.inkoopprijzen', sortable: true, sortKey: 'cost_cents' },
  { key: 'current', label: 'Verkoop nu', sortable: true, sortKey: 'current_cents' },
  { key: 'proposed', label: 'Voorstel', sortable: true, sortKey: 'proposed_cents' },
  { key: 'difference', label: 'Verschil', sortable: true, sortKey: 'difference_pct' },
  { key: 'actions', label: 'Actie' },
]

const sort = ref<SortState | undefined>(undefined)
const page = ref(1)
const pageSize = ref(100)
/** The page of the list, after sorting the whole list. */
const shown = computed(() => {
  const choice = sort.value
  const field = columns.find((column) => column.key === choice?.key)?.sortKey as keyof PriceProposalRow | undefined
  const sorted = choice === undefined || field === undefined ? rows.value : sortRows(rows.value, choice, (row) => row[field])
  return sorted.slice((page.value - 1) * pageSize.value, page.value * pageSize.value)
})

const allSelected = computed(() => rows.value.length > 0 && selected.value.length === rows.value.length)

/** Loads the list again; a failure shows a readable message. */
async function load(): Promise<void> {
  loadError.value = null
  try {
    const list = await fetchPriceProposals()
    rows.value = list.data
    truncated.value = list.truncated
    const known = new Set(rows.value.map((row) => row.id))
    selected.value = selected.value.filter((id) => known.has(id))
    page.value = Math.min(page.value, Math.max(1, Math.ceil(rows.value.length / pageSize.value)))
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loaded.value = true
  }
}

useListAddress({ sorteer: rowSortField(sort, () => columns) }, { page, pageSize })

onMounted(load)

/** Selects every row of the whole list, or clears the selection when all rows are selected already. */
function toggleAll(): void {
  selected.value = allSelected.value ? [] : rows.value.map((row) => row.id)
}

/**
 * Overnemen (take) or Negeren for these articles, in portions the server takes, then reloads the list. When a portion
 * fails the ones before it are done: the message says how many, and the rest stays selected.
 *
 * @param ids articles to decide on
 * @param take true sets the proposed price; false keeps the current price
 */
async function decide(ids: readonly string[], take: boolean): Promise<void> {
  if (ids.length === 0) return
  notice.value = null
  const result = { changed: 0 }
  const done = new Set<string>()
  const ok = await acting.run(async () => {
    for (let start = 0; start < ids.length; start += PORTION) {
      const portion = ids.slice(start, start + PORTION)
      result.changed += await (take ? acceptPriceProposals(portion) : dismissPriceProposals(portion))
      for (const id of portion) done.add(id)
    }
  })
  if (done.size === 0) return
  notice.value = `${take ? `${String(result.changed)} verkoopprijzen overgenomen.` : `${String(result.changed)} voorstellen genegeerd.`}${ok ? '' : ` ${String(ids.length - done.size)} niet verwerkt; die staan nog gekozen.`}`
  selected.value = selected.value.filter((id) => !done.has(id))
  await load()
}

/**
 * The difference as text with a sign, e.g. "+3,0%".
 *
 * @param pct difference in percent, or null without a current price
 * @returns the readable difference
 */
function formatDifference(pct: number | null): string {
  if (pct === null) return '–'
  return `${pct > 0 ? '+' : ''}${pct.toFixed(1).replace('.', ',')}%`
}
</script>

<template>
  <UiPageHeader
    title="Prijzen na te kijken"
    subtitle="Kostprijs × factor wijkt af van de verkoopprijs. De verkoopprijs verandert pas na Overnemen."
  />

  <div class="stack">
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De lijst kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <UiAlert
      v-if="acting.error.value"
      tone="error"
    >
      {{ acting.error.value }}
    </UiAlert>

    <UiAlert
      v-if="truncated"
      tone="info"
    >
      Alleen de {{ String(rows.length) }} grootste verschillen staan hier. Handel ze af; daarna verschijnen de overige.
    </UiAlert>

    <UiCard v-if="loaded && !loadError">
      <div class="toolbar">
        <label class="check">
          <input
            type="checkbox"
            :checked="allSelected"
            :disabled="rows.length === 0"
            @change="toggleAll"
          >
          Alles kiezen
        </label>
        <span class="count">{{ String(selected.length) }} van {{ String(rows.length) }} gekozen</span>
        <UiButton
          v-if="can('artikelen.prijzen')"
          type="button"
          variant="primary"
          :busy="acting.busy.value"
          :disabled="selected.length === 0"
          data-testid="accept-selected"
          @click="decide(selected, true)"
        >
          Overnemen
        </UiButton>
        <UiButton
          v-if="can('artikelen.prijzen')"
          type="button"
          :busy="acting.busy.value"
          :disabled="selected.length === 0"
          data-testid="dismiss-selected"
          @click="decide(selected, false)"
        >
          Negeren
        </UiButton>
      </div>
      <UiTable
        v-model:sort="sort"
        :columns="columns"
        :rows="shown"
        :row-key="(row) => row.id"
        caption="Prijzen na te kijken"
        empty="Geen prijzen na te kijken."
      >
        <template #cell-pick="{ row }">
          <input
            v-model="selected"
            type="checkbox"
            :value="row.id"
            :aria-label="`Kies ${row.code}`"
          >
        </template>
        <template #cell-code="{ row }">
          <RouterLink :to="{ name: 'article', params: { id: row.id } }">
            {{ row.code }}
          </RouterLink>
        </template>
        <template #cell-cost="{ row }">
          {{ formatCents(row.cost_cents) }}
        </template>
        <template #cell-current="{ row }">
          {{ formatCents(row.current_cents) }}
        </template>
        <template #cell-proposed="{ row }">
          <strong>{{ formatCents(row.proposed_cents) }}</strong>
        </template>
        <template #cell-difference="{ row }">
          {{ formatDifference(row.difference_pct) }}
        </template>
        <template #cell-actions="{ row }">
          <div class="row-actions">
            <UiButton
              v-if="can('artikelen.prijzen')"
              type="button"
              variant="primary"
              :disabled="acting.busy.value"
              @click="decide([row.id], true)"
            >
              Overnemen
            </UiButton>
            <UiButton
              v-if="can('artikelen.prijzen')"
              type="button"
              :disabled="acting.busy.value"
              @click="decide([row.id], false)"
            >
              Negeren
            </UiButton>
          </div>
        </template>
      </UiTable>
      <UiPager
        v-model:page="page"
        v-model:page-size="pageSize"
        :page-sizes="[100, 250, 500]"
        :total="rows.length"
        unit="voorstellen"
      />
    </UiCard>
  </div>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.toolbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 16px;
  margin-bottom: 16px;
}

.check {
  display: inline-flex;
  align-items: center;
  gap: 8px;
}

.count {
  color: var(--color-text-muted);
  margin-right: auto;
}

.row-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
