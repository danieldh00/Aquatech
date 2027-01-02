<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { moment } from '@/api/backups'
import { ApiError } from '@/api/errors'
import { deleteFromSiteArchive, fetchSiteArchive, restoreFromSiteArchive, type SiteArchive } from '@/api/website-photos'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { idField, textField, useListAddress } from '@/composables/useListAddress'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'

import { shortText } from './content-form'
import { imageUrl } from './site-images'

/** What was deleted from the website: back at its old address, or gone for good. */
const list = ref<SiteArchive | null>(null)
const error = ref<string | null>(null)
const search = ref('')
const kind = ref('')
const page = ref(1)
const selected = ref<string[]>([])
const message = ref<{ tone: 'success' | 'warning', text: string } | null>(null)
const restoring = useSubmit()

const kinds = computed(() => [{ value: '', label: 'Alle soorten' }, ...list.value?.kinds ?? []])
const columns = [
  ...(can('website.bewerken') ? [{ key: 'pick', label: 'Kies', width: 'small' as const, sortable: false }] : []),
  { key: 'kind', label: 'Soort', sortable: false },
  { key: 'image', label: 'Foto', width: 'small' as const, sortable: false },
  { key: 'name', label: 'Naam', sortable: false },
  { key: 'details', label: 'Adres of tekst', sortable: false },
  { key: 'deleted_at', label: 'Verwijderd op', sortable: false },
]
const pageSize = computed(() => list.value?.per_page ?? 50)
const allSelected = computed(() => selected.value.length > 0 && selected.value.length === list.value?.rows.length)
const words = (count: number): string => (count === 1 ? '1 item' : `${String(count)} items`)

let asked = 0
async function load(): Promise<void> {
  const turn = ++asked
  error.value = null
  try {
    const next = await fetchSiteArchive({ q: search.value.trim(), kind: kind.value, page: page.value })
    // Somebody typed on while this was under way.
    if (turn !== asked) return
    list.value = next
    selected.value = []
    // The last page became empty.
    if (next.rows.length === 0 && page.value > 1) page.value = Math.max(1, Math.ceil(next.total / next.per_page))
  } catch (problem) {
    if (turn === asked) error.value = problem instanceof ApiError ? problem.userMessage : 'Onbekende fout'
  }
}
useListAddress({ zoek: textField(search), soort: idField(kind) }, { page, load })

function toggleAll(event: Event): void {
  selected.value = (event.target as HTMLInputElement).checked ? list.value?.rows.map((row) => row.id) ?? [] : []
}

async function restore(): Promise<void> {
  message.value = null
  await restoring.run(async () => {
    const { done, refused } = await restoreFromSiteArchive(selected.value)
    message.value = {
      tone: refused.length === 0 ? 'success' : 'warning',
      text: [...(done > 0 || refused.length === 0 ? [`${words(done)} teruggezet.`] : []), ...(refused.length > 0 ? ['Niet teruggezet:', ...refused] : [])].join(' '),
    }
    await load()
  })
}

/* ---------- deleting for good ---------- */

const open = ref(false)
const password = ref('')
const code = ref('')
const deleting = useSubmit()

function ask(): void {
  password.value = ''
  code.value = ''
  deleting.error.value = null
  message.value = null
  open.value = true
}

async function destroy(): Promise<void> {
  await deleting.run(async () => {
    const { done } = await deleteFromSiteArchive({ items: selected.value, password: password.value, code: code.value })
    open.value = false
    message.value = { tone: 'success', text: `${words(done)} definitief verwijderd.` }
    await load()
  })
}

onMounted(load)
</script>

<template>
  <UiAlert
    v-if="error ?? restoring.error.value"
    tone="error"
  >
    {{ error ?? restoring.error.value }}
  </UiAlert>
  <UiAlert
    v-if="message"
    :tone="message.tone"
  >
    {{ message.text }}
  </UiAlert>
  <div class="site-bar">
    <UiInput
      v-model="search"
      type="search"
      placeholder="Zoek in het archief"
      aria-label="Zoek in het archief"
    />
    <UiSelect
      v-model="kind"
      :options="kinds"
      aria-label="Soort"
    />
    <UiButton
      v-if="can('website.bewerken')"
      variant="primary"
      :disabled="selected.length === 0"
      :busy="restoring.busy.value"
      @click="restore"
    >
      Terugzetten
    </UiButton>
    <UiButton
      v-if="can('website.volledig')"
      variant="danger"
      :disabled="selected.length === 0"
      @click="ask"
    >
      Definitief verwijderen…
    </UiButton>
  </div>
  <p
    v-if="list === null && error === null"
    aria-busy="true"
  >
    Laden…
  </p>
  <template v-else-if="list">
    <UiTable
      :columns="columns"
      :rows="list.rows"
      :row-key="(row) => row.id"
      caption="Archief van de website"
      :empty="search || kind ? 'Niets gevonden.' : 'Het archief is leeg.'"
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
      <template #cell-image="{ row }">
        <img
          v-if="row.image"
          class="site-thumb"
          :src="imageUrl(row.image)"
          alt=""
          loading="lazy"
        >
      </template>
      <template #cell-details="{ row }">
        {{ shortText(row.details) }}
      </template>
      <template #cell-deleted_at="{ row }">
        {{ moment(row.deleted_at) }}
      </template>
    </UiTable>
    <UiPager
      v-model:page="page"
      :page-size="pageSize"
      :page-sizes="[pageSize]"
      :total="list.total"
    />
  </template>

  <UiDialog
    v-model:open="open"
    title="Definitief verwijderen"
  >
    <form
      class="site-delete"
      novalidate
      @submit.prevent="destroy"
    >
      <p>{{ words(selected.length) }} en de foto's die nergens anders staan, zijn daarna echt weg. Dit kun je niet terugdraaien.</p>
      <UiAlert
        v-if="deleting.error.value"
        tone="error"
      >
        {{ deleting.error.value }}
      </UiAlert>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Je wachtwoord"
        :error="deleting.fieldError('password')"
      >
        <UiInput
          :id="id"
          v-model="password"
          type="password"
          autocomplete="current-password"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Code van je authenticator-app"
        :error="deleting.fieldError('code')"
      >
        <UiInput
          :id="id"
          v-model="code"
          inputmode="numeric"
          autocomplete="one-time-code"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <div class="site-buttons">
        <UiButton
          type="submit"
          variant="danger"
          :busy="deleting.busy.value"
        >
          Definitief verwijderen
        </UiButton>
        <UiButton @click="open = false">
          Annuleren
        </UiButton>
      </div>
    </form>
  </UiDialog>
</template>

<style scoped>
.site-bar {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin: 16px 0;
}

.site-bar .ui-input,
.site-bar .ui-select {
  flex: 1 1 200px;
  max-width: 320px;
}

.site-thumb {
  display: block;
  width: 72px;
  height: 48px;
  border-radius: 4px;
  object-fit: cover;
}

.site-delete {
  display: grid;
  gap: 16px;
}

.site-delete p {
  margin: 0;
}

.site-buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

input[type='checkbox'] {
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}
</style>
