<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import {
  ARTICLE_LIST_PAGE_SIZE,
  articlesPreload,
  categoryLabels,
  fetchArticleIds,
  fetchArticles,
  fetchCatalogue,
  type ArticleQuery,
  type ArticleSummary,
  type Catalogue,
} from '@/api/articles'
import { ApiError } from '@/api/errors'
import { isAbortError, useLeaveSignal } from '@/composables/useLeaveSignal'
import { fetchStock, type StockKpis } from '@/api/stock'
import { promoLabel } from '@/api/articleTerms'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import ArticleBulkBar from '@/components/articles/ArticleBulkBar.vue'
import UiFilterMenu from '@/components/ui/UiFilterMenu.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPager from '@/components/ui/UiPager.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiStats from '@/components/ui/UiStats.vue'
import UiTable from '@/components/ui/UiTable.vue'
import { sortRows, type SortState } from '@/components/ui/sort'
import { formatCents } from '@/utils/money'
import { can } from '@/session'
import { choiceField, flagField, idField, rowSortField, textField, useListAddress } from '@/composables/useListAddress'


/**
 * Artikelen > Artikelen: the article list with KPI's, searched and filtered on the server. Filters are deliberately few
 * (zoeken, categorie, leverancier and one "Toon" choice); import and export live on their own page.
 * A new article opens on its own page after saving.
 */

const kpiItems = computed(() => {
  const values = stockKpis.value
  if (values === null) return []
  return [
    { value: values.tracked ?? values.in_stock, label: 'artikelen op voorraad' },
    { value: values.below_minimum, label: 'onder de minimumvoorraad' },
    { value: values.shortage, label: 'met tekort (meer gereserveerd dan er ligt)' },
    { value: values.reserving_orders ?? 0, label: 'open werkorders met een reservering' },
    ...(can('gegevens.inkoopprijzen')
      ? [{ value: formatCents(values.value_cents), label: values.unknown_articles > 0 ? `voorraadwaarde (inkoop, ${String(values.unknown_articles)} zonder prijs)` : 'voorraadwaarde (inkoop)' }]
      : []),
  ]
})

/** Margin as a percentage of the sales price; empty without both prices. */
function marginOf(row: ArticleSummary): string {
  const sale = row.sale_price_cents
  const cost = row.cost_price_cents
  if (row.is_group || sale === null || cost === null || sale <= 0) return ''
  return `${(((sale - cost) / sale) * 100).toFixed(1).replace('.', ',')}%`
}

/** The stock value of a row (purchase price); empty when there is no cost price and no stock value. */
function valueOf(row: ArticleSummary): string {
  const cents = row.stock?.value_cents
  if (cents === undefined) return ''
  return cents > 0 || (!row.is_group && row.cost_price_cents !== null) ? formatCents(cents) : ''
}

const articles = ref<ArticleSummary[]>([])
const total = ref(0)
const catalogue = ref<Catalogue | null>(null)
const loading = ref(true)
const loadError = ref<string | null>(null)
/** Stock figures above the list (right voorraad); null when they are not available. */
const stockKpis = ref<StockKpis | null>(null)

const search = ref('')
const categoryFilter = ref('')
const supplierFilter = ref('')
const archived = ref(false)
const low = ref(false)
const inStock = ref(false)
const withoutCategory = ref(false)
const concept = ref(false)
/** Only articles with AI specifications that wait for a check (S-04); the banner switches it on. */
const specDrafts = ref(false)
/** "Laten leveren": '' = all, 'aan' or 'uit' (TAK-0145). */
const supplierDelivers = ref('')
/** Only phased-out articles (Melding: TAK-0589). */
const phaseOut = ref(false)
const deliversOptions = [
  { value: '', label: 'Laten leveren: alle' },
  { value: 'aan', label: 'Laten leveren: aan' },
  { value: 'uit', label: 'Laten leveren: uit' },
]
/** How many of the checkbox filters in the Filters menu are on. */
const activeFilters = computed(() => [low, inStock, withoutCategory, concept, specDrafts, phaseOut, archived].filter((flag) => flag.value).length + (supplierDelivers.value === '' ? 0 : 1))
const page = ref(1)
const pageSize = ref(ARTICLE_LIST_PAGE_SIZE)

