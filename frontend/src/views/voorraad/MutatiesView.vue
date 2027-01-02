<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { downloadMovements, fetchMovements, MOVEMENT_KINDS, movementsPreload, STOCK_PER_PAGE, type Movement } from '@/api/stock'
import ArticlePicker from '@/components/articles/ArticlePicker.vue'
import DocumentLink from '@/components/stock/DocumentLink.vue'
import StockFilesDialog from '@/components/stock/StockFilesDialog.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { formatQuantity } from '@/utils/quantity'
import { saveFile } from '@/utils/save-file'
import type { SortState } from '@/components/ui/sort'
import { choiceField, dayField, idField, rowSortField, useListAddress } from '@/composables/useListAddress'

/**
 * Artikelen > Mutaties: the stock log, newest first, filtered on article, kind and period and paged on the
 * server. The article card and Voorraad link here with ?artikel=<id> (Melding: TAK-0543). A receipt opens its files, to see
 * and to add (Melding: TAK-0677).
 */

const movements = ref<Movement[]>([])
const total = ref(0)
const loading = ref(true)
const loadError = ref<string | null>(null)

/** The article of ?artikel=; its code and name come with the first answer. */
const article = ref('')
const articleName = ref('')
const kind = ref('')
const from = ref('')
const to = ref('')
const page = ref(1)
const pageSize = ref(STOCK_PER_PAGE)
const sort = ref<SortState | undefined>(undefined)

const kindLabels = new Map<string, string>(MOVEMENT_KINDS.map((item) => [item.value, item.label]))
const kindOptions = [{ value: '', label: 'Alle soorten' }, ...MOVEMENT_KINDS.map((item) => ({ value: item.value, label: item.label }))]
const columns = [
  { key: 'created_at', label: 'Moment' },
  { key: 'code', label: 'Code' },
  { key: 'name', label: 'Omschrijving' },
  { key: 'kind', label: 'Soort' },
  { key: 'quantity', label: 'Aantal', align: 'right' as const },
  { key: 'balance', label: 'Stand', align: 'right' as const },
  { key: 'source', label: 'Bron' },
  { key: 'user_name', label: 'Door' },
  { key: 'files', label: 'Bestanden', right: 'gegevens.inkoopprijzen' },
]

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

let requestNumber = 0

async function load(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const result = await fetchMovements({ article: article.value, kind: kind.value, from: from.value, to: to.value, page: page.value, perPage: pageSize.value })
    if (current !== requestNumber) return
    movements.value = result.data
    total.value = result.total
    if (article.value !== '') articleName.value = result.article ? `${result.article.code} ${result.article.name}` : 'Onbekend artikel'
    loadError.value = null
  } catch (error) {
    if (current !== requestNumber) return
    loadError.value = errorText(error)
  } finally {
    if (current === requestNumber) loading.value = false
  }
}

const { filtered } = useListAddress({
  artikel: idField(article),
  soort: choiceField(kind, kindOptions),
  van: dayField(from),
  tot: dayField(to),
  sorteer: rowSortField(sort, () => columns),
}, { page, pageSize, load })

/** The receipt whose files are open. */
const filesOf = ref<Movement | null>(null)

function closeFiles(changed: boolean): void {
  filesOf.value = null
  if (changed) void load()
}

function filesLabel(count: number): string {
  return count === 0 ? 'Toevoegen' : `${String(count)} ${count === 1 ? 'bestand' : 'bestanden'}`
}

function choose(id: string, name = ''): void {
  article.value = id
  articleName.value = name
}

onMounted(async () => {
  if (filtered) {
    // The preloaded first page is the unfiltered list.
    await load()
    return
  }
  const current = ++requestNumber
  try {
    const first = await movementsPreload.take()
    if (current !== requestNumber) return
    movements.value = first.data
    total.value = first.total
  } catch (error) {
    loadError.value = errorText(error)
  } finally {
    if (current === requestNumber) loading.value = false
  }
})

/** Excel with every movement of the current filters, like the export of the old screen. */
async function exportExcel(): Promise<void> {
  try {
    const result = await downloadMovements({ article: article.value, kind: kind.value, from: from.value, to: to.value })
    saveFile(result.blob, result.filename)
  } catch (error) {
    loadError.value = errorText(error)
  }
}

