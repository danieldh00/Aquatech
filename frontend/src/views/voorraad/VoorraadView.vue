<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { categoryLabels, fetchCatalogue } from '@/api/articles'
import { ApiError } from '@/api/errors'
import {
  bookMovement,
  downloadStock,
  fetchStock,
  fetchStockArticle,
  MOVEMENT_KINDS,
  STOCK_PER_PAGE,
  stockPreload,
  updateStockSettings,
  type ManualKind,
  type StockArticle,
  type StockKpis,
  type StockLine,
  type StockShow,
} from '@/api/stock'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiStats from '@/components/ui/UiStats.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { createAttempt } from '@/utils/attempt'
import { saveFile } from '@/utils/save-file'
import { useSubmit } from '@/composables/useSubmit'
import { formatCents, inputToCents } from '@/utils/money'
import { formatQuantity, inputToQuantity, quantityToInput } from '@/utils/quantity'
import UiEditArea from '@/components/ui/UiEditArea.vue'
import { can } from '@/session'
import type { SortState } from '@/components/ui/sort'
import { choiceField, dayField, idField, rowSortField, textField, useListAddress } from '@/composables/useListAddress'

import StockThen from './StockThen.vue'

/**
 * Artikelen > Voorraad: stock per article with location and minimum, the KPI's (in stock, below minimum, shortage,
 * value at purchase price, of what is found) and per article the settings, a booking by hand (receipt, correction, count) and the log.
 * With "Stand op" it shows the stock and its value at the end of an earlier day (Melding: TAK-0543).
 */

const lines = ref<StockLine[]>([])
const kpiValues = ref<StockKpis | null>(null)
const total = ref(0)
const loading = ref(true)
const loadError = ref<string | null>(null)
const notice = ref<string | null>(null)

const search = ref('')
const show = ref<StockShow>('actief')
const category = ref('')
const categoryOptions = ref<{ value: string; label: string }[]>([])
/** An earlier day; empty or today = the stock of now. */
const date = ref('')
const today = new Date().toLocaleDateString('sv-SE', { timeZone: 'Europe/Amsterdam' })
const earlier = computed(() => date.value !== '' && date.value !== today)
const page = ref(1)
const pageSize = ref(STOCK_PER_PAGE)
const sort = ref<SortState | undefined>(undefined)

const columns = [
  { key: 'code', label: 'Code' },
  { key: 'name', label: 'Omschrijving' },
  { key: 'location', label: 'Locatie' },
  { key: 'on_hand', label: 'Op voorraad', align: 'right' as const },
  { key: 'reserved', label: 'Gereserveerd', align: 'right' as const },
  { key: 'available', label: 'Beschikbaar', align: 'right' as const },
  { key: 'min_qty', label: 'Minimum', align: 'right' as const },
  { key: 'value', label: 'Waarde', right: 'gegevens.inkoopprijzen', align: 'right' as const },
  { key: 'actions', label: 'Acties', align: 'right' as const },
]
const showOptions = [
  { value: 'actief', label: 'Alle actieve' },
  { value: 'met-voorraad', label: 'Met voorraad' },
  { value: 'onder-minimum', label: 'Onder minimum' },
  { value: 'zonder-leverancier', label: 'Onder minimum, geen voorkeursleverancier' },
  { value: 'tekort', label: 'Tekort' },
  { value: 'alle', label: 'Inclusief gearchiveerd' },
]
// Without the extra action only a receipt (TAK-0350).
const kindOptions = MOVEMENT_KINDS.filter((kind) => (can('voorraad.correctie') ? ['ontvangst', 'correctie', 'telling'] : ['ontvangst']).includes(kind.value)).map((kind) => ({ value: kind.value, label: kind.label }))
const kindLabels = new Map<string, string>(MOVEMENT_KINDS.map((kind) => [kind.value, kind.label]))

/** What the tiles count: everything, or the articles found (Melding: TAK-0678). */
const counted = ref({ category: '', narrowed: false })

function selectionText(selection: { category: string; narrowed: boolean }): string {
  if (selection.narrowed) return 'deze selectie'
  if (selection.category === '') return 'alle voorraad'
  return categoryOptions.value.find((option) => option.value === selection.category)?.label.split(' › ').pop() ?? 'deze selectie'
}

