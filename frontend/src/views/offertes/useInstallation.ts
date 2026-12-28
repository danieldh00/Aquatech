import { computed, nextTick, reactive, ref, watch, type ComputedRef, type Ref } from 'vue'

import { ApiError } from '@/api/errors'
import {
  LOOSE_LABOUR_KEY, fetchArticleFacts, fetchInstallationTemplates, fetchPlanChanges, fetchTravelTime, postFromTemplate, saveArticleTime,
  type InstallationResult, type InstallationTemplate, type PlanChange, type PostCalc, type QuoteKind,
} from '@/api/quote-installation'
import { applyPlanChanges, fetchQuoteSettings, type ArticleHit, type Quote, type QuotePreview, type QuoteSection, type QuoteSettings } from '@/api/quotes'
import { useSubmit } from '@/composables/useSubmit'
import { can } from '@/session'
import { centsToInput, numberToInput } from '@/utils/money'
import {
  blankInstallation, blankPart, blankPost, countsTime, hasUnreadableInstallation, hasUnreadablePart, hasUnreadablePostBody, helperForm, inputToNumber, installationForm, installationToSend, newKey, NO_ROW, postForm,
  type InstallationForm, type PartForm, type PostForm,
} from './installation-form'
import type { LineForm } from './useQuoteEditor'

/** What the installation part needs from the editor of the quote. */
interface Host {
  form: { kind: QuoteKind; customer_id: string | null; address: string; delivery_same: boolean; delivery_address: string; intro: string; terms: string }
  lines: Ref<LineForm[]>
  filledLines: ComputedRef<LineForm[]>
  quote: Ref<Quote | null>
  preview: Ref<QuotePreview | null>
  locked: ComputedRef<boolean>
  notice: Ref<string | null>
  shippingCode: string
  blankLine: (section: QuoteSection) => LineForm
  change: (action: (current: Quote) => Promise<Quote>, message: string) => Promise<boolean>
  flush: () => Promise<boolean>
}

/** Anything with an installation time: an article in a post, in "Nog in te delen" or on a material line. */
export type Timed = Pick<PartForm, 'article_id' | 'minutes' | 'time_manual'>

/**
 * The Installatie side of the quote editor (ADR 0172, Melding: TAK-0360, TAK-0361, TAK-0362, TAK-0364, TAK-0365,
 * TAK-0366): the kind of quote, posts, labour, travel, the internal crew and "Nog in te delen". Hours and amounts come
 * from the server; this only holds what was typed.
 */
