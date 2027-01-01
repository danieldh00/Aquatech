<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, provide, reactive, ref, shallowRef, toRaw, useTemplateRef, watch, type Component } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import type { SeriesVariants, SpecGridRow } from '@/api/specifications'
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
import { backToList } from '@/composables/listReturn'
import { isAbortError, useLeaveSignal } from '@/composables/useLeaveSignal'
import ArticleBasisCard from '@/components/articles/ArticleBasisCard.vue'
import ArticleComposition from '@/components/articles/ArticleComposition.vue'
import ArticlePriceCard from '@/components/articles/ArticlePriceCard.vue'
import ArticleShopTextCard from '@/components/articles/ArticleShopTextCard.vue'
import type { ArticleFormState, NewArticleMeta } from '@/components/articles/article-form'
import ArticleAliases from '@/components/articles/ArticleAliases.vue'
import ArticleRelated from '@/components/articles/ArticleRelated.vue'
import ArticleLabels from '@/components/articles/ArticleLabels.vue'
import ArticlePackagings from '@/components/articles/ArticlePackagings.vue'
import ArticlePendingCard from '@/components/articles/ArticlePendingCard.vue'
import ArticleSpecDrafts from '@/components/articles/ArticleSpecDrafts.vue'
import ArticleDelivery from '@/components/articles/ArticleDelivery.vue'
import ArticleShipping from '@/components/articles/ArticleShipping.vue'
import ArticleShippingClass from '@/components/articles/ArticleShippingClass.vue'
import ArticleShopTerms from '@/components/articles/ArticleShopTerms.vue'
import ArticlePumpCurve from '@/components/articles/ArticlePumpCurve.vue'
import ArticleMissingVariants from '@/components/articles/ArticleMissingVariants.vue'
import ArticleSpecifications from '@/components/articles/ArticleSpecifications.vue'
import ArticleSubItems from '@/components/articles/ArticleSubItems.vue'
import ArticleStockHead from '@/components/articles/ArticleStockHead.vue'
import ArticlePriceHistory from '@/components/articles/ArticlePriceHistory.vue'
import ArticleStockHistory from '@/components/articles/ArticleStockHistory.vue'
import ArticleStockSettings from '@/components/articles/ArticleStockSettings.vue'
import ArticleSuppliers from '@/components/articles/ArticleSuppliers.vue'
import FreightRuleCard from '@/components/articles/FreightRuleCard.vue'
import UnsavedChangesDialog from '@/components/ui/UnsavedChangesDialog.vue'
import { provideUnsavedGuard, useDirtyBlock } from '@/composables/useUnsavedChanges'
import { readParts, useComposition } from '@/components/articles/useComposition'
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import { COLLAPSIBLE_CARDS } from '@/components/ui/collapsible-cards'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import { askConfirm } from '@/components/ui/ask-confirm'
import { useSubmit, useRecordLabel } from '@/composables/useSubmit'
import { can, moduleOn } from '@/session'
import { inputToQuantity, quantityToInput } from '@/utils/quantity'
import { centsToInput, inputToCents, inputToFactor, numberToInput } from '@/utils/money'
import UiEditArea from '@/components/ui/UiEditArea.vue'
import { keepTyped } from '@/utils/keep-typed'
import { inputToWorkingDays, leadRangeToInput, WORKING_DAYS_ERROR } from '@/components/articles/submit-errors'
import { inputToInt, UNREADABLE_NUMBER } from '@/utils/number-input'

// The picture and PDF card is only needed once the article is open, so it is its own chunk. It is loaded by hand
// (not with defineAsyncComponent): that helper would add its code to the main bundle, which has no room left.
const mediaCard = shallowRef<Component | null>(null)
/** Whether the article has a picture, as its card says; null until that is loaded. For the SEO suggestions. */
const hasImage = ref<boolean | null>(null)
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

const guard = provideUnsavedGuard()