function dateTime(value: string): string {
  return new Date(value).toLocaleString('nl-NL', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Europe/Amsterdam' })
}
</script>

<template>
  <UiPageHeader
    title="Mutaties"
    subtitle="Elke voorraadboeking met de stand erna, nieuwste eerst."
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De mutaties konden niet worden geladen: {{ loadError }}
    </UiAlert>

    <UiCard>
      <div class="article">
        <p v-if="article !== ''">
          Artikel <strong>{{ articleName }}</strong>
          <UiButton
            variant="ghost"
            @click="choose('')"
          >
            Alle artikelen
          </UiButton>
        </p>
        <ArticlePicker
          v-else
          kind="any"
          label="Artikel (leeg = alle)"
          @pick="choose($event.id, `${$event.code} ${$event.name}`)"
        />
      </div>
      <UiFormGrid :columns="3">
        <UiField
          v-slot="{ id, describedBy }"
          label="Soort"
        >
          <UiSelect
            :id="id"
            v-model="kind"
            :described-by="describedBy"
            :options="kindOptions"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Vanaf"
        >
          <UiInput
            :id="id"
            v-model="from"
            type="date"
            :described-by="describedBy"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy }"
          label="Tot en met"
        >
          <UiInput
            :id="id"
            v-model="to"
            type="date"
            :described-by="describedBy"
          />
        </UiField>
      </UiFormGrid>
      <div class="actions">
        <UiButton @click="exportExcel">
          Exporteer naar Excel
        </UiButton>
      </div>

      <div
        class="list"
        :aria-busy="loading ? 'true' : 'false'"
      >
        <UiTable
          v-model:row-sort="sort"
          :columns="columns"
          :rows="movements"
          :row-key="(movement) => movement.id"
          caption="Mutaties"
          :empty="loading ? 'Mutaties laden…' : 'Geen mutaties gevonden.'"
        >
          <template #cell-created_at="{ row }">
            {{ dateTime(row.created_at) }}
          </template>
          <template #cell-code="{ row }">
            {{ row.code ?? '–' }}
          </template>
          <template #cell-name="{ row }">
            {{ row.name ?? '–' }}<span
              v-if="row.note"
              class="muted"
            > · {{ row.note }}</span>
          </template>
          <template #cell-kind="{ row }">
            {{ kindLabels.get(row.kind) ?? row.kind }}
          </template>
          <template #cell-quantity="{ row }">
            {{ formatQuantity(row.quantity) }}
          </template>
          <template #cell-balance="{ row }">
            {{ formatQuantity(row.balance) }}
          </template>
          <template #cell-source="{ row }">
            <DocumentLink
              v-if="row.document"
              :document="row.document"
            />
            <template v-else>
              {{ row.source }}
            </template>
          </template>
          <template #cell-user_name="{ row }">
            {{ row.user_name ?? '–' }}
          </template>
          <template #cell-files="{ row }">
            <UiButton
              v-if="row.files !== undefined"
              variant="ghost"
              :aria-label="`Bestanden van ontvangst ${row.code ?? ''}: ${filesLabel(row.files)}`"
              data-test="movement-files"
              @click="filesOf = row"
            >
              {{ filesLabel(row.files) }}
            </UiButton>
          </template>
        </UiTable>
        <UiPager
          v-model:page="page"
          v-model:page-size="pageSize"
          :total="total"
          :page-sizes="[25, 50, 100, 200]"
        />
      </div>
    </UiCard>
  </div>
  <StockFilesDialog
    v-if="filesOf"
    :title="`Bestanden bij ontvangst van ${dateTime(filesOf.created_at)}`"
    :owner="{ type: 'movements', id: filesOf.id }"
    @close="closeFiles"
  />
</template>

<style scoped>
.article {
  margin-bottom: 16px;
}

.article p {
  margin: 0;
}

.stack {
  display: grid;
  gap: 16px;
}

.actions {
  margin-top: 16px;
}

.list {
  margin-top: 16px;
}

.muted {
  color: var(--color-text-muted);
}
</style>
