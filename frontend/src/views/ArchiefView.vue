<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'

import {
  applyArchive,
  ARCHIVE_KINDS,
  fetchArchiveCounts,
  fetchArchiveList,
  heldBackText,
  previewArchive,
  purgeArchived,
  restoreArchived,
  type ArchiveCounts,
  type ArchiveItem,
  type ArchiveResult,
} from '@/api/archief'
import { moment } from '@/api/backups'
import { ApiError } from '@/api/errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'
import UiEditArea from '@/components/ui/UiEditArea.vue'
import type { SortState } from '@/components/ui/sort'
import { choiceField, idField, rowSortField, useListAddress } from '@/composables/useListAddress'

/**
 * Beheer > Systeem > Archief (ADR 0134): oude plannen, offertes, werkorders, klanten, facturen en webshopbestellingen naar het archief, terughalen en
 * definitief verwijderen. Archiveren verandert niets aan een record, het verdwijnt alleen uit de lijsten. Definitief
 * verwijderen vraagt het woord VERWIJDEREN, je wachtwoord en je code.
 */

const counts = ref<ArchiveCounts | null>(null)
const loadError = ref<string | null>(null)
const selectedKinds = ref<string[]>([])
const before = ref('')
const query = ref('')
const expected = ref<number | null>(null)
const held = ref(0)
const message = ref<string | null>(null)
const archiving = useSubmit()

const listKind = ref('plannen')
const listQuery = ref('')
const appliedQuery = ref('')
const page = ref(1)
const pageSize = ref(50)
const sort = ref<SortState | undefined>(undefined)
const items = ref<ArchiveItem[]>([])
const total = ref(0)
const loadingList = ref(true)
const selected = ref<string[]>([])
const restoring = useSubmit()

const purgeOpen = ref(false)
const confirmWord = ref('')
const password = ref('')
const code = ref('')
const purging = useSubmit()

const columns = [
  { key: 'pick', label: 'Kies', width: 'small' as const },
  { key: 'title', label: 'Naam' },
  { key: 'subtitle', label: 'Klant of bedrijf' },
  { key: 'archived_at', label: 'Gearchiveerd op', width: 'medium' as const },
]
const kindOptions = ARCHIVE_KINDS.map((kind) => ({ value: kind.value, label: kind.label }))
const allSelected = computed(() => items.value.length > 0 && selected.value.length === items.value.length)

function labelOf(kind: string): string {
  return ARCHIVE_KINDS.find((entry) => entry.value === kind)?.label ?? kind
}

function filter() {
  return { kinds: selectedKinds.value, before: before.value, q: query.value }
}

