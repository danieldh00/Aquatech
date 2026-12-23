import type { Choice, Company, DraftInstallation, Helper, Installation, Part, Post, PostKind } from '@/api/quote-installation'
import { centsToInput, inputToCents, numberToInput } from '@/utils/money'
import { inputToHundredths, inputToInt, UNREADABLE_NUMBER } from '@/utils/number-input'
import { inputToQuantity, quantityToInput } from '@/utils/quantity'

/**
 * The Installatie side of the quote form (ADR 0172): the same data as the API, with every number as the text in its
 * field. A stored number whose text was not touched goes back unchanged, so opening a quote never changes it.
 */

export interface PartForm {
  key: string
  kind: 'artikel' | 'kosten' | 'arbeid'
  article_id: string | null
  code: string
  description: string
  quantity: string
  unit: string
  price: string
  price_manual: boolean
  /** Installation time per unit in minutes. */
  minutes: string
  time_manual: boolean
  note: string
  plan_key: string | null
  /** Left out when the customer sees the contents of the post (Melding: TAK-0410). */
  hidden: boolean
  /** Prepared in the workshop (Melding: TAK-0417). */
  prefab: boolean
  /** The combination and choice field of a template this part belongs to, and its quantity for one unit. */
  row: string | null
  choice: string | null
  per_unit_hundredths: number | null
}

export interface RowForm { key: string; quantity: string }

export interface PostForm {
  kind: PostKind
  situation: string
  situation_text: string
  quantity: string
  unit: string
  /** Time per unit in minutes of a template; empty = the time of the articles. */
  unit_minutes: string
  /** Expected hours; empty = follow the normal hours. */
  expected: string
  expected_stored: number | null
  expected_basis: number | null
  reason: string
  /** Typed amount; empty = the calculated amount. */
  amount: string
  links: string[]
  parts: PartForm[]
  /** Choice fields of the template (Melding: TAK-0367); one row per combination. */
  choices: Choice[]
  time_choice: string | null
  rows: RowForm[]
  /** The customer sees the articles behind the post, without prices or hours (Melding: TAK-0410). */
  show_contents: boolean
}

export interface HelperForm { key: string; name: string; rate: string; tempo: string; days: string }
export interface CompanyForm { key: string; name: string; hourly: boolean; amount: string; hours: string; travel: string }

export interface InstallationForm {
  hourly_rate: string
  correction: string
  /** Hours of the job that are spent in the workshop; empty = none (Melding: TAK-0417). */
  workshop: string
  workshop_stored: number | null
  mode: 'verdelen' | 'regel' | 'niet'
  km: string
  /** Travel time there and back in hours. */
  travel_hours: string
  travel_stored: number | null
  manual: boolean
  installers: string
  days: string
  vans: string
  helpers: HelperForm[]
  companies: CompanyForm[]
  unplaced: PartForm[]
}

/** A key for a new line or part: the server keeps it, so the hours of a part can be found back in its answer. */
export function newKey(): string {
  return Array.from(crypto.getRandomValues(new Uint8Array(10)), (byte) => (byte % 36).toString(36)).join('')
}

/** Typed text as hundredths; empty or unreadable gives null. */
export function inputToNumber(text: string): number | null {
  return inputToCents(text) ?? null
}

/** Hundredths of a minute as hours for a field: 57000 is "9,5". */
export function hoursToInput(minutesHundredths: number | null | undefined): string {
  return minutesHundredths === null || minutesHundredths === undefined ? '' : numberToInput(Math.round(minutesHundredths / 60))
}

/** Typed hours as hundredths of a minute; the stored number when its text was not touched. */
export function inputToHours(text: string, stored: number | null): number | null {
  if (text.trim() === hoursToInput(stored)) return stored
  const hours = inputToNumber(text)
  return hours === null ? null : hours * 60
}

