<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { moment } from '@/api/backups'
import { ApiError } from '@/api/errors'
import { changeDrafts, fetchDrafts, type SiteDrafts } from '@/api/website-places'
import { askConfirm } from '@/components/ui/ask-confirm'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useListAddress } from '@/composables/useListAddress'
import { can } from '@/session'

/** The pages that visitors do not see yet: look at them, put them online or delete them, together too. */
const list = ref<SiteDrafts | null>(null)
const error = ref<string | null>(null)
const page = ref(1)
const busy = ref(false)
const message = ref<{ tone: 'success' | 'warning', text: string } | null>(null)
/** What was made just now is ticked already. */
const made: unknown = history.state?.made
const selected = ref<string[]>([])

const columns = [
  ...(can('website.bewerken') ? [{ key: 'pick', label: 'Kies', width: 'small' as const, sortable: false }] : []),
  { key: 'name', label: 'Pagina', sortable: false },
  { key: 'address', label: 'Adres', sortable: false },
  { key: 'created_at', label: 'Gemaakt op', sortable: false },
  { key: 'preview', label: 'Voorbeeld', sortable: false },
]
const pageSize = computed(() => list.value?.per_page ?? 100)
const allSelected = computed(() => selected.value.length > 0 && selected.value.length === list.value?.rows.length)
const words = (count: number): string => (count === 1 ? '1 pagina' : `${String(count)} pagina's`)

async function load(): Promise<void> {
  error.value = null
  try {
    const next = await fetchDrafts(page.value)
    list.value = next
    selected.value = []
    if (next.rows.length === 0 && page.value > 1) page.value = Math.max(1, Math.ceil(next.total / next.per_page))
  } catch (problem) {
    error.value = problem instanceof ApiError ? problem.userMessage : 'Onbekende fout'
  }
}
useListAddress({}, { page, load })

function toggleAll(event: Event): void {
  selected.value = (event.target as HTMLInputElement).checked ? list.value?.rows.map((row) => row.id) ?? [] : []
}

async function change(action: 'publish' | 'discard'): Promise<void> {
  const what = words(selected.value.length)
  const sure = await askConfirm(action === 'publish'
    ? { title: `${what} online zetten`, text: 'Bezoekers en Google zien dit daarna meteen. Een pagina die online staat, kun je niet meer verwijderen.', confirm: 'Online zetten' }
    : { title: `${what} verwijderen`, text: 'De concepten gaan naar het archief. Daar kun je ze terugzetten.', confirm: 'Verwijderen', danger: true })
  if (!sure) return
  busy.value = true
  message.value = null
  try {
    const { done, refused } = await changeDrafts(action, selected.value)
    await load()
    message.value = {
      tone: refused.length === 0 ? 'success' : 'warning',
      text: [
        action === 'publish' ? `${words(done)} online gezet.` : `${words(done)} naar het archief.`,
        ...(refused.length > 0 ? [`Niet online gezet, want op dit adres staat al een pagina: ${refused.join(', ')}.`] : []),
      ].join(' '),
    }
  } catch (problem) {
    error.value = problem instanceof ApiError ? problem.userMessage : 'Onbekende fout'
  } finally {
    busy.value = false
  }
}

onMounted(async () => {
  await load()
  if (Array.isArray(made)) selected.value = list.value?.rows.map((row) => row.id).filter((id) => made.includes(id)) ?? []
  if (selected.value.length > 0) message.value = { tone: 'success', text: `${words(selected.value.length)} als concept gemaakt. Bekijk ze en zet ze dan online.` }
})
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
  <UiAlert
    v-if="message"
    :tone="message.tone"
  >
    {{ message.text }}
  </UiAlert>
  <p
    v-if="list === null && error === null"
    aria-busy="true"
  >
    Laden…
  </p>
  <template v-else-if="list">
    <p class="site-hint">
      Bezoekers en Google zien deze pagina's pas als je ze online zet.
    </p>
    <div
      v-if="can('website.bewerken')"
      class="site-bar"
    >
      <RouterLink
        v-slot="{ navigate }"
        to="/website/concepten/nieuw"
        custom
      >
        <UiButton @click="navigate()">
          Plaatspagina's maken
        </UiButton>
      </RouterLink>
      <UiButton
        v-if="can('website.publiceren')"
        variant="primary"
        :busy="busy"
        :disabled="selected.length === 0"
        @click="change('publish')"
      >
        {{ selected.length === 0 ? 'Online zetten' : `${words(selected.length)} online zetten` }}
      </UiButton>
      <UiButton
        variant="danger"
        :disabled="selected.length === 0 || busy"
        @click="change('discard')"
      >
        Verwijderen
      </UiButton>
    </div>
    <UiTable
      :columns="columns"
      :rows="list.rows"
      :row-key="(row) => row.id"
      caption="Concepten"
      empty="Er zijn geen concepten."
    >
      <template #head-pick>
        <input
          type="checkbox"
          :checked="allSelected"
          aria-label="Alles kiezen"
          @change="toggleAll"
        >
      </template>
      <template #cell-pick="{ row }">
        <input
          v-model="selected"
          type="checkbox"
          :value="row.id"
          :aria-label="`Kies ${row.name}`"
        >
      </template>
      <template #cell-name="{ row }">
        <RouterLink :to="`/website/paginas/${row.id}`">
          {{ row.name }}
        </RouterLink>
      </template>
      <template #cell-created_at="{ row }">
        {{ moment(row.created_at) }}
      </template>
      <template #cell-preview="{ row }">
        <a
          v-if="row.preview"
          :href="row.preview"
          target="_blank"
          rel="noopener noreferrer"
          :aria-label="`Voorbeeld van ${row.name}`"
        >Bekijken</a>
      </template>
    </UiTable>
    <UiPager
      v-model:page="page"
      :page-size="pageSize"
      :page-sizes="[pageSize]"
      :total="list.total"
    />
  </template>
</template>

<style scoped>
.site-hint {
  margin: 16px 0 0;
  color: var(--color-text-muted);
}

.site-bar {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin: 16px 0;
}

input[type='checkbox'] {
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}
</style>
