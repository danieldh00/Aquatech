<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, provide, reactive, ref, shallowRef, watch, type Component } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchStockArticle, type StockArticle } from '@/api/stock'
import {
  archiveArticle,
  cataloguePreload,
  createArticle,
  createSubItem,
  proposeCode,
  categoryLabels,
  deleteArticle,
  fetchArticle,
  fetchCatalogue,
  FACTOR_SOURCES,
  acceptPriceProposals,
  dismissPriceProposals,
  restoreArticle,
  updateArticle,
  updateArticleSuppliers,
  type Article,
  type ArticleInput,
  type Catalogue,
  type CodeProposal,
  type NewArticleInput,
} from '@/api/articles'
import { isAbortError, useLeaveSignal } from '@/composables/useLeaveSignal'
import ArticleCodeChange from '@/components/articles/ArticleCodeChange.vue'
import ArticleAliases from '@/components/articles/ArticleAliases.vue'
import ArticleRelated from '@/components/articles/ArticleRelated.vue'
import ArticleLabels from '@/components/articles/ArticleLabels.vue'
import ArticlePackagings from '@/components/articles/ArticlePackagings.vue'
import ArticlePendingCard from '@/components/articles/ArticlePendingCard.vue'
import ArticleSpecDrafts from '@/components/articles/ArticleSpecDrafts.vue'
import { OPTION_VALUE_INFO, OPTION_VALUE_LABEL, OPTION_VALUE_PLACEHOLDER } from '@/components/articles/optionValue'
import ArticleDelivery from '@/components/articles/ArticleDelivery.vue'
import ArticleShipping from '@/components/articles/ArticleShipping.vue'
import ArticleShippingClass from '@/components/articles/ArticleShippingClass.vue'
import ArticleShopTerms from '@/components/articles/ArticleShopTerms.vue'
import ArticleSpecifications from '@/components/articles/ArticleSpecifications.vue'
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
  { value: 'nalevering', label: 'In nalevering' },
  { value: 'niet_leverbaar', label: 'Niet leverbaar' },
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
  { value: 'factor', label: 'Kostprijs × factor' },
]

/** How the transport cost per unit of the last delivery was found (freight source of the stock layer, Melding: TAK-0165). */
const TRANSPORT_SOURCES: Record<string, string> = { geschat: 'geschat', handmatig: 'handmatig', factuur: 'werkelijk', beginstand: 'beginstand' }

/**
 * The origin of the transport cost, e.g. "werkelijk, levering 12-12-2026"; null without a delivery with freight.
 *
 * @param source freight source of the last delivery
 * @param at when that delivery came in
 */
function transportOrigin(source: string | null | undefined, at: string | null | undefined): string | null {
  if (source === null || source === undefined) return null
  const label = TRANSPORT_SOURCES[source] ?? source
  if (at === null || at === undefined || at === '') return label
  const day = new Date(at)
  return Number.isNaN(day.getTime()) ? label : `${label}, levering ${day.toLocaleDateString('nl-NL')}`
}

/** `/artikelen/artikel/nieuw` is this same screen with an empty article (TAK-0138): one component, so new and existing never drift apart. */
const isNew = computed(() => String(route.params.id) === 'nieuw')
/** True once the article exists on the server; the blocks that need an id (suppliers, packagings, images) wait for it. */
const hasId = computed(() => article.value !== null && article.value.id !== '')
/** What only a new article chooses: group or not, kind and the parts of the code. Fixed once the draft exists. */
const newMeta = ref<{ isGroup: boolean; kind: string; diameter: string; thread: string; code: string; values: Record<string, string> }>({ isGroup: false, kind: '', diameter: '', thread: '', code: '', values: {} })
/** Set by `?groep=<id>` ("+ Nieuw subartikel", TAK-0137): the new article becomes a sub-article of this group, with its category, kind and suppliers. */
const parentGroup = ref<Article | null>(null)
const proposal = ref<CodeProposal | null>(null)
const isGroup = computed(() => (isNew.value && !hasId.value ? newMeta.value.isGroup : article.value?.is_group === true))
/** A new article that does not exist on the server yet: its id blocks show as a placeholder with the same title (TAK-0166). */
const pending = computed(() => isNew.value && !hasId.value)
/** A new sub-article (`?groep=`): the blocks a sub-article inherits from its group stay away, as on an existing sub-article. */
const isSub = computed(() => (pending.value ? parentGroup.value !== null : (article.value?.group_id ?? null) !== null))
/** What to fill in before the placeholder blocks open: the name, and for a sub-article the value of every option. */
const pendingMessage = computed(() => {
  const missing = Object.entries(newMeta.value.values).filter(([, value]) => value.trim() === '').map(([name]) => name)
  if (parentGroup.value !== null && missing.length > 0) return `Vul eerst ${missing.join(', ')} in; daarna kun je dit blok meteen invullen.`
  return 'Vul eerst de naam in; daarna kun je dit blok meteen invullen.'
})