/** Hours with one decimal, to read: "10,0". */
export function formatHours(minutesHundredths: number): string {
  return (minutesHundredths / 6000).toLocaleString('nl-NL', { minimumFractionDigits: 1, maximumFractionDigits: 1 })
}

/** The numbers of the quote form: a quantity, an amount or time, either with a sign, or a whole number. */
type NumberKind = 'quantity' | 'amount' | 'signed' | 'correction' | 'whole'

const READERS: Record<NumberKind, (text: string) => unknown> = {
  quantity: inputToQuantity,
  amount: inputToCents,
  signed: inputToHundredths,
  correction: (text) => inputToHundredths(text.replace(/[+%]/g, '')),
  whole: inputToInt,
}

/** The message under a number field whose text cannot be read; nothing is saved while there is one. */
export function numberError(text: string, kind: NumberKind = 'amount'): string | undefined {
  return READERS[kind](text) === undefined ? UNREADABLE_NUMBER : undefined
}

const anyUnreadable = (fields: [text: string, kind?: NumberKind][]): boolean => fields.some(([text, kind]) => numberError(text, kind) !== undefined)

function whole(text: string): number | null {
  return inputToInt(text) ?? null
}

const text = (value: string): string | null => (value.trim() === '' ? null : value)

export function partForm(part: Part): PartForm {
  return {
    key: part.key,
    kind: part.kind,
    article_id: part.article_id,
    code: part.code ?? '',
    description: part.description,
    quantity: quantityToInput(part.quantity),
    unit: part.unit ?? '',
    price: centsToInput(part.unit_price_cents),
    price_manual: part.price_manual,
    minutes: numberToInput(part.minutes_hundredths),
    time_manual: part.time_manual,
    note: part.note ?? '',
    plan_key: part.plan_key,
    hidden: part.hidden,
    prefab: part.prefab,
    row: part.row,
    choice: part.choice,
    per_unit_hundredths: part.per_unit_hundredths,
  }
}

/** A part that belongs to no combination. */
export const NO_ROW = { row: null, choice: null, per_unit_hundredths: null }

export function blankPart(kind: PartForm['kind']): PartForm {
  return {
    key: newKey(), kind, article_id: null, code: '', description: '', quantity: '1', unit: '', price: '', price_manual: kind !== 'artikel',
    minutes: '', time_manual: kind === 'arbeid', note: '', plan_key: null, hidden: false, prefab: false, ...NO_ROW,
  }
}

/** Whether a part that is sent holds a number that cannot be read. */
/** `timed` says whether the time of a part is on the screen; a hidden field never blocks saving. */
export function hasUnreadablePart(parts: PartForm[], timed: (part: PartForm) => boolean = () => true): boolean {
  return parts.some((part) => part.description.trim() !== '' && anyUnreadable([[part.quantity, 'quantity'], [part.price], [timed(part) ? part.minutes : '']]))
}

/** The parts to send: a part without a description is not filled in yet. */
export function partsToSend(parts: PartForm[]): Part[] {
  return parts.filter((part) => part.description.trim() !== '').map((part) => ({
    key: part.key,
    kind: part.kind,
    article_id: part.article_id,
    code: text(part.code),
    description: part.description,
    quantity: inputToQuantity(part.quantity) ?? '0',
    unit: text(part.unit),
    unit_price_cents: inputToNumber(part.price) ?? 0,
    price_manual: part.price_manual,
    minutes_hundredths: inputToNumber(part.minutes),
    time_manual: part.time_manual,
    note: text(part.note),
    plan_key: part.plan_key,
    hidden: part.hidden,
    prefab: part.prefab,
    row: part.row,
    choice: part.choice,
    per_unit_hundredths: part.per_unit_hundredths,
  }))
}

