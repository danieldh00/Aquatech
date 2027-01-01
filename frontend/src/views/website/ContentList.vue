<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { deleteContent, fetchContentList, type ContentList, type Part } from '@/api/website'
import { askConfirm } from '@/components/ui/ask-confirm'
import type { SortState } from '@/components/ui/sort'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { rowSortField, textField, useListAddress } from '@/composables/useListAddress'
import { can } from '@/session'

import { imageUrl } from './site-images'

/** The list of one kind of content; the server says which columns it has. */
const props = defineProps<{ part: Part, label: string }>()

const list = ref<ContentList | null>(null)
const error = ref<string | null>(null)
const search = ref('')
const sort = ref<SortState | undefined>()

useListAddress({ zoek: { ...textField(search), local: true }, sorteer: rowSortField(sort, () => [{ key: 'title' }, { key: 'name' }, ...list.value?.columns ?? []]) })

const columns = computed(() => [
  ...(list.value?.columns ?? []).map((column) => (column.key === 'image' ? { ...column, sortable: false, width: 'small' as const } : { ...column, sortValue: (row: { cells: Record<string, unknown> }) => row.cells[column.key] })),
  // A page has an address that search engines know, so it is not deleted.
  ...(props.part !== 'paginas' && can('website.volledig') ? [{ key: 'actions', label: '' }] : []),
])
const images = computed(() => columns.value.some((column) => column.key === 'image'))
/** The column that holds the link to the form. */
const main = computed(() => columns.value.find((column) => column.key !== 'image')?.key ?? '')

const shown = computed(() => {
  const words = search.value.toLowerCase().split(/\s+/)
  return (list.value?.rows ?? []).filter((row) => {
    const text = [row.name, row.address, ...Object.values(row.cells)].join(' ').toLowerCase()
    return words.every((word) => text.includes(word))
  })
})

const pathOf = (row: { id: string }): string => `/website/${props.part}/${row.id}`

/** A text of an old site can be long; the list shows the start. */
function textOf(value: string | number | null | undefined): string {
  const text = value === null || value === undefined ? '' : String(value)
  return text.length > 45 ? `${text.slice(0, 45)}…` : text
}

async function load(): Promise<void> {
  error.value = null
  try {
    list.value = await fetchContentList(props.part)
  } catch (problem) {
    error.value = problem instanceof ApiError ? problem.userMessage : 'Onbekende fout'
  }
}

async function remove(row: { id: string, name: string }): Promise<void> {
  if (!await askConfirm({ title: `${list.value?.singular ?? 'Dit'} verwijderen`, text: `"${row.name}" verdwijnt meteen van de website en gaat naar het archief.`, confirm: 'Verwijderen', danger: true })) return
  try {
    await deleteContent(props.part, row.id)
    await load()
  } catch (problem) {
    error.value = problem instanceof ApiError ? problem.userMessage : 'Verwijderen is mislukt.'
  }
}

onMounted(load)
</script>

<template>
  <UiAlert
    v-if="error"
    tone="error"
  >
    {{ error }}
    <UiButton @click="load">
      Opnieuw proberen
    </UiButton>
  </UiAlert>
  <p
    v-if="list === null && error === null"
    aria-busy="true"
  >
    Laden…
  </p>
  <UiAlert v-else-if="list && !list.ready">
    De website is nog niet overgenomen in deze Hub. Zodra dat gebeurd is, beheer je hier alle pagina's, diensten, projecten, stappen en reviews.
  </UiAlert>
  <template v-else-if="list">
    <div class="site-bar">
      <UiInput
        v-model="search"
        type="search"
        :placeholder="`Zoek in ${label.toLowerCase()}`"
        :aria-label="`Zoek in ${label.toLowerCase()}`"
      />
      <RouterLink
        v-if="can('website.bewerken')"
        v-slot="{ navigate }"
        :to="`/website/${part}/nieuw`"
        custom
      >
        <UiButton
          variant="primary"
          @click="navigate()"
        >
          {{ list.singular }} toevoegen
        </UiButton>
      </RouterLink>
    </div>
    <UiTable
      v-model:row-sort="sort"
      :columns="columns"
      :rows="shown"
      :row-key="(row) => row.id"
      :row-to="pathOf"
      :caption="label"
      :empty="search ? 'Niets gevonden.' : 'Hier staat nog niets.'"
    >
      <template
        v-if="images"
        #cell-image="{ row }"
      >
        <img
          v-if="row.cells.image"
          class="site-thumb"
          :src="imageUrl(String(row.cells.image))"
          alt=""
          loading="lazy"
        >
      </template>
      <template
        v-for="column in list.columns.filter((entry) => entry.key !== 'image')"
        :key="column.key"
        #[`cell-${column.key}`]="{ row }"
      >
        <RouterLink
          v-if="column.key === main"
          :to="pathOf(row)"
        >
          {{ textOf(row.cells[column.key]) || row.name || 'Zonder naam' }}
        </RouterLink>
        <template v-else>
          {{ textOf(row.cells[column.key]) }}
        </template>
      </template>
      <template #cell-actions="{ row }">
        <UiButton
          variant="danger"
          :aria-label="`${row.name} verwijderen`"
          @click="remove(row)"
        >
          Verwijderen
        </UiButton>
      </template>
    </UiTable>
  </template>
</template>

<style scoped>
.site-bar {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: 8px;
  margin: 16px 0;
}

.site-bar .ui-input {
  flex: 1 1 200px;
  max-width: 360px;
}

.site-thumb {
  display: block;
  width: 72px;
  height: 48px;
  border-radius: 4px;
  object-fit: cover;
}
</style>