const form = ref<ArticleFormState>({
  name: '',
  unit: '',
  ean: '',
  categoryId: '',
  vat: '21',
  revenueGroup: '',
  weight: '',
  unitContent: '',
  installMinutes: '',
  stockManaged: true,
  supplierDelivers: false,
  phaseOut: false,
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
  composed: false,
  parts: [],
  fixed: '',
})
const brandNames = computed(() => (catalogue.value?.brands ?? []).map((brand) => brand.name))
const composition = useComposition(form, () => article.value?.composition ?? null)
const priceErrors = ref<Record<string, string>>({})
const saving = useSubmit()
const acting = useSubmit()
/** Deleting loses the article for good: it waits for a second click. */
const confirmingDelete = ref(false)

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
  return Number.isNaN(day.getTime()) ? label : `${label}, levering ${day.toLocaleDateString('nl-NL', { dateStyle: 'medium' })}`
}

/** `/artikelen/artikel/nieuw` is this same screen with an empty article (TAK-0138): one component, so new and existing never drift apart. */
const isNew = computed(() => String(route.params.id) === 'nieuw')
/** True once the article exists on the server; the blocks that need an id (suppliers, packagings, images) wait for it. */
const hasId = computed(() => article.value !== null && article.value.id !== '')
/** What only a new article chooses: group or not, kind and the parts of the code. Fixed once the draft exists. */
const newMeta = ref<NewArticleMeta>({ isGroup: false, kind: '', diameter: '', thread: '', code: '', values: {} })
/** Set by `?groep=<id>` ("+ Nieuw subartikel", TAK-0137): the new article becomes a sub-article of this group, with its category, kind and suppliers. */
const parentGroup = ref<Article | null>(null)
const proposal = ref<CodeProposal | null>(null)
const isGroup = computed(() => (isNew.value && !hasId.value ? newMeta.value.isGroup : article.value?.is_group === true))
/** A new article that does not exist on the server yet: its id blocks show as a placeholder with the same title (TAK-0166). */
const pending = computed(() => isNew.value && !hasId.value)
/** A new sub-article (`?groep=`): the blocks a sub-article inherits from its group stay away, as on an existing sub-article. */
const isSub = computed(() => (pending.value ? parentGroup.value !== null : (article.value?.group_id ?? null) !== null))
/** The draft in the background is only for who may remove it again: changing the code or Annuleren deletes it. */
const mayDraft = computed(() => can('artikelen.volledig'))
/** What to fill in before the placeholder blocks open: the name, and for a sub-article the value of every option. */
const pendingMessage = computed(() => {
  if (!mayDraft.value) return 'Sla het artikel eerst op; daarna kun je dit blok invullen.'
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
    unit_content: null, stock_managed: true, stock_display: 'auto', stock_display_days: null, stock_display_days_min: null, specifications: [],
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
  return [{ value: '', label: 'Kies een categorie' }, ...options]
})

/** The unit of the article stays selectable even when the catalogue does not list it. */
const unitChoices = computed(() => {
  const unit = form.value.unit
  return unit === '' || unitOptions.value.some((option) => option.value === unit) ? unitOptions.value : [...unitOptions.value, { value: unit, label: unit }]
})

const formBlock = useDirtyBlock('Gegevens', () => form.value)

/** The values of an article as they show in the form. */
function formOf(source: Article): ArticleFormState {
  return {
    name: source.name,
    unit: source.unit,
    ean: source.ean ?? '',
    categoryId: source.category_id ?? '',
    vat: String(source.vat_rate),
    revenueGroup: source.revenue_group ?? '',
    weight: source.weight_grams === null ? '' : String(source.weight_grams),
    unitContent: quantityToInput(source.unit_content),
    installMinutes: numberToInput(source.install_minutes_hundredths),
    stockManaged: source.stock_managed,
    supplierDelivers: source.supplier_delivers ?? false,
    phaseOut: source.phase_out ?? false,
    noCustomerDiscount: source.no_customer_discount ?? false,
    stockDisplay: source.stock_display,
    stockDisplayDays: leadRangeToInput(source.stock_display_days_min ?? null, source.stock_display_days),
    description: source.description ?? '',
    notes: source.notes ?? '',
    cost: centsToInput(source.cost_price_cents),
    transport: centsToInput(source.transport_cost_cents),
    sale: centsToInput(source.sale_price_cents),
    business: centsToInput(source.business_price_cents),
    priceMode: source.price_mode,
    priceFactor: source.price_factor ?? '',
    composed: (source.composition ?? null) !== null,
    parts: (source.composition?.lines ?? []).map((line) => ({ articleId: line.article_id, code: line.code, name: line.name, unit: line.unit, quantity: quantityToInput(line.quantity) })),
    fixed: centsToInput(source.composition?.fixed_sale_price_cents),
  }
}