async function loadCategories(): Promise<void> {
  try {
    const categories = (await fetchCatalogue()).categories.filter((item) => !item.archived)
    const labels = categoryLabels(categories)
    categoryOptions.value = [{ value: '', label: 'Alle categorieën' }, ...categories.map((item) => ({ value: item.id, label: labels.get(item.id) ?? item.name }))]
  } catch {
    // Without the list there is no choice; the stock itself still works.
    categoryOptions.value = []
  }
}

const kpis = computed(() => {
  const values = kpiValues.value
  if (values === null) return []
  const counts = selectionText(counted.value)
  return [
    { label: 'Op voorraad', value: String(values.in_stock) },
    { label: 'Onder minimum', value: String(values.below_minimum) },
    { label: 'Tekort', value: String(values.shortage) },
    ...(can('gegevens.inkoopprijzen')
      ? [{ label: values.unknown_articles > 0 ? `Waarde inkoop ${counts} (${String(values.unknown_articles)} zonder prijs)` : `Waarde inkoop ${counts}`, value: formatCents(values.value_cents) }]
      : []),
  ]
})

function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

let requestNumber = 0

async function load(): Promise<void> {
  const current = ++requestNumber
  // The stock of an earlier day loads itself (StockThen).
  if (earlier.value) {
    loading.value = false
    return
  }
  loading.value = true
  try {
    const asked = { category: category.value, narrowed: search.value.trim() !== '' || !['actief', 'alle'].includes(show.value) }
    const result = await fetchStock({ search: search.value, category: category.value, show: show.value, page: page.value, perPage: pageSize.value })
    if (current !== requestNumber) return
    lines.value = result.data
    total.value = result.total
    kpiValues.value = result.kpis
    counted.value = asked
    loadError.value = null
  } catch (error) {
    if (current !== requestNumber) return
    loadError.value = errorText(error)
  } finally {
    if (current === requestNumber) loading.value = false
  }
}

/** Excel of the list with the current search and "Toon" choice, like the export of the old screen. */
async function exportExcel(): Promise<void> {
  try {
    const result = await downloadStock(earlier.value ? { search: search.value, category: category.value, date: date.value } : { search: search.value, category: category.value, show: show.value })
    saveFile(result.blob, result.filename)
  } catch (error) {
    loadError.value = errorText(error)
  }
}

const { filtered } = useListAddress({
  zoek: textField(search),
  categorie: idField(category),
  show: choiceField(show, showOptions),
  stand_op: dayField(date),
  sorteer: rowSortField(sort, () => columns),
}, { page, pageSize, load })

onMounted(async () => {
  void loadCategories()
  if (filtered) {
    // The preloaded first page is the unfiltered list.
    await load()
    return
  }
  const current = ++requestNumber
  try {
    const first = await stockPreload.take()
    if (current !== requestNumber) return
    lines.value = first.data
    total.value = first.total
    kpiValues.value = first.kpis
  } catch (error) {
    loadError.value = errorText(error)
  } finally {
    if (current === requestNumber) loading.value = false
  }
})

// Detail dialog: settings and a booking by hand.
const dialogOpen = ref(false)
const detail = ref<StockArticle | null>(null)
const settings = ref({ min: '', reorder: '', location: '' })
const booking = ref<{ kind: ManualKind; quantity: string; note: string; cost: string }>({ kind: 'ontvangst', quantity: '', note: '', cost: '' })
const saving = useSubmit()
const localErrors = ref<Record<string, string>>({})
const attempt = createAttempt()

function errorOf(field: string): string | undefined {
  return localErrors.value[field] ?? saving.fieldError(field)
}

function resetErrors(): void {
  saving.error.value = null
  saving.fieldErrors.value = {}
  localErrors.value = {}
}

async function openArticle(line: StockLine): Promise<void> {
  resetErrors()
  const result: { article: StockArticle | null } = { article: null }
  const ok = await saving.run(async () => {
    result.article = await fetchStockArticle(line.article_id)
  })
  if (!ok || result.article === null) {
    loadError.value = saving.error.value
    return
  }
  showDetail(result.article)
  booking.value = { kind: 'ontvangst', quantity: '', note: '', cost: '' }
  dialogOpen.value = true
}