const columns = [
  { key: 'select', label: '' },
  { key: 'code', label: 'Artikel', sortable: true, sortValue: (row: ArticleSummary) => row.code },
  { key: 'location', label: 'Locatie', sortable: true, sortValue: (row: ArticleSummary) => row.stock?.location },
  { key: 'on_hand', label: 'Op voorraad', align: 'right' as const, sortable: true, sortValue: (row: ArticleSummary) => numberOf(row.stock?.on_hand) },
  { key: 'reserved', label: 'Gereserveerd', align: 'right' as const, sortable: true, sortValue: (row: ArticleSummary) => numberOf(row.stock?.reserved) },
  { key: 'available', label: 'Beschikbaar', align: 'right' as const, sortable: true, sortValue: (row: ArticleSummary) => numberOf(row.stock?.available) },
  { key: 'min_qty', label: 'Minimum', align: 'right' as const, sortable: true, sortValue: (row: ArticleSummary) => numberOf(row.stock?.min_qty) },
  { key: 'sale', label: 'Verkoopprijs', right: 'gegevens.artikelprijzen', align: 'right' as const, sortable: true, sortValue: (row: ArticleSummary) => row.sale_price_cents },
  { key: 'margin', label: 'Marge', right: 'gegevens.marges', align: 'right' as const, sortable: true, sortValue: (row: ArticleSummary) => marginOf(row) },
  { key: 'webshop', label: 'Webshop', sortable: true, sortValue: (row: ArticleSummary) => row.shop_published === true },
  { key: 'value', label: 'Waarde', right: 'gegevens.inkoopprijzen', align: 'right' as const, sortable: true, sortValue: (row: ArticleSummary) => row.stock?.value_cents },
]

/** A stock quantity as text ("22") to a number for sorting; undefined without stock. */
function numberOf(text: string | undefined): number | undefined {
  return text === undefined ? undefined : Number(text.replace(',', '.'))
}

// Article groups opened in the list, with their loaded sub-articles shown under the group like the old app.
const openGroups = ref<string[]>([])
const subArticles = ref<Record<string, ArticleSummary[]>>({})
const sort = ref<SortState | undefined>(undefined)
/** The loaded page sorted on the chosen column; sub-articles stay under their group. */
const sortedArticles = computed(() => {
  const choice = sort.value
  const column = columns.find((candidate) => candidate.key === choice?.key)
  return choice === undefined || column === undefined || column.sortValue === undefined ? articles.value : sortRows(articles.value, choice, column.sortValue)
})
const rows = computed(() => sortedArticles.value.flatMap((article) => (openGroups.value.includes(article.id) ? [article, ...(subArticles.value[article.id] ?? [])] : [article])))

/** Opens or closes the sub-articles of a group; the first opening loads them. */
async function toggleGroup(group: ArticleSummary): Promise<void> {
  if (openGroups.value.includes(group.id)) {
    openGroups.value = openGroups.value.filter((id) => id !== group.id)
    return
  }
  openGroups.value = [...openGroups.value, group.id]
  if (subArticles.value[group.id] !== undefined) return
  try {
    subArticles.value = { ...subArticles.value, [group.id]: (await fetchArticles({ group: group.id, archived: archived.value, perPage: 200 })).data }
  } catch (error) {
    loadError.value = errorText(error)
    openGroups.value = openGroups.value.filter((id) => id !== group.id)
  }
}

/**
 * After a search, opens the groups that are in the result through a sub-article (their own code and name do not hold
 * the search), so the matching sub-article shows under its group (TAK-0081, TAK-0143). At most five, to keep it light.
 */
function openMatchedGroups(found: ArticleSummary[]): void {
  const text = search.value.trim().toLowerCase()
  if (text === '') return
  found
    .filter((row) => row.is_group && !row.code.toLowerCase().includes(text) && !row.name.toLowerCase().includes(text))
    .slice(0, 5)
    .forEach((group) => void toggleGroup(group))
}

