<script setup lang="ts">
import { computed, onMounted, provide, reactive, ref, shallowRef, watch, type Component } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchStockArticle, type StockArticle } from '@/api/stock'
import {
  archiveArticle,
  cataloguePreload,
  categoryLabels,
  deleteArticle,
  fetchArticle,
  fetchCatalogue,
  FACTOR_SOURCES,
  restoreArticle,
  updateArticle,
  type Article,
  type ArticleInput,
  type Catalogue,
} from '@/api/articles'
import ArticleCodeChange from '@/components/articles/ArticleCodeChange.vue'
import ArticleAliases from '@/components/articles/ArticleAliases.vue'
import ArticleRelated from '@/components/articles/ArticleRelated.vue'
import ArticleLabels from '@/components/articles/ArticleLabels.vue'
import ArticlePackagings from '@/components/articles/ArticlePackagings.vue'
import ArticleDelivery from '@/components/articles/ArticleDelivery.vue'
import ArticleShipping from '@/components/articles/ArticleShipping.vue'
import ArticleShippingClass from '@/components/articles/ArticleShippingClass.vue'
import ArticleShopTerms from '@/components/articles/ArticleShopTerms.vue'
import ArticleSubItems from '@/components/articles/ArticleSubItems.vue'
import ArticleStockHead from '@/components/articles/ArticleStockHead.vue'
import ArticlePriceHistory from '@/components/articles/ArticlePriceHistory.vue'
import ArticleStockHistory from '@/components/articles/ArticleStockHistory.vue'
import ArticleStockSettings from '@/components/articles/ArticleStockSettings.vue'
import ArticleSuppliers from '@/components/articles/ArticleSuppliers.vue'
import FreightRuleCard from '@/components/articles/FreightRuleCard.vue'
import DescriptionEditor from '@/components/articles/DescriptionEditor.vue'
import ArticleTextarea from '@/components/articles/ArticleTextarea.vue'
import UnsavedChangesDialog from '@/components/ui/UnsavedChangesDialog.vue'
import { provideUnsavedGuard, useDirtyBlock } from '@/composables/useUnsavedChanges'
import CategoryQuickAdd from '@/components/articles/CategoryQuickAdd.vue'
import { inputToInt } from '@/components/articles/submit-errors'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import { COLLAPSIBLE_CARDS } from '@/components/ui/collapsible-cards'
import UiCard from '@/components/ui/UiCard.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import { useSubmit, useRecordLabel } from '@/composables/useSubmit'
import { can, moduleOn } from '@/session'
import { centsToInput, formatCents, formatFactor, inputToCents, inputToFactor } from '@/utils/money'

// The picture and PDF card is only needed once the article is open, so it is its own chunk. It is loaded by hand
// (not with defineAsyncComponent): that helper would add its code to the main bundle, which has no room left.
const mediaCard = shallowRef<Component | null>(null)
void import('@/components/articles/ArticleMedia.vue').then((module) => { mediaCard.value = module.default })

/**
 * Artikel: one article, article group or sub-article. Gegevens and Prijs save together; oude nummers, leveranciers,
 * verpakkingen and subartikelen each have their own card and their own save. Every save returns the whole article.
 */

// Every block of this screen opens and closes on its own and starts closed (TAK-0031), except Basis (TAK-0037).
const cardState = reactive({ enabled: true, openAllToken: 0 })
provide(COLLAPSIBLE_CARDS, cardState)

const route = useRoute()
const router = useRouter()

const article = ref<Article | null>(null)
useRecordLabel(() => article.value?.code)
const catalogue = ref<Catalogue | null>(null)
const loadError = ref<string | null>(null)
/** Stock line of this article (figures, layers, reservations, movements); null for a group or without the right voorraad. */
const stockLine = ref<StockArticle | null>(null)
/** Why the stock figures are missing, when the request failed: never hide them silently (Melding: TAK-0078). */
const stockError = ref<string | null>(null)
const notice = ref<string | null>(null)

/** How the shop shows the stock (Melding: TAK-0011); `auto` follows the stock. */
const STOCK_DISPLAYS = [
  { value: 'auto', label: 'Automatisch (volgens voorraad)' },
  { value: 'op_voorraad', label: 'Op voorraad' },
  { value: 'met_aantal', label: 'Op voorraad met aantal' },
  { value: 'nalevering', label: 'In nalevering' },
  { value: 'niet_leverbaar', label: 'Niet leverbaar' },
  { value: 'samengesteld', label: 'Wordt samengesteld' },
]