/** The form values as last read from the server: what differs from these was typed by the user. */
let savedForm: ArticleFormState | null = null

function fillForm(source: Article): void {
  form.value = formOf(source)
  savedForm = formOf(source)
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

/**
 * Puts the values of a changed article in the form and keeps every field the user typed in. Without this the next save
 * would write the old price back over the one a receipt, a proposal or a supplier just set (Melding: TAK-0391). On a new
 * article another block only changes the amounts and the weight; the rest of the draft is not leading yet.
 */
function refreshForm(changed: Article): void {
  if (savedForm === null) return
  const before = savedForm
  const server = formOf(changed)
  const fresh = isNew.value ? { ...before, cost: server.cost, transport: server.transport, sale: server.sale, business: server.business, weight: server.weight } : server
  const typed = keepTyped(toRaw(form.value), before, fresh)
  // The server values are the clean state; what was typed counts as a change on top of them.
  form.value = fresh
  savedForm = fresh
  formBlock.markClean()
  form.value = typed
}

/** The answer of a block's own save (Leveranciers, Verpakkingen, ...): the Gegevens form keeps what is typed in it (Melding: TAK-0053). */
function replaceFromBlock(changed: Article, message: string | null): void {
  if (!formBlock.dirty.value) {
    replaceArticle(changed, message)
    return
  }
  article.value = changed
  refreshForm(changed)
  confirmingDelete.value = false
  if (message !== null) notice.value = message
}

/** The variants in the PDFs that this main product does not have yet: found by "Specificaties", shown at "Subartikelen" (Melding: TAK-0639). */
const seriesVariants = ref<SeriesVariants | null>(null)
watch(() => article.value?.id, () => {
  seriesVariants.value = null
})
const specifications = useTemplateRef('specifications')

/** A new variant goes in the grid of "Specificaties" and in the list of sub-articles. */
async function onVariantAdded(row: SpecGridRow, id: string): Promise<void> {
  void specifications.value?.addRow(row)
  await reloadFromBlock(id)
}

/** Reads the article again after a block changed it on the server (a booking or a purchase price); typed fields stay. */
async function reloadFromBlock(id: string): Promise<void> {
  try {
    const changed = await fetchArticle(id)
    // Meanwhile another article may be open.
    if (article.value?.id !== id) return
    replaceFromBlock(changed, null)
    await loadStock(changed)
  } catch (error) {
    if (article.value?.id === id) acting.error.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  }
}

/**
 * Verzendgegevens saved the weight of the article too: the last one saved counts, also over a weight still typed in Basis
 * (Melding: TAK-0525). Without this the next save of the article would empty it again.
 */
async function onShippingSaved(id: string, weightGrams: number | null): Promise<void> {
  const text = weightGrams === null ? '' : String(weightGrams)
  if (savedForm !== null && savedForm.weight !== text) form.value.weight = text
  await reloadFromBlock(id)
}

/**
 * Loads the stock line next to the article. Every article that is not a group shows it, whatever "Voorraad bijhouden"
 * says (Melding: TAK-0078); a failed request shows its message instead of hiding the figures.
 */
let stockRequest = 0
async function loadStock(source: Article): Promise<void> {
  stockRequest += 1
  const mine = stockRequest
  // The figures of this same article stay until the new ones are there, so the card keeps its message and choices.
  if (stockLine.value?.article_id !== source.id) stockLine.value = null
  stockError.value = null
  if (source.is_group || !can('voorraad.inzien')) return
  try {
    const line = await fetchStockArticle(source.id)
    // A slower answer for an earlier article must not overwrite the current one.
    if (mine === stockRequest) stockLine.value = line
  } catch (error) {
    if (mine !== stockRequest) return
    stockLine.value = null
    stockError.value = error instanceof ApiError ? error.userMessage : 'De voorraad kon niet worden geladen.'
  }
}

/** Under Transportkosten inkoop: where the amount of the last delivery comes from. */
const transportStatus = computed(() => {
  const origin = transportOrigin(article.value?.price.transport_source, article.value?.price.transport_at)
  return origin === null ? undefined : `€ per eenheid, alleen intern: ${origin}.`
})
const transportHint = computed(() => transportStatus.value === undefined ? '€ per eenheid, alleen intern. Volgt de vracht van de laatste levering.' : undefined)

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

/**
 * The composition fields of a save (Melding: TAK-0373): nothing for a group or without the right to change prices, an
 * empty list for a normal article, undefined when something typed cannot be saved.
 */
function compositionInput(): Pick<ArticleInput, 'components' | 'composition_fixed_cents'> | undefined {
  if (isGroup.value || !can('artikelen.prijzen')) return {}
  if (!form.value.composed) return { components: [] }
  const parts = readParts(form.value)
  const fixed = inputToCents(form.value.fixed)
  if (parts === undefined || parts.length === 0 || fixed === undefined) return undefined
  return { components: parts, composition_fixed_cents: fixed ?? 0 }
}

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
  const displayDays = inputToWorkingDays(values.stockDisplayDays)
  // An empty field with another status is fine; with "In nalevering" the server asks for the days.
  if (displayDays === undefined) priceErrors.value.displayDays = WORKING_DAYS_ERROR
  if (cost === undefined) priceErrors.value.cost = 'Geen geldig bedrag'
  if (transport === undefined) priceErrors.value.transport = 'Geen geldig bedrag'
  if (sale === undefined) priceErrors.value.sale = 'Geen geldig bedrag'
  if (business === undefined) priceErrors.value.business = 'Geen geldig bedrag'
  if (weight === undefined) priceErrors.value.weight = 'Geen geldig aantal gram'
  const installMinutes = inputToCents(values.installMinutes)
  if (installMinutes === undefined) priceErrors.value.installMinutes = 'Geen geldig aantal minuten'
  const unitContent = inputToQuantity(values.unitContent)
  if (unitContent === undefined) priceErrors.value.unitContent = UNREADABLE_NUMBER
  const parts = compositionInput()
  if (parts === undefined) {
    if (inputToCents(values.fixed) === undefined) priceErrors.value.fixed = 'Geen geldig bedrag'
    else priceErrors.value.composition = values.parts.length === 0 ? 'Voeg minstens één onderdeel toe.' : 'Vul bij elk onderdeel een aantal groter dan 0 in.'
  }
  if (parts === undefined || unitContent === undefined || installMinutes === undefined || cost === undefined || transport === undefined || sale === undefined || business === undefined || weight === undefined || displayDays === undefined) {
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
    vat_rate: Number(values.vat),
    revenue_group: optional(values.revenueGroup),
    cost_price_cents: cost,
    transport_cost_cents: isGroup.value ? null : transport,
    sale_price_cents: sale,
    business_price_cents: business,
    price_mode: values.priceMode,
    price_factor: inputToFactor(values.priceFactor),
    weight_grams: weight,
    unit_content: unitContent,
    stock_managed: values.stockManaged,
    supplier_delivers: !isGroup.value && values.supplierDelivers,
    no_customer_discount: values.noCustomerDiscount,
    install_minutes_hundredths: installMinutes,
    stock_display: values.stockDisplay,
    stock_display_days: values.stockDisplay === 'nalevering' ? displayDays?.max ?? null : null,
    stock_display_days_min: values.stockDisplay === 'nalevering' ? displayDays?.min ?? null : null,
    ...parts,
  }
  if (isNew.value) {
    await saveNew(input)
    return
  }
  if (!isGroup.value) input.phase_out = values.phaseOut
  // Nothing is left: saving sends it to the archive at once (Melding: TAK-0589). A part of a composed product stays.
  const facts = current.phase_out_facts
  if (input.phase_out === true && current.phase_out !== true && !current.archived && facts?.no_stock === true && facts.used_in.length === 0
    && !(await askConfirm({
      title: 'Artikel zonder voorraad', confirm: 'Opslaan en archiveren',
      text: 'Dit artikel heeft geen voorraad. Als uitlopend artikel gaat het na het opslaan meteen naar het archief en uit de webshop. Staat er nog een bestelling open, dan gebeurt dat na de levering.',
    }))) return
  const result: { article: Article | null } = { article: null }
  const { cost_price_cents, transport_cost_cents, sale_price_cents, business_price_cents, price_mode, price_factor, weight_grams } = current
  const ok = await saving.run(async () => {
    try {
      result.article = await updateArticle(current.id, { ...input, loaded: { cost_price_cents, transport_cost_cents, sale_price_cents, business_price_cents, price_mode, price_factor, weight_grams } })
    } catch (error) {
      // A receipt, a price list or a colleague changed a price meanwhile: show it, keep what was typed, and let the user save again.
      if (error instanceof ApiError && error.code === 'changed') await reloadFromBlock(current.id)
      throw error
    }
  })
  if (!ok) cardState.openAllToken += 1
  if (ok && result.article !== null) {
    const gone = result.article.archived && !current.archived ? ' Het artikel is op en staat nu in het archief.' : ''
    const back = !result.article.archived && current.archived ? ' Het artikel staat weer tussen de gewone artikelen.' : ''
    replaceArticle(result.article, `De gegevens zijn opgeslagen.${gone}${back}`)
  }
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
  // The answer is the group; the new sub-article is read by its own id. Taking the group for it made the draft archive and delete the group (TAK-0323).
  const { createdId } = await createSubItem(group.id, {
    values: Object.fromEntries(Object.entries(meta.values).map(([name, value]) => [name, value.trim()])),
    // Unchanged prefill: the server builds the name from the group and the values.
    name: input.name === group.name ? null : input.name,
    code: group.sub_group_id === null ? optional(meta.code) : null,
    diameter: optional(meta.diameter),
    thread: optional(meta.thread),
    cost_price_cents: input.cost_price_cents ?? null,
    sale_price_cents: input.sale_price_cents ?? null,
  })
  const created = await fetchArticle(createdId)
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
  // From here on only this save makes or removes the draft.
  clearTimeout(draftTimer)
  const result: { id: string | null } = { id: null }
  const ok = await saving.run(async () => {
    if (current.id !== '' && draftKey !== metaKey()) {
      // The code or a value changed after the draft was made: that draft has the old one.
      await deleteArticle(current.id)
      article.value = blankArticle(form.value.unit)
    }
    if (article.value?.id === '') {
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
  if (!mayDraft.value || !isNew.value || current === null || current.id !== '' || saving.busy.value || form.value.name.trim() === '') return
  const values = form.value
  const cost = inputToCents(values.cost)
  const transport = inputToCents(values.transport)
  const sale = inputToCents(values.sale)
  const business = inputToCents(values.business)
  const weight = inputToInt(values.weight)
  const displayDays = inputToWorkingDays(values.stockDisplayDays)
  // A half-typed price waits: Opslaan shows the message.
  const installMinutes = inputToCents(values.installMinutes)
  const unitContent = inputToQuantity(values.unitContent)
  if ([cost, transport, sale, business, weight, displayDays, installMinutes].includes(undefined) || unitContent === undefined) return
  const parts = compositionInput()
  if (parts === undefined) return
  const group = parentGroup.value
  // A sub-article needs a value for every option of its group before it can exist.
  if (group !== null && Object.values(newMeta.value.values).some((value) => value.trim() === '')) return
  const optional = (text: string): string | null => (text.trim() === '' ? null : text.trim())
  const input: ArticleInput = {
    name: values.name.trim(), unit: values.unit, ean: optional(values.ean), description: optional(values.description), notes: optional(values.notes),
    category_id: values.categoryId === '' ? null : values.categoryId, options: null, vat_rate: Number(values.vat), revenue_group: optional(values.revenueGroup),
    cost_price_cents: cost ?? null, transport_cost_cents: transport ?? null, sale_price_cents: sale ?? null, business_price_cents: business ?? null,
    price_mode: values.priceMode, price_factor: inputToFactor(values.priceFactor), weight_grams: weight ?? null, unit_content: unitContent,
    stock_managed: values.stockManaged, supplier_delivers: !isGroup.value && values.supplierDelivers, no_customer_discount: values.noCustomerDiscount,
    install_minutes_hundredths: installMinutes ?? null, stock_display: values.stockDisplay, stock_display_days: values.stockDisplay === 'nalevering' ? displayDays?.max ?? null : null,
    stock_display_days_min: values.stockDisplay === 'nalevering' ? displayDays?.min ?? null : null, specifications: [], ...parts,
  }
  const result: { article: Article | null } = { article: null }
  draftKey = metaKey()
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

/** What fixes the draft (kind, code, values of a sub-article) as one text, to see whether it changed since. */
const metaKey = (): string => JSON.stringify(newMeta.value)
let draftKey = ''

let draftTimer: ReturnType<typeof setTimeout> | undefined
// The draft starts a moment after the typing stops; any field re-arms it, so a half-typed price or a failed try does not leave the blocks hidden.
watch(form, () => {
  clearTimeout(draftTimer)
  if (isNew.value) draftTimer = setTimeout(syncDraft, 800)
}, { deep: true })

/** True while the draft is removed to be made again with a changed kind or code. */
const rebuilding = ref(false)
// Kind, diameter, thread, code and group are fixed once an article exists, so changing one removes the draft and the next
// idle moment makes a new one with the new choice. Without this the change would be dropped silently (code review).
watch(newMeta, () => {
  clearTimeout(draftTimer)
  // Wait until the typing stops: one rebuild per change, not one per key (TAK-0323).
  if (isNew.value) draftTimer = setTimeout(syncDraft, 800)
}, { deep: true })

/** Makes the draft, or makes it again when its kind, code or values changed since. Looks at the moment it runs: the draft may have come meanwhile. */
function syncDraft(): void {
  if (article.value?.id === '') void startDraft()
  else if (draftKey !== metaKey()) void rebuildDraft()
}

/** Removes the draft that no longer matches the choices and makes a new one. Never touches the main product of a new sub-article. */
async function rebuildDraft(): Promise<void> {
  const current = article.value
  if (!isNew.value || current === null || current.id === '' || current.id === parentGroup.value?.id) return
  if (saving.busy.value) {
    draftTimer = setTimeout(syncDraft, 800)
    return
  }
  rebuilding.value = true
  const removed = await acting.run(() => deleteArticle(current.id))
  rebuilding.value = false
  if (removed) {
    article.value = blankArticle(form.value.unit)
    draftTimer = setTimeout(() => void startDraft(), 800)
  }
}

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
  if (ok && result.article !== null) replaceFromBlock(result.article, result.article.archived ? 'Het artikel is gearchiveerd.' : 'Het artikel is teruggezet.')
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
    await router.push(backToList('articles'))
  }
}

/** What the server refuses about the parts, whichever line it is about. */
const compositionError = computed(() => Object.entries(saving.fieldErrors.value).find(([field]) => field === 'components' || field.startsWith('components.'))?.[1][0])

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
            v-if="can('artikelen.bewerken')"
            :busy="acting.busy.value"
            @click="toggleArchive"
          >
            {{ article.archived ? 'Terugzetten' : 'Archiveren' }}
          </UiButton>
          <UiButton
            v-if="can('artikelen.volledig')"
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
      <UiPill
        v-if="article.phase_out"
        tone="warning"
      >
        Uitlopend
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
        {{ mayDraft
          ? "Vul de naam in: daarna verschijnen ook leveranciers, verpakkingen, afbeelding en PDF's. Alles wordt bewaard met Opslaan."
          : "Sla het artikel eerst op: daarna verschijnen ook leveranciers, verpakkingen, afbeelding en PDF's." }}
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
      <UiEditArea v-if="stockLine" right="voorraad.bewerken">
        <ArticleStockHead
          :stock="stockLine"
          @booked="reloadFromBlock(article.id)"
        />
      </UiEditArea>


      <div class="detail-grid">
        <div class="detail-col">
          <UiEditArea right="artikelen.bewerken" note>
            <ArticleBasisCard
              v-model:form="form"
              v-model:new-meta="newMeta"
              :article="article"
              :is-new="isNew"
              :is-group="isGroup"
              :parent-group="parentGroup"
              :proposal="proposal"
              :rebuilding="rebuilding"
              :categories="catalogue.categories"
              :kind-options="kindOptions"
              :unit-choices="unitChoices"
              :category-options="categoryOptions"
              :vat-options="vatOptions"
              :price-errors="priceErrors"
              :field-error="saving.fieldError"
              :busy="saving.busy.value"
              @submit="saveForm"
              @category-created="onCategoryCreated"
              @code-changed="replaceFromBlock($event, 'De code is gewijzigd.')"
            />
          </UiEditArea>
          <UiEditArea v-if="hasId && !isGroup && article.stock_managed && can('voorraad.inzien')" right="voorraad.bewerken">
            <ArticleStockSettings
              :article-id="article.id"
            />
          </UiEditArea>
          <ArticlePendingCard
            v-else-if="pending && !isGroup && form.stockManaged && can('voorraad.inzien')"
            title="Voorraad en locatie"
            :message="pendingMessage"
          />
        </div>
        <div class="detail-col">
          <UiEditArea right="artikelen.prijzen">
            <ArticlePriceCard
              v-model:form="form"
              :article="article"
              :is-group="isGroup"
              :transport-hint="transportHint"
              :transport-status="transportStatus"
              :price-errors="priceErrors"
              :amounts="composition.amounts.value"
              :field-error="saving.fieldError"
              :busy="saving.busy.value"
              :acting-busy="acting.busy.value"
              @submit="saveForm"
              @decide="decideProposal"
            />
          </UiEditArea>
          <UiEditArea v-if="hasId && (article.specification_drafts?.length ?? 0) > 0" right="artikelen.bewerken">
            <ArticleSpecDrafts
              :article-id="article.id"
              :drafts="article.specification_drafts ?? []"
              @decided="article = { ...article, specifications: $event.specifications, specification_drafts: $event.drafts }"
            />
          </UiEditArea>
          <UiEditArea v-if="mediaCard && hasId" right="artikelen.bewerken">
            <component
              :is="mediaCard"
              :article-id="article.id"
              :specifications="article.specifications"
              @image="hasImage = $event"
            />
          </UiEditArea>
          <ArticlePendingCard
            v-else-if="pending"
            title="Afbeelding en PDF's"
            :message="pendingMessage"
          />
        </div>
      </div>
      <UiEditArea v-if="form.composed && !isGroup" right="artikelen.prijzen">
        <ArticleComposition
          v-model:form="form"
          :article-id="article.id"
          :amounts="composition.amounts.value"
          :amounts-error="composition.error.value"
          :error="priceErrors.composition ?? compositionError"
          :busy="saving.busy.value"
          @submit="saveForm"
        />
      </UiEditArea>
      <UiEditArea v-if="hasId && !isGroup" right="artikelen.bewerken">
        <ArticlePackagings
          :article="article"
          @saved="replaceFromBlock($event, 'De verpakkingen zijn opgeslagen.')"
        />
      </UiEditArea>
      <ArticlePendingCard
        v-else-if="pending && !isGroup"
        title="Verpakkingen"
        :message="pendingMessage"
      />
      <UiEditArea right="artikelen.bewerken">
        <ArticleShopTextCard
          v-model:form="form"
          :is-group="isGroup"
          :price-errors="priceErrors"
          :field-error="saving.fieldError"
          :busy="saving.busy.value"
          @submit="saveForm"
        />
      </UiEditArea>
      <UiEditArea v-if="hasId && article.group_id === null" right="artikelen.bewerken">
        <ArticleSpecifications
          :key="`${article.id}-${article.category_id ?? ''}`"
          ref="specifications"
          v-model:variants="seriesVariants"
          :article-id="article.id"
        />
      </UiEditArea>
      <ArticlePendingCard
        v-else-if="pending && !isSub"
        title="Specificaties"
        :message="pendingMessage"
      />
      <UiEditArea v-if="hasId" right="artikelen.bewerken">
        <ArticlePumpCurve
          :key="`${article.id}-${article.category_id ?? ''}`"
          :article-id="article.id"
        />
      </UiEditArea>
      <UiEditArea v-if="hasId" right="artikelen.bewerken">
        <ArticleShopTerms
          :article-id="article.id"
          :is-group="isGroup"
          :name="form.name"
          :description="form.description"
          :has-image="article.group_id === null ? hasImage : null"
          :brand-names="brandNames"
          @text="form.description = $event"
        />
      </UiEditArea>
      <ArticlePendingCard
        v-else-if="pending"
        title="Webshop"
        :message="pendingMessage"
      />
      <UiEditArea v-if="hasId" right="artikelen.bewerken">
        <ArticleDelivery
          :article-id="article.id"
          :inherits-from-group="article.group_id !== null"
        />
      </UiEditArea>
      <ArticlePendingCard
        v-else-if="pending"
        title="Levermethode en levertijd"
        :message="pendingMessage"
      />
      <UiEditArea v-if="hasId" right="artikelen.bewerken">
        <ArticleShippingClass
          :article-id="article.id"
        />
      </UiEditArea>
      <ArticlePendingCard
        v-else-if="pending"
        title="Verzending (webshop)"
        :message="pendingMessage"
      />
      <UiEditArea v-if="hasId" right="artikelen.bewerken">
        <ArticleShipping
          :article="article"
          @saved="onShippingSaved(article.id, $event)"
        />
      </UiEditArea>
      <ArticlePendingCard
        v-else-if="pending"
        title="Verzendgegevens"
        :message="pendingMessage"
      />
      <UiEditArea v-if="hasId && !isGroup" right="artikelen.bewerken+gegevens.inkoopprijzen">
        <ArticleSuppliers
          :article="article"
          :catalogue="catalogue"
          @saved="replaceFromBlock($event, 'De leveranciers zijn opgeslagen.')"
        />
      </UiEditArea>
      <ArticlePendingCard
        v-else-if="pending && !isGroup"
        title="Leveranciers"
        :message="pendingMessage"
      />
      <UiEditArea v-if="hasId && !isGroup && article.suppliers.length > 0 && can('inkoop.inzien+gegevens.inkoopprijzen')" right="inkoop.bewerken">
        <ArticlePriceHistory
          :article="article"
          @added="reloadFromBlock(article.id)"
        />
      </UiEditArea>
      <UiEditArea v-if="stockLine" right="voorraad.bewerken+gegevens.inkoopprijzen">
        <ArticleStockHistory
          :stock="stockLine"
          @saved="reloadFromBlock(article.id)"
        />
      </UiEditArea>
      <ArticlePendingCard
        v-else-if="pending && !isGroup"
        title="Inkoopprijs en voorraadlagen (FIFO)"
        :message="pendingMessage"
      />
      <UiEditArea v-if="hasId" right="artikelen.bewerken">
        <ArticleAliases
          :article="article"
          @saved="replaceFromBlock($event, 'De oude nummers zijn opgeslagen.')"
        />
      </UiEditArea>
      <ArticlePendingCard
        v-else-if="pending"
        title="Oude nummers"
        :message="pendingMessage"
      />
      <UiEditArea v-if="hasId && article.group_id === null && moduleOn('gerelateerde-artikelen')" right="artikelen.bewerken">
        <ArticleRelated
          :article-id="article.id"
        />
      </UiEditArea>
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
      <UiEditArea v-if="hasId && can('voorraad.inzien+gegevens.inkoopprijzen')" right="voorraad.bewerken">
        <FreightRuleCard
          subject="articles"
          :subject-id="article.id"
        />
      </UiEditArea>
      <ArticlePendingCard
        v-else-if="pending"
        title="Vracht"
        :message="pendingMessage"
      />
      <UiEditArea v-if="hasId && isGroup" right="artikelen.bewerken">
        <ArticleMissingVariants
          id="ontbrekende-varianten"
          :key="article.id"
          v-model="seriesVariants"
          :group-id="article.id"
          @added="onVariantAdded($event, article.id)"
        />
        <ArticleSubItems
          :group="article"
          @saved="replaceFromBlock($event, 'De subartikelen zijn bijgewerkt.')"
        />
      </UiEditArea>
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

@media (max-width: 900px) {
  .detail-grid {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
