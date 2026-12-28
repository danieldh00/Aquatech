import { computed, inject, type InjectionKey, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ApiError } from '@/api/errors'
import {
  applyPriceChanges,
  archiveQuote,
  copyQuote,
  createQuote,
  deleteQuote,
  deleteQuoteTemplate,
  downloadQuotePdf,
  draftOf,
  fetchMailDraft,
  fetchQuote,
  fetchPriceChanges,
  fetchQuoteTemplates,
  makeDepositInvoice,
  makeInvoice,
  muteFollowUp,
  previewQuote,
  revokeQuoteShare,
  saveQuoteTemplate,
  searchQuoteArticles,
  searchQuoteCustomers,
  SECTION_LABELS,
  SECTIONS,
  sendQuote,
  setQuoteStatus,
  shareQuote,
  updateQuote,
  VAT_RATES,
  type ArticleHit,
  type CustomerHit,
  type Draft,
  type DraftLine,
  type PriceChanges,
  type Quote,
  type QuotePreview,
  type QuoteTemplate,
  type QuoteSection,
  type QuoteStatus,
} from '@/api/quotes'
import { DEFAULT_KIND } from '@/api/quote-installation'
import { calculateClassShipping, type ClassQuote } from '@/api/shippingClasses'
import { createCustomer } from '@/api/klanten'
import { hasUnreadablePost, inputToNumber, newKey, numberError, postForm, type PostForm, postToSend } from './installation-form'
import { quoteWorkbook } from './quote-excel'
import { planForm, planProblem, planToSend, type PlanForm } from '@/components/payment-plan/payment-rows'
import { useInstallation } from './useInstallation'
import { backToList } from '@/composables/listReturn'
import { useLeaveSignal } from '@/composables/useLeaveSignal'
import { useSubmit, useRecordLabel } from '@/composables/useSubmit'
import { provideUnsavedGuard, useDirtyBlock } from '@/composables/useUnsavedChanges'
import { can, moduleOn } from '@/session'
import { centsToInput, formatCents, inputToCents, numberToInput } from '@/utils/money'
import { inputToBp, inputToHundredths, inputToInt, UNREADABLE_NUMBER } from '@/utils/number-input'
import { inputToQuantity, quantityToInput } from '@/utils/quantity'
import { saveFile } from '@/utils/save-file'

/**
 * One quote (ADR 0070). A form with customer, texts, lines per section, discount and deposit; the totals come from the
 * server (`/preview`, ADR 0016). After an acceptance (`locked`) everything is read-only.
 */

/** Wait after the last change before asking the server for the totals. */
const PREVIEW_DELAY_MS = 400
const AUTOSAVE_DELAY_MS = 1500

export interface LineForm {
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
  /** The price was typed, so another kind of quote or customer leaves it alone. */
  price_manual: boolean
  /** Installation time per unit in minutes (Melding: TAK-0362). */
  minutes: string
  time_manual: boolean
  /** Prepared in the workshop (Melding: TAK-0417). */
  prefab: boolean
  /** A labour or installation post with what is behind it; null for an ordinary line. */
  post: PostForm | null
}

/** Whether a line has a calculated article price, itself or in the contents of its post. */
function hasArticlePrice(item: { article_id?: string | null; price_manual?: boolean; post?: { parts: { article_id: string | null; price_manual: boolean }[] } | null }): boolean {
  return (item.article_id != null && item.price_manual === false) || (item.post?.parts.some(hasArticlePrice) ?? false)
}

