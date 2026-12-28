<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchMeldingen, meldingMoment, meldingTone, type MeldingSummary } from '@/api/meldingen'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiTable from '@/components/ui/UiTable.vue'
import type { SortState } from '@/components/ui/sort'

import { can, moduleOn } from '@/session'
import { flagField, rowSortField, useListAddress } from '@/composables/useListAddress'

import MeldingDetail from './MeldingDetail.vue'

import './meldingen.css'

/**
 * Meldingen (ADR 0100): what customers reported in Mijn portaal. Open ones first by default; the newest on top.
 * The server gives at most the 500 newest; a melding opens as a window over the list (`#melding=<id>`), like the old one.
 */
const router = useRouter()
const route = useRoute()
const openId = computed(() => /^#melding=([\w-]+)$/.exec(route.hash)?.[1] ?? null)
const columns = [
  { key: 'number', label: 'Melding', sortable: true },
  { key: 'customer', label: 'Klant', sortable: true },
  { key: 'kind', label: 'Soort', sortable: true },
  { key: 'subject', label: 'Onderwerp', sortable: true },
  { key: 'status', label: 'Status', sortable: true },
] as const

const showAll = ref(false)
const sort = ref<SortState | undefined>(undefined)
const items = ref<MeldingSummary[]>([])
const loading = ref(true)
const loadError = ref<string | null>(null)

/** Loads the list for the chosen filter. */
async function load(): Promise<void> {
  loading.value = true
  loadError.value = null
  try {
    items.value = (await fetchMeldingen(!showAll.value)).items
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
}

/** The text a column sorts on. */
function sortValue(item: MeldingSummary, key: string): string {
  if (key === 'customer') return item.customer_name
  if (key === 'kind') return item.kind_label
  if (key === 'subject') return item.subject
  if (key === 'status') return item.status_label
  return item.number
}

/** The list in the chosen order; without a choice the newest stays on top as the server gives it. */
const sorted = computed(() => {
  const choice = sort.value
  if (!choice) return items.value
  const factor = choice.direction === 'asc' ? 1 : -1
  return [...items.value].sort((left, right) => factor * sortValue(left, choice.key).localeCompare(sortValue(right, choice.key), 'nl', { numeric: true }))
})

onMounted(load)
useListAddress({ alle: flagField(showAll), sorteer: rowSortField(sort, () => columns) }, { load })

/** Closes the window and drops the hash from the address. */
function closeDetail(): void {
  void router.replace({ name: 'meldingen', query: route.query, hash: '' })
}
</script>

<template>
  <UiPageHeader title="Meldingen">
    <template
      v-if="can('instellingen.inzien') && moduleOn('seizoensherinneringen')"
      #actions
    >
      <UiButton @click="router.push({ name: 'season-reminders' })">
        Seizoensherinneringen
      </UiButton>
    </template>
  </UiPageHeader>

  <div class="ml-stack">
    <p class="ml-intro">
      Storingen en onderhoudsverzoeken die klanten via hun portaal hebben gemeld, met hun foto's. Stuur de klant een reactie of maak er direct een werkorder van; de klant ziet die werkorder en de afspraak dan in zijn portaal.
    </p>
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De meldingen konden niet worden geladen: {{ loadError }}
    </UiAlert>

    <label class="ml-check"><input
      v-model="showAll"
      type="checkbox"
    > Ook afgehandelde, afgewezen en ingetrokken meldingen</label>

    <div :aria-busy="loading ? 'true' : 'false'">
      <UiTable
        v-model:sort="sort"
        :columns="columns"
        :rows="sorted"
        :row-key="(item) => item.id"
        caption="Meldingen"
        :empty="loading ? 'Meldingen laden…' : 'Geen meldingen.'"
      >
        <template #cell-number="{ row }">
          <span
            v-if="row.urgent && row.status === 'nieuw'"
            class="ml-bar"
            aria-hidden="true"
          />
          <RouterLink
            class="ml-name"
            :to="{ name: 'meldingen', query: route.query, hash: `#melding=${row.id}` }"
          >
            {{ row.number }}
          </RouterLink>
          <span class="ml-sub">{{ meldingMoment(row.created_at) || '–' }}</span>
        </template>
        <template #cell-customer="{ row }">
          <span class="ml-cell">{{ row.customer_name || '–' }}</span>
          <span
            v-if="row.address"
            class="ml-sub"
          >{{ row.address.replace(/\n/g, ', ') }}</span>
        </template>
        <template #cell-kind="{ row }">
          {{ row.kind_label }}
        </template>
        <template #cell-subject="{ row }">
          <span class="ml-cell">{{ row.subject }}</span>
          <span
            v-if="row.photo_count"
            class="ml-sub"
          >{{ row.photo_count }} foto{{ row.photo_count > 1 ? "'s" : '' }}</span>
        </template>
        <template #cell-status="{ row }">
          <span class="ml-pills">
            <UiPill :tone="meldingTone(row.status)">
              {{ row.status_label }}
            </UiPill>
            <UiPill
              v-if="row.urgent"
              tone="danger"
            >Spoed</UiPill>
          </span>
        </template>
      </UiTable>
    </div>
  </div>
  <MeldingDetail
    v-if="openId"
    :id="openId"
    :key="openId"
    @close="closeDetail"
    @changed="load"
  />
</template>
