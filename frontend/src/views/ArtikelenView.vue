<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink, useRouter } from 'vue-router'

import {
  ARTICLE_LIST_PAGE_SIZE,
  articlesPreload,
  categoryLabels,
  createArticle,
  fetchArticles,
  fetchCatalogue,
  proposeCode,
  type ArticleSummary,
  type Catalogue,
  type CodeProposal,
} from '@/api/articles'
import { ApiError } from '@/api/errors'
import { fetchStock, type StockKpis } from '@/api/stock'
import { promoLabel } from '@/api/articleTerms'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import ArticleBulkBar from '@/components/articles/ArticleBulkBar.vue'
import CategoryQuickAdd from '@/components/articles/CategoryQuickAdd.vue'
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
import { sortRows, type SortState } from '@/components/ui/sort'
import { useSubmit } from '@/composables/useSubmit'
import ArticleTextarea from '@/components/articles/ArticleTextarea.vue'
import { downloadArticleExport } from '@/api/articleTransfer'
import { formatCents, inputToCents } from '@/utils/money'
import { can } from '@/session'
import { saveFile } from '@/utils/save-file'

import { inputToInt } from '@/components/articles/submit-errors'

/**
 * Artikelen > Artikelen: the article list with KPI's, searched and filtered on the server. Filters are deliberately few
 * (zoeken, categorie, leverancier and one "Toon" choice); import and export live on their own page.
 * A new article opens on its own page after saving.
 */

const SEARCH_DELAY_MS = 300