export function postForm(post: Post): PostForm {
  return {
    kind: post.kind,
    situation: post.situation ?? '',
    situation_text: post.situation_text ?? '',
    quantity: quantityToInput(post.quantity),
    unit: post.unit ?? '',
    unit_minutes: numberToInput(post.unit_minutes_hundredths),
    expected: hoursToInput(post.expected_minutes_hundredths),
    expected_stored: post.expected_minutes_hundredths,
    expected_basis: post.expected_basis_hundredths,
    reason: post.reason ?? '',
    amount: centsToInput(post.amount_cents),
    links: [...post.links],
    parts: post.parts.map(partForm),
    choices: post.choices,
    time_choice: post.time_choice,
    rows: post.rows.map((row) => ({ key: row.key, quantity: numberToInput(row.quantity_hundredths) })),
    show_contents: post.show_contents,
  }
}

export function blankPost(kind: PostKind): PostForm {
  return {
    kind, situation: '', situation_text: '', quantity: '', unit: '', unit_minutes: '', expected: '', expected_stored: null, expected_basis: null,
    reason: '', amount: '', links: [], parts: [], choices: [], time_choice: null, rows: [], show_contents: false,
  }
}

/** Whether the hours of the post count the own time of this article; in a combination only the chosen field does. */
export function countsTime(post: PostForm, part: PartForm): boolean {
  if (part.kind !== 'artikel') return true
  return post.choices.length > 0 ? part.row === null || part.choice === post.time_choice : post.unit_minutes.trim() === ''
}

/** A combination still misses an article in one of the choice fields. */
export function hasOpenChoice(post: PostForm): boolean {
  return post.rows.some((row) => post.choices.some((choice) => !post.parts.some((part) => part.row === row.key && part.choice === choice.key)))
}

/** The fields that only an open post shows. */
export function hasUnreadablePostBody(post: PostForm): boolean {
  const counted = post.choices.length === 0 && (post.kind === 'werk' || post.unit_minutes !== '')
  return anyUnreadable([[counted ? post.quantity : '', 'quantity'], [post.unit_minutes], ...post.rows.map((row): [string] => [row.quantity])])
    || hasUnreadablePart(post.parts, (part) => countsTime(post, part))
}

export function hasUnreadablePost(post: PostForm): boolean {
  return anyUnreadable([[post.expected], [post.amount]]) || hasUnreadablePostBody(post)
}

export function postToSend(post: PostForm): Post {
  const expected = inputToHours(post.expected, post.expected_stored)
  return {
    kind: post.kind,
    situation: text(post.situation),
    situation_text: text(post.situation_text),
    quantity: inputToQuantity(post.quantity) ?? null,
    unit: text(post.unit),
    unit_minutes_hundredths: inputToNumber(post.unit_minutes),
    expected_minutes_hundredths: expected,
    expected_basis_hundredths: expected === null ? null : post.expected_basis,
    reason: text(post.reason),
    amount_cents: inputToNumber(post.amount),
    links: [...post.links],
    parts: partsToSend(post.parts),
    choices: post.choices,
    time_choice: post.time_choice,
    rows: post.rows.map((row) => ({ key: row.key, quantity_hundredths: inputToNumber(row.quantity) ?? 0 })),
    show_contents: post.show_contents,
  }
}

export function helperForm(helper: Helper): HelperForm {
  return { key: helper.key, name: helper.name, rate: centsToInput(helper.cost_rate_cents), tempo: String(helper.tempo_pct), days: helper.days === null ? '' : String(helper.days) }
}

export function hasUnreadableHelper(helpers: HelperForm[]): boolean {
  return helpers.some((helper) => helper.name.trim() !== '' && anyUnreadable([[helper.rate], [helper.tempo, 'whole'], [helper.days, 'whole']]))
}

export function helpersToSend(helpers: HelperForm[]): Helper[] {
  return helpers.filter((helper) => helper.name.trim() !== '').map((helper) => ({
    key: helper.key, name: helper.name, cost_rate_cents: inputToNumber(helper.rate) ?? 0, tempo_pct: Math.min(100, whole(helper.tempo) ?? 0), days: whole(helper.days),
  }))
}