const guard = provideUnsavedGuard()

const form = ref({
  name: '',
  unit: '',
  ean: '',
  categoryId: '',
  vat: '21',
  revenueGroup: '',
  weight: '',
  unitContent: '',
  stockManaged: true,
  supplierDelivers: false,
  noCustomerDiscount: false,
  stockDisplay: 'auto',
  stockDisplayDays: '',
  description: '',
  notes: '',
  cost: '',
  transport: '',
  sale: '',
  business: '',
  priceMode: 'vast',
  priceFactor: '',
})
const priceErrors = ref<Record<string, string>>({})
const saving = useSubmit()
const acting = useSubmit()
/** Deleting loses the article for good: it waits for a second click. */
const confirmingDelete = ref(false)

const PRICE_MODES = [
  { value: 'vast', label: 'Vaste verkoopprijs' },
  { value: 'factor', label: 'Volgt de factor' },
]

const isGroup = computed(() => article.value?.is_group === true)

const unitOptions = computed(() => (catalogue.value?.units ?? []).map((unit) => ({ value: unit.name, label: unit.name })))
const vatOptions = computed(() => (catalogue.value?.vat_rates ?? []).map((rate) => ({ value: String(rate), label: `${String(rate)}%` })))
const categoryOptions = computed(() => {
  const all = catalogue.value?.categories ?? []
  const labels = categoryLabels(all)
  const chosen = article.value?.category_id
  const options = all
    .filter((category) => category.level >= 2 && (!category.archived || category.id === chosen))
    .map((category) => ({ value: category.id, label: labels.get(category.id) ?? category.name }))
    .sort((left, right) => left.label.localeCompare(right.label, 'nl'))
  return [{ value: '', label: 'Kies een categorie' }, ...options]
})

/** The unit of the article stays selectable even when the catalogue does not list it. */
const unitChoices = computed(() => {
  const unit = form.value.unit
  return unit === '' || unitOptions.value.some((option) => option.value === unit) ? unitOptions.value : [...unitOptions.value, { value: unit, label: unit }]
})

const formBlock = useDirtyBlock('Gegevens', () => form.value)

function fillForm(source: Article): void {
  form.value = {
    name: source.name,
    unit: source.unit,
    ean: source.ean ?? '',
    categoryId: source.category_id ?? '',
    vat: String(source.vat_rate),
    revenueGroup: source.revenue_group ?? '',
    weight: source.weight_grams === null ? '' : String(source.weight_grams),
    unitContent: source.unit_content ?? '',
    stockManaged: source.stock_managed,
    supplierDelivers: source.supplier_delivers ?? false,
    noCustomerDiscount: source.no_customer_discount ?? false,
    stockDisplay: source.stock_display,
    stockDisplayDays: source.stock_display_days === null ? '' : String(source.stock_display_days),
    description: source.description ?? '',
    notes: source.notes ?? '',
    cost: centsToInput(source.cost_price_cents),
    transport: centsToInput(source.transport_cost_cents),
    sale: centsToInput(source.sale_price_cents),
    business: centsToInput(source.business_price_cents),
    priceMode: source.price_mode,
    priceFactor: source.price_factor ?? '',
  }
  priceErrors.value = {}
  formBlock.markClean()
}

/** Puts a returned article in place of the loaded one. */
function replaceArticle(changed: Article, message: string | null): void {
  article.value = changed
  fillForm(changed)
  confirmingDelete.value = false
  if (message !== null) notice.value = message
}

/** The answer of a block's own save (Leveranciers, Verpakkingen, ...): the Gegevens form keeps what is typed in it (Melding: TAK-0053). */
function replaceFromBlock(changed: Article, message: string): void {
  if (!formBlock.dirty.value) {
    replaceArticle(changed, message)
    return
  }
  article.value = changed
  confirmingDelete.value = false
  notice.value = message
}

/**
 * Loads the stock line next to the article. Every article that is not a group shows it, whatever "Voorraad bijhouden"
 * says (Melding: TAK-0078); a failed request shows its message instead of hiding the figures.
 */
