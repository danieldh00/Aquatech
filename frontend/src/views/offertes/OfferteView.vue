<script setup lang="ts">
import { defineAsyncComponent, computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import {
  archiveQuote,
  copyQuote,
  createQuote,
  deleteQuote,
  deleteQuoteTemplate,
  downloadQuotePdf,
  draftOf,
  fetchMailDraft,
  fetchQuote,
  fetchQuoteMargin,
  fetchQuoteTemplates,
  makeDepositInvoice,
  makeInvoice,
  previewQuote,
  quoteDate,
  quoteMoment,
  revokeQuoteShare,
  saveQuoteTemplate,
  searchQuoteArticles,
  searchQuoteCustomers,
  SECTION_LABELS,
  SECTIONS,
  sendQuote,
  setQuoteStatus,
  shareQuote,
  statusTone,
  TEMPLATE_NAME_MAX,
  updateQuote,
  VAT_RATES,
  type ArticleHit,
  type CustomerHit,
  type Draft,
  type DraftLine,
  type Quote,
  type QuoteMargin,
  type QuotePreview,
  type QuoteTemplate,
  type QuoteSection,
  type QuoteStatus,
} from '@/api/quotes'
import { calculateClassShipping, type ClassQuote } from '@/api/shippingClasses'
import QuoteOrderCard from '@/components/quotes/QuoteOrderCard.vue'
import ClassShippingHint from '@/components/webshop/ClassShippingHint.vue'
import AddressLookupFields from '@/components/AddressLookupFields.vue'
/** The document chain loads on its own, so its chunk stays out of the main bundle's preload map. */
const DocumentChain = defineAsyncComponent(() => import('@/components/sales/DocumentChain.vue'))
import UiAlert from '@/components/ui/UiAlert.vue'
import UiButton from '@/components/ui/UiButton.vue'
import UiCard from '@/components/ui/UiCard.vue'
import { createCustomer } from '@/api/klanten'
import UiDialog from '@/components/ui/UiDialog.vue'
import UiField from '@/components/ui/UiField.vue'
import UiFormGrid from '@/components/ui/UiFormGrid.vue'
import UiInput from '@/components/ui/UiInput.vue'
import { quoteWorkbook } from './quote-excel'
import UiPageHeader from '@/components/ui/UiPageHeader.vue'
import UiPill from '@/components/ui/UiPill.vue'
import UiSelect from '@/components/ui/UiSelect.vue'
import UiTextarea from '@/components/ui/UiTextarea.vue'
import { useSubmit, useRecordLabel } from '@/composables/useSubmit'
import { can, moduleOn } from '@/session'
import { centsToInput, formatCents, inputToCents } from '@/utils/money'
import { inputToQuantity, quantityToInput } from '@/utils/quantity'
import { saveFile } from '@/utils/save-file'

import './quotes.css'

/**
 * One quote (ADR 0070). A form with customer, texts, lines per section, discount and deposit; the totals come from the
 * server (`/preview`, ADR 0016). After an acceptance (`locked`) everything is read-only.
 */

/** Wait after the last change before asking the server for the totals. */
const PREVIEW_DELAY_MS = 400
const AUTOSAVE_DELAY_MS = 1500

interface LineForm {
  id: number
  key: string
  article_id: string | null
  code: string
  description: string
  quantity: string
  price: string
  /** "10%" for a percentage or "2,50" for an amount per unit off the price; empty = no discount (Melding: TAK-0079). */
  discount: string
  unit: string
  vat_rate: string
  section: QuoteSection
  optional: boolean
  selected: boolean
  note: string
  note_checked: boolean
}

const route = useRoute()
const router = useRouter()

const quote = ref<Quote | null>(null)
/** The facts of a webshop request (project, wish date, contact, remark) from the note the request wrote, to show on top. */
const requestFacts = computed<string[]>(() => (quote.value?.internal_note ?? '').split('\n').filter((line) => /^(Projectnaam|Gewenste leverdatum|Contactpersoon project|Opmerking klant):/.test(line)))
useRecordLabel(() => quote.value?.number)
const loading = ref(true)
const loadError = ref<string | null>(null)
const preview = ref<QuotePreview | null>(null)
const notice = ref<string | null>(null)

const form = reactive({
  customer_id: null as string | null,
  name: '',
  contact: '',
  address: '',
  email: '',
  phone: '',
  vat_number: '',
  title: '',
  quote_date: '',
  valid_until: '',
  reference: '',
  delivery_same: true,
  delivery_address: '',
  intro: '',
  terms: '',
  internal_note: '',
  discount_type: 'pct',
  discount_value: '',
  discount_note: '',
  payment_days: '',
  language: 'nl',
  vat_reverse_charge: false,
  layout: 'specificatie',
  deposit_on: false,
  deposit_type: 'pct',
  deposit_value: '',
})
const lines = ref<LineForm[]>([])
let nextId = 1
const reverseChargeAllowed = ref(false)

const saving = useSubmit()
const acting = useSubmit()

const isNew = computed(() => route.params.id === 'nieuw')
const locked = computed(() => quote.value?.locked === true)
const title = computed(() => (isNew.value ? 'Nieuwe offerte' : `Offerte ${quote.value?.number ?? ''}`))

const vatOptions = VAT_RATES.map((rate) => ({ value: String(rate), label: `${String(rate)}%` }))
const kindOptions = [
  { value: 'vast', label: 'Vast' },
  { value: 'optie', label: 'Optie' },
  { value: 'aan', label: 'Optie (aan)' },
]
const sectionOptions = SECTIONS.map((section) => ({ value: section, label: SECTION_LABELS[section] }))
const languageOptions = [{ value: 'nl', label: 'Nederlands' }, { value: 'en', label: 'Engels' }]
const discountOptions = [{ value: 'pct', label: 'Percentage' }, { value: 'amount', label: 'Bedrag excl. btw' }]
const depositOptions = [{ value: 'pct', label: 'Percentage' }, { value: 'amount', label: 'Bedrag incl. btw' }]
const layoutOptions = [{ value: 'specificatie', label: 'Specificatie per regel' }, { value: 'totaal', label: 'Alleen totaal' }]

function blankLine(section: QuoteSection = 'materiaal'): LineForm {
  return {
    id: nextId++, key: '', article_id: null, code: '', description: '', quantity: '1', price: '', discount: '', unit: '', vat_rate: '21',
    section, optional: false, selected: true, note: '', note_checked: false,
  }
}

/** Fills the form from a quote of the server. */
function fill(source: Quote): void {
  resetClassShipping()
  const draft = draftOf(source)
  const customer = draft.customer ?? {}
  form.customer_id = draft.customer_id ?? null
  form.name = customer.name ?? ''
  form.contact = customer.contact ?? ''
  form.address = customer.address ?? ''
  form.email = customer.email ?? ''
  form.phone = customer.phone ?? ''
  form.vat_number = customer.vat_number ?? ''
  form.title = draft.title ?? ''
  form.quote_date = draft.quote_date ?? ''
  form.valid_until = draft.valid_until ?? ''
  form.reference = draft.reference ?? ''
  form.delivery_same = draft.delivery_same ?? true
  form.delivery_address = draft.delivery_address ?? ''
  form.intro = draft.intro ?? ''
  form.terms = draft.terms ?? ''
  form.internal_note = draft.internal_note ?? ''
  form.discount_type = draft.discount_type ?? 'pct'
  form.discount_value = form.discount_type === 'amount'
    ? (draft.discount_cents ? centsToInput(draft.discount_cents) : '')
    : (draft.discount_bp ? centsToInput(draft.discount_bp) : '')
  form.discount_note = draft.discount_note ?? ''
  form.payment_days = draft.payment_days === null || draft.payment_days === undefined ? '' : String(draft.payment_days)
  form.language = draft.language ?? 'nl'
  form.vat_reverse_charge = draft.vat_reverse_charge ?? false
  form.layout = draft.layout ?? 'specificatie'
  form.deposit_on = draft.deposit?.on ?? false
  form.deposit_type = draft.deposit?.type ?? 'pct'
  form.deposit_value = form.deposit_type === 'amount'
    ? (draft.deposit?.cents ? centsToInput(draft.deposit.cents) : '')
    : (draft.deposit?.bp ? centsToInput(draft.deposit.bp) : '')
  reverseChargeAllowed.value = form.vat_reverse_charge
  lines.value = draft.lines.map((line) => ({
    id: nextId++,
    key: line.key ?? '',
    article_id: line.article_id ?? null,
    code: line.code ?? '',
    description: line.description,
    quantity: quantityToInput(line.quantity),
    price: centsToInput(line.unit_price_cents),
    discount: discountToInput(line),
    unit: line.unit ?? '',
    vat_rate: String(line.vat_rate),
    section: line.section,
    optional: line.optional ?? false,
    selected: line.selected ?? true,
    note: line.note ?? '',
    note_checked: line.note_checked ?? false,
  }))
}

/** A line for a template: templates carry no line discount (the server refuses the fields). */
function templateLineOf(line: DraftLine): DraftLine {
  const copy = { ...line }
  delete copy.discount_type
  delete copy.discount_bp
  delete copy.discount_cents
  return copy
}

/** The discount of a line as typed: "10%" for a percentage, "2,50" for an amount, empty for none. */
function discountToInput(line: { discount_type?: 'pct' | 'amount'; discount_bp?: number; discount_cents?: number }): string {
  if (line.discount_type === 'amount') return line.discount_cents ? centsToInput(line.discount_cents) : ''
  return line.discount_bp ? `${centsToInput(line.discount_bp).replace(/,00$/, '').replace(/(,\d)0$/, '$1')}%` : ''
}

/** Reads "10%" (percentage) or "2,50" (amount per unit); undefined when the text is neither, null for empty. */
function parseDiscount(text: string): { discount_type: 'pct' | 'amount'; discount_bp: number; discount_cents: number } | null | undefined {
  const trimmed = text.trim()
  if (trimmed === '') return null
  const percent = trimmed.endsWith('%')
  const value = inputToCents(percent ? trimmed.slice(0, -1) : trimmed)
  if (value === null || value === undefined || value === 0) return value === 0 ? null : undefined
  if (percent) return value > 10000 ? undefined : { discount_type: 'pct', discount_bp: value, discount_cents: 0 }
  return { discount_type: 'amount', discount_bp: 0, discount_cents: value }
}

/** A message under the Korting field when the text cannot be read. */
function discountError(line: LineForm): string | undefined {
  return parseDiscount(line.discount) === undefined ? 'Typ een percentage (10%) of een bedrag per stuk (2,50).' : undefined
}

/** Reads a price typed with or without a minus sign. */
function priceCents(text: string): number {
  const trimmed = text.trim()
  const negative = trimmed.startsWith('-')
  const cents = inputToCents(negative ? trimmed.slice(1) : trimmed)
  if (typeof cents !== 'number') return 0
  return negative ? -cents : cents
}

/** Lines that have a description: only these go to the server. */
const filledLines = computed(() => lines.value.filter((line) => line.description.trim() !== ''))

/** The form as a draft for the API; prices, discount and deposit as whole cents or basis points. */
function draft(): Draft {
  const discount = Math.max(0, priceCents(form.discount_value))
  const deposit = Math.max(0, priceCents(form.deposit_value))
  const days = Number.parseInt(form.payment_days, 10)
  return {
    customer_id: form.customer_id,
    title: form.title || null,
    quote_date: form.quote_date || null,
    valid_until: form.valid_until || null,
    reference: form.reference || null,
    customer: {
      name: form.name, contact: form.contact || null, address: form.address || null, email: form.email || null,
      phone: form.phone || null, vat_number: form.vat_number || null,
    },
    delivery_same: form.delivery_same,
    delivery_address: form.delivery_same ? null : form.delivery_address || null,
    intro: form.intro || null,
    terms: form.terms || null,
    internal_note: form.internal_note || null,
    discount_type: form.discount_type === 'amount' ? 'amount' : 'pct',
    discount_bp: form.discount_type === 'amount' ? 0 : discount,
    discount_cents: form.discount_type === 'amount' ? discount : 0,
    discount_note: form.discount_note || null,
    payment_days: Number.isInteger(days) ? days : null,
    language: form.language === 'en' ? 'en' : 'nl',
    vat_reverse_charge: form.vat_reverse_charge,
    layout: form.layout === 'totaal' ? 'totaal' : 'specificatie',
    deposit: {
      on: form.deposit_on,
      type: form.deposit_type === 'amount' ? 'amount' : 'pct',
      bp: form.deposit_type === 'amount' ? 0 : deposit,
      cents: form.deposit_type === 'amount' ? deposit : 0,
    },
    lines: filledLines.value.map((line) => ({
      ...(line.key === '' ? {} : { key: line.key }),
      article_id: line.article_id,
      code: line.code || null,
      description: line.description,
      quantity: inputToQuantity(line.quantity) ?? '0',
      unit: line.unit || null,
      unit_price_cents: priceCents(line.price),
      ...(parseDiscount(line.discount) ?? { discount_type: 'pct' as const, discount_bp: 0, discount_cents: 0 }),
      vat_rate: Number(line.vat_rate),
      section: line.section,
      optional: line.optional,
      selected: line.selected,
      note: line.note || null,
      note_checked: line.note_checked,
    })),
  }
}

let autosaveTimer: ReturnType<typeof setTimeout> | undefined

async function load(id: string): Promise<void> {
  // A pending autosave belongs to the quote we are leaving: send it now, so nothing typed in the last moment is lost.
  clearTimeout(autosaveTimer)
  const leaving = quote.value
  if (leaving !== null && leaving.id !== id && hasUnsavedChanges() && !hasDiscountError()) void updateQuote(leaving.id, draft()).catch(() => undefined)
  notice.value = null
  if (id === 'nieuw') {
    // Like the old app: "Nieuwe offerte" creates the quote at once (the server fills dates, intro and terms from the
    // settings) and opens it; everything after that saves itself.
    quote.value = null
    loading.value = true
    try {
      const made = await createQuote({ lines: [] })
      if (route.params.id !== 'nieuw') return
      await router.replace({ name: 'quote', params: { id: made.id } })
    } catch (error) {
      loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
      loading.value = false
    }
    return
  }
  loading.value = true
  try {
    quote.value = await fetchQuote(id)
    fill(quote.value)
    savedDraft = JSON.stringify(draft())
    loadError.value = null
  } catch (error) {
    quote.value = null
    loadError.value = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
  } finally {
    loading.value = false
  }
}

watch(
  () => route.params.id,
  (id) => {
    if (typeof id === 'string') void load(id)
  },
  { immediate: true },
)

// Margin (ADR 0112): internal, calculated by the server in cents; only with right and module Nacalculatie.
const margin = ref<QuoteMargin | null>(null)
const marginOn = computed(() => can('nacalculatie') && moduleOn('nacalculatie'))

/** Margin of a filled line as text: "marge 38%", or "geen kostprijs" when the cost is unknown. */
function marginText(line: LineForm): string | null {
  if (!marginOn.value || margin.value === null) return null
  const index = filledLines.value.indexOf(line)
  const entry = index < 0 ? undefined : margin.value.lines[index]
  if (entry === undefined || !entry.counted) return null
  if (entry.margin === null) return 'geen kostprijs'
  return entry.margin.margin_bp === null ? `marge ${formatCents(entry.margin.margin_cents)}` : `marge ${formatBp(entry.margin.margin_bp)}`
}

function marginLow(line: LineForm): boolean {
  const index = filledLines.value.indexOf(line)
  return margin.value?.lines[index]?.margin?.low === true
}

/** Basis points as a percentage with one decimal. */
function formatBp(bp: number): string {
  return `${(bp / 100).toLocaleString('nl-NL', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}%`
}

// Templates (ADR 0112): choose = right `offertes`; save and remove = right `beheer`.
const templates = ref<QuoteTemplate[]>([])
const templateId = ref('')
const templateName = ref('')
const templateSaveOpen = ref(false)
const templatesOn = computed(() => moduleOn('offertesjablonen'))
const templateOptions = computed(() => [{ value: '', label: 'Kies een sjabloon' }, ...templates.value.map((template) => ({ value: template.id, label: template.name }))])
const canManageTemplates = computed(() => can('beheer'))
const templating = useSubmit()

if (templatesOn.value) {
  fetchQuoteTemplates()
    .then((list) => {
      templates.value = list
    })
    .catch(() => {
      templates.value = []
    })
}

/** Adds the lines of the chosen template and fills the texts that are still empty (typed texts stay). */
function applyTemplate(): void {
  const template = templates.value.find((candidate) => candidate.id === templateId.value)
  if (template === undefined) return
  if (form.intro === '') form.intro = template.intro
  if (form.terms === '') form.terms = template.terms
  const added = template.lines.map((templateLine) => {
    const line = blankLine(templateLine.section)
    line.code = templateLine.code ?? ''
    line.description = templateLine.description
    line.quantity = quantityToInput(templateLine.quantity)
    line.unit = templateLine.unit ?? ''
    line.price = centsToInput(templateLine.unit_price_cents)
    line.vat_rate = String(templateLine.vat_rate)
    line.optional = templateLine.optional
    return line
  })
  const empty = lines.value.length === 1 && lines.value[0]?.description === '' && lines.value[0].price === ''
  lines.value = empty ? added : [...lines.value, ...added]
  notice.value = `Sjabloon "${template.name}" is toegevoegd.`
}

async function saveAsTemplate(): Promise<void> {
  const current = draft()
  const ok = await templating.run(async () => {
    templates.value = await saveQuoteTemplate({ name: templateName.value.trim(), intro: current.intro ?? '', terms: current.terms ?? '', lines: current.lines.map(templateLineOf) })
  })
  if (ok) {
    templateSaveOpen.value = false
    notice.value = `Sjabloon "${templateName.value.trim()}" is bewaard.`
    templateName.value = ''
  }
}

async function removeTemplate(): Promise<void> {
  const id = templateId.value
  if (id === '') return
  const ok = await templating.run(async () => {
    templates.value = await deleteQuoteTemplate(id)
  })
  if (ok) templateId.value = ''
}

// Totals: asked from the server a moment after the last change, newest answer wins.
let previewTimer: ReturnType<typeof setTimeout> | undefined
let previewNumber = 0

function schedulePreview(): void {
  if (locked.value) return
  clearTimeout(previewTimer)
  previewTimer = setTimeout(() => {
    const current = ++previewNumber
    previewQuote(draft())
      .then((result) => {
        if (current === previewNumber) preview.value = result
      })
      .catch(() => {
        if (current === previewNumber) preview.value = null
      })
    if (marginOn.value) {
      fetchQuoteMargin(draft())
        .then((result) => {
          if (current === previewNumber) margin.value = result
        })
        .catch(() => {
          if (current === previewNumber) margin.value = null
        })
    }
  }, PREVIEW_DELAY_MS)
}

watch([form, lines], schedulePreview, { deep: true })

// Autosave like the old app: an existing, unlocked quote is saved a moment after the last change.
/** The draft as last loaded or saved; a different draft means unsaved changes. */
let savedDraft = ''
const saveState = ref('')

function hasUnsavedChanges(): boolean {
  return quote.value !== null && !locked.value && savedDraft !== '' && JSON.stringify(draft()) !== savedDraft
}

function scheduleAutosave(): void {
  clearTimeout(autosaveTimer)
  if (!hasUnsavedChanges()) return
  saveState.value = ''
  autosaveTimer = setTimeout(() => void autosave(), AUTOSAVE_DELAY_MS)
}

/** True when a Korting field cannot be read; saving then would drop the discount and keep the full price. */
function hasDiscountError(): boolean {
  return lines.value.some((line) => discountError(line) !== undefined)
}

async function autosave(): Promise<void> {
  const current = quote.value
  if (current === null || !hasUnsavedChanges()) return
  // The red hint at the line says what is wrong; the previous saved version stays until it is fixed.
  if (hasDiscountError()) return
  if (saving.busy.value) {
    scheduleAutosave()
    return
  }
  const sent = JSON.stringify(draft())
  const holder: { saved: Quote | null } = { saved: null }
  const ok = await saving.run(async () => {
    holder.saved = await updateQuote(current.id, draft())
  })
  if (!ok || holder.saved === null) return
  // The route changed while the save was in flight: the form now shows another quote, so take nothing over.
  if (current.id !== String(route.params.id)) return
  // The form keeps what the user typed meanwhile; only the server's version and totals are taken over.
  quote.value = holder.saved
  savedDraft = sent
  saveState.value = 'Opgeslagen'
  scheduleAutosave()
}

watch([form, lines], scheduleAutosave, { deep: true })

let customerTimer: ReturnType<typeof setTimeout> | undefined
let articleTimer: ReturnType<typeof setTimeout> | undefined
onBeforeUnmount(() => {
  clearTimeout(autosaveTimer)
  const current = quote.value
  // Changes still waiting for the autosave are sent before the screen goes away.
  if (current !== null && hasUnsavedChanges() && !hasDiscountError()) void updateQuote(current.id, draft()).catch(() => undefined)
  clearTimeout(previewTimer)
  clearTimeout(customerTimer)
  clearTimeout(articleTimer)
})

const totals = computed(() => (locked.value ? quote.value : (preview.value ?? quote.value)))

/** The total of a section as the server calculated it (0 for an empty section). */
function sectionAmount(section: string): number {
  return totals.value?.sections.find((row) => row.section === section)?.amount_cents ?? 0
}

/** The amount of a line as the server calculated it (preview, or the saved quote). */
function amountOf(line: LineForm): number | null {
  const index = filledLines.value.indexOf(line)
  if (index < 0) return null
  if (!locked.value && preview.value !== null) return preview.value.lines[index]?.amount_cents ?? null
  return quote.value?.lines.find((saved) => saved.key === line.key)?.amount_cents ?? null
}

// Shipping classes (Melding: TAK-0080): the class cost of the article lines becomes the line "Verzendkosten" in
// Overig. It follows the lines while nobody typed another price; a typed price stays and is marked "aangepast", and
// "Opnieuw berekenen" puts the calculated amount back. A quote that is opened is not changed until its lines change.
const SHIPPING_CODE = 'VERZENDKOSTEN'
const classQuote = ref<ClassQuote | null>(null)
const classError = ref<string | null>(null)
const classBusy = ref(false)
let lastClassCents: number | null = null
let classSeen = false
let classRequest = 0

/** Forgets the class state of the quote that was open. */
function resetClassShipping(): void {
  classRequest++
  classQuote.value = null
  classError.value = null
  lastClassCents = null
  classSeen = false
}

const shippingLine = computed(() => lines.value.find((line) => line.code === SHIPPING_CODE))

/** The price of the shipping line in cents, or null without a line. */
const shippingLineCents = computed(() => (shippingLine.value === undefined ? null : priceCents(shippingLine.value.price)))

/** What the class cost depends on, or null when there is nothing to calculate yet. */
const classInput = computed(() => {
  if (locked.value || preview.value === null) return null
  const articleLines = filledLines.value
    .filter((line) => line.code !== SHIPPING_CODE && line.code.trim() !== '' && line.section !== 'arbeid' && (!line.optional || line.selected))
    .map((line) => ({ code: line.code.trim(), qty: Math.max(1, Math.ceil(Number(inputToQuantity(line.quantity) ?? '0'))) }))
  const shippingIndex = shippingLine.value === undefined ? -1 : filledLines.value.indexOf(shippingLine.value)
  const shippingAmount = shippingIndex < 0 ? 0 : (preview.value.lines[shippingIndex]?.amount_cents ?? 0)
  return {
    customer_id: form.customer_id,
    lines: articleLines,
    subtotal_excl_cents: preview.value.excl_cents - shippingAmount,
    // The server reads country and postcode from the address as the conversion to an order does (abroad = no class).
    address: form.delivery_same ? form.address : form.delivery_address,
  }
})

/** Puts the calculated class cost on the shipping line: adds the line, updates it, or removes it when there is no delivery. */
function applyClassCost(): void {
  const quote = classQuote.value
  if (quote === null) return
  if (!quote.active || !quote.delivery_possible) {
    if (shippingLine.value !== undefined) removeLine(shippingLine.value.id)
    lastClassCents = null
    return
  }
  lastClassCents = quote.total_excl_cents
  const description = quote.island_surcharge_cents > 0 ? 'Verzendkosten incl. toeslag Waddeneilanden' : 'Verzendkosten'
  const line = shippingLine.value ?? blankLine('overig')
  Object.assign(line, { code: SHIPPING_CODE, article_id: null, description, quantity: '1', price: centsToInput(quote.total_excl_cents), discount: '', unit: '', vat_rate: '21', optional: false, selected: true })
  if (shippingLine.value === undefined) lines.value = [...lines.value, line]
}

watch(() => JSON.stringify(classInput.value), () => {
  const wanted = classInput.value
  if (wanted === null) return
  const mine = ++classRequest
  classBusy.value = true
  calculateClassShipping('quote', wanted).then((quote) => {
    if (mine !== classRequest) return
    classQuote.value = quote
    classError.value = null
    const current = shippingLineCents.value
    if (!classSeen) {
      // The quote as it was opened: only remember whether its shipping line is the calculated one.
      classSeen = true
      if (current !== null && quote.active && current === quote.total_excl_cents) lastClassCents = current
      return
    }
    if (current === null || current === lastClassCents) applyClassCost()
  }, (error: unknown) => {
    if (mine !== classRequest) return
    classError.value = error instanceof ApiError ? error.userMessage : 'Verzendkosten berekenen lukt nu niet.'
  }).finally(() => {
    if (mine === classRequest) classBusy.value = false
  })
})

// Customer search
const customerSearch = ref('')
const customerResults = ref<CustomerHit[]>([])

watch(customerSearch, (text) => {
  clearTimeout(customerTimer)
  if (text.trim().length < 2) {
    customerResults.value = []
    return
  }
  customerTimer = setTimeout(() => {
    searchQuoteCustomers(text.trim())
      .then((hits) => {
        customerResults.value = hits
      })
      .catch(() => {
        customerResults.value = []
      })
  }, 300)
})

function pickCustomer(hit: CustomerHit): void {
  customerSearch.value = ''
  customerResults.value = []
  form.customer_id = hit.id
  form.name = hit.company_name ?? hit.name
  form.contact = hit.contact ?? ''
  form.address = hit.address ?? ''
  form.email = hit.email ?? ''
  form.phone = hit.phone ?? ''
  form.vat_number = hit.vat_number ?? ''
  form.payment_days = hit.payment_days === null ? '' : String(hit.payment_days)
  form.language = hit.language === 'en' ? 'en' : 'nl'
  reverseChargeAllowed.value = hit.vat_valid
  if (!hit.vat_valid) form.vat_reverse_charge = false
}

// New customer from the quote, like the old app: made in the customer list and picked at once.
const newCustomerOpen = ref(false)
const creatingCustomer = useSubmit()
const newCustomer = reactive({ name: '', email: '', phone: '', address: '' })
const canCreateCustomer = computed(() => can('klanten'))

function openNewCustomer(): void {
  Object.assign(newCustomer, { name: '', email: '', phone: '', address: '' })
  creatingCustomer.error.value = null
  newCustomerOpen.value = true
}

async function saveNewCustomer(): Promise<void> {
  const holder: { made: Awaited<ReturnType<typeof createCustomer>> | null } = { made: null }
  const ok = await creatingCustomer.run(async () => {
    holder.made = await createCustomer({
      name: newCustomer.name.trim(),
      email: newCustomer.email.trim() === '' ? null : newCustomer.email.trim(),
      phone: newCustomer.phone.trim() === '' ? null : newCustomer.phone.trim(),
      address: newCustomer.address.trim() === '' ? null : newCustomer.address.trim(),
      customer_group: 'particulier',
      company_name: null,
      kvk_number: null,
      vat_number: null,
      payment_days: null,
      document_language: 'nl',
    })
  })
  const made = holder.made
  if (!ok || made === null) return
  newCustomerOpen.value = false
  form.customer_id = made.id
  form.name = made.name
  form.address = made.address ?? ''
  form.email = made.email ?? ''
  form.phone = made.phone ?? ''
  reverseChargeAllowed.value = false
}

function clearCustomer(): void {
  form.customer_id = null
  reverseChargeAllowed.value = false
  form.vat_reverse_charge = false
}

// Article search: a hit becomes a line in the chosen section.
const articleSearch = ref('')
const articleSection = ref<QuoteSection>('materiaal')
const articleResults = ref<ArticleHit[]>([])

watch(articleSearch, (text) => {
  clearTimeout(articleTimer)
  if (text.trim().length < 2) {
    articleResults.value = []
    return
  }
  articleTimer = setTimeout(() => {
    searchQuoteArticles(text.trim(), form.customer_id)
      .then((hits) => {
        articleResults.value = hits
      })
      .catch(() => {
        articleResults.value = []
      })
  }, 300)
})

function pickArticle(hit: ArticleHit): void {
  const line = blankLine(articleSection.value)
  line.article_id = hit.id
  line.code = hit.code ?? ''
  line.description = hit.name
  line.unit = hit.unit ?? ''
  line.price = centsToInput(hit.unit_price_cents)
  line.vat_rate = String(hit.vat_rate)
  const empty = lines.value.length === 1 && lines.value[0]?.description === '' && lines.value[0].price === ''
  lines.value = empty ? [line] : [...lines.value, line]
  articleSearch.value = ''
  articleResults.value = []
}

function addLine(section: QuoteSection): void {
  lines.value.push(blankLine(section))
}

/** The kind of a line as the old app shows it: fixed, an option the customer ticks, or an option that starts ticked. */
function kindOf(line: LineForm): string {
  if (!line.optional) return 'vast'
  return line.selected ? 'aan' : 'optie'
}

function setKind(line: LineForm, kind: string): void {
  line.optional = kind !== 'vast'
  line.selected = kind !== 'optie'
}

function removeLine(id: number): void {
  lines.value = lines.value.filter((line) => line.id !== id)
}

function linesOf(section: QuoteSection): LineForm[] {
  return lines.value.filter((line) => line.section === section)
}

function lineError(line: LineForm, field: string): string | undefined {
  const index = filledLines.value.indexOf(line)
  return index < 0 ? undefined : saving.fieldError(`lines.${String(index)}.${field}`)
}

/** Runs a server action that returns the changed quote and shows it. */
async function change(action: (current: Quote) => Promise<Quote>, message: string): Promise<boolean> {
  const current = quote.value
  if (current === null) return false
  const holder: { next: Quote | null } = { next: null }
  const ok = await acting.run(async () => {
    holder.next = await action(current)
  })
  if (ok && holder.next !== null) {
    quote.value = holder.next
    fill(holder.next)
    savedDraft = JSON.stringify(draft())
    notice.value = message
  }
  return ok
}

async function pdf(): Promise<void> {
  const current = quote.value
  if (current === null) return
  await acting.run(async () => {
    const file = await downloadQuotePdf(current.id)
    saveFile(file.blob, file.filename)
  })
}

async function makeLink(): Promise<void> {
  await change((current) => shareQuote(current.id), 'De link is gemaakt.')
}

async function revokeLink(): Promise<void> {
  await change((current) => revokeQuoteShare(current.id), 'De link is ingetrokken.')
}

async function copyLink(): Promise<void> {
  const url = quote.value?.share.url
  if (!url) return
  await navigator.clipboard.writeText(url)
  notice.value = 'Link gekopieerd.'
}

async function copy(): Promise<void> {
  const current = quote.value
  if (current === null) return
  const holder: { made: Quote | null } = { made: null }
  const ok = await acting.run(async () => {
    holder.made = await copyQuote(current.id)
  })
  if (ok && holder.made !== null) await router.push({ name: 'quote', params: { id: holder.made.id } })
}

/** Excel of the quote as the server calculated it. */
async function excel(): Promise<void> {
  const current = quote.value
  if (current === null) return
  await acting.run(async () => {
    const file = await quoteWorkbook(current)
    saveFile(file.blob, file.filename)
  })
}

/** A status chosen in the header select opens the confirmation; the select falls back to the real status until it is saved. */
function chooseStatus(select: HTMLSelectElement): void {
  const target = select.value as QuoteStatus
  select.value = quote.value?.status ?? target
  if (target !== quote.value?.status) askStatus(target)
}

async function archive(archived: boolean): Promise<void> {
  await change((current) => archiveQuote(current.id, archived), archived ? 'De offerte is gearchiveerd.' : 'De offerte staat niet meer in het archief.')
}

// Status
/** Names in the status select, as the old app lists them. */
const STATUS_NAMES: Record<QuoteStatus, string> = { concept: 'Concept', verzonden: 'Verzonden', akkoord: 'Akkoord', afgewezen: 'Afgewezen' }
const statusTarget = ref<QuoteStatus | null>(null)
const statusOpen = ref(false)
const statusReason = ref('')

const STATUS_ACTIONS: Record<QuoteStatus, { label: string; from: QuoteStatus[] }> = {
  concept: { label: 'Terug naar concept', from: ['verzonden', 'afgewezen'] },
  verzonden: { label: 'Markeer als verzonden', from: ['concept'] },
  akkoord: { label: 'Akkoord', from: ['concept', 'verzonden'] },
  afgewezen: { label: 'Afgewezen', from: ['concept', 'verzonden'] },
}
const statusActions = computed(() => {
  const current = quote.value?.status
  if (current === undefined) return []
  return (['akkoord', 'afgewezen', 'verzonden', 'concept'] as const)
    .filter((target) => STATUS_ACTIONS[target].from.includes(current))
    .map((target) => ({ target, label: STATUS_ACTIONS[target].label }))
})

function askStatus(target: QuoteStatus): void {
  statusTarget.value = target
  statusReason.value = ''
  statusOpen.value = true
}

async function confirmStatus(): Promise<void> {
  const target = statusTarget.value
  if (target === null) return
  const ok = await change((current) => setQuoteStatus(current.id, target, statusReason.value || undefined), 'De status is gewijzigd.')
  if (ok) statusOpen.value = false
}

// Delete (an accepted quote asks for its number)
const deleteOpen = ref(false)
const deleteConfirm = ref('')

async function remove(): Promise<void> {
  const current = quote.value
  if (current === null) return
  const ok = await acting.run(() => deleteQuote(current.id, current.status === 'akkoord' ? deleteConfirm.value : undefined))
  if (ok) {
    deleteOpen.value = false
    await router.push({ name: 'quotes' })
  }
}

// Invoices
const canInvoice = computed(() => can('facturen'))

async function invoice(deposit: boolean): Promise<void> {
  const current = quote.value
  if (current === null) return
  const holder: { id: string | null } = { id: null }
  const ok = await acting.run(async () => {
    holder.id = (deposit ? await makeDepositInvoice(current.id) : await makeInvoice(current.id)).invoice_id
  })
  if (ok && holder.id !== null) await router.push({ name: 'invoice', params: { id: holder.id } })
}

// Mail
const mailOpen = ref(false)
const mail = reactive({ to: '', subject: '', text: '' })

async function openMail(): Promise<void> {
  const current = quote.value
  if (current === null) return
  const ok = await acting.run(async () => {
    const prefill = await fetchMailDraft(current.id)
    mail.to = prefill.to ?? ''
    mail.subject = prefill.subject
    mail.text = prefill.text
  })
  if (ok) mailOpen.value = true
}

async function send(): Promise<void> {
  const target = mail.to
  const ok = await change((current) => sendQuote(current.id, { to: mail.to, subject: mail.subject, text: mail.text }), `Offerte wordt verstuurd naar ${target}.`)
  if (ok) mailOpen.value = false
}
</script>

<template>
  <UiPageHeader :title="title">
    <template #actions>
      <label
        v-if="quote"
        class="qt-status-select"
      >
        Status
        <select
          :value="quote.status"
          :disabled="acting.busy.value || statusActions.length === 0"
          @change="chooseStatus(($event.target as HTMLSelectElement))"
        >
          <option :value="quote.status">{{ quote.status === 'verzonden' && quote.expired ? 'Verlopen' : quote.status_label }}</option>
          <option
            v-for="action in statusActions"
            :key="action.target"
            :value="action.target"
          >{{ STATUS_NAMES[action.target] }}</option>
        </select>
      </label>
      <span
        v-if="saveState"
        class="qt-saved"
        role="status"
      >{{ saveState }}</span>
      <UiButton
        v-if="quote"
        :busy="acting.busy.value"
        @click="pdf"
      >
        PDF / afdrukken
      </UiButton>
      <UiButton
        v-if="quote"
        :busy="acting.busy.value"
        @click="excel"
      >
        Excel
      </UiButton>
      <details
        v-if="quote"
        class="qt-menu"
      >
        <summary
          aria-label="Meer acties"
        >
          ⋯
        </summary>
        <div class="qt-menu__list">
          <button
            type="button"
            @click="openMail"
          >
            Versturen per e-mail
          </button>
          <button
            type="button"
            @click="copy"
          >
            Kopie maken
          </button>
          <button
            type="button"
            @click="archive(quote.archived_at === null)"
          >
            {{ quote.archived_at === null ? 'Archiveren' : 'Uit archief halen' }}
          </button>
          <button
            type="button"
            class="qt-menu__danger"
            @click="deleteOpen = true"
          >
            Verwijderen
          </button>
        </div>
      </details>
    </template>
  </UiPageHeader>

  <DocumentChain
    v-if="quote && !isNew"
    :id="quote.id"
    kind="quote"
  />

  <div class="qt-stack">
    <UiAlert
      v-if="loadError"
      tone="error"
    >
      De offerte kon niet worden geladen: {{ loadError }}
    </UiAlert>
    <UiAlert
      v-if="saving.error.value"
      tone="error"
    >
      {{ saving.error.value }}
    </UiAlert>
    <UiAlert
      v-if="acting.error.value"
      tone="error"
    >
      {{ acting.error.value }}
    </UiAlert>
    <UiAlert
      v-if="notice"
      tone="success"
    >
      {{ notice }}
    </UiAlert>
    <UiAlert
      v-if="locked"
      tone="info"
    >
      Deze offerte is akkoord en ligt vast. Je kunt hem niet meer wijzigen.
    </UiAlert>

    <UiAlert
      v-if="quote?.source === 'webshop' && quote.status === 'concept'"
      tone="info"
    >
      <strong>Webshop-aanvraag, te beoordelen.</strong>
      Controleer de prijzen en de marge, zet “Geldig t/m” en verstuur de offerte, of wijs hem af met een reden.
      <span
        v-for="(line, index) in requestFacts"
        :key="index"
        class="qt-sub"
      ><br>{{ line }}</span>
    </UiAlert>

    <p
      v-if="loading"
      class="qt-sub"
    >
      Offerte laden…
    </p>

    <template v-else-if="!loadError">
      <UiCard
        v-if="quote"
        title="Digitale offerte"
      >
        <p class="qt-sub">
          Maak een link waarmee de klant de offerte online bekijkt, eventuele opties kiest en digitaal akkoord geeft met naam, handtekening en akkoord op de voorwaarden.
        </p>
        <div class="qt-actions">
          <UiButton
            variant="primary"
            :busy="acting.busy.value"
            @click="openMail"
          >
            Versturen per e-mail
          </UiButton>
          <UiButton
            v-if="!(quote.share.active && quote.share.url)"
            :busy="acting.busy.value"
            @click="makeLink"
          >
            Link maken
          </UiButton>
        </div>
        <template v-if="quote.share.active && quote.share.url">
          <div class="qt-link">
            <code>{{ quote.share.url }}</code>
            <UiButton @click="copyLink">
              Kopiëren
            </UiButton>
            <UiButton
              variant="danger"
              :busy="acting.busy.value"
              @click="revokeLink"
            >
              Link intrekken
            </UiButton>
          </div>
          <p class="qt-sub">
            Bekeken: {{ quote.share.view_count }}×
            <template v-if="quote.share.last_viewed_at">
              · laatst {{ quoteMoment(quote.share.last_viewed_at) }}
            </template>
          </p>
        </template>
      </UiCard>

      <UiCard
        v-if="quote && (quote.archived_at || quote.sent_to || quote.send_error)"
        title="Status"
      >
        <p>
          <UiPill :tone="statusTone(quote)">
            {{ quote.status === 'verzonden' && quote.expired ? 'Verlopen' : quote.status_label }}
          </UiPill>
          <span
            v-if="quote.archived_at"
            class="qt-sub"
          >Gearchiveerd op {{ quoteDate(quote.archived_at) }}</span>
        </p>
        <p
          v-if="quote.sent_to"
          class="qt-sub"
        >
          Verstuurd naar {{ quote.sent_to }}
        </p>
        <UiAlert
          v-if="quote.send_error"
          tone="error"
        >
          Versturen mislukt: {{ quote.send_error }}
        </UiAlert>
      </UiCard>

      <fieldset
        class="qt-fieldset"
        :disabled="locked"
      >
        <div class="qt-two">
        <UiCard title="Klant">
          <div class="qt-stack">
            <UiField
              v-slot="{ id, describedBy }"
              label="Klant zoeken"
              hint="Kies een klant om naam, adres, betaaltermijn en taal over te nemen."
            >
              <UiInput
                :id="id"
                v-model="customerSearch"
                type="search"
                :described-by="describedBy"
                placeholder="Naam, e-mail of plaats"
                autocomplete="off"
              />
            </UiField>
            <ul
              v-if="customerResults.length > 0"
              class="qt-results"
            >
              <li
                v-for="hit in customerResults"
                :key="hit.id"
              >
                <UiButton
                  variant="ghost"
                  @click="pickCustomer(hit)"
                >
                  {{ hit.company_name ?? hit.name }}{{ hit.email ? ` · ${hit.email}` : '' }}
                </UiButton>
              </li>
            </ul>
            <div v-if="canCreateCustomer && !form.customer_id">
              <UiButton
                variant="ghost"
                @click="openNewCustomer"
              >
                + Nieuwe klant
              </UiButton>
            </div>
            <p
              v-if="form.customer_id"
              class="qt-sub"
            >
              Gekoppeld aan een klant.
              <UiButton
                variant="ghost"
                @click="clearCustomer"
              >
                Ontkoppelen
              </UiButton>
            </p>
          </div>
          <UiFormGrid :columns="2">
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Naam op de offerte"
              required
              :error="saving.fieldError('customer.name')"
            >
              <UiInput
                :id="id"
                v-model="form.name"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Ter attentie van"
            >
              <UiInput
                :id="id"
                v-model="form.contact"
                :described-by="describedBy"
              />
            </UiField>
            <AddressLookupFields
              v-model="form.address"
              label="Adres"
              :allow-manual="reverseChargeAllowed"
            />
            <div class="qt-stack">
              <UiField
                v-slot="{ id, describedBy, invalid }"
                label="E-mail"
                :error="saving.fieldError('customer.email')"
              >
                <UiInput
                  :id="id"
                  v-model="form.email"
                  type="email"
                  :described-by="describedBy"
                  :invalid="invalid"
                />
              </UiField>
              <UiField
                v-slot="{ id, describedBy }"
                label="Telefoon"
              >
                <UiInput
                  :id="id"
                  v-model="form.phone"
                  type="tel"
                  :described-by="describedBy"
                />
              </UiField>
            </div>
          </UiFormGrid>
          <label class="qt-check">
            <input
              v-model="form.delivery_same"
              type="checkbox"
            >
            Afleveradres is gelijk aan het adres van de klant
          </label>
          <AddressLookupFields
            v-if="!form.delivery_same"
            v-model="form.delivery_address"
            label="Afleveradres"
            :allow-manual="reverseChargeAllowed"
            :error="saving.fieldError('delivery_address')"
          />
        </UiCard>

        <UiCard title="Gegevens">
          <UiFormGrid :columns="2">
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Titel"
              :error="saving.fieldError('title')"
            >
              <UiInput
                :id="id"
                v-model="form.title"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Datum"
              :error="saving.fieldError('quote_date')"
            >
              <UiInput
                :id="id"
                v-model="form.quote_date"
                type="date"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Geldig tot"
              :error="saving.fieldError('valid_until')"
            >
              <UiInput
                :id="id"
                v-model="form.valid_until"
                type="date"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Referentie"
            >
              <UiInput
                :id="id"
                v-model="form.reference"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              label="Betaaltermijn (dagen)"
              hint="Leeg = standaard"
              :error="saving.fieldError('payment_days')"
            >
              <UiInput
                :id="id"
                v-model="form.payment_days"
                inputmode="numeric"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Taal"
            >
              <UiSelect
                :id="id"
                v-model="form.language"
                :described-by="describedBy"
                :options="languageOptions"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Opmaak"
            >
              <UiSelect
                :id="id"
                v-model="form.layout"
                :described-by="describedBy"
                :options="layoutOptions"
              />
            </UiField>
          </UiFormGrid>
          <label
            v-if="reverseChargeAllowed"
            class="qt-check"
          >
            <input
              v-model="form.vat_reverse_charge"
              type="checkbox"
            >
            Btw verlegd (klant met goedgekeurd buitenlands btw-nummer)
          </label>
        </UiCard>
        </div>

        <UiCard
          v-if="templatesOn && (templates.length > 0 || canManageTemplates)"
          title="Sjabloon"
        >
          <UiAlert
            v-if="templating.error.value"
            tone="error"
          >
            {{ templating.error.value }}
          </UiAlert>
          <UiFormGrid :columns="2">
            <UiField
              v-if="templates.length > 0"
              v-slot="{ id, describedBy }"
              label="Sjabloon"
              hint="Voegt de standaardregels toe en vult lege teksten in."
            >
              <UiSelect
                :id="id"
                v-model="templateId"
                :described-by="describedBy"
                :options="templateOptions"
              />
            </UiField>
          </UiFormGrid>
          <div class="qt-actions">
            <UiButton
              v-if="templates.length > 0"
              :disabled="templateId === ''"
              @click="applyTemplate"
            >
              Toepassen
            </UiButton>
            <UiButton
              v-if="canManageTemplates && templateId !== ''"
              variant="danger"
              :busy="templating.busy.value"
              @click="removeTemplate"
            >
              Sjabloon verwijderen
            </UiButton>
            <UiButton
              v-if="canManageTemplates"
              @click="templateSaveOpen = true"
            >
              Deze offerte bewaren als sjabloon
            </UiButton>
          </div>
        </UiCard>

        <UiCard title="Inleiding">
        <UiField
          v-slot="{ id, describedBy }"
          label="Inleiding"
        >
          <UiTextarea
            :id="id"
            v-model="form.intro"
            :described-by="describedBy"
            :rows="3"
          />
        </UiField>
        </UiCard>

        <UiCard title="Regels">
          <UiAlert
            v-if="saving.fieldError('lines')"
            tone="error"
          >
            {{ saving.fieldError('lines') }}
          </UiAlert>
          <div class="qt-stack">
            <UiFormGrid :columns="2">
              <UiField
                v-slot="{ id, describedBy }"
                label="Artikel zoeken"
                hint="Een artikel wordt een nieuwe regel."
              >
                <UiInput
                  :id="id"
                  v-model="articleSearch"
                  type="search"
                  :described-by="describedBy"
                  placeholder="Code of naam"
                  autocomplete="off"
                />
              </UiField>
              <UiField
                v-slot="{ id, describedBy }"
                label="Toevoegen aan"
              >
                <UiSelect
                  :id="id"
                  v-model="articleSection"
                  :described-by="describedBy"
                  :options="sectionOptions"
                />
              </UiField>
            </UiFormGrid>
            <ul
              v-if="articleResults.length > 0"
              class="qt-results"
            >
              <li
                v-for="hit in articleResults"
                :key="hit.id"
              >
                <UiButton
                  variant="ghost"
                  @click="pickArticle(hit)"
                >
                  {{ hit.code ? `${hit.code} · ` : '' }}{{ hit.name }} · {{ formatCents(hit.unit_price_cents) }}
                </UiButton>
              </li>
            </ul>
          </div>

          <template
            v-for="section in SECTIONS"
            :key="section"
          >
            <h3 class="qt-section-title">
              <span>{{ SECTION_LABELS[section] }}</span>
              <span>{{ formatCents(sectionAmount(section)) }}</span>
            </h3>
            <div class="qt-lines">
              <div
                v-for="line in linesOf(section)"
                :key="line.id"
                class="qt-line"
              >
                <div class="qt-line-main">
                  <UiField
                    v-slot="{ id, describedBy, invalid }"
                    label="Omschrijving"
                    :error="lineError(line, 'description')"
                  >
                    <UiInput
                      :id="id"
                      v-model="line.description"
                      :described-by="describedBy"
                      :invalid="invalid"
                    />
                  </UiField>
                  <UiField
                    v-slot="{ id, describedBy, invalid }"
                    label="Aantal"
                    :error="lineError(line, 'quantity')"
                  >
                    <UiInput
                      :id="id"
                      v-model="line.quantity"
                      inputmode="decimal"
                      :described-by="describedBy"
                      :invalid="invalid"
                    />
                  </UiField>
                  <UiField
                    v-slot="{ id, describedBy }"
                    label="Eenheid"
                  >
                    <UiInput
                      :id="id"
                      v-model="line.unit"
                      :described-by="describedBy"
                    />
                  </UiField>
                  <UiField
                    v-slot="{ id, describedBy, invalid }"
                    label="Prijs excl."
                    :error="lineError(line, 'unit_price_cents')"
                  >
                    <UiInput
                      :id="id"
                      v-model="line.price"
                      inputmode="decimal"
                      :described-by="describedBy"
                      :invalid="invalid"
                    />
                  </UiField>
                  <UiField
                    v-slot="{ id, describedBy, invalid }"
                    label="Korting"
                    :error="discountError(line) ?? lineError(line, 'discount_bp') ?? lineError(line, 'discount_cents')"
                  >
                    <UiInput
                      :id="id"
                      v-model="line.discount"
                      inputmode="decimal"
                      placeholder="10% of 2,50"
                      :described-by="describedBy"
                      :invalid="invalid"
                    />
                  </UiField>
                  <UiField
                    v-slot="{ id, describedBy }"
                    label="Btw"
                  >
                    <UiSelect
                      :id="id"
                      v-model="line.vat_rate"
                      :described-by="describedBy"
                      :options="vatOptions"
                    />
                  </UiField>
                  <UiField
                    v-slot="{ id, describedBy }"
                    label="Soort regel"
                  >
                    <UiSelect
                      :id="id"
                      :model-value="kindOf(line)"
                      title="Een optie kiest de klant zelf; Optie (aan) staat standaard aangevinkt."
                      :described-by="describedBy"
                      :options="kindOptions"
                      @update:model-value="setKind(line, $event)"
                    />
                  </UiField>
                  <UiField
                    v-slot="{ id }"
                    label="Totaal"
                  >
                    <output
                      :id="id"
                      class="qt-line-total"
                    >{{ amountOf(line) === null ? '' : formatCents(amountOf(line)) }}</output>
                  </UiField>
                  <UiButton
                    class="qt-line-remove"
                    variant="ghost"
                    aria-label="Regel verwijderen"
                    @click="removeLine(line.id)"
                  >
                    ×
                  </UiButton>
                </div>
                <div class="qt-line-extra">
                  <UiField
                    v-slot="{ id, describedBy }"
                    label="Interne notitie bij de regel"
                  >
                    <UiInput
                      :id="id"
                      v-model="line.note"
                      :described-by="describedBy"
                    />
                  </UiField>
                  <label
                    v-if="line.note"
                    class="qt-check"
                  >
                    <input
                      v-model="line.note_checked"
                      type="checkbox"
                    >
                    Nagekeken
                  </label>
                </div>
                <p
                  v-if="marginText(line)"
                  class="qt-sub"
                >
                  <span :class="{ 'qt-low': marginLow(line) }">{{ marginText(line) }}</span>
                </p>
              </div>
            </div>
            <div class="qt-actions">
              <UiButton @click="addLine(section)">
                + Regel {{ SECTION_LABELS[section].toLowerCase() }}
              </UiButton>
            </div>
          </template>

          <ClassShippingHint
            v-if="!locked && (classQuote || classError)"
            :quote="classQuote"
            :current="shippingLineCents"
            :busy="classBusy"
            :error="classError"
            @recalculate="applyClassCost"
          />

          <UiFormGrid :columns="3">
            <UiField
              v-slot="{ id, describedBy }"
              label="Korting"
            >
              <UiSelect
                :id="id"
                v-model="form.discount_type"
                :described-by="describedBy"
                :options="discountOptions"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              :label="form.discount_type === 'amount' ? 'Kortingsbedrag' : 'Kortingspercentage'"
            >
              <UiInput
                :id="id"
                v-model="form.discount_value"
                inputmode="decimal"
                :described-by="describedBy"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy }"
              label="Kortingstekst"
            >
              <UiInput
                :id="id"
                v-model="form.discount_note"
                :described-by="describedBy"
              />
            </UiField>
          </UiFormGrid>
        </UiCard>

      </fieldset>

      <UiCard
        v-if="totals"
        title="Totaal"
      >
        <dl class="qt-totals">
          <template
            v-for="row in totals.sections"
            :key="row.section"
          >
            <dt>{{ row.label }}</dt>
            <dd>{{ formatCents(row.amount_cents) }}</dd>
          </template>
          <template v-if="totals.discount_total_cents !== 0">
            <dt>Subtotaal</dt>
            <dd>{{ formatCents(totals.subtotal_cents) }}</dd>
            <dt>Korting</dt>
            <dd>− {{ formatCents(totals.discount_total_cents) }}</dd>
          </template>
          <dt>Totaal excl. btw</dt>
          <dd>{{ formatCents(totals.excl_cents) }}</dd>
          <template
            v-for="row in totals.vat"
            :key="row.rate"
          >
            <dt>Btw {{ row.rate }}% over {{ formatCents(row.excl_cents) }}</dt>
            <dd>{{ formatCents(row.vat_cents) }}</dd>
          </template>
          <dt class="qt-strong">
            Totaal
          </dt>
          <dd class="qt-strong">
            {{ formatCents(totals.total_cents) }}
          </dd>
          <template v-if="totals.deposit_amount_cents > 0">
            <dt>Aanbetaling (incl. btw)</dt>
            <dd>{{ formatCents(totals.deposit_amount_cents) }}</dd>
          </template>
        </dl>
      </UiCard>

      <UiCard
        v-if="marginOn && margin"
        title="Marge"
      >
        <UiPill tone="neutral">
          Alleen intern
        </UiPill>
        <div class="qt-margin-cards">
          <div>
            <span>Opbrengst excl. btw</span>
            <b>{{ formatCents(margin.revenue_cents) }}</b>
          </div>
          <div>
            <span>Kosten</span>
            <b>{{ formatCents(margin.cost_cents) }}</b>
          </div>
          <div>
            <span>Marge</span>
            <b :class="{ 'qt-low': margin.low }">{{ formatCents(margin.margin_cents) }}<template v-if="margin.margin_bp !== null"> · {{ formatBp(margin.margin_bp) }}</template></b>
          </div>
        </div>
        <UiAlert
          v-if="margin.low"
          tone="warning"
        >
          De marge ligt onder het minimum van {{ formatBp(margin.min_margin_bp) }}.
        </UiAlert>
        <p
          v-if="margin.unknown.length > 0"
          class="qt-margin-warn"
        >
          Geen kostprijs bekend voor {{ margin.unknown.join(', ') }}: die regels tellen niet mee.
        </p>
      </UiCard>

      <fieldset
        class="qt-fieldset"
        :disabled="locked"
      >
        <UiCard title="Betaling in termijnen">
          <label class="qt-check">
            <input
              v-model="form.deposit_on"
              type="checkbox"
            >
            Aanbetaling vragen bij akkoord
          </label>
          <UiFormGrid
            v-if="form.deposit_on"
            :columns="2"
          >
            <UiField
              v-slot="{ id, describedBy }"
              label="Soort"
            >
              <UiSelect
                :id="id"
                v-model="form.deposit_type"
                :described-by="describedBy"
                :options="depositOptions"
              />
            </UiField>
            <UiField
              v-slot="{ id, describedBy, invalid }"
              :label="form.deposit_type === 'amount' ? 'Bedrag incl. btw' : 'Percentage'"
              :error="saving.fieldError('deposit')"
            >
              <UiInput
                :id="id"
                v-model="form.deposit_value"
                inputmode="decimal"
                :described-by="describedBy"
                :invalid="invalid"
              />
            </UiField>
          </UiFormGrid>
        </UiCard>

        <UiCard title="Voorwaarden">
        <UiField
          v-slot="{ id, describedBy }"
          label="Voorwaarden"
        >
          <UiTextarea
            :id="id"
            v-model="form.terms"
            :described-by="describedBy"
            :rows="3"
          />
        </UiField>
        </UiCard>

        <UiCard title="Interne notitie">
          <UiField
            v-slot="{ id, describedBy }"
            label="Interne notitie"
            hint="Nooit zichtbaar voor de klant."
          >
            <UiTextarea
              :id="id"
              v-model="form.internal_note"
              :described-by="describedBy"
              :rows="3"
            />
          </UiField>
        </UiCard>
      </fieldset>

      <UiCard
        v-if="quote?.acceptance"
        title="Akkoord"
      >
        <p class="qt-strong">
          {{ quote.acceptance.answer === 'akkoord' ? 'Akkoord' : 'Afgewezen' }} door {{ quote.acceptance.name }}
        </p>
        <p class="qt-sub">
          {{ quoteMoment(quote.acceptance.at) }} · via {{ quote.acceptance.via }} · totaal {{ formatCents(quote.acceptance.total_cents) }}
        </p>
        <p
          v-if="quote.acceptance.reason"
          class="qt-pre"
        >
          Reden: {{ quote.acceptance.reason }}
        </p>
        <img
          v-if="quote.acceptance.signature"
          class="qt-image"
          :src="quote.acceptance.signature"
          alt="Handtekening van de klant"
        >
      </UiCard>

      <UiCard
        v-if="quote && (quote.invoices.length > 0 || (canInvoice && (quote.can_invoice || quote.can_deposit_invoice)))"
        title="Facturen"
      >
        <p
          v-for="made in quote.invoices"
          :key="made.id"
        >
          <RouterLink :to="{ name: 'invoice', params: { id: made.id } }">
            {{ made.deposit ? 'Aanbetalingsfactuur' : 'Factuur' }} {{ made.number ?? '(concept)' }}
          </RouterLink>
          <span class="qt-sub">{{ made.status }} · {{ formatCents(made.total_cents) }}</span>
        </p>
        <div
          v-if="canInvoice"
          class="qt-actions"
        >
          <UiButton
            v-if="quote.can_invoice"
            variant="primary"
            :busy="acting.busy.value"
            @click="invoice(false)"
          >
            Factuur maken
          </UiButton>
          <UiButton
            v-if="quote.can_deposit_invoice"
            :busy="acting.busy.value"
            @click="invoice(true)"
          >
            Aanbetalingsfactuur maken
          </UiButton>
        </div>
      </UiCard>
      <QuoteOrderCard
        v-if="quote"
        :quote-id="quote.id"
        :accepted="quote.status === 'akkoord'"
      />
    </template>
  </div>

  <UiDialog
    v-model:open="statusOpen"
    :title="statusTarget ? (STATUS_ACTIONS[statusTarget].label) : 'Status'"
  >
    <p v-if="statusTarget === 'akkoord'">
      Je legt een akkoord vast namens de klant. De offerte ligt daarna vast.
    </p>
    <p v-else>
      De status van de offerte wijzigt.
    </p>
    <UiField
      v-if="statusTarget === 'afgewezen' || statusTarget === 'akkoord'"
      v-slot="{ id, describedBy }"
      label="Reden of toelichting (niet verplicht)"
    >
      <UiTextarea
        :id="id"
        v-model="statusReason"
        :described-by="describedBy"
        :rows="3"
      />
    </UiField>
    <template #actions>
      <UiButton @click="statusOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        :busy="acting.busy.value"
        @click="confirmStatus"
      >
        Bevestigen
      </UiButton>
    </template>
  </UiDialog>

  <UiDialog
    v-model:open="newCustomerOpen"
    title="Nieuwe klant"
  >
    <UiAlert
      v-if="creatingCustomer.error.value"
      tone="error"
    >
      {{ creatingCustomer.error.value }}
    </UiAlert>
    <UiFormGrid :columns="2">
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Naam"
        required
        :error="creatingCustomer.fieldError('name')"
      >
        <UiInput
          :id="id"
          v-model="newCustomer.name"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="E-mail"
        :error="creatingCustomer.fieldError('email')"
      >
        <UiInput
          :id="id"
          v-model="newCustomer.email"
          type="email"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy }"
        label="Telefoon"
      >
        <UiInput
          :id="id"
          v-model="newCustomer.phone"
          :described-by="describedBy"
        />
      </UiField>
    </UiFormGrid>
    <AddressLookupFields
      v-model="newCustomer.address"
      label="Adres"
      :error="creatingCustomer.fieldError('address')"
    />
    <template #actions>
      <UiButton @click="newCustomerOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        :busy="creatingCustomer.busy.value"
        @click="saveNewCustomer"
      >
        Klant maken
      </UiButton>
    </template>
  </UiDialog>

  <UiDialog
    v-model:open="templateSaveOpen"
    title="Bewaren als sjabloon"
  >
    <p class="qt-sub">
      De teksten en de ingevulde regels van deze offerte worden een sjabloon. Een sjabloon met dezelfde naam wordt vervangen.
    </p>
    <UiField
      v-slot="{ id, describedBy, invalid }"
      label="Naam van het sjabloon"
      :error="templating.fieldError('template.name')"
    >
      <UiInput
        :id="id"
        v-model="templateName"
        :described-by="describedBy"
        :invalid="invalid"
        :maxlength="TEMPLATE_NAME_MAX"
      />
    </UiField>
    <UiAlert
      v-if="templating.error.value"
      tone="error"
    >
      {{ templating.error.value }}
    </UiAlert>
    <template #actions>
      <UiButton @click="templateSaveOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        :busy="templating.busy.value"
        :disabled="templateName.trim() === ''"
        @click="saveAsTemplate"
      >
        Bewaren
      </UiButton>
    </template>
  </UiDialog>

  <UiDialog
    v-model:open="deleteOpen"
    title="Offerte verwijderen?"
  >
    <p>De offerte verdwijnt. Dit kan niet ongedaan worden gemaakt.</p>
    <UiField
      v-if="quote?.status === 'akkoord'"
      v-slot="{ id, describedBy }"
      :label="`Typ het offertenummer (${quote.number}) om te bevestigen`"
    >
      <UiInput
        :id="id"
        v-model="deleteConfirm"
        :described-by="describedBy"
      />
    </UiField>
    <template #actions>
      <UiButton @click="deleteOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="danger"
        :busy="acting.busy.value"
        @click="remove"
      >
        Verwijderen
      </UiButton>
    </template>
  </UiDialog>

  <UiDialog
    v-model:open="mailOpen"
    title="Offerte versturen"
  >
    <UiFormGrid :columns="2">
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Aan"
        :error="acting.fieldError('to')"
      >
        <UiInput
          :id="id"
          v-model="mail.to"
          type="email"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Onderwerp"
        :error="acting.fieldError('subject')"
      >
        <UiInput
          :id="id"
          v-model="mail.subject"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy }"
        label="Tekst"
        class="full"
      >
        <UiTextarea
          :id="id"
          v-model="mail.text"
          :described-by="describedBy"
          :rows="8"
        />
      </UiField>
    </UiFormGrid>
    <template #actions>
      <UiButton @click="mailOpen = false">
        Annuleren
      </UiButton>
      <UiButton
        variant="primary"
        :busy="acting.busy.value"
        @click="send"
      >
        Versturen
      </UiButton>
    </template>
  </UiDialog>
</template>
