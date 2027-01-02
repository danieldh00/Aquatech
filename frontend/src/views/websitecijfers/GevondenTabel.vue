<script setup lang="ts">
import { computed, ref } from 'vue'

import type { FoundRow, GooglePage, QueryRow } from '@/api/website-figures'
import UiButton from '@/components/ui/UiButton.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { can } from '@/session'

import { number, percent, position } from './figures'

/** Figures of Google per search or per page: first the top of the list, the rest on a click. A page can be opened to improve it. */
const props = defineProps<{ caption: string, name: string, rows: readonly (FoundRow | QueryRow)[], pages: readonly GooglePage[] }>()
const FIRST = 15

const open = ref(false)
const known = computed(() => new Map(props.pages.map((page) => [page.key, page])))
const isSearch = computed(() => props.rows.some((row) => 'page' in row))

const all = computed(() => props.rows.map((row) => {
  const search = 'page' in row
  const page = known.value.get((search ? row.page : row.name) ?? '')
  const form = page?.kind && page.id && can('website.inzien') ? `/website/${page.kind}/${page.id}` : null
  return {
    ...row,
    label: search ? row.name : page?.label ?? row.name,
    page: search ? page?.label ?? '–' : '',
    to: form === null ? null : search ? { path: form, query: { zoekopdracht: row.name } } : { path: form },
  }
}))
const shown = computed(() => (open.value ? all.value : all.value.slice(0, FIRST)))

const right = 'right' as const
const columns = computed(() => [
  { key: 'label', label: props.name },
  { key: 'clicks', label: 'Klikken', align: right },
  { key: 'impressions', label: 'Vertoningen', align: right },
  { key: 'rate', label: 'Klikt door', align: right, sortValue: (row: FoundRow) => (row.impressions === 0 ? 0 : row.clicks / row.impressions) },
  { key: 'position', label: 'Positie', align: right },
  ...(isSearch.value ? [{ key: 'page', label: 'Pagina' }] : []),
  ...(can('website.inzien') ? [{ key: 'open', label: '' }] : []),
])
</script>

<template>
  <UiTable
    :columns="columns"
    :rows="shown"
    :row-key="(row) => row.name"
    :caption="caption"
    empty="Google heeft hier nog niets."
  >
    <template #cell-label="{ row }">
      <span class="found-name">{{ row.label }}</span>
    </template>
    <template #cell-clicks="{ row }">
      {{ number(row.clicks) }}
    </template>
    <template #cell-impressions="{ row }">
      {{ number(row.impressions) }}
    </template>
    <template #cell-rate="{ row }">
      {{ percent(row.clicks, row.impressions) }}
    </template>
    <template #cell-position="{ row }">
      {{ position(row.position) }}
    </template>
    <template #cell-open="{ row }">
      <RouterLink
        v-if="row.to"
        class="found-link"
        :to="row.to"
        :aria-label="`${isSearch ? 'Verbeteren' : 'Bewerken'}: ${row.label}`"
      >
        {{ isSearch ? 'Verbeteren' : 'Bewerken' }}
      </RouterLink>
    </template>
  </UiTable>
  <UiButton
    v-if="!open && all.length > FIRST"
    :aria-label="`Alle ${number(all.length)} tonen: ${caption}`"
    @click="open = true"
  >
    Alle {{ number(all.length) }} tonen
  </UiButton>
</template>

<style scoped>
.found-name {
  display: block;
  min-width: 9em;
  white-space: normal;
  overflow-wrap: anywhere;
}

.found-link {
  display: inline-block;
  padding: 4px 0;
}
</style>