const kpiItems = computed(() => {
  const values = stockKpis.value
  if (values === null) return []
  return [
    { value: values.tracked ?? values.in_stock, label: 'artikelen op voorraad' },
    { value: values.below_minimum, label: 'onder de minimumvoorraad' },
    { value: values.shortage, label: 'met tekort (meer gereserveerd dan er ligt)' },
    { value: values.reserving_orders ?? 0, label: 'open werkorders met een reservering' },
    { value: formatCents(values.value_cents), label: values.unknown_articles > 0 ? `voorraadwaarde (inkoop, ${String(values.unknown_articles)} zonder prijs)` : 'voorraadwaarde (inkoop)' },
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

const router = useRouter()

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
  { key: 'sale', label: 'Verkoopprijs', align: 'right' as const, sortable: true, sortValue: (row: ArticleSummary) => row.sale_price_cents },
  { key: 'margin', label: 'Marge', align: 'right' as const, sortable: true, sortValue: (row: ArticleSummary) => marginOf(row) },
  { key: 'webshop', label: 'Webshop', sortable: true, sortValue: (row: ArticleSummary) => row.shop_published === true },
  { key: 'value', label: 'Waarde', align: 'right' as const, sortable: true, sortValue: (row: ArticleSummary) => row.stock?.value_cents },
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

/** Class of a body row: indented for a sub-article. */
function rowClass(row: ArticleSummary): string | undefined {
  return row.group_id === null ? undefined : 'sub-item'
}

// Ticked rows of the current page, for the bulk bar.
const selectedIds = ref<string[]>([])
const selectedRows = computed(() => rows.value.filter((row) => selectedIds.value.includes(row.id)))
const allSelected = computed(() => rows.value.length > 0 && selectedIds.value.length === rows.value.length)

function toggleRow(id: string, on: boolean): void {
  selectedIds.value = on ? [...selectedIds.value, id] : selectedIds.value.filter((other) => other !== id)
}

function toggleAll(on: boolean): void {
  selectedIds.value = on ? rows.value.map((row) => row.id) : []
}

/** After a bulk action: clear the selection and show the list again. */
async function onBulkDone(): Promise<void> {
  selectedIds.value = []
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

// Only the newest answer counts: a slower, older answer never overwrites a newer filter.
let requestNumber = 0

async function load(): Promise<void> {
  const current = ++requestNumber
  loading.value = true
  try {
    const result = await fetchArticles({ search: search.value, category: categoryFilter.value, supplier: supplierFilter.value, archived: archived.value, low: low.value, inStock: inStock.value, withoutCategory: withoutCategory.value, concept: concept.value, page: page.value, perPage: pageSize.value })
    if (current !== requestNumber) return
    articles.value = result.data
    total.value = result.total
    selectedIds.value = []
    openGroups.value = []
    subArticles.value = {}
    loadError.value = null
  } catch (error) {
    if (current !== requestNumber) return
    loadError.value = errorText(error)
  } finally {
    if (current === requestNumber) loading.value = false
  }
}

let searchTimer: ReturnType<typeof setTimeout> | undefined

watch(search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    page.value = 1
    void load()
  }, SEARCH_DELAY_MS)
})
// A filter change resets the page; when the page was already 1 the page watcher does not fire, so load here.
watch([categoryFilter, supplierFilter, archived, low, inStock, withoutCategory, concept], () => {
  if (page.value !== 1) {
    page.value = 1
    return
  }
  void load()
})
watch([page, pageSize], () => {
  void load()
})

onMounted(async () => {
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
  if (!can('voorraad')) return
  try {
    stockKpis.value = (await fetchStock({ perPage: 1 })).kpis
  } catch {
    stockKpis.value = null
  }
})
onBeforeUnmount(() => {
  clearTimeout(searchTimer)
  clearTimeout(proposalTimer)
})

// New article.
const newOpen = ref(false)
/** Everything that can be typed at once; what needs an article id (suppliers, packagings, sub-articles) follows on the article screen. */
interface NewForm {
  isGroup: boolean
  kind: string
  diameter: string
  thread: string
  code: string
  name: string
  unit: string
  vatRate: string
  category: string
  ean: string
  description: string
  notes: string
  cost: string
  sale: string
  business: string
  weight: string
}

function emptyNewForm(unit: string): NewForm {
  return { isGroup: false, kind: '', diameter: '', thread: '', code: '', name: '', unit, vatRate: '21', category: '', ean: '', description: '', notes: '', cost: '', sale: '', business: '', weight: '' }
}

const newForm = ref<NewForm>(emptyNewForm('st'))
const newPriceErrors = ref<Record<string, string>>({})
const creating = useSubmit()
const proposal = ref<CodeProposal | null>(null)

const kindOptions = computed(() => {
  const brands = new Map((catalogue.value?.brands ?? []).map((brand) => [brand.id, brand.code]))
  return [
    { value: '', label: 'Geen soort (vrije code)' },
    ...(catalogue.value?.kinds ?? []).filter((kind) => !kind.archived).map((kind) => {
      const brand = kind.brand_id === null ? undefined : brands.get(kind.brand_id)
      return { value: kind.id, label: `${brand === undefined ? '' : `${brand}.`}${kind.code} – ${kind.name}` }
    }),
  ]
})
const unitOptions = computed(() => (catalogue.value?.units ?? []).map((unit) => ({ value: unit.name, label: unit.name })))
const vatOptions = computed(() => (catalogue.value?.vat_rates ?? [21, 9, 0]).map((rate) => ({ value: String(rate), label: `${String(rate)}%` })))
/** Articles hang on the second or third level. */
const articleCategoryOptions = computed(() => [
  { value: '', label: 'Geen categorie' },
  ...(catalogue.value?.categories ?? []).filter((category) => category.level >= 2 && !category.archived).map((category) => ({ value: category.id, label: labels.value.get(category.id) ?? category.name })),
])

function openNew(): void {
  newForm.value = emptyNewForm(unitOptions.value[0]?.value ?? 'st')
  newPriceErrors.value = {}
  proposal.value = null
  creating.error.value = null
  creating.fieldErrors.value = {}
  newOpen.value = true
}

let proposalTimer: ReturnType<typeof setTimeout> | undefined

// Shows the code the server will build while kind, diameter and thread are typed.
watch(() => [newForm.value.kind, newForm.value.diameter, newForm.value.thread, newForm.value.isGroup], () => {
  clearTimeout(proposalTimer)
  const form = newForm.value
  if (form.kind === '') {
    proposal.value = null
    return
  }
  proposalTimer = setTimeout(() => {
    proposeCode({ kindId: form.kind, diameter: form.diameter, thread: form.thread, isGroup: form.isGroup })
      .then((result) => {
        proposal.value = result
      })
      .catch(() => {
        proposal.value = null
      })
  }, SEARCH_DELAY_MS)
})

/** A category made in the new-article dialog: reload the list and pick it. */
async function onCategoryCreated(id: string): Promise<void> {
  catalogue.value = await fetchCatalogue()
  newForm.value.category = id
}

async function submitNew(): Promise<void> {
  const form = newForm.value
  newPriceErrors.value = {}
  // Bij een artikelgroep zijn prijs en gewicht verborgen: dan niet controleren.
  const cost = form.isGroup ? null : inputToCents(form.cost)
  const sale = form.isGroup ? null : inputToCents(form.sale)
  const business = form.isGroup ? null : inputToCents(form.business)
  const weight = form.isGroup ? null : inputToInt(form.weight)
  if (cost === undefined) newPriceErrors.value.cost = 'Geen geldig bedrag'
  if (sale === undefined) newPriceErrors.value.sale = 'Geen geldig bedrag'
  if (business === undefined) newPriceErrors.value.business = 'Geen geldig bedrag'
  if (weight === undefined) newPriceErrors.value.weight = 'Geen geldig aantal gram'
  if (cost === undefined || sale === undefined || business === undefined || weight === undefined) return
  const optional = (text: string): string | null => (text.trim() === '' ? null : text.trim())
  const result: { id: string | null } = { id: null }
  const ok = await creating.run(async () => {
    const article = await createArticle({
      is_group: form.isGroup,
      sub_group_id: form.kind === '' ? null : form.kind,
      diameter: form.diameter.trim() === '' ? null : form.diameter.trim(),
      thread: form.thread.trim() === '' ? null : form.thread.trim(),
      code: form.kind === '' && form.code.trim() !== '' ? form.code.trim() : null,
      name: form.name,
      unit: form.unit,
      ean: optional(form.ean),
      description: optional(form.description),
      notes: optional(form.notes),
      category_id: form.category === '' ? null : form.category,
      options: null,
      vat_rate: Number(form.vatRate),
      revenue_group: null,
      cost_price_cents: form.isGroup ? null : cost,
      sale_price_cents: form.isGroup ? null : sale,
      business_price_cents: form.isGroup ? null : business,
      price_mode: 'vast',
      price_factor: null,
      weight_grams: form.isGroup ? null : weight,
      unit_content: null,
      stock_managed: !form.isGroup,
      specifications: null,
    })
    result.id = article.id
  })
  if (!ok || result.id === null) return
  newOpen.value = false
  catalogue.value = await fetchCatalogue().catch(() => catalogue.value)
  await router.push({ name: 'article', params: { id: result.id } })
}

const newFields = ['is_group', 'sub_group_id', 'diameter', 'thread', 'code', 'name', 'unit', 'vat_rate', 'category_id', 'ean', 'description', 'notes', 'cost_price_cents', 'sale_price_cents', 'business_price_cents', 'weight_grams']
/** Excel with every article (stock list for a count), like the button of the old list. */
async function exportExcel(): Promise<void> {
  try {
    const result = await downloadArticleExport()
    saveFile(result.blob, result.filename)
  } catch (error) {
    loadError.value = errorText(error)
  }
}

const newGeneralError = computed(() => (newFields.some((name) => creating.fieldError(name) !== undefined) ? null : creating.error.value))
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
      <span class="spacer" />
      <UiButton
        variant="primary"
        @click="openNew"
      >
        + Artikel
      </UiButton>
      <UiButton
        title="Voorraadlijst als Excel"
        @click="exportExcel"
      >
        Excel-export
      </UiButton>
      <RouterLink
        class="link-button"
        :to="{ name: 'import-export' }"
        title="De ingevulde voorraad-export teruglezen als voorraadtelling, met eerst een controle"
      >
        Telling importeren (Excel)
      </RouterLink>
      <RouterLink
        class="link-button"
        :to="{ name: 'import-export' }"
        title="Leeg Excel-sjabloon met de toegestane waarden"
      >
        Importsjabloon downloaden
      </RouterLink>
      <RouterLink
        class="link-button"
        :to="{ name: 'import-export' }"
        title="Nieuwe artikelen uit het sjabloon toevoegen, met eerst een controle"
      >
        Artikelen importeren
      </RouterLink>
    </div>

      <div
        class="list"
        :aria-busy="loading ? 'true' : 'false'"
      >
        <UiPager
          v-model:page="page"
          v-model:page-size="pageSize"
          classic
          unit=""
          :total="total"
        />
        <UiTable
          v-model:sort="sort"
          :columns="columns"
          :rows="rows"
          :row-key="(article) => article.id"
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
        <ArticleBulkBar
          :selected="selectedRows"
          :catalogue="catalogue"
          @done="onBulkDone"
        />
        <UiPager
          v-model:page="page"
          v-model:page-size="pageSize"
          classic
          :total="total"
        />
      </div>
  </div>

  <UiDialog
    v-model:open="newOpen"
    title="Nieuw artikel"
  >
    <form
      id="new-article-form"
      novalidate
      @submit.prevent="submitNew"
    >
      <UiFormGrid>
        <label class="check full">
          <input
            v-model="newForm.isGroup"
            type="checkbox"
          >
          Artikelgroep (met subartikelen, zonder eigen voorraad)
        </label>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          class="full"
          label="Soort"
          hint="Met een soort bouwt het systeem de code: MERK.SOORT.DIAMETER.DRAADMAAT."
          :error="creating.fieldError('sub_group_id')"
        >
          <UiSelect
            :id="id"
            v-model="newForm.kind"
            :described-by="describedBy"
            :invalid="invalid"
            :options="kindOptions"
          />
        </UiField>
        <template v-if="newForm.kind !== ''">
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Diameter"
            :error="creating.fieldError('diameter')"
          >
            <UiInput
              :id="id"
              v-model="newForm.diameter"
              inputmode="numeric"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="off"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Draadmaat"
            hint="Bijvoorbeeld ¾&quot; of 1 1/4&quot;."
            :error="creating.fieldError('thread')"
          >
            <UiInput
              :id="id"
              v-model="newForm.thread"
              :described-by="describedBy"
              :invalid="invalid"
              autocomplete="off"
            />
          </UiField>
          <p
            class="full proposal"
            aria-live="polite"
          >
            <template v-if="proposal?.code">
              Code: <strong>{{ proposal.code }}</strong>
              <span v-if="proposal.taken"> (al in gebruik)</span>
            </template>
            <template v-else-if="proposal?.error">
              {{ proposal.error }}
            </template>
          </p>
        </template>
        <UiField
          v-else
          v-slot="{ id, describedBy, invalid }"
          class="full"
          label="Code"
          hint="Een uitgegeven code verandert nooit."
          :error="creating.fieldError('code')"
        >
          <UiInput
            :id="id"
            v-model="newForm.code"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          class="full"
          label="Naam"
          required
          :error="creating.fieldError('name')"
        >
          <UiInput
            :id="id"
            v-model="newForm.name"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Eenheid"
          required
          :error="creating.fieldError('unit')"
        >
          <UiSelect
            :id="id"
            v-model="newForm.unit"
            :described-by="describedBy"
            :invalid="invalid"
            :options="unitOptions"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Btw"
          required
          :error="creating.fieldError('vat_rate')"
        >
          <UiSelect
            :id="id"
            v-model="newForm.vatRate"
            :described-by="describedBy"
            :invalid="invalid"
            :options="vatOptions"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          class="full"
          label="Categorie"
          :error="creating.fieldError('category_id')"
        >
          <UiSelect
            :id="id"
            v-model="newForm.category"
            :described-by="describedBy"
            :invalid="invalid"
            :options="articleCategoryOptions"
          />
        </UiField>
        <CategoryQuickAdd
          v-if="catalogue"
          :categories="catalogue.categories"
          @created="onCategoryCreated"
        />
        <UiField
          v-slot="{ id, describedBy, invalid }"
          class="full"
          label="Omschrijving"
          :error="creating.fieldError('description')"
        >
          <ArticleTextarea
            :id="id"
            v-model="newForm.description"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="EAN"
          :error="creating.fieldError('ean')"
        >
          <UiInput
            :id="id"
            v-model="newForm.ean"
            inputmode="numeric"
            :described-by="describedBy"
            :invalid="invalid"
            autocomplete="off"
          />
        </UiField>
        <template v-if="!newForm.isGroup">
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Gewicht (gram)"
            :error="newPriceErrors.weight ?? creating.fieldError('weight_grams')"
          >
            <UiInput
              :id="id"
              v-model="newForm.weight"
              inputmode="numeric"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Inkoopprijs"
            :error="newPriceErrors.cost ?? creating.fieldError('cost_price_cents')"
          >
            <UiInput
              :id="id"
              v-model="newForm.cost"
              inputmode="decimal"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Verkoopprijs"
            :error="newPriceErrors.sale ?? creating.fieldError('sale_price_cents')"
          >
            <UiInput
              :id="id"
              v-model="newForm.sale"
              inputmode="decimal"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
          <UiField
            v-slot="{ id, describedBy, invalid }"
            label="Zakelijke prijs"
            :error="newPriceErrors.business ?? creating.fieldError('business_price_cents')"
          >
            <UiInput
              :id="id"
              v-model="newForm.business"
              inputmode="decimal"
              :described-by="describedBy"
              :invalid="invalid"
            />
          </UiField>
        </template>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          class="full"
          label="Notities"
          :error="creating.fieldError('notes')"
        >
          <ArticleTextarea
            :id="id"
            v-model="newForm.notes"
            :described-by="describedBy"
            :invalid="invalid"
            :rows="3"
          />
        </UiField>
        <UiAlert
          v-if="newGeneralError"
          class="full"
          tone="error"
        >
          {{ newGeneralError }}
        </UiAlert>
      </UiFormGrid>
    </form>
    <template #actions>
      <UiButton @click="newOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        type="submit"
        form="new-article-form"
        :busy="creating.busy.value"
      >
        Aanmaken
      </UiButton>
    </template>
  </UiDialog>
</template>

<style scoped>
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