export function useInstallation(host: Host) {
  const { form, lines, filledLines, quote, preview, locked, notice } = host
  const work = reactive<InstallationForm>(blankInstallation())
  const working = useSubmit()

  const isInstallation = computed(() => form.kind === 'installatie')
  /** Cost of the crew and the margin on it: only for whoever may see the nacalculatie (ADR 0171: Beheerder). */
  const seesCrew = computed(() => can('gegevens.nacalculatie'))
  const canSaveTimes = computed(() => can('artikelen.bewerken'))

  const settings = ref<QuoteSettings | null>(null)
  const templates = ref<InstallationTemplate[]>([])
  let loaded = false

  /** Settings and templates, once and only for an Installatie quote. */
  watch(isInstallation, (on) => {
    if (!on || loaded || locked.value) return
    loaded = true
    void fetchQuoteSettings().then((found) => { settings.value = found }).catch(() => { loaded = false })
    void fetchInstallationTemplates().then((found) => { templates.value = found }).catch(() => { loaded = false })
  }, { immediate: true })

  const result = computed<InstallationResult | null>(() => (locked.value ? null : preview.value?.installation?.result) ?? quote.value?.installation?.result ?? null)

  /** The labour line the quote made for loose material lines. A saved line keeps its amount, also after other options were chosen. */
  const looseLabour = computed(() => {
    const loose = result.value?.loose ?? null
    if (loose === null || (!locked.value && preview.value !== null)) return loose
    return { ...loose, amount_cents: quote.value?.lines.find((line) => line.key === LOOSE_LABOUR_KEY)?.amount_cents ?? loose.amount_cents }
  })

  function fillInstallation(source: Quote): void {
    Object.assign(work, installationForm(source.installation))
    selected.value = new Set()
    openPosts.value = new Set()
    customerView.value = false
    // Only a time, typed for the planning while travel is not charged: the kilometres are still to be looked up.
    lookedUp = work.km !== '' || (work.mode !== 'niet' && work.travel_hours !== '') ? workAddress.value : ''
  }

  // --- Posts ---

  const openPosts = ref(new Set<number>())

  /** Shows the message at a field when a part with a number that cannot be read lands in a closed post. */
  function openWhenUnreadable(line: LineForm): void {
    if (line.post !== null && hasUnreadablePostBody(line.post)) openPosts.value = new Set([...openPosts.value, line.id])
  }

  /** A post with a number that cannot be read stays open, so the message at the field stays in sight. */
  function togglePost(line: LineForm): void {
    if (openPosts.value.has(line.id) && line.post !== null && hasUnreadablePostBody(line.post)) return
    const next = new Set(openPosts.value)
    if (!next.delete(line.id)) next.add(line.id)
    openPosts.value = next
  }

  /** The hours and amounts of a post as the server worked them out. */
  function calcOf(line: LineForm): PostCalc | null {
    const index = filledLines.value.indexOf(line)
    if (!locked.value && preview.value !== null) return preview.value.lines[index]?.calc ?? null
    return quote.value?.lines.find((saved) => saved.key === line.key)?.calc ?? null
  }

  function pushPost(name: string, section: QuoteSection, post: PostForm): LineForm {
    const line = host.blankLine(section)
    line.description = name
    line.post = post
    lines.value.push(line)
    openPosts.value = new Set([...openPosts.value, line.id])
    return lines.value[lines.value.length - 1] ?? line
  }

  function addPost(): void {
    pushPost('Nieuwe post', 'post', blankPost('materiaal_werk'))
  }

  /**
   * Labour that belongs to no group: it takes the hours of the fixed material lines that no other labour post counts yet.
   * Never of an option: this post is fixed, so the customer would pay the work of a declined option (Melding: TAK-0443).
   */
  function addLabourPost(): void {
    const taken = new Set(lines.value.flatMap((line) => line.post?.links ?? []))
    const post = blankPost('werk')
    post.links = lines.value.filter((line) => line.section === 'materiaal' && line.article_id !== null && !line.optional && !taken.has(line.key)).map((line) => line.key)
    pushPost('Arbeid', 'arbeid', post)
  }

  const templateChoice = ref('')
  const templateQuantity = ref('1')

  async function addFromTemplate(): Promise<void> {
    const quantity = inputToNumber(templateQuantity.value)
    if (quantity === null) working.error.value = 'Typ een geldig aantal eenheden.'
    if (templateChoice.value === '' || quantity === null) return
    await working.run(async () => {
      const made = await postFromTemplate(templateChoice.value, { quantity: String(quantity / 100), customer_id: form.customer_id })
      pushPost(made.name, 'post', postForm(made.post))
    })
  }

  /** A post copied inside this quote, with keys of its own. */
  function copyPost(line: LineForm): void {
    if (line.post === null) return
    const post: PostForm = { ...line.post, links: [], rows: line.post.rows.map((row) => ({ ...row })), parts: line.post.parts.map((part) => ({ ...part, key: newKey(), plan_key: null })) }
    const copy = pushPost(`${line.description} (kopie)`, line.section, post)
    copy.note = line.note
  }

  function setPostKind(line: LineForm, kind: string): void {
    if (line.post === null || (kind !== 'werk' && kind !== 'materiaal_werk')) return
    line.post.kind = kind
    // "Alleen werk" has no articles: they wait in "Nog in te delen" instead of getting lost.
    if (kind === 'werk') {
      const parts = line.post.parts.map((part) => ({ ...part, ...NO_ROW }))
      work.unplaced.push(...parts.filter((part) => part.kind === 'artikel'))
      Object.assign(line.post, { parts: parts.filter((part) => part.kind !== 'artikel'), choices: [], time_choice: null, rows: [] })
    }
  }

  /** A typed number of hours keeps the normal hours of that moment, so a later change of the calculation shows. */
  function typeExpected(line: LineForm, hours: string): void {
    if (line.post === null) return
    line.post.expected = hours
    line.post.expected_stored = null
    line.post.expected_basis = hours.trim() === '' ? null : (calcOf(line)?.normal_minutes_hundredths ?? null)
  }

  function resetExpected(line: LineForm): void {
    if (line.post === null) return
    Object.assign(line.post, { expected: '', expected_stored: null, expected_basis: null, reason: '' })
  }

  function addPart(line: LineForm, kind: 'kosten' | 'arbeid'): void {
    line.post?.parts.push(blankPart(kind))
  }

  function articlePart(hit: ArticleHit): PartForm {
    return { ...blankPart('artikel'), ...articleFields(hit) }
  }

  function articleFields(hit: Pick<ArticleHit, 'id' | 'code' | 'name' | 'unit' | 'unit_price_cents' | 'minutes_hundredths'>): Partial<PartForm> {
    return {
      article_id: hit.id, code: hit.code ?? '', description: hit.name, unit: hit.unit ?? '', price: centsToInput(hit.unit_price_cents), price_manual: false,
      minutes: numberToInput(hit.minutes_hundredths), time_manual: false,
    }
  }

  function addArticle(line: LineForm, hit: ArticleHit): void {
    line.post?.parts.push(articlePart(hit))
  }

  function removePart(line: LineForm, key: string): void {
    if (line.post !== null) line.post.parts = line.post.parts.filter((part) => part.key !== key)
  }

  // --- Stock per article ---

  /** Free stock per article in the posts (Melding: TAK-0361), asked once per article. */
  const stock = reactive(new Map<string, number | null>())

  watch(() => [...new Set(lines.value.flatMap((line) => line.post?.parts ?? []).map((part) => part.article_id))].filter((id) => id !== null).join(), () => {
    if (!isInstallation.value || locked.value || !can('voorraad.inzien')) return
    const unknown = lines.value.flatMap((line) => line.post?.parts ?? []).map((part) => part.article_id).filter((id) => id !== null && !stock.has(id)) as string[]
    if (unknown.length === 0) return
    for (const id of unknown) stock.set(id, null)
    // Extra information: without an answer the quote works the same.
    fetchArticleFacts(unknown, form.customer_id, 'installatie').then((facts) => {
      for (const [id, fact] of facts) stock.set(id, fact.stock)
    }).catch(() => { for (const id of unknown) stock.delete(id) })
  })

  function stockOf(part: PartForm): number | null {
    return part.article_id === null ? null : (stock.get(part.article_id) ?? null)
  }

  // --- Installation time per article ---

  /** Every place on this quote that shows the time of an article. */
  function timedOf(articleId: string): Timed[] {
    return [...lines.value, ...lines.value.flatMap((line) => line.post?.parts ?? []), ...work.unplaced].filter((timed) => timed.article_id === articleId)
  }

  /** A time typed on the quote: the default of an article that had none, otherwise only for this quote. */
  async function typeTime(target: Timed): Promise<void> {
    target.time_manual = true
    const minutes = inputToNumber(target.minutes)
    if (minutes === null || target.article_id === null || !canSaveTimes.value) return
    await storeTime(target, target.article_id, minutes, false)
  }

  async function saveTimeAsDefault(target: Timed): Promise<void> {
    const minutes = inputToNumber(target.minutes)
    if (minutes !== null && target.article_id !== null) await storeTime(target, target.article_id, minutes, true)
  }

  async function storeTime(target: Timed, articleId: string, minutes: number, replace: boolean): Promise<void> {
    await working.run(async () => {
      if (!(await saveArticleTime(articleId, minutes, replace))) return
      target.time_manual = false
      for (const timed of timedOf(articleId)) if (!timed.time_manual) timed.minutes = numberToInput(minutes)
      notice.value = 'Opgeslagen als standaard voor dit artikel.'
    })
  }

  function lacksTime(timed: Timed & { kind?: string }): boolean {
    return timed.article_id !== null && timed.minutes.trim() === ''
  }

  /** Opens the first article without an installation time and puts the cursor in its field. */
  async function goToMissing(): Promise<void> {
    for (const line of lines.value) {
      const part = line.section === 'materiaal' && lacksTime(line) ? line : line.post?.parts.find((candidate) => candidate.kind === 'artikel' && lacksTime(candidate) && line.post !== null && countsTime(line.post, candidate))
      if (part === undefined) continue
      if (line.post !== null) openPosts.value = new Set([...openPosts.value, line.id])
      await nextTick()
      const field = document.getElementById(timeFieldId(part.key))
      field?.closest('details')?.setAttribute('open', '')
      field?.scrollIntoView({ block: 'center' })
      field?.focus()
      return
    }
  }

  function timeFieldId(key: string): string {
    return `qt-tijd-${key}`
  }

  // --- "Nog in te delen" ---

  const selected = ref(new Set<string>())

  /** The posts a part can go to; an article never fits in a post with work only. */
  function placeOptions(parts: PartForm[]): { value: string; label: string }[] {
    const withArticle = parts.some((part) => part.kind === 'artikel')
    return lines.value
      .filter((line) => line.post !== null && (!withArticle || line.post.kind === 'materiaal_werk'))
      .map((line) => ({ value: String(line.id), label: line.description || 'Post zonder naam' }))
  }

  const selectedParts = computed(() => work.unplaced.filter((part) => selected.value.has(part.key)))

  function toggleSelected(key: string): void {
    const next = new Set(selected.value)
    if (!next.delete(key)) next.add(key)
    selected.value = next
  }

  /** Puts parts under an existing post (its line id) or a new one with this name. */
  function place(parts: PartForm[], target: { line: string } | { name: string }): void {
    if (parts.length === 0) return
    const line = 'name' in target ? pushPost(target.name.trim() || 'Nieuwe post', 'post', blankPost('materiaal_werk')) : lines.value.find((candidate) => String(candidate.id) === target.line)
    if (!line?.post) return
    const keys = new Set(parts.map((part) => part.key))
    line.post.parts.push(...parts)
    openWhenUnreadable(line)
    work.unplaced = work.unplaced.filter((part) => !keys.has(part.key))
    selected.value = new Set([...selected.value].filter((key) => !keys.has(key)))
  }

  /** Moves a part of a post to another post, or back to "Nog in te delen" with an empty target. */
  function movePart(from: LineForm, part: PartForm, target: string): void {
    removePart(from, part.key)
    Object.assign(part, NO_ROW)
    if (target === '') {
      const same = part.plan_key === null ? undefined : work.unplaced.find((waiting) => waiting.plan_key === part.plan_key)
      if (same === undefined || hasUnreadablePart([same, part])) work.unplaced.push(part)
      else same.quantity = numberToInput((inputToNumber(same.quantity) ?? 0) + (inputToNumber(part.quantity) ?? 0))
      return
    }
    const to = lines.value.find((line) => String(line.id) === target)
    if (!to?.post) return
    to.post.parts.push(part)
    openWhenUnreadable(to)
  }

  /** Splits a quantity in two rows; false when the number does not fit. */
  function splitPart(list: PartForm[], part: PartForm, quantity: string): boolean {
    const total = inputToNumber(part.quantity) ?? 0
    const off = inputToNumber(quantity)
    if (off === null || off <= 0 || off >= total) return false
    part.quantity = numberToInput(total - off)
    list.splice(list.indexOf(part) + 1, 0, { ...part, key: newKey(), quantity: numberToInput(off) })
    return true
  }

  /** Links a part of the plan to an article of our own. */
  function linkArticle(part: PartForm, hit: ArticleHit): void {
    Object.assign(part, articleFields(hit))
  }

  /** "Voorstel indelen": one post per main category; work without an article gets a post of its own. */
  async function suggestPlaces(): Promise<void> {
    await working.run(async () => {
      const facts = await fetchArticleFacts(work.unplaced.map((part) => part.article_id).filter((id) => id !== null), form.customer_id, 'installatie')
      const groups = new Map<string, PartForm[]>()
      for (const part of work.unplaced) {
        const name = part.kind !== 'artikel' ? 'Aansluiten en inregelen' : ((part.article_id === null ? null : facts.get(part.article_id)?.category) ?? 'Overig materiaal')
        groups.set(name, [...(groups.get(name) ?? []), part])
      }
      for (const [name, parts] of groups) {
        const existing = lines.value.find((line) => line.post?.kind === 'materiaal_werk' && line.description.trim().toLowerCase() === name.toLowerCase())
        place(parts, existing === undefined ? { name } : { line: String(existing.id) })
      }
      openPosts.value = new Set()
    })
  }

  // --- "Bijwerken uit plan" ---

  const planChanges = ref<PlanChange[] | null>(null)
  const planOpen = ref(false)

  async function askPlanUpdate(): Promise<void> {
    if (!(await host.flush())) return
    const current = quote.value
    if (current === null) return
    const ok = await working.run(async () => {
      planChanges.value = await fetchPlanChanges(current.id)
    })
    if (ok) planOpen.value = true
  }

  async function confirmPlanUpdate(): Promise<void> {
    const ok = await host.change((current) => applyPlanChanges(current.id), 'De offerte is bijgewerkt uit het plan.')
    if (ok) planOpen.value = false
  }

  // --- Travel ---

  const workAddress = computed(() => (form.delivery_same ? form.address : form.delivery_address).trim())
  const travelMessage = ref('')
  const travelBusy = ref(false)
  /** The address the kilometres on the form belong to. */
  let lookedUp = ''
  let travelTimer: ReturnType<typeof setTimeout> | undefined
  /** What was typed since the lookup was planned or started: that value is newer than the answer (Melding: TAK-0448). */
  const typed = { km: false, travel_hours: false }

  /** Asks distance and time by road; a typed value is only replaced when the user asks for it (not `automatic`). */
  async function lookUpTravel(automatic = false): Promise<void> {
    const address = workAddress.value
    if (address === '') {
      travelMessage.value = 'Vul eerst het adres van de klant of het werkadres in.'
      return
    }
    if (!automatic) Object.assign(typed, { km: false, travel_hours: false })
    travelBusy.value = true
    try {
      const answer = await fetchTravelTime(address)
      if (address !== workAddress.value) return
      lookedUp = address
      if (typed.km) return
      travelMessage.value = answer.message
      if (answer.travel === null) return
      if (typed.travel_hours || (automatic && work.km === '' && work.travel_hours !== '')) {
        Object.assign(work, { km: numberToInput(answer.travel.km_hundredths), manual: true })
        return
      }
      Object.assign(work, { km: numberToInput(answer.travel.km_hundredths), travel_hours: '', travel_stored: answer.travel.minutes_hundredths, manual: false })
      work.travel_hours = numberToInput(Math.round(answer.travel.minutes_hundredths / 60))
    } catch (error) {
      travelMessage.value = error instanceof ApiError ? error.userMessage : 'Afstand opzoeken lukt nu niet. Vul afstand en reistijd zelf in.'
    } finally {
      travelBusy.value = false
    }
  }

  watch([() => work.mode, workAddress, isInstallation], () => {
    clearTimeout(travelTimer)
    // Not charged: only a trip that was looked up before follows the address, nothing is looked up unasked.
    if (work.mode === 'niet' && work.km === '') return
    if (!isInstallation.value || locked.value || work.manual || workAddress.value === '' || workAddress.value === lookedUp) return
    Object.assign(typed, { km: false, travel_hours: false })
    travelTimer = setTimeout(() => void lookUpTravel(true), 800)
  })

  function typeTravel(field: 'km' | 'travel_hours', value: string): void {
    typed[field] = true
    if (field === 'km') clearTimeout(travelTimer)
    work[field] = value
    if (field === 'travel_hours') work.travel_stored = null
    // A time for the planning alone does not stop looking up the kilometres once travel is charged.
    if (work.mode !== 'niet' || work.km !== '') work.manual = true
  }

  /** A fixed call-out fee next to travel costs counts the trip twice. */
  const callOutLine = computed(() => (work.mode === 'niet' ? undefined : lines.value.find((line) => /voorrij/i.test(line.description))))

  // --- Crew ---

  function addHelper(key: string): void {
    const known = settings.value?.helpers?.find((helper) => helper.key === key)
    work.helpers.push(known === undefined ? { key: newKey(), name: '', rate: '', tempo: '50', days: '' } : { ...helperForm(known), key: newKey() })
  }

  function addCompany(): void {
    work.companies.push({ key: newKey(), name: '', hourly: false, amount: '', hours: '', travel: '' })
  }

  // --- Kind of quote ---

  const kindTarget = ref<QuoteKind | null>(null)
  /** The lines that do not fit on a Handel quote, by name. */
  const kindRemoves = ref<string[]>([])
  const kindStep = ref<'remove' | 'prices' | null>(null)

  function fitsTrade(line: LineForm): boolean {
    return line.code === host.shippingCode || (line.section === 'materiaal' && (line.article_id !== null || line.code.trim() !== ''))
  }

  function chooseKind(target: QuoteKind): void {
    if (target === form.kind) return
    kindTarget.value = target
    kindRemoves.value = target === 'handel'
      ? [...new Set(lines.value.filter((line) => !fitsTrade(line) && line.description.trim() !== '').map((line) => line.description)), ...(work.unplaced.length > 0 ? [`Nog in te delen (${String(work.unplaced.length)})`] : [])]
      : []
    if (kindRemoves.value.length > 0) kindStep.value = 'remove'
    else askPrices()
  }

  /** Every calculated article price that stays on the quote; a typed price is left alone. */
  function pricedByServer(target: QuoteKind | null): { article_id: string | null; price: string }[] {
    const all = target === 'handel' ? lines.value.filter(fitsTrade) : [...lines.value, ...lines.value.flatMap((line) => line.post?.parts ?? []), ...work.unplaced]
    return all.filter((item) => item.article_id !== null && !item.price_manual)
  }

  function askPrices(): void {
    if (pricedByServer(kindTarget.value).length > 0) kindStep.value = 'prices'
    else void finishKind(false)
  }

  async function finishKind(recalculate: boolean): Promise<void> {
    const target = kindTarget.value
    if (target === null) return
    const ok = await working.run(async () => {
      if (recalculate) {
        const items = pricedByServer(target)
        const facts = await fetchArticleFacts(items.map((item) => item.article_id ?? ''), form.customer_id, target)
        for (const item of items) {
          const fact = facts.get(item.article_id ?? '')
          if (fact !== undefined) item.price = centsToInput(fact.unit_price_cents)
        }
      }
      // Another customer on the same kind of quote: only the prices follow.
      if (target === form.kind) return
      await swapTexts(form.kind, target)
      if (target === 'handel') {
        lines.value = lines.value.filter(fitsTrade)
        Object.assign(work, blankInstallation())
      } else {
        // Shipping costs belong to delivering goods: an installation has travel costs instead.
        lines.value = lines.value.filter((line) => line.code !== host.shippingCode)
      }
      form.kind = target
    })
    if (ok) {
      kindStep.value = null
      kindTarget.value = null
    }
  }

  /** The default intro and terms follow the kind; a text that was changed stays. */
  async function swapTexts(from: QuoteKind, to: QuoteKind): Promise<void> {
    settings.value ??= await fetchQuoteSettings()
    const texts = settings.value
    const of = (kind: QuoteKind) => (kind === 'installatie' ? { intro: texts.intro ?? '', terms: texts.terms ?? '' } : { intro: texts.trade_intro ?? '', terms: texts.trade_terms ?? '' })
    if (form.intro === of(from).intro) form.intro = of(to).intro
    if (form.terms === of(from).terms) form.terms = of(to).terms
  }

  function cancelKind(): void {
    kindStep.value = null
    kindTarget.value = null
  }

  /**
   * An empty quote takes the default kind of the customer that is picked. Otherwise the calculated prices are those of the
   * customer before (price agreements, discounts), so the same question as for another kind follows.
   */
  function followCustomer(kind: QuoteKind | undefined): void {
    if (filledLines.value.length > 0 || work.unplaced.length > 0) {
      if (pricedByServer(form.kind).length === 0) return
      kindTarget.value = form.kind
      kindStep.value = 'prices'
    } else if (kind !== undefined && kind !== form.kind) {
      chooseKind(kind)
    }
  }

  /** "Wat de klant ziet": the quote with post names and amounts only. */
  const customerView = ref(false)

  return {
    work, working, isInstallation, seesCrew, canSaveTimes, settings, templates, result, looseLabour, fillInstallation,
    draftInstallation: () => installationToSend(work, seesCrew.value),
    hasUnreadable: () => hasUnreadableInstallation(work, seesCrew.value),
    openPosts, togglePost, calcOf, addPost, addLabourPost, templateChoice, templateQuantity, addFromTemplate, copyPost, setPostKind, typeExpected, resetExpected,
    addPart, addArticle, articleFields, removePart, stockOf, typeTime, saveTimeAsDefault, lacksTime, goToMissing, timeFieldId,
    selected, selectedParts, toggleSelected, placeOptions, place, movePart, splitPart, linkArticle, suggestPlaces,
    planChanges, planOpen, askPlanUpdate, confirmPlanUpdate,
    travelMessage, travelBusy, lookUpTravel, typeTravel, callOutLine, workAddress,
    addHelper, addCompany,
    kindTarget, kindRemoves, kindStep, chooseKind, askPrices, finishKind, cancelKind, followCustomer,
    customerView,
    stopTravel: () => { clearTimeout(travelTimer) },
  }
}