/** Class of a body row: indented for a sub-article. */
function rowClass(row: ArticleSummary): string | undefined {
  return row.group_id === null ? undefined : 'sub-item'
}

// Ticked rows of the current page, for the bulk bar.
const selectedIds = ref<string[]>([])
const pageSelection = computed(() => rows.value.filter((row) => selectedIds.value.includes(row.id)))
/** Everything within the current filter, after "Kies alle … binnen dit filter" (at most `max`); null = only ticked rows. */
const filterSelection = ref<{ rows: { id: string; code: string; name: string; sale_price_cents: number | null; is_group: boolean; group_id: string | null }[]; total: number } | null>(null)
const selectedRows = computed(() => filterSelection.value?.rows ?? pageSelection.value)
const filterBusy = ref(false)
const allSelected = computed(() => rows.value.length > 0 && selectedIds.value.length === rows.value.length)

function toggleRow(id: string, on: boolean): void {
  filterSelection.value = null
  selectedIds.value = on ? [...selectedIds.value, id] : selectedIds.value.filter((other) => other !== id)
}

function toggleAll(on: boolean): void {
  filterSelection.value = null
  selectedIds.value = on ? rows.value.map((row) => row.id) : []
}

/** The filters of the list as a query, without the page. */
function currentQuery(): ArticleQuery {
  return { search: search.value, category: categoryFilter.value, supplier: supplierFilter.value, archived: archived.value, low: low.value, inStock: inStock.value, withoutCategory: withoutCategory.value, concept: concept.value, specDrafts: specDrafts.value, supplierDelivers: supplierDelivers.value, phaseOut: phaseOut.value }
}

/**
 * After a search or with a supplier the list shows a group for its matching sub-articles, while a selection takes those
 * sub-articles themselves: labels, prices and stock are theirs. The text says so (Melding: TAK-0525).
 */
const picksSubArticles = computed(() => search.value.trim() !== '' || supplierFilter.value !== '')

/** Selects every article within the current filter, not only this page (the server caps it at 500). */
async function selectWithinFilter(): Promise<void> {
  filterBusy.value = true
  try {
    const result = await fetchArticleIds(currentQuery())
    filterSelection.value = { rows: result.data, total: result.total }
  } catch (error) {
    loadError.value = errorText(error)
  } finally {
    filterBusy.value = false
  }
}

/** "Selectie wissen" in the bulk bar: nothing chosen anymore, on this page or within the filter. */
function clearSelection(): void {
  selectedIds.value = []
  filterSelection.value = null
}

/** After a bulk action: clear the selection and show the list again. */
async function onBulkDone(): Promise<void> {
  selectedIds.value = []
  filterSelection.value = null
  await load()
}

const labels = computed(() => categoryLabels(catalogue.value?.categories ?? []))
const categoryOptions = computed(() => [
  { value: '', label: 'Alle categorieën' },
  ...(catalogue.value?.categories ?? []).filter((category) => !category.archived).map((category) => ({ value: category.id, label: labels.value.get(category.id) ?? category.name })),
])
const supplierOptions = computed(() => [
  { value: '', label: 'Alle leveranciers' },
  ...(catalogue.value?.suppliers ?? []).map((supplier) => ({ value: supplier.id, label: supplier.archived ? `${supplier.name} (gearchiveerd)` : supplier.name })),
])
function errorText(error: unknown): string {
  return error instanceof ApiError ? error.userMessage : 'Onbekende fout'
}

const leaveSignal = useLeaveSignal()

// Only the newest answer counts: a slower, older answer never overwrites a newer filter.
let requestNumber = 0

async function load(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const result = await fetchArticles({ ...currentQuery(), grouped: true, page: page.value, perPage: pageSize.value }, undefined, leaveSignal)
    if (current !== requestNumber) return
    articles.value = result.data
    total.value = result.total
    selectedIds.value = []
    filterSelection.value = null
    openGroups.value = []
    subArticles.value = {}
    loadError.value = null
    openMatchedGroups(result.data)
  } catch (error) {
    if (current !== requestNumber || isAbortError(error)) return
    loadError.value = errorText(error)
  } finally {
    if (current === requestNumber) loading.value = false
  }
}