async function loadCounts(): Promise<void> {
  try {
    counts.value = await fetchArchiveCounts()
    loadError.value = null
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
}

async function loadList(): Promise<void> {
  loadingList.value = true
  try {
    const result = await fetchArchiveList(listKind.value, appliedQuery.value, page.value)
    items.value = result.data
    total.value = result.total
    selected.value = []
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loadingList.value = false
  }
}

/** Finished work orders whose material is not booked off yet stay out of the archive. */
function heldBack(result: ArchiveResult): number {
  return result.kinds.reduce((sum, kind) => sum + (kind.held_back ?? 0), 0)
}

async function preview(): Promise<void> {
  message.value = null
  const asked = filter()
  await archiving.run(async () => {
    const found = await previewArchive(asked)
    if (JSON.stringify(asked) !== JSON.stringify(filter())) return
    expected.value = found.total
    held.value = heldBack(found)
  })
}

// The number belongs to the filter it was counted for: another filter asks to look again before archiving.
watch([selectedKinds, before, query], () => {
  expected.value = null
  held.value = 0
}, { deep: true })

async function archive(): Promise<void> {
  message.value = null
  await archiving.run(async () => {
    const result = await applyArchive(filter())
    message.value = result.total === 0 ? 'Er was niets om te archiveren.' : `${String(result.total)} gearchiveerd.`
    expected.value = null
    held.value = heldBack(result)
    await Promise.all([loadCounts(), loadList()])
  })
}

function searchList(): void {
  const again = appliedQuery.value === listQuery.value
  appliedQuery.value = listQuery.value
  // Another text loads by itself; the same one again shows what is new.
  if (again && page.value === 1) void loadList()
  else page.value = 1
}

function toggleAll(checked: boolean): void {
  selected.value = checked ? items.value.map((item) => item.id) : []
}

async function restore(): Promise<void> {
  message.value = null
  await restoring.run(async () => {
    const result = await restoreArchived(listKind.value, selected.value)
    message.value = `${String(result.changed)} teruggehaald.`
    await Promise.all([loadCounts(), loadList()])
  })
}

function openPurge(): void {
  confirmWord.value = ''
  password.value = ''
  code.value = ''
  purgeOpen.value = true
}

async function purge(): Promise<void> {
  const done = await purging.run(async () => {
    const result = await purgeArchived({ kind: listKind.value, ids: selected.value, confirm: confirmWord.value, password: password.value, code: code.value })
    message.value =
      result.blocked > 0
        ? `${String(result.removed)} verwijderd, ${String(result.blocked)} niet: daar verwijst nog iets anders naar (bijvoorbeeld een factuur).`
        : `${String(result.removed)} definitief verwijderd.`
    await Promise.all([loadCounts(), loadList()])
  })
  if (done) purgeOpen.value = false
}

useListAddress({
  soort: choiceField(listKind, kindOptions),
  zoek: idField(appliedQuery),
  sorteer: rowSortField(sort, () => columns),
}, { page, load: loadList })
watch(appliedQuery, (text) => {
  listQuery.value = text
}, { immediate: true })

onMounted(() => {
  void loadCounts()
  void loadList()
})
</script>

<template>
  <UiPageHeader
    title="Archief"
    subtitle="Oude plannen, offertes, werkorders, klanten, facturen en webshopbestellingen gaan naar het archief: ze verdwijnen uit de lijsten maar blijven bewaard en kunnen terug. Alleen wat afgerond is, kan naar het archief."
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      Het archief kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <UiAlert
      v-if="message"
      tone="success"
    >
      {{ message }}
    </UiAlert>

    <UiCard title="Overzicht">
      <table
        v-if="counts"
        class="counts"
        aria-label="Aantallen per soort"
      >
        <thead>
          <tr>
            <th scope="col">
              Soort
            </th>
            <th
              scope="col"
              class="num"
            >
              Actief
            </th>
            <th
              scope="col"
              class="num"
            >
              In archief
            </th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="row in counts.kinds"
            :key="row.kind"
          >
            <th scope="row">
              {{ row.label }}
            </th>
            <td class="num">
              {{ row.active }}
            </td>
            <td class="num">
              {{ row.archived }}
            </td>
          </tr>
        </tbody>
      </table>
      <p v-else>
        Laden…
      </p>
    </UiCard>

    <UiEditArea right="systeem.bewerken" note>
    <UiCard title="Archiveren">
      <p class="muted">
        Kies wat naar het archief mag. Een offerte moet akkoord of afgewezen zijn, een werkorder gereed (met het materiaal afgeboekt) of geannuleerd, een klant zonder inlog.
      </p>
      <form
        novalidate
        @submit.prevent="preview"
      >
        <UiFormGrid>
          <fieldset class="full kinds">
            <legend>Soorten</legend>
            <label
              v-for="kind in ARCHIVE_KINDS"
              :key="kind.value"
              class="check"
            >
              <input
                v-model="selectedKinds"
                type="checkbox"
                :value="kind.value"
              >
              <span>{{ kind.label }}</span>
            </label>
          </fieldset>
          <UiField
            v-slot="{ id, describedBy }"
            label="Laatst gewijzigd vóór"
            hint="Leeg = alles."
          >
            <UiInput
              :id="id"
              v-model="before"
              type="date"
              :described-by="describedBy"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Zoeken"
          >
            <UiInput
              :id="id"
              v-model="query"
              type="search"
              :described-by="describedBy"
              autocomplete="off"
            />
          </UiField>
          <div class="full actions">
            <UiButton
              type="submit"
              :disabled="selectedKinds.length === 0"
              :busy="archiving.busy.value"
            >
              Bekijk hoeveel
            </UiButton>
            <UiButton
              variant="primary"
              :disabled="selectedKinds.length === 0 || expected === null || expected === 0"
              :busy="archiving.busy.value"
              @click="archive"
            >
              {{ expected === null ? 'Archiveren' : `${String(expected)} archiveren` }}
            </UiButton>
          </div>
        </UiFormGrid>
      </form>
      <UiAlert
        v-if="held > 0"
        tone="warning"
      >
        {{ heldBackText(held) }}
      </UiAlert>
      <UiAlert
        v-if="archiving.error.value"
        tone="error"
      >
        {{ archiving.error.value }}
      </UiAlert>
    </UiCard>
    </UiEditArea>

    <UiCard title="In het archief">
      <form
        novalidate
        @submit.prevent="searchList"
      >
        <UiFormGrid>
          <UiField
            v-slot="{ id, describedBy }"
            label="Soort"
          >
            <UiSelect
              :id="id"
              v-model="listKind"
              :described-by="describedBy"
              :options="kindOptions"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy }"
            label="Zoeken"
          >
            <UiInput
              :id="id"
              v-model="listQuery"
              type="search"
              :described-by="describedBy"
              autocomplete="off"
            />
          </UiField>
          <div class="full actions">
            <UiButton
              variant="primary"
              type="submit"
            >
              Zoeken
            </UiButton>
            <UiButton
              v-if="can('systeem.bewerken')"
              :disabled="selected.length === 0"
              :busy="restoring.busy.value"
              @click="restore"
            >
              Terughalen
            </UiButton>
            <UiButton
              v-if="can('systeem.volledig')"
              variant="danger"
              :disabled="selected.length === 0"
              @click="openPurge"
            >
              Definitief verwijderen…
            </UiButton>
          </div>
        </UiFormGrid>
      </form>
      <UiAlert
        v-if="restoring.error.value"
        tone="error"
      >
        {{ restoring.error.value }}
      </UiAlert>
      <UiTable
        v-model:row-sort="sort"
        :columns="columns"
        :rows="items"
        :row-key="(row: ArchiveItem) => row.id"
        :caption="`Archief: ${labelOf(listKind)}`"
        :empty="loadingList ? 'Laden…' : 'Niets in het archief.'"
      >
        <template #head-pick>
          <label class="check">
            <input
              type="checkbox"
              :checked="allSelected"
              aria-label="Alles kiezen"
              @change="toggleAll(($event.target as HTMLInputElement).checked)"
            >
          </label>
        </template>
        <template #cell-pick="{ row }">
          <input
            v-model="selected"
            type="checkbox"
            :value="row.id"
            :aria-label="`Kies ${row.title}`"
          >
        </template>
        <template #cell-archived_at="{ row }">
          {{ row.archived_at ? moment(row.archived_at) : '–' }}
        </template>
      </UiTable>
      <UiPager
        v-model:page="page"
        v-model:page-size="pageSize"
        :page-sizes="[50]"
        :total="total"
      />
    </UiCard>
  </div>

  <UiDialog
    v-model:open="purgeOpen"
    title="Definitief verwijderen"
  >
    <p>
      {{ selected.length }} {{ labelOf(listKind).toLowerCase() }} worden voorgoed verwijderd. Dit kan niet ongedaan worden gemaakt.
      Een record waar nog iets naar verwijst (een klant met offertes, plannen of facturen), bijvoorbeeld een factuur, blijft staan. Facturen (bewaarplicht) en webshopbestellingen worden hier nooit definitief verwijderd.
    </p>
    <UiAlert
      v-if="purging.error.value"
      tone="error"
    >
      {{ purging.error.value }}
    </UiAlert>
    <form
      novalidate
      @submit.prevent="purge"
    >
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Typ VERWIJDEREN"
        :error="purging.fieldError('confirm')"
      >
        <UiInput
          :id="id"
          v-model="confirmWord"
          :described-by="describedBy"
          :invalid="invalid"
          autocomplete="off"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Je wachtwoord"
        :error="purging.fieldError('password')"
      >
        <UiInput
          :id="id"
          v-model="password"
          type="password"
          :described-by="describedBy"
          :invalid="invalid"
          autocomplete="current-password"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Code van je authenticator-app"
        :error="purging.fieldError('code')"
      >
        <UiInput
          :id="id"
          v-model="code"
          inputmode="numeric"
          :described-by="describedBy"
          :invalid="invalid"
          autocomplete="one-time-code"
        />
      </UiField>
      <div class="actions">
        <UiButton
          variant="danger"
          type="submit"
          :busy="purging.busy.value"
        >
          Definitief verwijderen
        </UiButton>
        <UiButton @click="purgeOpen = false">
          Annuleren
        </UiButton>
      </div>
    </form>
  </UiDialog>
</template>

<style scoped>
.stack {
  display: grid;
  gap: 16px;
}

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.muted {
  color: var(--color-text-muted);
}

.kinds {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 24px;
  border: 0;
  padding: 0;
  margin: 0;
}

.kinds legend {
  font-weight: 600;
  margin-bottom: 4px;
}

.check {
  display: flex;
  gap: 8px;
  align-items: center;
}

input[type='checkbox'] {
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.counts {
  width: 100%;
  border-collapse: collapse;
}

.counts th,
.counts td {
  padding: 8px 12px;
  text-align: left;
  border-bottom: 1px solid var(--color-border);
}

.counts .num {
  text-align: right;
}

</style>