/** The empty article shown before anything is saved; every field is the default of a new article. */
function blankArticle(unit: string): Article {
  return {
    id: '', code: '', name: '', unit, ean: null, category_id: null, sub_group_id: null, is_group: false, group_id: null, sub_items_count: 0,
    cost_price_cents: null, sale_price_cents: null, price_mode: 'vast', archived: false, description: null, notes: null, main_group_id: null,
    options: null, sub_values: {}, vat_rate: 21, revenue_group: null, business_price_cents: null, price_factor: null, weight_grams: null,
    unit_content: null, stock_managed: true, stock_display: 'auto', stock_display_days: null, specifications: [],
    price: { factor: null, source: null, factor_price_cents: null, margin_pct: null }, group: null, aliases: [], suppliers: [], packagings: [],
    stock_split: [], stock_loose: null, sub_items: [],
  }
}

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

/** Help text under Transportkosten inkoop: where the amount of the last delivery comes from. */
const transportHint = computed(() => {
  const origin = transportOrigin(article.value?.price.transport_source, article.value?.price.transport_at)
  return origin === null ? '€ per eenheid, alleen intern. Volgt de vracht van de laatste levering.' : `€ per eenheid, alleen intern: ${origin}.`
})

const leaveSignal = useLeaveSignal()

async function load(id: string, first: boolean): Promise<void> {
  loadError.value = null
  if (id === 'nieuw') {
    try {
      catalogue.value = first ? await cataloguePreload.take() : (catalogue.value ?? await fetchCatalogue(undefined, leaveSignal))
      const groupId = typeof route.query.groep === 'string' ? route.query.groep : ''
      parentGroup.value = groupId === '' ? null : await fetchArticle(groupId, undefined, leaveSignal)
      const group = parentGroup.value
      newMeta.value = { isGroup: false, kind: group?.sub_group_id ?? '', diameter: '', thread: '', code: '', values: Object.fromEntries((group?.options ?? []).map((option) => [option.name, ''])) }
      const blank = blankArticle(group?.unit ?? catalogue.value.units[0]?.name ?? 'st')
      if (group !== null) {
        blank.category_id = group.category_id
        blank.vat_rate = group.vat_rate
        blank.revenue_group = group.revenue_group
        blank.name = group.name
      }
      article.value = blank
      fillForm(blank)
    } catch (error) {
      if (isAbortError(error)) return
      loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
    }
    return
  }
  try {
    const [loaded, loadedCatalogue] = await Promise.all([
      fetchArticle(id, undefined, leaveSignal),
      first ? cataloguePreload.take() : Promise.resolve(catalogue.value ?? undefined).then((current) => current ?? fetchCatalogue(undefined, leaveSignal)),
    ])
    catalogue.value = loadedCatalogue
    replaceArticle(loaded, null)
    void loadStock(loaded)
  } catch (error) {
    if (isAbortError(error)) return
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
  if (isNew.value) {
    await saveNew(input)
    return
  }
  const result: { article: Article | null } = { article: null }
  const ok = await saving.run(async () => {
    result.article = await updateArticle(current.id, input)
  })
  if (!ok) cardState.openAllToken += 1
  if (ok && result.article !== null) replaceArticle(result.article, 'De gegevens zijn opgeslagen.')
}

/** The create payload: the typed fields plus what only a new article has (group, kind, code). */
function newPayload(input: ArticleInput): NewArticleInput {
  const meta = newMeta.value
  return {
    ...input,
    is_group: meta.isGroup,
    sub_group_id: meta.kind === '' ? null : meta.kind,
    diameter: meta.diameter.trim() === '' ? null : meta.diameter.trim(),
    thread: meta.thread.trim() === '' ? null : meta.thread.trim(),
    code: meta.kind === '' && meta.code.trim() !== '' ? meta.code.trim() : null,
    // A group has no own price, weight or stock.
    ...(meta.isGroup ? { cost_price_cents: null, sale_price_cents: null, business_price_cents: null, weight_grams: null, transport_cost_cents: null, stock_managed: false } : {}),
  }
}

/**
 * Creates the new article: a loose one, or (with `?groep=`) a sub-article through the sub-items route, which builds the
 * code and name. The suppliers of the group are copied as a starting point (best effort: they can be changed after saving).
 */
async function createNew(input: ArticleInput): Promise<Article> {
  const group = parentGroup.value
  if (group === null) return createArticle(newPayload(input))
  const meta = newMeta.value
  const optional = (text: string): string | null => (text.trim() === '' ? null : text.trim())
  const created = await createSubItem(group.id, {
    values: Object.fromEntries(Object.entries(meta.values).map(([name, value]) => [name, value.trim()])),
    // Unchanged prefill: the server builds the name from the group and the values.
    name: input.name === group.name ? null : input.name,
    code: group.sub_group_id === null ? optional(meta.code) : null,
    diameter: optional(meta.diameter),
    thread: optional(meta.thread),
    cost_price_cents: input.cost_price_cents ?? null,
    sale_price_cents: input.sale_price_cents ?? null,
  })
  if (group.suppliers.length > 0) {
    await updateArticleSuppliers(created.id, group.suppliers.map((link) => ({
      supplier_id: link.supplier_id,
      supplier_sku: link.supplier_sku,
      cost_price_cents: link.cost_price_cents,
      order_qty: link.order_qty,
      lead_days: link.lead_days,
      lead_days_min: link.lead_days_min,
      preferred: link.preferred,
      supplier_product_name: link.supplier_product_name,
      supplier_note: link.supplier_note,
      packs: link.packs.map((pack) => ({ name: pack.name, qty: pack.qty, supplier_sku: pack.supplier_sku, cost_price_cents: pack.cost_price_cents })),
    }))).catch(() => { notice.value = 'De leveranciers van het hoofdproduct konden niet worden gekopieerd; voeg ze toe bij Leveranciers.' })
  }
  return created
}

/** A sub-article whose name is still the prefilled group name keeps the name the server built (group plus values). */
function withServerName(input: ArticleInput, serverName: string): ArticleInput {
  const group = parentGroup.value
  return group !== null && input.name === group.name ? { ...input, name: serverName } : input
}

/** Opslaan on a new article: the draft (if any) is updated and restored, otherwise the article is created; then the real screen opens. */
async function saveNew(input: ArticleInput): Promise<void> {
  const current = article.value
  if (current === null) return
  if (parentGroup.value !== null && Object.values(newMeta.value.values).some((value) => value.trim() === '')) {
    notice.value = 'Vul elke waarde van het hoofdproduct in.'
    return
  }
  notice.value = null
  const result: { id: string | null } = { id: null }
  const ok = await saving.run(async () => {
    if (current.id === '') {
      const created = await createNew(input)
      // The sub-items route takes only a few fields: the rest of the form goes in a second step.
      if (parentGroup.value !== null) await updateArticle(created.id, withServerName(input, created.name))
      result.id = created.id
      return
    }
    await updateArticle(current.id, isGroup.value ? { ...input, stock_managed: false } : withServerName(input, current.name))
    await restoreArticle(current.id)
    result.id = current.id
  })
  if (!ok || result.id === null) {
    cardState.openAllToken += 1
    return
  }
  formBlock.markClean()
  await router.replace({ name: 'article', params: { id: result.id } })
}

/**
 * Makes the article in the background as soon as it has a name, archived until Opslaan, so the blocks that need an id
 * (suppliers, packagings, images, PDF's) can be filled in before the first save (TAK-0138).
 */
async function startDraft(): Promise<void> {
  const current = article.value
  if (!isNew.value || current === null || current.id !== '' || saving.busy.value || form.value.name.trim() === '') return
  const values = form.value
  const cost = inputToCents(values.cost)
  const transport = inputToCents(values.transport)
  const sale = inputToCents(values.sale)
  const business = inputToCents(values.business)
  const weight = inputToInt(values.weight)
  const displayDays = inputToInt(values.stockDisplayDays)
  // A half-typed price waits: Opslaan shows the message.
  if ([cost, transport, sale, business, weight, displayDays].includes(undefined)) return
  const group = parentGroup.value
  // A sub-article needs a value for every option of its group before it can exist.
  if (group !== null && Object.values(newMeta.value.values).some((value) => value.trim() === '')) return
  const optional = (text: string): string | null => (text.trim() === '' ? null : text.trim())
  const input: ArticleInput = {
    name: values.name.trim(), unit: values.unit, ean: optional(values.ean), description: optional(values.description), notes: optional(values.notes),
    category_id: values.categoryId === '' ? null : values.categoryId, options: null, vat_rate: Number(values.vat), revenue_group: optional(values.revenueGroup),
    cost_price_cents: cost ?? null, transport_cost_cents: transport ?? null, sale_price_cents: sale ?? null, business_price_cents: business ?? null,
    price_mode: values.priceMode, price_factor: inputToFactor(values.priceFactor), weight_grams: weight ?? null, unit_content: optional(values.unitContent),
    stock_managed: values.stockManaged, supplier_delivers: !isGroup.value && values.supplierDelivers, no_customer_discount: values.noCustomerDiscount,
    stock_display: values.stockDisplay, stock_display_days: values.stockDisplay === 'nalevering' ? displayDays ?? null : null, specifications: [],
  }
  const result: { article: Article | null } = { article: null }
  await saving.run(async () => {
    const created = await createNew(input)
    // Known at once, so a failed archive never leads to a second article.
    article.value = { ...created }
    result.article = await archiveArticle(created.id)
  })
  if (result.article !== null) {
    article.value = result.article
    void loadStock(result.article)
  }
}

let draftTimer: ReturnType<typeof setTimeout> | undefined
// The draft starts a moment after the typing stops; any field re-arms it, so a half-typed price or a failed try does not leave the blocks hidden.
watch(form, () => {
  clearTimeout(draftTimer)
  if (isNew.value) draftTimer = setTimeout(() => void startDraft(), 800)
}, { deep: true })

/** True while the draft is removed to be made again with a changed kind or code. */
const rebuilding = ref(false)
// Kind, diameter, thread, code and group are fixed once an article exists, so changing one removes the draft and the next
// idle moment makes a new one with the new choice. Without this the change would be dropped silently (code review).
watch(newMeta, async () => {
  clearTimeout(draftTimer)
  const current = article.value
  if (!isNew.value || current === null) return
  if (current.id === '') {
    draftTimer = setTimeout(() => void startDraft(), 800)
    return
  }
  rebuilding.value = true
  const removed = await acting.run(() => deleteArticle(current.id))
  rebuilding.value = false
  if (removed) {
    article.value = blankArticle(form.value.unit)
    draftTimer = setTimeout(() => void startDraft(), 800)
  }
}, { deep: true })

let proposalTimer: ReturnType<typeof setTimeout> | undefined
// Shows the code the server will build while kind, diameter and thread are typed.
watch(() => [newMeta.value.kind, newMeta.value.diameter, newMeta.value.thread, newMeta.value.isGroup], () => {
  clearTimeout(proposalTimer)
  const meta = newMeta.value
  if (meta.kind === '') {
    proposal.value = null
    return
  }
  proposalTimer = setTimeout(() => {
    proposeCode({ kindId: meta.kind, diameter: meta.diameter, thread: meta.thread, isGroup: meta.isGroup })
      .then((found) => { proposal.value = found })
      .catch(() => { proposal.value = null })
  }, 300)
})
onBeforeUnmount(() => {
  clearTimeout(draftTimer)
  clearTimeout(proposalTimer)
})

/** The kind choices of a new article. */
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

/** Annuleren on a new article: the draft is removed again (when something refers to it it stays archived). */
async function cancelNew(): Promise<void> {
  const current = article.value
  if (current !== null && current.id !== '') {
    const removed = await acting.run(() => deleteArticle(current.id))
    if (!removed) return
  }
  formBlock.markClean()
  await router.push(parentGroup.value === null ? { name: 'articles' } : { name: 'article', params: { id: parentGroup.value.id } })
}

/** A category made on this screen: reload the list and pick it for the article. */
async function onCategoryCreated(id: string): Promise<void> {
  catalogue.value = await fetchCatalogue()
  form.value.categoryId = id
}

/**
 * Overnemen (take) or Negeren of the open price proposal of this article (Melding: TAK-0165).
 *
 * @param take true sets the proposed price as the sale price; false keeps the price and hides the proposal
 */
async function decideProposal(take: boolean): Promise<void> {
  const current = article.value
  if (current === null) return
  const result: { article: Article | null } = { article: null }
  const ok = await acting.run(async () => {
    await (take ? acceptPriceProposals([current.id]) : dismissPriceProposals([current.id]))
    result.article = await fetchArticle(current.id)
  })
  if (ok && result.article !== null) {
    replaceFromBlock(result.article, take ? 'De voorgestelde verkoopprijs is overgenomen.' : 'Het prijsvoorstel is genegeerd; de verkoopprijs blijft.')
  }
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
    <UiPageHeader :title="isNew ? 'Nieuw artikel' : `${article.code} ${article.name}`">
      <template #actions>
        <UiButton
          v-if="isNew"
          :busy="acting.busy.value"
          @click="cancelNew"
        >
          Annuleren
        </UiButton>
        <template v-else>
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
      </template>
    </UiPageHeader>
    <p class="kind">
      <UiPill
        v-if="isGroup"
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
        v-if="article.archived && !isNew"
        tone="neutral"
      >
        Gearchiveerd
      </UiPill>
    </p>

    <div class="stack">
      <UiAlert
        v-if="isNew && hasId"
        tone="info"
      >
        Het artikel staat als concept klaar (gearchiveerd) tot je op Opslaan drukt. Code en soort liggen nu vast; alle blokken hieronder kun je al invullen.
      </UiAlert>
      <UiAlert
        v-else-if="isNew"
        tone="info"
      >
        Vul de naam in: daarna verschijnen ook leveranciers, verpakkingen, afbeelding en PDF's. Alles wordt bewaard met Opslaan.
      </UiAlert>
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
                <template v-if="isNew">
                  <template v-if="parentGroup !== null">
                    <p class="full">
                      Hoofdproduct:
                      <RouterLink :to="{ name: 'article', params: { id: parentGroup.id } }">
                        {{ parentGroup.code }} {{ parentGroup.name }}
                      </RouterLink>
                    </p>
                    <UiField
                      v-for="option in parentGroup.options ?? []"
                      :key="option.name"
                      v-slot="{ id, describedBy }"
                      :label="(parentGroup.options ?? []).length === 1 ? OPTION_VALUE_LABEL : option.name"
                      :info="(parentGroup.options ?? []).length === 1 ? OPTION_VALUE_INFO : undefined"
                      :hint="option.values.length > 0 ? `Bestaand: ${option.values.join(', ')}. Een nieuwe waarde mag ook.` : undefined"
                      :error="saving.fieldError(`values.${option.name}`)"
                    >
                      <UiInput
                        :id="id"
                        v-model="newMeta.values[option.name]"
                        :disabled="rebuilding"
                        :described-by="describedBy"
                        :placeholder="OPTION_VALUE_PLACEHOLDER"
                        autocomplete="off"
                      />
                    </UiField>
                  </template>
                  <label
                    v-else
                    class="full checkbox"
                  >
                    <input
                      v-model="newMeta.isGroup"
                      type="checkbox"
                      :disabled="rebuilding"
                    >
                    Artikelgroep (met subartikelen, zonder eigen voorraad)
                  </label>
                  <UiField
                    v-if="parentGroup === null"
                    v-slot="{ id, describedBy, invalid }"
                    class="full"
                    label="Soort"
                    hint="Met een soort bouwt het systeem de code: MERK.SOORT.DIAMETER.DRAADMAAT."
                    :error="saving.fieldError('sub_group_id')"
                  >
                    <UiSelect
                      :id="id"
                      v-model="newMeta.kind"
                      :disabled="rebuilding"
                      :described-by="describedBy"
                      :invalid="invalid"
                      :options="kindOptions"
                    />
                  </UiField>
                  <template v-if="newMeta.kind !== ''">
                    <UiField
                      v-slot="{ id, describedBy, invalid }"
                      label="Diameter"
                      :error="saving.fieldError('diameter')"
                    >
                      <UiInput
                        :id="id"
                        v-model="newMeta.diameter"
                        :disabled="rebuilding"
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
                      :error="saving.fieldError('thread')"
                    >
                      <UiInput
                        :id="id"
                        v-model="newMeta.thread"
                        :disabled="rebuilding"
                        :described-by="describedBy"
                        :invalid="invalid"
                        autocomplete="off"
                      />
                    </UiField>
                    <p
                      class="full"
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
                    :error="saving.fieldError('code')"
                  >
                    <UiInput
                      :id="id"
                      v-model="newMeta.code"
                      :disabled="rebuilding"
                      :described-by="describedBy"
                      :invalid="invalid"
                      autocomplete="off"
                    />
                  </UiField>
                </template>
                <UiField
                  v-else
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
            v-if="hasId && !isGroup && article.stock_managed && can('voorraad')"
            :article-id="article.id"
          />
          <ArticlePendingCard
            v-else-if="pending && !isGroup && form.stockManaged && can('voorraad')"
            title="Voorraad en locatie"
            :message="pendingMessage"
          />
        </div>
        <div class="detail-col">
          <form
            novalidate
            @submit.prevent="saveForm"
          >
            <UiCard title="Prijzen en prijsbepaling">
              <template v-if="!isGroup">
                <UiAlert
                  v-if="article.price.proposal"
                  tone="warning"
                  class="proposal"
                  data-testid="price-proposal"
                >
                  <p>
                    Kostprijs of factor gewijzigd: verkoopprijs volgens factor wordt
                    <strong>{{ formatCents(article.price.proposal.proposed_cents) }}</strong>
                    (nu {{ formatCents(article.price.proposal.current_cents) }}).
                  </p>
                  <div class="form-actions">
                    <UiButton
                      type="button"
                      variant="primary"
                      :disabled="acting.busy.value"
                      @click="decideProposal(true)"
                    >
                      Overnemen
                    </UiButton>
                    <UiButton
                      type="button"
                      variant="secondary"
                      :disabled="acting.busy.value"
                      @click="decideProposal(false)"
                    >
                      Negeren
                    </UiButton>
                  </div>
                </UiAlert>
                <UiFormGrid :columns="3">
                  <UiField
                    v-slot="{ id, describedBy, invalid }"
                    label="Inkoopprijs"
                    hint="Meest recent, netto."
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
                    :hint="transportHint"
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
                    <dt>Kostprijs</dt>
                    <dd data-testid="cost-price">
                      {{ formatCents(article.price.cost_cents ?? null) }}
                      <span class="muted">(inkoop + transport)</span>
                    </dd>
                  </div>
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
                    <dt>Brutomarge</dt>
                    <dd data-testid="margin">
                      {{ article.price.margin_pct === null ? '–' : `${String(article.price.margin_pct).replace('.', ',')}%` }}
                      <span
                        v-if="article.price.margin_cents !== null && article.price.margin_cents !== undefined"
                        class="muted"
                      >· {{ formatCents(article.price.margin_cents) }} per {{ article.unit }}</span>
                    </dd>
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
          <ArticleSpecDrafts
            v-if="hasId && (article.specification_drafts?.length ?? 0) > 0"
            :article-id="article.id"
            :drafts="article.specification_drafts ?? []"
            @decided="article = { ...article, specifications: $event.specifications, specification_drafts: $event.drafts }"
          />
          <component
            :is="mediaCard"
            v-if="mediaCard && hasId"
            :article-id="article.id"
            :specifications="article.specifications"
            @specifications="article = { ...article, specifications: $event }"
            @drafts="article = { ...article, specification_drafts: $event }"
          />
          <ArticlePendingCard
            v-else-if="pending"
            title="Afbeelding en PDF's"
            :message="pendingMessage"
          />
        </div>
      </div>
      <ArticlePackagings
        v-if="hasId && !isGroup"
        :article="article"
        @saved="replaceFromBlock($event, 'De verpakkingen zijn opgeslagen.')"
      />
      <ArticlePendingCard
        v-else-if="pending && !isGroup"
        title="Verpakkingen"
        :message="pendingMessage"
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
      <ArticleSpecifications
        v-if="hasId && article.group_id === null"
        :key="`${article.id}-${article.category_id ?? ''}`"
        :article-id="article.id"
      />
      <ArticlePendingCard
        v-else-if="pending && !isSub"
        title="Specificaties"
        :message="pendingMessage"
      />
      <ArticleShopTerms
        v-if="hasId && !isGroup"
        :article-id="article.id"
      />
      <ArticlePendingCard
        v-else-if="pending && !isGroup"
        title="Webshop"
        :message="pendingMessage"
      />
      <ArticleDelivery
        v-if="hasId"
        :article-id="article.id"
        :inherits-from-group="article.group_id !== null"
      />
      <ArticlePendingCard
        v-else-if="pending"
        title="Levermethode en levertijd"
        :message="pendingMessage"
      />
      <ArticleShippingClass
        v-if="hasId"
        :article-id="article.id"
      />
      <ArticlePendingCard
        v-else-if="pending"
        title="Verzending (webshop)"
        :message="pendingMessage"
      />
      <ArticleShipping
        v-if="hasId"
        :article-id="article.id"
      />
      <ArticlePendingCard
        v-else-if="pending"
        title="Verzendgegevens"
        :message="pendingMessage"
      />
      <ArticleSuppliers
        v-if="hasId && !isGroup"
        :article="article"
        :catalogue="catalogue"
        @saved="replaceFromBlock($event, 'De leveranciers zijn opgeslagen.')"
      />
      <ArticlePendingCard
        v-else-if="pending && !isGroup"
        title="Leveranciers"
        :message="pendingMessage"
      />
      <ArticlePriceHistory
        v-if="hasId && !isGroup && article.suppliers.length > 0"
        :article="article"
        @added="load(article.id, false)"
      />
      <ArticleStockHistory
        v-if="stockLine"
        :stock="stockLine"
        @saved="loadStock(article)"
      />
      <ArticlePendingCard
        v-else-if="pending && !isGroup"
        title="Inkoopprijs en voorraadlagen (FIFO)"
        :message="pendingMessage"
      />
      <ArticleAliases
        v-if="hasId"
        :article="article"
        @saved="replaceFromBlock($event, 'De oude nummers zijn opgeslagen.')"
      />
      <ArticlePendingCard
        v-else-if="pending"
        title="Oude nummers"
        :message="pendingMessage"
      />
      <ArticleRelated
        v-if="hasId && article.group_id === null && moduleOn('gerelateerde-artikelen')"
        :article-id="article.id"
      />
      <ArticlePendingCard
        v-else-if="pending && !isSub && moduleOn('gerelateerde-artikelen')"
        title="Past bij"
        :message="pendingMessage"
      />
      <ArticleLabels
        v-if="hasId && !isGroup && moduleOn('etiketten')"
        :article="article"
      />
      <ArticlePendingCard
        v-else-if="pending && !isGroup && moduleOn('etiketten')"
        title="Etiketten"
        :message="pendingMessage"
      />
      <FreightRuleCard
        v-if="hasId"
        subject="articles"
        :subject-id="article.id"
      />
      <ArticlePendingCard
        v-else-if="pending"
        title="Vracht"
        :message="pendingMessage"
      />
      <ArticleSubItems
        v-if="hasId && isGroup"
        :group="article"
        @saved="replaceFromBlock($event, 'Het subartikel is toegevoegd.')"
      />
      <ArticlePendingCard
        v-else-if="pending && isGroup"
        title="Subartikelen"
        :message="pendingMessage"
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

.proposal {
  margin-bottom: 16px;
}

.proposal p {
  margin: 0 0 8px;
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