const { filtered } = useListAddress({
  zoek: textField(search),
  categorie: idField(categoryFilter),
  leverancier: idField(supplierFilter),
  gearchiveerd: flagField(archived),
  onder_minimum: flagField(low),
  op_voorraad: flagField(inStock),
  zonder_categorie: flagField(withoutCategory),
  concept: flagField(concept),
  kenmerken: flagField(specDrafts),
  uitlopend: flagField(phaseOut),
  laten_leveren: choiceField(supplierDelivers, deliversOptions),
  sorteer: rowSortField(sort, () => columns),
}, { page, pageSize, load })

onMounted(async () => {
  if (filtered) {
    // The page loaded ahead is the plain first page; the choices of the filters come next to the list.
    void load()
    try {
      catalogue.value = await fetchCatalogue()
    } catch (error) {
      loadError.value = errorText(error)
    }
    return
  }
  const current = ++requestNumber
  try {
    const [firstPage, loadedCatalogue] = await articlesPreload.take()
    if (current !== requestNumber) return
    articles.value = firstPage.data
    total.value = firstPage.total
    catalogue.value = loadedCatalogue
  } catch (error) {
    loadError.value = errorText(error)
  } finally {
    if (current === requestNumber) loading.value = false
  }
})
onMounted(async () => {
  if (!can('voorraad.inzien')) return
  try {
    stockKpis.value = (await fetchStock({ perPage: 1 })).kpis
  } catch {
    stockKpis.value = null
  }
})

</script>