let stockRequest = 0
async function loadStock(source: Article): Promise<void> {
  stockRequest += 1
  const mine = stockRequest
  stockLine.value = null
  stockError.value = null
  if (source.is_group || !can('voorraad')) return
  try {
    const line = await fetchStockArticle(source.id)
    // A slower answer for an earlier article must not overwrite the current one.
    if (mine === stockRequest) stockLine.value = line
  } catch (error) {
    if (mine === stockRequest) stockError.value = error instanceof ApiError ? error.userMessage : 'De voorraad kon niet worden geladen.'
  }
}

async function load(id: string, first: boolean): Promise<void> {
  loadError.value = null
  try {
    const [loaded, loadedCatalogue] = await Promise.all([
      fetchArticle(id),
      first ? cataloguePreload.take() : Promise.resolve(catalogue.value ?? undefined).then((current) => current ?? fetchCatalogue()),
    ])
    catalogue.value = loadedCatalogue
    replaceArticle(loaded, null)
    void loadStock(loaded)
  } catch (error) {
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
}

const articleId = computed(() => String(route.params.id))

onMounted(() => load(articleId.value, true))
// A link from a group to its sub-article reuses this screen with another id.
watch(articleId, (id, previous) => {
  if (id !== previous) {
    notice.value = null
    void load(id, false)
  }
})

/** Error shown above the Gegevens form: whatever has no input of its own. */
const formError = computed(() => {
  const named = saving.fieldError('article')
  if (named !== undefined) return named
  const atField = Object.keys(saving.fieldErrors.value).length > 0
  return atField ? 'Controleer de invoer.' : saving.error.value
})

async function saveForm(): Promise<void> {
  const current = article.value
  if (current === null) return
  const values = form.value
  priceErrors.value = {}
  const cost = inputToCents(values.cost)
  const transport = inputToCents(values.transport)
  const sale = inputToCents(values.sale)
  const business = inputToCents(values.business)
  const weight = inputToInt(values.weight)
  const displayDays = inputToInt(values.stockDisplayDays)
  if (displayDays === undefined) priceErrors.value.displayDays = 'Geen geldig aantal dagen'
  if (cost === undefined) priceErrors.value.cost = 'Geen geldig bedrag'
  if (transport === undefined) priceErrors.value.transport = 'Geen geldig bedrag'
  if (sale === undefined) priceErrors.value.sale = 'Geen geldig bedrag'
  if (business === undefined) priceErrors.value.business = 'Geen geldig bedrag'
  if (weight === undefined) priceErrors.value.weight = 'Geen geldig aantal gram'
  if (cost === undefined || transport === undefined || sale === undefined || business === undefined || weight === undefined || displayDays === undefined) {
    cardState.openAllToken += 1
    return
  }
  const optional = (text: string): string | null => (text.trim() === '' ? null : text.trim())
  const input: ArticleInput = {
    name: values.name.trim(),
    unit: values.unit,
    ean: optional(values.ean),
    description: optional(values.description),
    notes: optional(values.notes),
    category_id: values.categoryId === '' ? null : values.categoryId,
    options: current.options,
    vat_rate: Number(values.vat),
    revenue_group: optional(values.revenueGroup),
    cost_price_cents: cost,
    transport_cost_cents: isGroup.value ? null : transport,
    sale_price_cents: sale,
    business_price_cents: business,
    price_mode: values.priceMode,
    price_factor: inputToFactor(values.priceFactor),
    weight_grams: weight,
    unit_content: optional(values.unitContent),
    stock_managed: values.stockManaged,
    supplier_delivers: !isGroup.value && values.supplierDelivers,
    no_customer_discount: values.noCustomerDiscount,
    stock_display: values.stockDisplay,
    stock_display_days: values.stockDisplay === 'nalevering' ? displayDays : null,
    specifications: current.specifications,
  }
  const result: { article: Article | null } = { article: null }
  const ok = await saving.run(async () => {
    result.article = await updateArticle(current.id, input)
  })
  if (!ok) cardState.openAllToken += 1
  if (ok && result.article !== null) replaceArticle(result.article, 'De gegevens zijn opgeslagen.')
}

/** A category made on this screen: reload the list and pick it for the article. */
async function onCategoryCreated(id: string): Promise<void> {
  catalogue.value = await fetchCatalogue()
  form.value.categoryId = id
}

async function toggleArchive(): Promise<void> {
  const current = article.value
  if (current === null) return
  const result: { article: Article | null } = { article: null }
  const ok = await acting.run(async () => {
    result.article = await (current.archived ? restoreArticle(current.id) : archiveArticle(current.id))
  })
  if (ok && result.article !== null) replaceArticle(result.article, result.article.archived ? 'Het artikel is gearchiveerd.' : 'Het artikel is teruggezet.')
}

async function onDelete(): Promise<void> {
  const current = article.value
  if (current === null) return
  if (!confirmingDelete.value) {
    confirmingDelete.value = true
    return
  }
  const ok = await acting.run(() => deleteArticle(current.id))
  confirmingDelete.value = false
  if (ok) {
    formBlock.markClean()
    await router.push({ name: 'articles' })
  }
}

const actionError = computed(() => acting.fieldError('article') ?? acting.error.value)
</script>

<template>
  <UiAlert
    v-if="loadError"
    tone="error"
  >
    Het artikel kon niet worden geladen: {{ loadError }}
  </UiAlert>
  <p v-else-if="article === null || catalogue === null">
    Artikel laden…
  </p>

  <template v-if="article !== null && catalogue !== null">
    <UiPageHeader :title="`${article.code} ${article.name}`">
      <template #actions>
        <UiButton
          :busy="acting.busy.value"
          @click="toggleArchive"
        >
          {{ article.archived ? 'Terugzetten' : 'Archiveren' }}
        </UiButton>
        <UiButton
          variant="danger"
          :busy="acting.busy.value"
          @click="onDelete"
        >
          {{ confirmingDelete ? 'Zeker weten? Klik nogmaals' : 'Verwijderen' }}
        </UiButton>
      </template>
    </UiPageHeader>
    <p class="kind">
      <UiPill
        v-if="article.is_group"
        tone="info"
      >
        Artikelgroep
      </UiPill>
      <span v-else-if="article.group">
        Subartikel van
        <RouterLink :to="{ name: 'article', params: { id: article.group.id } }">
          {{ article.group.code }} {{ article.group.name }}
        </RouterLink>
      </span>
      <UiPill
        v-if="article.archived"
        tone="neutral"
      >
        Gearchiveerd
      </UiPill>
    </p>

    <div class="stack">
      <UiAlert
        v-if="notice"
        tone="success"
      >
        {{ notice }}
      </UiAlert>
      <UiAlert
        v-if="actionError"
        tone="error"
      >
        {{ actionError }}
      </UiAlert>
      <UiAlert
        v-if="formError"
        tone="error"
      >
        {{ formError }}
      </UiAlert>

      <UiAlert
        v-if="stockError"
        tone="error"
      >
        {{ stockError }}
        <UiButton
          variant="secondary"
          @click="loadStock(article)"
        >
          Opnieuw proberen
        </UiButton>
      </UiAlert>
      <ArticleStockHead
        v-if="stockLine"
        :stock="stockLine"
        @booked="loadStock(article)"
      />


      <div class="detail-grid">
        <div class="detail-col">
          <form
            novalidate
            @submit.prevent="saveForm"
          >
            <UiCard
              title="Basis"
              start-open
            >
              <UiFormGrid>
                <UiField
                  v-slot="{ id, describedBy }"
                  label="Code"
                  hint="Alleen een beheerder kan de code wijzigen."
                >
                  <UiInput
                    :id="id"
                    :model-value="article.code"
                    :described-by="describedBy"
                    disabled
                  />
                  <ArticleCodeChange
                    :article="article"
                    @saved="replaceFromBlock($event, 'De code is gewijzigd.')"
                  />
                </UiField>
                <UiField
                  v-slot="{ id, describedBy, invalid }"
                  label="Naam"
                  required
                  :error="saving.fieldError('name')"
                >
                  <UiInput
                    :id="id"
                    v-model="form.name"
                    :described-by="describedBy"
                    :invalid="invalid"
                    autocomplete="off"
                  />
                </UiField>
                <UiField
                  v-slot="{ id, describedBy, invalid }"
                  label="Eenheid"
                  :error="saving.fieldError('unit')"
                >
                  <UiSelect
                    :id="id"
                    v-model="form.unit"
                    :described-by="describedBy"
                    :invalid="invalid"
                    :options="unitChoices"
                  />
                </UiField>
                <UiField
                  v-slot="{ id, describedBy, invalid }"
                  label="EAN"
                  :error="saving.fieldError('ean')"
                >
                  <UiInput
                    :id="id"
                    v-model="form.ean"
                    inputmode="numeric"
                    :described-by="describedBy"
                    :invalid="invalid"
                    autocomplete="off"
                  />
                </UiField>
                <UiField
                  v-slot="{ id, describedBy, invalid }"
                  label="Categorie"
                  :error="saving.fieldError('category_id')"
                >
                  <UiSelect
                    :id="id"
                    v-model="form.categoryId"
                    :described-by="describedBy"
                    :invalid="invalid"
                    :options="categoryOptions"
                  />
                </UiField>
                <CategoryQuickAdd
                  :categories="catalogue.categories"
                  @created="onCategoryCreated"
                />
                <UiField
                  v-slot="{ id, describedBy, invalid }"
                  label="Btw"
                  :error="saving.fieldError('vat_rate')"
                >
                  <UiSelect
                    :id="id"
                    v-model="form.vat"
                    :described-by="describedBy"
                    :invalid="invalid"
                    :options="vatOptions"
                  />
                </UiField>
                <UiField
                  v-slot="{ id, describedBy, invalid }"
                  label="Omzetgroep"
                  :error="saving.fieldError('revenue_group')"
                >
                  <UiInput
                    :id="id"
                    v-model="form.revenueGroup"
                    :described-by="describedBy"
                    :invalid="invalid"
                    autocomplete="off"
                  />
                </UiField>
                <UiField
                  v-slot="{ id, describedBy, invalid }"
                  label="Gewicht (gram)"
                  :error="priceErrors.weight ?? saving.fieldError('weight_grams')"
                >
                  <UiInput
                    :id="id"
                    v-model="form.weight"
                    inputmode="numeric"
                    :described-by="describedBy"
                    :invalid="invalid"
                  />
                </UiField>
                <UiField
                  v-slot="{ id, describedBy, invalid }"
                  label="Inhoud per eenheid"
                  :error="saving.fieldError('unit_content')"
                >
                  <UiInput
                    :id="id"
                    v-model="form.unitContent"
                    :described-by="describedBy"
                    :invalid="invalid"
                    autocomplete="off"
                  />
                </UiField>
                <div class="full checkbox">
                  <label>
                    <input
                      v-model="form.stockManaged"
                      type="checkbox"
                    >
                    Voorraad bijhouden
                  </label>
                </div>
                <div
                  v-if="!isGroup"
                  class="full checkbox"
                >
                  <label>
                    <input
                      v-model="form.supplierDelivers"
                      type="checkbox"
                      aria-describedby="supplier-delivers-hint"
                    >
                    Laten leveren door leverancier
                  </label>
                  <p
                    id="supplier-delivers-hint"
                    class="hint"
                  >
                    Een webshopbestelling met dit artikel zet een inkooporder klaar bij de voorkeursleverancier, met het adres van de klant.
                  </p>
                </div>
                <UiField
                  v-slot="{ id, describedBy, invalid }"
                  class="full"
                  label="Notities"
                  :error="saving.fieldError('notes')"
                >
                  <ArticleTextarea
                    :id="id"
                    v-model="form.notes"
                    :described-by="describedBy"
                    :invalid="invalid"
                    :rows="3"
                  />
                </UiField>
              </UiFormGrid>
            <div class="card-actions">
              <UiButton
                type="submit"
                variant="primary"
                :busy="saving.busy.value"
              >
                Opslaan
              </UiButton>
            </div>
            </UiCard>
          </form>
          <ArticleStockSettings
            v-if="!isGroup && article.stock_managed && can('voorraad')"
            :article-id="article.id"
          />
        </div>
        <div class="detail-col">
          <form
            novalidate
            @submit.prevent="saveForm"
          >
            <UiCard title="Prijzen en prijsbepaling">
              <template v-if="!isGroup">
                <UiFormGrid :columns="3">
                  <UiField
                    v-slot="{ id, describedBy, invalid }"
                    label="Inkoopprijs"
                    :error="priceErrors.cost ?? saving.fieldError('cost_price_cents')"
                  >
                    <UiInput
                      :id="id"
                      v-model="form.cost"
                      inputmode="decimal"
                      :described-by="describedBy"
                      :invalid="invalid"
                    />
                  </UiField>
                  <UiField
                    v-slot="{ id, describedBy, invalid }"
                    label="Transportkosten inkoop"
                    hint="€ per eenheid, alleen intern. Volgt de vracht van de laatste levering."
                    :error="priceErrors.transport ?? saving.fieldError('transport_cost_cents')"
                  >
                    <UiInput
                      :id="id"
                      v-model="form.transport"
                      inputmode="decimal"
                      :described-by="describedBy"
                      :invalid="invalid"
                    />
                  </UiField>
                  <UiField
                    v-slot="{ id, describedBy, invalid }"
                    label="Verkoopprijs"
                    :error="priceErrors.sale ?? saving.fieldError('sale_price_cents')"
                  >
                    <UiInput
                      :id="id"
                      v-model="form.sale"
                      inputmode="decimal"
                      :described-by="describedBy"
                      :invalid="invalid"
                    />
                  </UiField>
                  <UiField
                    v-slot="{ id, describedBy, invalid }"
                    label="Zakelijke prijs"
                    :error="priceErrors.business ?? saving.fieldError('business_price_cents')"
                  >
                    <UiInput
                      :id="id"
                      v-model="form.business"
                      inputmode="decimal"
                      :described-by="describedBy"
                      :invalid="invalid"
                    />
                  </UiField>
                  <UiField
                    v-slot="{ id, describedBy, invalid }"
                    label="Prijsmethode"
                    :error="saving.fieldError('price_mode')"
                  >
                    <UiSelect
                      :id="id"
                      v-model="form.priceMode"
                      :described-by="describedBy"
                      :invalid="invalid"
                      :options="PRICE_MODES"
                    />
                  </UiField>
                  <UiField
                    v-slot="{ id, describedBy, invalid }"
                    label="Eigen factor"
                    hint="Leeg: de factor wordt geërfd."
                    :error="saving.fieldError('price_factor')"
                  >
                    <UiInput
                      :id="id"
                      v-model="form.priceFactor"
                      inputmode="decimal"
                      :described-by="describedBy"
                      :invalid="invalid"
                    />
                  </UiField>
                  <div class="full checkbox">
                    <label>
                      <input
                        v-model="form.noCustomerDiscount"
                        type="checkbox"
                        aria-describedby="no-customer-discount-hint"
                      >
                      Geen klantkorting
                    </label>
                    <p
                      id="no-customer-discount-hint"
                      class="hint"
                    >
                      Nettoartikel: geen korting uit een prijsgroep of categorieafspraak. Een opslag en een afspraak op dit artikel gelden wel.
                    </p>
                  </div>
                </UiFormGrid>
                <dl class="facts">
                  <div>
                    <dt>Geldende factor</dt>
                    <dd>
                      {{ formatFactor(article.price.factor) }}
                      <span
                        v-if="article.price.source"
                        class="muted"
                      >({{ FACTOR_SOURCES[article.price.source] ?? article.price.source }})</span>
                    </dd>
                  </div>
                  <div>
                    <dt>Prijs volgens factor</dt>
                    <dd>{{ formatCents(article.price.factor_price_cents) }}</dd>
                  </div>
                  <div>
                    <dt>Marge</dt>
                    <dd>{{ article.price.margin_pct === null ? '–' : `${String(article.price.margin_pct)}%` }}</dd>
                  </div>
                </dl>
              </template>
              <template v-else>
                <p class="muted">
                  Een artikelgroep heeft zelf geen prijs: de prijs staat bij de subartikelen.
                </p>
                <ul class="options">
                  <li
                    v-for="option in article.options ?? []"
                    :key="option.name"
                  >
                    <strong>{{ option.name }}:</strong> {{ option.values.join(', ') }}
                  </li>
                </ul>
              </template>
            <div class="card-actions">
              <UiButton
                type="submit"
                variant="primary"
                :busy="saving.busy.value"
              >
                Opslaan
              </UiButton>
            </div>
            </UiCard>
          </form>
          <component
            :is="mediaCard"
            v-if="mediaCard"
            :article-id="article.id"
            :specifications="article.specifications"
            @specifications="article = { ...article, specifications: $event }"
          />
        </div>
      </div>
      <ArticlePackagings
        v-if="!isGroup"
        :article="article"
        @saved="replaceFromBlock($event, 'De verpakkingen zijn opgeslagen.')"
      />
      <form
        novalidate
        @submit.prevent="saveForm"
      >
        <UiCard title="Webshoptekst en weergave">
          <UiFormGrid>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Voorraadweergave in de webshop"
              :hint="isGroup ? 'Geldt ook voor de subartikelen die op automatisch staan.' : undefined"
              :error="saving.fieldError('stock_display')"
            >
              <UiSelect
                :id="id"
                v-model="form.stockDisplay"
                :described-by="describedBy"
                :invalid="invalid"
                :options="STOCK_DISPLAYS"
              />
            </UiField>
            <UiField
              v-if="form.stockDisplay === 'nalevering'"
              v-slot="{ id, describedBy, invalid }"
              label="Levertijd bij nalevering (dagen)"
              :error="priceErrors.displayDays ?? saving.fieldError('stock_display_days')"
            >
              <UiInput
                :id="id"
                v-model="form.stockDisplayDays"
                inputmode="numeric"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              class="full"
              label="Omschrijving"
              :error="saving.fieldError('description')"
            >
              <DescriptionEditor
                :id="id"
                v-model="form.description"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
          </UiFormGrid>
        <div class="card-actions">
          <UiButton
            type="submit"
            variant="primary"
            :busy="saving.busy.value"
          >
            Opslaan
          </UiButton>
        </div>
        </UiCard>
      </form>
      <ArticleShopTerms
        v-if="!isGroup"
        :article-id="article.id"
      />
      <ArticleDelivery
        :article-id="article.id"
        :inherits-from-group="article.group_id !== null"
      />
      <ArticleShippingClass :article-id="article.id" />
      <ArticleShipping :article-id="article.id" />
      <ArticleSuppliers
        v-if="!isGroup"
        :article="article"
        :catalogue="catalogue"
        @saved="replaceFromBlock($event, 'De leveranciers zijn opgeslagen.')"
      />
      <ArticlePriceHistory
        v-if="!isGroup && article.suppliers.length > 0"
        :article="article"
        @added="load(article.id, false)"
      />
      <ArticleStockHistory
        v-if="stockLine"
        :stock="stockLine"
        @saved="loadStock(article)"
      />
      <ArticleAliases
        :article="article"
        @saved="replaceFromBlock($event, 'De oude nummers zijn opgeslagen.')"
      />
      <ArticleRelated
        v-if="article.group_id === null && moduleOn('gerelateerde-artikelen')"
        :article-id="article.id"
      />
      <ArticleLabels
        v-if="!isGroup && moduleOn('etiketten')"
        :article="article"
      />
      <FreightRuleCard
        subject="articles"
        :subject-id="article.id"
      />
      <ArticleSubItems
        v-if="isGroup"
        :group="article"
        @saved="replaceFromBlock($event, 'Het subartikel is toegevoegd.')"
      />
    </div>
  </template>
  <UnsavedChangesDialog
    :labels="guard.asking.value"
    @stay="guard.stay"
    @leave="guard.leave"
  />
</template>

<style scoped>
.kind {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin: -8px 0 16px;
  color: var(--color-text-muted);
}

.stack {
  display: grid;
  gap: 16px;
}

.detail-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 16px;
  align-items: start;
}

.detail-col {
  display: grid;
  gap: 16px;
  min-width: 0;
}

.card-actions {
  margin-top: 16px;
}

@media (max-width: 900px) {
  .detail-grid {
    grid-template-columns: minmax(0, 1fr);
  }
}

.checkbox label {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: var(--target-min);
}

.facts {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 32px;
  margin: 16px 0 0;
}

.facts dt {
  font-size: 0.8125rem;
  color: var(--color-text-muted);
}

.facts dd {
  margin: 0;
  font-weight: 600;
}

.muted {
  color: var(--color-text-muted);
  font-weight: 400;
}

.options {
  margin: 0;
  padding-left: 20px;
}
</style>