function showDetail(article: StockArticle): void {
  detail.value = article
  settings.value = { min: quantityToInput(article.min_qty), reorder: quantityToInput(article.reorder_qty), location: article.location }
}

async function saveSettings(): Promise<void> {
  const article = detail.value
  if (article === null) return
  resetErrors()
  const minimum = inputToQuantity(settings.value.min)
  const reorder = inputToQuantity(settings.value.reorder)
  if (minimum === undefined) localErrors.value.min_qty = 'Geen geldig aantal.'
  if (reorder === undefined) localErrors.value.reorder_qty = 'Geen geldig aantal.'
  if (minimum === undefined || reorder === undefined) return
  const ok = await saving.run(() => updateStockSettings(article.article_id, { min_qty: minimum ?? '0', reorder_qty: reorder, location: settings.value.location.trim() === '' ? null : settings.value.location.trim() }))
  if (!ok) return
  notice.value = `De voorraadinstellingen van ${article.code} zijn opgeslagen.`
  await refreshDetail(article.article_id)
}

async function book(): Promise<void> {
  const article = detail.value
  if (article === null) return
  resetErrors()
  const quantity = inputToQuantity(booking.value.quantity, booking.value.kind === 'correctie')
  const cost = booking.value.kind === 'ontvangst' ? inputToCents(booking.value.cost) : null
  if (quantity === null || quantity === undefined) localErrors.value.quantity = 'Geef een geldig aantal.'
  if (cost === undefined) localErrors.value.unit_cost_cents = 'Geen geldig bedrag.'
  if (quantity === null || quantity === undefined || cost === undefined) return
  const note = booking.value.note.trim()
  const input = { kind: booking.value.kind, quantity, note: note === '' ? null : note, unit_cost_cents: cost }
  const key = attempt.keyFor([article.article_id, input])
  const ok = await saving.run(() => bookMovement(article.article_id, { ...input, client_id: key }))
  if (!ok) return
  attempt.done()
  notice.value = `${kindLabels.get(booking.value.kind) ?? 'Boeking'} van ${article.code} is geboekt.`
  booking.value = { kind: booking.value.kind, quantity: '', note: '', cost: '' }
  await refreshDetail(article.article_id)
}

async function refreshDetail(id: string): Promise<void> {
  try {
    showDetail(await fetchStockArticle(id))
  } catch (error) {
    saving.error.value = errorText(error)
  }
  await load()
}

const quantityLabel = computed(() => {
  switch (booking.value.kind) {
    case 'telling':
      return 'Geteld aantal'
    case 'correctie':
      return 'Aantal (+ of −)'
    default:
      return 'Aantal ontvangen'
  }
})