<template>
  <UiPageHeader
    title="Artikelen"
    subtitle="Wat er op voorraad ligt, met dezelfde artikelcodes als de stuklijst, de offerte en de werkorder. Een werkorder reserveert zijn materialen zolang hij open staat; bij Gereed (of bij het geregistreerde verbruik) worden ze afgeboekt. Ontvangsten, tellingen en correcties boek je hier."
  />

  <UiStats
    v-if="kpiItems.length > 0"
    :items="kpiItems"
    label="Voorraad in het kort"
  />

  <div class="stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De artikelen konden niet worden geladen: {{ loadError }}
    </UiAlert>

    <UiAlert
      v-if="(catalogue?.kpis.spec_draft_specs ?? 0) > 0"
      tone="warning"
    >
      <span class="drafts-banner">
        <span><strong>Te controleren:</strong> {{ catalogue?.kpis.spec_draft_specs }} AI-kenmerken bij {{ catalogue?.kpis.spec_draft_articles }} {{ catalogue?.kpis.spec_draft_articles === 1 ? 'artikel' : 'artikelen' }} staan nog niet in de webshop.</span>
        <UiButton @click="specDrafts = !specDrafts">
          {{ specDrafts ? 'Toon alle artikelen' : 'Toon deze artikelen' }}
        </UiButton>
      </span>
    </UiAlert>

    <div class="art-filters">
      <UiInput
        id="a-search"
        v-model="search"
        class="grow"
        type="search"
        aria-label="Zoeken"
        placeholder="Zoek op code, omschrijving of locatie"
        autocomplete="off"
      />
      <UiSelect
        id="a-category"
        v-model="categoryFilter"
        class="auto"
        aria-label="Categorie"
        :options="categoryOptions"
      />
      <UiSelect
        id="a-supplier"
        v-model="supplierFilter"
        class="auto"
        aria-label="Leverancier"
        :options="supplierOptions"
      />
      <UiFilterMenu :count="activeFilters">
        <label class="chk"><input
          v-model="low"
          type="checkbox"
        > Alleen onder minimum</label>
        <label class="chk"><input
          v-model="inStock"
          type="checkbox"
        > Alleen met voorraad</label>
        <label class="chk"><input
          v-model="withoutCategory"
          type="checkbox"
        > Alleen zonder categorie</label>
        <label class="chk"><input
          v-model="concept"
          type="checkbox"
        > Alleen concepten</label>
        <label class="chk"><input
          v-model="archived"
          type="checkbox"
        > Ook gearchiveerd</label>
        <label class="chk"><input
          v-model="specDrafts"
          type="checkbox"
        > Alleen kenmerken te controleren</label>
        <label class="chk"><input
          v-model="phaseOut"
          type="checkbox"
        > Alleen uitlopend</label>
        <UiSelect
          id="a-supplier-delivers"
          v-model="supplierDelivers"
          aria-label="Laten leveren door leverancier"
          title="Laten leveren door leverancier"
          :options="deliversOptions"
        />
      </UiFilterMenu>
      <span class="spacer" />
      <RouterLink
        v-if="can('artikelen.bewerken')"
        class="link-button primary"
        :to="{ name: 'article', params: { id: 'nieuw' } }"
      >
        + Artikel
      </RouterLink>
      <RouterLink
        v-if="can('artikelen.importexport')"
        class="link-button"
        :to="{ name: 'import-export' }"
        title="Excel-export, voorraadtelling importeren, importsjabloon en artikelen importeren"
      >
        Import / export
      </RouterLink>
    </div>

      <div
        class="list"
        :aria-busy="loading ? 'true' : 'false'"
      >
        <ArticleBulkBar
          :selected="selectedRows"
          :catalogue="catalogue"
          @done="onBulkDone"
          @clear="clearSelection"
        />
        <UiPager
          v-model:page="page"
          v-model:page-size="pageSize"
          classic
          unit=""
          :total="total"
        />
        <p
          v-if="filterSelection === null && allSelected && total > rows.length"
          class="select-filter"
        >
          Alle {{ rows.length }} artikelen op deze pagina zijn gekozen.
          <UiButton
            :busy="filterBusy"
            @click="selectWithinFilter"
          >
            {{ picksSubArticles ? 'Kies alle artikelen binnen dit filter, subartikelen los' : `Kies alle ${String(total)} artikelen binnen dit filter` }}
          </UiButton>
        </p>
        <p
          v-else-if="filterSelection !== null"
          class="select-filter"
        >
          {{ filterSelection.rows.length }} van {{ filterSelection.total }} artikelen binnen dit filter gekozen<template v-if="filterSelection.total > filterSelection.rows.length"> (het maximum per keer; verfijn het filter voor de rest)</template>.
          <template v-if="picksSubArticles">
            Subartikelen die passen zijn los gekozen; een artikelgroep telt alleen mee als die zelf past.
          </template>
          <UiButton @click="filterSelection = null; selectedIds = []">
            Selectie wissen
          </UiButton>
        </p>
        <UiTable
          v-model:sort="sort"
          :columns="columns"
          :rows="rows"
          :row-key="(article) => article.id"
          :row-to="(article) => ({ name: 'article', params: { id: article.id } })"
          :row-class="rowClass"
          caption="Artikelen"
          :empty="loading ? 'Artikelen laden…' : 'Geen artikelen gevonden.'"
        >
          <template #head-select>
            <input
              type="checkbox"
              aria-label="Alles op deze pagina kiezen"
              :checked="allSelected"
              @change="toggleAll(($event.target as HTMLInputElement).checked)"
            >
          </template>
          <template #cell-select="{ row }">
            <input
              type="checkbox"
              :aria-label="`${row.code} kiezen`"
              :checked="selectedIds.includes(row.id)"
              @change="toggleRow(row.id, ($event.target as HTMLInputElement).checked)"
            >
          </template>
          <template #cell-code="{ row }">
            <button
              v-if="row.is_group"
              type="button"
              class="toggle"
              :aria-expanded="openGroups.includes(row.id)"
              :aria-label="`${openGroups.includes(row.id) ? 'Subartikelen verbergen' : 'Subartikelen tonen'} van ${row.code}`"
              @click="toggleGroup(row)"
            >
              {{ openGroups.includes(row.id) ? '▾' : '▸' }}
            </button>
            <RouterLink
              class="code"
              :to="{ name: 'article', params: { id: row.id } }"
            >
              {{ row.code }}
            </RouterLink>
            <UiPill v-if="row.is_group">
              {{ row.sub_items_count }} {{ row.sub_items_count === 1 ? 'subartikel' : 'subartikelen' }}
            </UiPill>
            <UiPill v-if="row.archived">
              Gearchiveerd
            </UiPill>
            <UiPill
              v-if="row.phase_out"
              tone="warning"
            >
              Uitlopend
            </UiPill>
            <UiPill
              v-if="(row.spec_draft_count ?? 0) > 0"
              tone="warning"
            >
              {{ row.spec_draft_count }} {{ row.spec_draft_count === 1 ? 'kenmerk' : 'kenmerken' }} te controleren
            </UiPill>
            <span class="sub">{{ row.name }}</span>
            <span
              v-if="row.category_id !== null && labels.has(row.category_id)"
              class="sub"
            >{{ labels.get(row.category_id) }}</span>
          </template>
          <template #cell-on_hand="{ row }">
            {{ row.stock === null || row.stock === undefined ? '' : `${row.stock.on_hand} ${row.unit}` }}
          </template>
          <template #cell-reserved="{ row }">
            {{ row.stock === null || row.stock === undefined || row.stock.reserved === '0' ? '' : row.stock.reserved }}
            <span
              v-if="(row.stock?.orders ?? 0) > 0"
              class="sub"
            >{{ row.stock?.orders }} {{ row.stock?.orders === 1 ? 'werkorder' : 'werkorders' }}</span>
          </template>
          <template #cell-available="{ row }">
            {{ row.stock?.available ?? '' }}
            <UiPill
              v-if="row.stock?.below_minimum === true"
              tone="danger"
            >
              Bijbestellen
            </UiPill>
          </template>
          <template #cell-min_qty="{ row }">
            {{ row.is_group || row.stock?.min_qty === '0' ? '' : (row.stock?.min_qty ?? '') }}
          </template>
          <template #cell-location="{ row }">
            {{ row.stock?.location ?? '' }}
          </template>
          <template #cell-margin="{ row }">
            {{ marginOf(row) }}
          </template>
          <template #cell-sale="{ row }">
            {{ row.is_group ? '' : formatCents(row.sale_price_cents) }}
            <span
              v-if="!row.is_group && row.price_mode === 'factor'"
              class="sub"
            >× factor</span>
            <span
              v-if="!row.is_group && promoLabel(row.promo ?? null) !== ''"
              class="sub"
            >{{ promoLabel(row.promo ?? null) }}</span>
          </template>
          <template #cell-webshop="{ row }">
            <UiPill
              v-if="row.shop_published === true"
              tone="success"
            >
              Gekoppeld
            </UiPill>
            <span
              v-else
              class="muted"
            >niet gekoppeld</span>
          </template>
          <template #cell-value="{ row }">
            {{ valueOf(row) }}
          </template>
        </UiTable>
        <UiPager
          v-model:page="page"
          v-model:page-size="pageSize"
          classic
          :total="total"
        />
      </div>
  </div>