function companyForm(company: Company): CompanyForm {
  return {
    key: company.key, name: company.name, hourly: company.hourly, amount: centsToInput(company.amount_cents),
    hours: numberToInput(company.hours_hundredths), travel: company.travel_cents === 0 ? '' : centsToInput(company.travel_cents),
  }
}

export function blankInstallation(): InstallationForm {
  return {
    hourly_rate: '', correction: '', workshop: '', workshop_stored: null, mode: 'niet', km: '', travel_hours: '', travel_stored: null, manual: false, installers: '', days: '', vans: '',
    helpers: [], companies: [], unplaced: [],
  }
}

export function installationForm(source: Installation | DraftInstallation | null | undefined): InstallationForm {
  if (!source) return blankInstallation()
  const correction = source.correction_bp
  return {
    hourly_rate: centsToInput(source.hourly_rate_cents),
    correction: correction === 0 ? '' : numberToInput(correction),
    workshop: hoursToInput(source.workshop_minutes_hundredths),
    workshop_stored: source.workshop_minutes_hundredths,
    mode: source.travel.mode,
    km: numberToInput(source.travel.km_hundredths),
    travel_hours: hoursToInput(source.travel.minutes_hundredths),
    travel_stored: source.travel.minutes_hundredths,
    manual: source.travel.manual,
    installers: source.travel.installers === null ? '' : String(source.travel.installers),
    days: source.travel.days === null ? '' : String(source.travel.days),
    vans: source.travel.vans === null ? '' : String(source.travel.vans),
    helpers: (source.own_crew?.helpers ?? []).map(helperForm),
    companies: (source.own_crew?.companies ?? []).map(companyForm),
    unplaced: source.unplaced.map(partForm),
  }
}

export function hasUnreadableInstallation(form: InstallationForm, withCrew: boolean): boolean {
  return anyUnreadable([[form.hourly_rate], [form.correction, 'correction'], [form.workshop]])
    || anyUnreadable([[form.travel_hours], [form.installers, 'whole'], [form.days, 'whole']])
    || (form.mode !== 'niet' && anyUnreadable([[form.km], [form.vans, 'whole']]))
    || hasUnreadablePart(form.unplaced)
    || (withCrew && (hasUnreadableHelper(form.helpers)
      || form.companies.some((company) => company.name.trim() !== '' && anyUnreadable([[company.amount], [company.hours], [company.travel]]))))
}

/** `withCrew` only for whoever may see the internal cost; the server leaves the crew alone otherwise. */
export function installationToSend(form: InstallationForm, withCrew: boolean): DraftInstallation {
  const negative = form.correction.trim().startsWith('-')
  const correction = inputToNumber(form.correction.replace(/[-+%\s]/g, '')) ?? 0
  const installers = whole(form.installers)
  return {
    hourly_rate_cents: inputToNumber(form.hourly_rate),
    correction_bp: negative ? -Math.min(10_000, correction) : correction,
    workshop_minutes_hundredths: inputToHours(form.workshop, form.workshop_stored),
    travel: {
      mode: form.mode,
      km_hundredths: inputToNumber(form.km),
      minutes_hundredths: inputToHours(form.travel_hours, form.travel_stored),
      manual: form.manual,
      installers: installers === null || installers === 0 ? null : installers,
      days: whole(form.days),
      vans: whole(form.vans),
    },
    ...(withCrew ? {
      own_crew: {
        helpers: helpersToSend(form.helpers),
        companies: form.companies.filter((company) => company.name.trim() !== '').map((company) => ({
          key: company.key, name: company.name, hourly: company.hourly, amount_cents: inputToNumber(company.amount) ?? 0,
          hours_hundredths: inputToNumber(company.hours) ?? 0, travel_cents: inputToNumber(company.travel) ?? 0,
        })),
      },
    } : {}),
    unplaced: partsToSend(form.unplaced),
  }
}