function dateTime(value: string): string {
  return new Date(value).toLocaleString('nl-NL', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Europe/Amsterdam' })
}
</script>

<template>
  <UiPageHeader
    title="Voorraad"
    subtitle="Voorraad per artikel met locatie en minimum."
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
      De voorraad kon niet worden geladen: {{ loadError }}
    </UiAlert>

    <UiStats
      v-if="kpis.length > 0 && !earlier"
      :items="kpis"
    />

    <div class="art-filters">
      <UiInput
        id="v-search"
        v-model="search"
        class="grow"
        type="search"
        aria-label="Zoeken"
        placeholder="Code, omschrijving, EAN of oud nummer"
        autocomplete="off"
      />
      <UiSelect
        v-if="categoryOptions.length > 1"
        id="v-category"
        v-model="category"
        class="auto category"
        aria-label="Categorie"
        :options="categoryOptions"
      />
      <UiSelect
        v-if="!earlier"
        id="v-show"
        class="auto"
        aria-label="Toon"
        :model-value="show"
        :options="showOptions"
        @update:model-value="show = $event as StockShow"
      />
      <span class="on-date">
        <label for="v-date">Stand op</label>
        <UiInput
          id="v-date"
          v-model="date"
          class="auto"
          type="date"
          :max="today"
        />
      </span>
      <UiButton
        v-if="earlier"
        variant="ghost"
        @click="date = ''"
      >
        Stand van nu
      </UiButton>
      <UiButton @click="exportExcel">
        Exporteer naar Excel
      </UiButton>
    </div>

      <StockThen
        v-if="earlier"
        v-model:page="page"
        v-model:page-size="pageSize"
        :date="date"
        :search="search"
        :category="category"
        :counted="selectionText({ category, narrowed: search.trim() !== '' })"
      />
      <div
        v-else
        class="list"
        :aria-busy="loading ? 'true' : 'false'"
      >
        <UiTable
          v-model:row-sort="sort"
          :columns="columns"
          :rows="lines"
          :row-key="(line) => line.article_id"
          caption="Voorraad"
          :empty="loading ? 'Voorraad laden…' : 'Geen artikelen gevonden.'"
        >
          <template #cell-name="{ row }">
            {{ row.name }}
            <UiPill
              v-if="row.shortage"
              tone="danger"
            >
              Tekort
            </UiPill>
            <UiPill
              v-else-if="row.below_minimum"
              tone="warning"
            >
              Onder minimum
            </UiPill>
            <UiPill
              v-if="row.archived"
              tone="neutral"
            >
              Gearchiveerd
            </UiPill>
          </template>
          <template #cell-location="{ row }">
            {{ row.location === '' ? '–' : row.location }}
          </template>
          <template #cell-on_hand="{ row }">
            {{ formatQuantity(row.on_hand) }} {{ row.unit }}
          </template>
          <template #cell-reserved="{ row }">
            {{ formatQuantity(row.reserved) }}
          </template>
          <template #cell-available="{ row }">
            {{ formatQuantity(row.available) }}
          </template>
          <template #cell-min_qty="{ row }">
            {{ formatQuantity(row.min_qty) }}
          </template>
          <template #cell-value="{ row }">
            {{ formatCents(row.value_cents) }}<span v-if="!row.value_complete"> *</span>
          </template>
          <template #cell-actions="{ row }">
            <UiButton
              variant="ghost"
              :aria-label="`Voorraad van ${row.code} beheren`"
              @click="openArticle(row)"
            >
              Beheren
            </UiButton>
          </template>
        </UiTable>
        <UiPager
          v-model:page="page"
          v-model:page-size="pageSize"
          :total="total"
          :page-sizes="[25, 50, 100, 200]"
        />
        <p
          v-if="can('gegevens.inkoopprijzen')"
          class="muted"
        >
          * Een deel van de voorraad heeft geen inkoopprijs; die telt niet mee in de waarde.
        </p>
      </div>
  </div>

  <UiDialog
    v-model:open="dialogOpen"
    :title="detail ? `Voorraad ${detail.code}` : 'Voorraad'"
  >
    <div
      v-if="detail"
      class="stack"
    >
      <p class="muted">
        {{ detail.name }}: {{ formatQuantity(detail.on_hand) }} {{ detail.unit }} op voorraad, {{ formatQuantity(detail.reserved) }} gereserveerd,
        {{ formatQuantity(detail.available) }} beschikbaar.<template v-if="can('gegevens.inkoopprijzen')"> Waarde {{ formatCents(detail.value_cents) }}.</template>
      </p>

      <UiEditArea right="voorraad.bewerken" note>
        <form
          id="stock-settings-form"
          novalidate
          @submit.prevent="saveSettings"
        >
          <UiFormGrid :columns="3">
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Locatie"
              :error="errorOf('location')"
            >
              <UiInput
                :id="id"
                v-model="settings.location"
                :described-by="describedBy"
                :invalid="invalid"
                autocomplete="off"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Minimum"
              :error="errorOf('min_qty')"
            >
              <UiInput
                :id="id"
                v-model="settings.min"
                inputmode="decimal"
                :described-by="describedBy"
                :invalid="invalid"
                autocomplete="off"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Bestellen tot"
              hint="Leeg = 2× het minimum."
              :error="errorOf('reorder_qty')"
            >
              <UiInput
                :id="id"
                v-model="settings.reorder"
                inputmode="decimal"
                :described-by="describedBy"
                :invalid="invalid"
                autocomplete="off"
              />
            </UiField>
            <div class="full buttons">
              <UiButton
                type="submit"
                :busy="saving.busy.value"
              >
                Instellingen opslaan
              </UiButton>
            </div>
          </UiFormGrid>
        </form>
      </UiEditArea>

      <UiEditArea right="voorraad.bewerken">
        <form
          id="stock-booking-form"
          novalidate
          @submit.prevent="book"
        >
          <UiFormGrid :columns="2">
            <UiField
              v-slot="{ id, describedBy }"
              label="Soort boeking"
            >
              <UiSelect
                :id="id"
                :model-value="booking.kind"
                :described-by="describedBy"
                :options="kindOptions"
                @update:model-value="booking.kind = $event as ManualKind"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              :label="quantityLabel"
              :error="errorOf('quantity')"
            >
              <UiInput
                :id="id"
                v-model="booking.quantity"
                inputmode="decimal"
                :described-by="describedBy"
                :invalid="invalid"
                autocomplete="off"
              />
            </UiField>
            <UiField
              v-if="booking.kind === 'ontvangst' && can('gegevens.inkoopprijzen')"
              v-slot="{ id, describedBy, invalid }"
              label="Inkoopprijs per eenheid (€)"
              hint="Leeg = huidige inkoopprijs."
              :error="errorOf('unit_cost_cents')"
            >
              <UiInput
                :id="id"
                v-model="booking.cost"
                inputmode="decimal"
                :described-by="describedBy"
                :invalid="invalid"
                autocomplete="off"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              :class="{ full: booking.kind !== 'ontvangst' || !can('gegevens.inkoopprijzen') }"
              :label="booking.kind === 'correctie' ? 'Reden' : 'Notitie'"
              :required="booking.kind === 'correctie'"
              :error="errorOf('note')"
            >
              <UiInput
                :id="id"
                v-model="booking.note"
                :described-by="describedBy"
                :invalid="invalid"
                autocomplete="off"
              />
            </UiField>
            <UiAlert
              v-if="saving.error.value"
              class="full"
              tone="error"
            >
              {{ saving.error.value }}
            </UiAlert>
            <div class="full buttons">
              <UiButton
                variant="primary"
                type="submit"
                :busy="saving.busy.value"
              >
                Boeken
              </UiButton>
            </div>
          </UiFormGrid>
        </form>
      </UiEditArea>

      <section aria-label="Laatste mutaties">
        <h2 class="section-title">
          Laatste mutaties
        </h2>
        <p
          v-if="detail.movements.length === 0"
          class="muted"
        >
          Nog geen mutaties.
        </p>
        <ul
          v-else
          class="log"
        >
          <li
            v-for="movement in detail.movements"
            :key="movement.id"
          >
            {{ dateTime(movement.created_at) }} · {{ kindLabels.get(movement.kind) ?? movement.kind }} {{ formatQuantity(movement.quantity) }}
            → {{ formatQuantity(movement.balance) }}<span v-if="movement.note"> · {{ movement.note }}</span>
          </li>
        </ul>
        <RouterLink
          v-if="detail.movements.length > 0"
          :to="{ name: 'stock-movements', query: { artikel: detail.article_id } }"
        >
          Alle mutaties van dit artikel
        </RouterLink>
      </section>
    </div>
    <template #actions>
      <UiButton @click="dialogOpen = false">
        Sluiten
      </UiButton>
    </template>
  </UiDialog>
</template>

<style scoped>
/* A long category path would push the other filters to a second row. */
@media (width > 760px) {
  .art-filters .category {
    flex: 0 1 220px;
    width: 220px;
  }
}

.on-date {
  display: inline-flex;
  gap: 8px;
  align-items: center;
}

.stack {
  display: grid;
  gap: 16px;
}

.stack > * {
  min-width: 0;
}

.muted {
  color: var(--color-text-muted);
}

.buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.section-title {
  margin: 0 0 8px;
  font-size: 1rem;
}

.log {
  display: grid;
  gap: 4px;
  margin: 0;
  padding-left: 18px;
}
</style>