</template>

<style scoped>
.drafts-banner {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 16px;
  align-items: center;
  justify-content: space-between;
}

.select-filter {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
  margin: 8px 0;
}

.link-button.primary {
  border-color: var(--at-green);
  background: var(--at-green);
  color: var(--color-inverse-text);
}

.link-button {
  padding: 7px 12px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: var(--color-surface);
  color: var(--color-text);
  text-decoration: none;
}

.toggle {
  width: 22px;
  min-height: 24px;
  margin-right: 4px;
  padding: 0;
  border: 0;
  background: none;
  color: var(--color-text-muted);
  cursor: pointer;
}

.list :deep(td:nth-child(2)) {
  min-width: 220px;
}

/* Eleven columns: tighter cells and header letters, so they fit at 1440 px next to the sidebar like the old list. */
.list :deep(.ui-table th),
.list :deep(.ui-table td) {
  padding-inline: 6px;
}

.list :deep(.ui-table th) {
  font-size: 11px;
  letter-spacing: 0.01em;
}

.list :deep(.ui-table__arrow) {
  margin-left: -2px;
}

.list :deep(tr.sub-item > td:first-child) {
  padding-left: 34px;
}

.list :deep(tr.sub-item > td) {
  background: var(--color-th);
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

.list input[type='checkbox'] {
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.check {
  display: flex;
  gap: 8px;
  align-items: center;
}

.proposal {
  margin: 0;
  min-height: 1.5em;
}
</style>