/** All state and actions of the quote screen: load, autosave, totals preview, shipping classes, search, status and dialogs. */
export function useQuoteEditor() {
  const route = useRoute()
  /** Aborts the loads and searches of this screen when the user leaves it. */
  const leaveSignal = useLeaveSignal()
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
    kind: DEFAULT_KIND,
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
    payment_plan: null as PlanForm | null,
  })
  const lines = ref<LineForm[]>([])
  let nextId = 1
  const reverseChargeAllowed = ref(false)

  /** The draft as last loaded or saved; a different draft means unsaved changes. */
  const savedDraft = ref('')
  /** Somebody else changed this quote after it was opened here; only loading it again helps. */
  const changedElsewhere = ref(false)

  // This screen saves itself: leaving first sends what is still waiting, and only what cannot be saved gets the question
  // of the guard. This guard is registered before that of provideUnsavedGuard, so it runs first.
  const stopSavingOnLeave = router.beforeEach(async () => {
    await settle()
  })
  const guard = provideUnsavedGuard()
  useDirtyBlock('Offerte', hasUnsavedChanges).markClean()

  const saving = useSubmit()
  const acting = useSubmit()
  const SHIPPING_CODE = 'VERZENDKOSTEN'

  const isNew = computed(() => route.params.id === 'nieuw')
  /** After an acceptance, and for a role that may only view: no preview, no autosave. */
  const locked = computed(() => quote.value?.locked === true || !can('offertes.bewerken'))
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
      id: nextId++, key: newKey(), article_id: null, code: '', description: '', quantity: '1', price: '', discount: '', unit: '', vat_rate: '21',
      section, optional: false, selected: true, note: '', note_checked: false, price_manual: false, minutes: '', time_manual: false, prefab: false, post: null,
    }
  }

  /** Fills the form from a quote of the server. */
  function fill(source: Quote): void {
    const draft = draftOf(source)
    const customer = draft.customer ?? {}
    form.kind = source.kind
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
    form.payment_plan = planForm(source.payment_plan)
    reverseChargeAllowed.value = form.vat_reverse_charge || source.reverse_charge_allowed === true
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
      price_manual: line.price_manual ?? true,
      minutes: numberToInput(line.minutes_hundredths),
      time_manual: line.time_manual ?? false,
      prefab: line.prefab ?? false,
      post: line.post ? postForm(line.post) : null,
    }))
    installation.fillInstallation(source)
  }

  /** A line for a template: templates carry no line discount (the server refuses the fields). */
  function templateLineOf(line: DraftLine): DraftLine {
    const copy = { ...line }
    delete copy.discount_type
    delete copy.discount_bp
    delete copy.discount_cents
    delete copy.key
    delete copy.price_manual
    delete copy.minutes_hundredths
    delete copy.time_manual
    delete copy.prefab
    delete copy.post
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

  /** A typed price, with or without a minus sign, in cents; a text that cannot be read stops saving (hasUnreadable). */
  function priceCents(text: string): number {
    return inputToHundredths(text) ?? 0
  }

  /** The discount or deposit as typed: cents for an amount, basis points for a percentage; undefined when unreadable. */
  function readAmount(text: string, type: string): number | null | undefined {
    return type === 'amount' ? inputToCents(text) : inputToBp(text)
  }

  function amountError(text: string, type: string): string | undefined {
    return readAmount(text, type) === undefined ? UNREADABLE_NUMBER : undefined
  }

  /** The lines that go to the server: with a description, or a post, which would lose its parts and hours. */
  const filledLines = computed(() => lines.value.filter((line) => line.description.trim() !== '' || line.post !== null))

  /** The form as a draft for the API; prices, discount and deposit as whole cents or basis points. */
  function draft(): Draft {
    const discount = readAmount(form.discount_value, form.discount_type) ?? 0
    const deposit = readAmount(form.deposit_value, form.deposit_type) ?? 0
    return {
      kind: form.kind,
      ...(form.kind === 'installatie' ? { installation: installation.draftInstallation() } : {}),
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
      payment_days: inputToInt(form.payment_days) ?? null,
      language: form.language === 'en' ? 'en' : 'nl',
      vat_reverse_charge: form.vat_reverse_charge,
      layout: form.layout === 'totaal' ? 'totaal' : 'specificatie',
      deposit: {
        on: form.deposit_on,
        type: form.deposit_type === 'amount' ? 'amount' : 'pct',
        bp: form.deposit_type === 'amount' ? 0 : deposit,
        cents: form.deposit_type === 'amount' ? deposit : 0,
      },
      payment_plan: planToSend(form.payment_plan),
      lines: filledLines.value.map((line) => ({
        ...(line.key === '' ? {} : { key: line.key }),
        article_id: line.article_id,
        code: line.code || null,
        description: line.description.trim() === '' ? 'Post zonder naam' : line.description,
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
        price_manual: line.price_manual,
        ...(form.kind === 'installatie' ? {
          minutes_hundredths: line.section === 'materiaal' ? inputToNumber(line.minutes) : null,
          time_manual: line.time_manual,
          prefab: line.prefab,
          post: line.post === null ? null : postToSend(line.post),
        } : {}),
      })),
    }
  }

  let autosaveTimer: ReturnType<typeof setTimeout> | undefined

  const installation = useInstallation({
    form, lines, filledLines, quote, preview, locked, notice, shippingCode: SHIPPING_CODE, blankLine, change, flush })

  async function load(id: string): Promise<void> {
    // What could be saved of the quote we are leaving is saved (settle); the rest the user chose to leave behind.
    clearTimeout(autosaveTimer)
    notice.value = null
    saving.error.value = null
    acting.error.value = null
    changedElsewhere.value = false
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
      quote.value = await fetchQuote(id, undefined, leaveSignal)
      // The totals of the quote that was open would count as those of this one, and add its shipping costs.
      previewNumber++
      clearTimeout(previewTimer)
      preview.value = null
      removed.value = null
      saveState.value = ''
      resetClassShipping()
      fill(quote.value)
      savedDraft.value = JSON.stringify(draft())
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

  // Margin (ADR 0112): internal, calculated by the server in cents; it comes with the totals, only with right and module Nacalculatie.
  const margin = computed(() => preview.value?.margin ?? null)
  const marginOn = computed(() => can('gegevens.marges') && moduleOn('nacalculatie'))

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
  const canManageTemplates = computed(() => can('instellingen.bewerken'))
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
    // A Handel quote takes article lines only (Melding: TAK-0360).
    const fitting = template.lines.filter((line) => form.kind === 'installatie' || (line.section === 'materiaal' && line.code !== null))
    const added = fitting.map((templateLine) => {
      const line = blankLine(templateLine.section)
      line.code = templateLine.code ?? ''
      line.description = templateLine.description
      line.quantity = quantityToInput(templateLine.quantity)
      line.unit = templateLine.unit ?? ''
      line.price = centsToInput(templateLine.unit_price_cents)
      line.vat_rate = String(templateLine.vat_rate)
      line.optional = templateLine.optional
      line.selected = !templateLine.optional
      line.price_manual = true
      return line
    })
    const empty = lines.value.length === 1 && lines.value[0]?.description === '' && lines.value[0].price === ''
    lines.value = empty ? added : [...lines.value, ...added]
    const skipped = template.lines.length - fitting.length
    notice.value = `Sjabloon "${template.name}" is toegevoegd.${skipped === 0 ? '' : ` ${String(skipped)} regels zonder artikel passen niet op een offerte Handel en zijn overgeslagen.`}`
  }

  async function saveAsTemplate(): Promise<void> {
    if (hasUnreadable()) {
      templating.error.value = 'Verbeter eerst het getal dat niet te lezen is.'
      return
    }
    const current = draft()
    // Posts have their own templates (Beheer > Installatiesjablonen); here they would come back without their content.
    const plain = current.lines.filter((line) => line.section !== 'post' && !line.post)
    const skipped = current.lines.length - plain.length
    const ok = await templating.run(async () => {
      templates.value = await saveQuoteTemplate({ name: templateName.value.trim(), intro: current.intro ?? '', terms: current.terms ?? '', lines: plain.map(templateLineOf) })
    })
    if (ok) {
      templateSaveOpen.value = false
      notice.value = `Sjabloon "${templateName.value.trim()}" is bewaard.${skipped === 0 ? '' : ' De installatieposten staan er niet in; die hebben eigen sjablonen onder Beheer.'}`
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
    }, PREVIEW_DELAY_MS)
  }

  watch([form, lines, installation.work], schedulePreview, { deep: true })

  // Autosave like the old app: an existing, unlocked quote is saved a moment after the last change.
  const saveState = ref('')
  const UNREADABLE_STATE = 'Niet opgeslagen: een getal is niet te lezen'
  const REFUSED_STATE = 'Niet opgeslagen'
  const PLAN_STATE = 'Niet opgeslagen: de betaalmomenten kloppen nog niet'

  function hasUnsavedChanges(): boolean {
    return quote.value !== null && !locked.value && savedDraft.value !== '' && JSON.stringify(draft()) !== savedDraft.value
  }

  function scheduleAutosave(): void {
    clearTimeout(autosaveTimer)
    if (!hasUnsavedChanges()) {
      // "abc" in an empty field sends the same as the empty field, so there is nothing to save; "Opgeslagen" would still be wrong.
      if (quote.value !== null && !locked.value && !planError() && hasUnreadable()) saveState.value = UNREADABLE_STATE
      else if (saveState.value === UNREADABLE_STATE || saveState.value === PLAN_STATE || saveState.value === REFUSED_STATE) saveState.value = 'Opgeslagen'
      return
    }
    saveState.value = ''
    autosaveTimer = setTimeout(() => void autosave(), AUTOSAVE_DELAY_MS)
  }

  /**
   * The payment moments are not 100% together yet: nothing is saved until they are. A date may still be missing: a
   * default schedule cannot hold one, and the server asks for it before the quote goes out.
   */
  function planError(): boolean {
    return form.payment_plan !== null && form.payment_plan.rows.length > 0 && planProblem(form.payment_plan.rows, false) !== null
  }

  /** True when a number on the screen cannot be read; saving would then turn the price into 0 or drop the discount. A hidden field never counts. */
  function hasUnreadable(): boolean {
    if (inputToInt(form.payment_days) === undefined) return true
    if (amountError(form.discount_value, form.discount_type) !== undefined || (form.deposit_on && amountError(form.deposit_value, form.deposit_type) !== undefined)) return true
    if (planError()) return true
    if (form.kind === 'installatie' && installation.hasUnreadable()) return true
    return filledLines.value.some((line) => discountError(line) !== undefined || numberError(line.quantity, 'quantity') !== undefined || numberError(line.price, 'signed') !== undefined
      || (form.kind === 'installatie' && ((line.section === 'materiaal' && line.article_id !== null && numberError(line.minutes) !== undefined) || (line.post !== null && hasUnreadablePost(line.post)))))
  }

  /** The save that is on its way; an action waits for it. */
  let running: Promise<void> = Promise.resolve()

  function autosave(): Promise<void> {
    // In a row, so the promise always covers the save that is on its way.
    running = running.then(store, store)
    return running
  }

  /** Sends what is still waiting for the autosave, as far as it can be saved. */
  async function settle(): Promise<void> {
    clearTimeout(autosaveTimer)
    await running
    // Twice, for what is typed while the first save is on its way.
    for (let attempt = 0; attempt < 2 && hasUnsavedChanges() && !hasUnreadable(); attempt++) await autosave()
    clearTimeout(autosaveTimer)
  }

  /**
   * Saves what is not saved yet, because an action (mail, link, status, copy, invoice) works on the quote as the server
   * has it. False, with a message, when that does not work: then the action must not run.
   */
  async function flush(): Promise<boolean> {
    const id = quote.value?.id
    await settle()
    if (quote.value?.id !== id) return false
    if (!hasUnsavedChanges()) return true
    acting.error.value = planError() ? 'Niet uitgevoerd: de betaalmomenten kloppen nog niet. Kijk wat er bij de termijnen staat en probeer het opnieuw.' : hasUnreadable()
      ? 'Niet uitgevoerd: een getal op de offerte is niet te lezen. Verbeter het en probeer het opnieuw.'
      : 'Niet uitgevoerd: de laatste wijzigingen zijn nog niet opgeslagen. Kijk wat er bij de velden staat en probeer het opnieuw.'
    return false
  }

  async function reload(): Promise<void> {
    await load(String(route.params.id))
  }

  async function store(): Promise<void> {
    const current = quote.value
    if (current === null || !hasUnsavedChanges()) return
    // The red hint at the line says what is wrong; the previous saved version stays until it is fixed.
    if (hasUnreadable()) {
      saveState.value = planError() ? PLAN_STATE : UNREADABLE_STATE
      return
    }
    if (saving.busy.value) {
      scheduleAutosave()
      return
    }
    const sent = JSON.stringify(draft())
    const holder: { saved: Quote | null } = { saved: null }
    const ok = await saving.run(async () => {
      try {
        holder.saved = await updateQuote(current.id, draft(), current.draft_version)
      } catch (error) {
        changedElsewhere.value = error instanceof ApiError && error.code === 'changed_elsewhere'
        throw error
      }
    })
    if (!ok || holder.saved === null) {
      saveState.value = REFUSED_STATE
      return
    }
    changedElsewhere.value = false
    // The route changed while the save was in flight: the form now shows another quote, so take nothing over.
    if (current.id !== String(route.params.id)) return
    // The form keeps what the user typed meanwhile; only the server's version and totals are taken over.
    quote.value = holder.saved
    savedDraft.value = sent
    saveState.value = 'Opgeslagen'
    scheduleAutosave()
  }

  watch([form, lines, installation.work], scheduleAutosave, { deep: true })

  let customerTimer: ReturnType<typeof setTimeout> | undefined
  let articleTimer: ReturnType<typeof setTimeout> | undefined
  onBeforeUnmount(() => {
    clearTimeout(autosaveTimer)
    stopSavingOnLeave()
    installation.stopTravel()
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
  const classQuote = ref<ClassQuote | null>(null)
  const classError = ref<string | null>(null)
  const classBusy = ref(false)
  let lastClassCents: number | null = null
  let classSeen = false
  let classRequest = 0
  /** The quote whose shipping line the user removed: it stays away until "Opnieuw berekenen". */
  let shippingRemovedOn: string | null = null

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
    // Shipping costs are for a Handel quote; an installation has travel costs (Melding: TAK-0364).
    if (locked.value || preview.value === null || form.kind !== 'handel') return null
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
    shippingRemovedOn = null
    if (!quote.active || !quote.delivery_possible) {
      lines.value = lines.value.filter((line) => line.code !== SHIPPING_CODE)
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
    calculateClassShipping('quote', wanted).then((answer) => {
      if (mine !== classRequest) return
      classQuote.value = answer
      classError.value = null
      const current = shippingLineCents.value
      if (!classSeen) {
        // The quote as it was opened: only remember whether its shipping line is the calculated one.
        classSeen = true
        if (current !== null && answer.active && current === answer.total_excl_cents) lastClassCents = current
        return
      }
      if (current === null ? shippingRemovedOn !== quote.value?.id : current === lastClassCents) applyClassCost()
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
      searchQuoteCustomers(text.trim(), undefined, leaveSignal)
        .then((hits) => {
          customerResults.value = hits
        })
        .catch(() => {
          customerResults.value = []
        })
    }, 300)
  })

  function pickCustomer(hit: CustomerHit): void {
    const changed = form.customer_id !== hit.id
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
    if (changed) installation.followCustomer(hit.quote_kind)
  }

  // New customer from the quote, like the old app: made in the customer list and picked at once.
  const newCustomerOpen = ref(false)
  const creatingCustomer = useSubmit()
  const newCustomer = reactive({ name: '', email: '', phone: '', address: '' })
  const canCreateCustomer = computed(() => can('klanten.bewerken'))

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
    Object.assign(form, {
      customer_id: made.id, name: made.name, contact: '', address: made.address ?? '', email: made.email ?? '', phone: made.phone ?? '',
      vat_number: '', payment_days: '', language: 'nl', vat_reverse_charge: false,
    })
    reverseChargeAllowed.value = false
    installation.followCustomer(undefined)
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
      searchQuoteArticles(text.trim(), form.customer_id, undefined, leaveSignal, form.kind)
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
    line.minutes = numberToInput(hit.minutes_hundredths)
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
    const index = lines.value.findIndex((line) => line.id === id)
    const line = lines.value[index]
    if (line === undefined) return
    if (shippingLine.value?.id === id) shippingRemovedOn = quote.value?.id ?? null
    lines.value = lines.value.filter((other) => other.id !== id)
    // An empty line is no loss, so it asks for no undo and leaves the one before it.
    if (line.description.trim() !== '' || line.post !== null) removed.value = { line, index }
  }

  /** The line that was removed last, with its place, so it can come back (Melding: TAK-0541). */
  const removed = ref<{ line: LineForm; index: number } | null>(null)

  // On another kind of quote the line may not fit any more.
  watch(() => form.kind, () => {
    removed.value = null
  })

  function restoreLine(): void {
    if (removed.value === null) return
    const { line, index } = removed.value
    if (line.code === SHIPPING_CODE) {
      shippingRemovedOn = null
      // It may have been calculated again meanwhile: never two lines with shipping costs.
      lines.value = lines.value.filter((other) => other.code !== SHIPPING_CODE)
    }
    lines.value = [...lines.value.slice(0, index), line, ...lines.value.slice(index)]
    removed.value = null
  }

  function linesOf(section: QuoteSection): LineForm[] {
    return lines.value.filter((line) => line.section === section && line.post === null)
  }

  /** The posts of a section: labour posts in Arbeid, installation posts in Installatieposten. */
  function postsOf(section: QuoteSection): LineForm[] {
    return lines.value.filter((line) => line.section === section && line.post !== null)
  }

  function lineError(line: LineForm, field: string): string | undefined {
    const index = filledLines.value.indexOf(line)
    return index < 0 ? undefined : saving.fieldError(`lines.${String(index)}.${field}`)
  }

  /** Whether another quote was opened while an action on this one ran: then its answer must not touch the screen. */
  function left(current: Quote): boolean {
    if (current.id === String(route.params.id)) return false
    acting.error.value = null
    return true
  }

  /** Runs a server action that returns the changed quote and shows it; unsaved changes are saved first. */
  async function change(action: (current: Quote) => Promise<Quote>, message: string): Promise<boolean> {
    if (!(await flush())) return false
    const current = quote.value
    if (current === null) return false
    const before = JSON.stringify(draft())
    const holder: { next: Quote | null } = { next: null }
    const ok = await acting.run(async () => {
      holder.next = await action(current)
    })
    if (left(current)) return false
    if (ok && holder.next !== null) {
      const typed = JSON.stringify(draft()) !== before
      quote.value = holder.next
      // What was typed while the action ran stays in the form and is saved after this.
      if (typed && !locked.value) {
        scheduleAutosave()
      } else {
        fill(holder.next)
        savedDraft.value = JSON.stringify(draft())
      }
      notice.value = message
    }
    return ok
  }

  // Today's article prices against those of a concept (Melding: TAK-0541).
  const priceChanges = ref<PriceChanges | null>(null)
  let priceRequest = 0

  function checkPrices(): void {
    const mine = ++priceRequest
    const current = quote.value
    if (current?.status !== 'concept' || locked.value || !current.lines.some(hasArticlePrice) && !(current.installation?.unplaced.some(hasArticlePrice) ?? false)) {
      priceChanges.value = null
      return
    }
    fetchPriceChanges(current.id, undefined, leaveSignal).then((answer) => {
      if (mine === priceRequest) priceChanges.value = answer.changed > 0 ? answer : null
    }, () => {
      if (mine === priceRequest) priceChanges.value = null
    })
  }

  // Once per quote and customer; every save only while there is something to tell, so the number stays right.
  watch(() => [quote.value?.id, quote.value?.status, quote.value?.kind, quote.value?.customer_id, priceChanges.value === null ? '' : quote.value?.draft_version].join('|'), checkPrices)

  async function updatePrices(): Promise<void> {
    await change((current) => applyPriceChanges(current.id), 'De prijzen zijn bijgewerkt naar die van vandaag.')
  }

  async function setFollowUpOff(off: boolean): Promise<void> {
    await change((current) => muteFollowUp(current.id, off), off ? 'Deze offerte krijgt geen herinnering.' : 'Deze offerte krijgt weer een herinnering.')
  }

  async function pdf(): Promise<void> {
    if (!(await flush())) return
    const current = quote.value
    if (current === null) return
    await acting.run(async () => {
      const file = await downloadQuotePdf(current.id)
      saveFile(file.blob, file.filename)
    })
    left(current)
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
    if (!(await flush())) return
    const current = quote.value
    if (current === null) return
    const holder: { made: Quote | null } = { made: null }
    const ok = await acting.run(async () => {
      holder.made = await copyQuote(current.id)
    })
    if (!left(current) && ok && holder.made !== null) await router.push({ name: 'quote', params: { id: holder.made.id } })
  }

  /** Excel of the quote as the server calculated it. */
  async function excel(): Promise<void> {
    if (!(await flush())) return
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
    if (ok && !left(current)) {
      deleteOpen.value = false
      // Nothing to save any more on the way out.
      savedDraft.value = ''
      await router.push(backToList('quotes'))
    }
  }

  // Invoices
  const canInvoice = computed(() => can('facturen.bewerken+offertes.bewerken'))

  async function invoice(deposit: boolean): Promise<void> {
    if (!(await flush())) return
    const current = quote.value
    if (current === null) return
    const holder: { id: string | null } = { id: null }
    const ok = await acting.run(async () => {
      holder.id = (deposit ? await makeDepositInvoice(current.id) : await makeInvoice(current.id)).invoice_id
    })
    if (!left(current) && ok && holder.id !== null) await router.push({ name: 'invoice', params: { id: holder.id } })
  }

  // Mail
  const mailOpen = ref(false)
  const mail = reactive({ to: '', subject: '', text: '' })

  async function openMail(): Promise<void> {
    if (!(await flush())) return
    const current = quote.value
    if (current === null) return
    const ok = await acting.run(async () => {
      const prefill = await fetchMailDraft(current.id)
      mail.to = prefill.to ?? ''
      mail.subject = prefill.subject
      mail.text = prefill.text
    })
    if (!left(current) && ok) mailOpen.value = true
  }

  async function send(): Promise<void> {
    const target = mail.to
    const ok = await change((current) => sendQuote(current.id, { to: mail.to, subject: mail.subject, text: mail.text }), `Offerte wordt verstuurd naar ${target}.`)
    if (ok) mailOpen.value = false
  }

  return {
    installation,
    route,
    router,
    quote,
    requestFacts,
    loading,
    loadError,
    preview,
    notice,
    form,
    lines,
    reverseChargeAllowed,
    saving,
    acting,
    isNew,
    locked,
    title,
    vatOptions,
    kindOptions,
    sectionOptions,
    languageOptions,
    discountOptions,
    depositOptions,
    layoutOptions,
    blankLine,
    fill,
    templateLineOf,
    discountToInput,
    parseDiscount,
    amountError,
    discountError,
    priceCents,
    filledLines,
    draft,
    load,
    margin,
    marginOn,
    marginText,
    marginLow,
    formatBp,
    templates,
    templateId,
    templateName,
    templateSaveOpen,
    templatesOn,
    templateOptions,
    canManageTemplates,
    templating,
    applyTemplate,
    saveAsTemplate,
    removeTemplate,
    schedulePreview,
    saveState,
    guard,
    changedElsewhere,
    reload,
    hasUnsavedChanges,
    scheduleAutosave,
    hasUnreadable,
    autosave,
    flush,
    totals,
    sectionAmount,
    amountOf,
    SHIPPING_CODE,
    classQuote,
    classError,
    classBusy,
    resetClassShipping,
    shippingLine,
    shippingLineCents,
    classInput,
    applyClassCost,
    customerSearch,
    customerResults,
    pickCustomer,
    newCustomerOpen,
    creatingCustomer,
    newCustomer,
    canCreateCustomer,
    openNewCustomer,
    saveNewCustomer,
    clearCustomer,
    articleSearch,
    articleSection,
    articleResults,
    pickArticle,
    addLine,
    kindOf,
    setKind,
    removeLine,
    removed,
    restoreLine,
    priceChanges,
    updatePrices,
    setFollowUpOff,
    linesOf,
    postsOf,
    lineError,
    change,
    pdf,
    makeLink,
    revokeLink,
    copyLink,
    copy,
    excel,
    chooseStatus,
    archive,
    STATUS_NAMES,
    statusTarget,
    statusOpen,
    statusReason,
    STATUS_ACTIONS,
    statusActions,
    askStatus,
    confirmStatus,
    deleteOpen,
    deleteConfirm,
    remove,
    canInvoice,
    invoice,
    mailOpen,
    mail,
    openMail,
    send,
  }
}

/** The editor state of the open quote, shared with the parts of the screen. */
export type QuoteEditor = ReturnType<typeof useQuoteEditor>

export const QUOTE_EDITOR: InjectionKey<QuoteEditor> = Symbol('QuoteEditor')

/** The editor state of the screen above (provided by the view). */
export function useQuoteEditorContext(): QuoteEditor {
  const editor = inject(QUOTE_EDITOR)
  if (editor === undefined) throw new Error('useQuoteEditor is not provided')
  return editor
}
