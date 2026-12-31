import * as z from 'zod/mini'

import { partKind } from '@/part'
import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'
import { planDrawingSchema } from './plan-drawing'
import { helperSchema, installationSchema, lineWorkShape, LOOSE_LABOUR_KEY, postCalcSchema, postContentSchema, QUOTE_KINDS, TRAVEL_KEY, type DraftInstallation, type Post, type QuoteKind } from './quote-installation'
import { paymentPlanSchema, type PlanDraft } from './payment-plans'
import { sensitiveNullable, sensitiveNumber } from './sensitive'

/**
 * Quotes (ADR 0070): list, draft, share link, mail, status, copy, archive, invoices and settings, plus the public
 * page of a customer. Every amount and total comes from the API in cents; the screen never calculates money itself,
 * it asks `/api/quotes/preview` (or `/api/public/quote/preview`).
 */

export const QUOTE_STATUSES = ['concept', 'verzonden', 'akkoord', 'afgewezen'] as const
export type QuoteStatus = (typeof QUOTE_STATUSES)[number]

/** `post` = Installatieposten (ADR 0172), only on an Installatie quote. */
export const SECTIONS = ['materiaal', 'arbeid', 'post', 'overig'] as const
export type QuoteSection = (typeof SECTIONS)[number]
export const SECTION_LABELS: Record<QuoteSection, string> = { materiaal: 'Materiaal', arbeid: 'Arbeid', post: 'Installatieposten', overig: 'Overig' }

export const VAT_RATES = [21, 9, 0] as const
export const PER_PAGE = 50

const summarySchema = z.object({
  id: z.guid(),
  number: z.string(),
  status: z.enum(QUOTE_STATUSES),
  status_label: z.string(),
  kind: z.enum(QUOTE_KINDS),
  title: z.nullable(z.string()),
  customer_id: z.nullable(z.guid()),
  customer_name: z.string(),
  /** `webshop` for a quote request from the webshop, empty for a quote an employee made. */
  source: z.optional(z.nullable(z.string())),
  quote_date: z.string(),
  valid_until: z.nullable(z.string()),
  expired: z.boolean(),
  excl_cents: sensitiveNumber(),
  total_cents: sensitiveNumber(),
  owner: z.nullable(z.object({ id: z.guid(), name: z.string() })),
  sent_at: z.nullable(z.string()),
  viewed_at: z.nullable(z.string()),
  responded_at: z.nullable(z.string()),
  archived_at: z.nullable(z.string()),
  deleted_at: z._default(z.nullable(z.string()), null),
  invoiced: z.boolean(),
  created_at: z.nullable(z.string()),
  updated_at: z.nullable(z.string()),
})
export type QuoteSummary = z.infer<typeof summarySchema>

const customerSchema = z.object({
  name: z.optional(z.nullable(z.string())),
  contact: z.optional(z.nullable(z.string())),
  address: z.optional(z.nullable(z.string())),
  email: z.optional(z.nullable(z.string())),
  phone: z.optional(z.nullable(z.string())),
  vat_number: z.optional(z.nullable(z.string())),
})
export type QuoteCustomer = z.infer<typeof customerSchema>

const lineSchema = z.object({
  id: z.string(),
  key: z.string(),
  section: z.enum(SECTIONS),
  section_label: z.string(),
  article_id: z.nullable(z.string()),
  code: z.nullable(z.string()),
  description: z.string(),
  quantity: z.string(),
  unit: z.nullable(z.string()),
  unit_price_cents: sensitiveNumber(),
  /** Discount per unit on this line (Melding: TAK-0079): `pct` in basis points or `amount` in cents; the unit price stays gross. */
  discount_type: z.optional(z.enum(['pct', 'amount'])),
  discount_bp: z.optional(z.int()),
  discount_cents: z.optional(z.int()),
  net_unit_price_cents: z.optional(z.int()),
  amount_cents: sensitiveNumber(),
  vat_rate: z.int(),
  optional: z.boolean(),
  selected: z.boolean(),
  note: z.nullable(z.string()),
  note_checked: z.boolean(),
  price_manual: z.optional(z.boolean()),
  travel_share_cents: z.optional(z.int()),
  ...lineWorkShape,
})
export type QuoteLine = z.infer<typeof lineSchema>

const vatRowSchema = z.object({ rate: z.int(), excl_cents: sensitiveNumber(), vat_cents: sensitiveNumber() })
const sectionTotalSchema = z.object({ section: z.string(), label: z.string(), amount_cents: sensitiveNumber() })

const depositSchema = z.object({ on: z.boolean(), type: z.enum(['pct', 'amount']), bp: z.int(), cents: z.int() })

const shareSchema = z.object({
  active: z.boolean(),
  url: z.nullable(z.string()),
  shared_at: z.nullable(z.string()),
  viewed_at: z.nullable(z.string()),
  last_viewed_at: z.nullable(z.string()),
  view_count: z.int(),
})

const acceptanceSchema = z.object({
  answer: z.enum(['akkoord', 'afgewezen']),
  name: z.string(),
  at: z.string(),
  via: z.string(),
  signature: z.nullable(z.string()),
  reason: z.nullable(z.string()),
  total_cents: sensitiveNumber(),
  options: z.array(z.string()),
})

export const quoteSchema = z.extend(summarySchema, {
  reference: z.nullable(z.string()),
  customer: customerSchema,
  delivery_same: z.boolean(),
  delivery_address: z.nullable(z.string()),
  intro: z.nullable(z.string()),
  terms: z.nullable(z.string()),
  internal_note: z.nullable(z.string()),
  discount_type: z.enum(['pct', 'amount']),
  discount_bp: z.int(),
  discount_cents: sensitiveNumber(),
  discount_note: z.nullable(z.string()),
  payment_days: z.nullable(z.int()),
  language: z.string(),
  vat_reverse_charge: z.boolean(),
  /** The customer has an approved foreign VAT number, so the choice "Btw verlegd" shows (TAK-0434). */
  reverse_charge_allowed: z.optional(z.boolean()),
  layout: z.enum(['specificatie', 'totaal']),
  deposit: depositSchema,
  /** The payment moments (ADR 0176): internal, null without. */
  payment_plan: z._default(z.nullable(paymentPlanSchema), null),
  deposit_amount_cents: sensitiveNumber(),
  plan_id: z.nullable(z.string()),
  plan_title: z.nullable(z.string()),
  subtotal_cents: sensitiveNumber(),
  discount_total_cents: sensitiveNumber(),
  vat_cents: sensitiveNumber(),
  vat: z.array(vatRowSchema),
  sections: z.array(sectionTotalSchema),
  lines: z.array(lineSchema),
  installation: z.optional(z.nullable(installationSchema)),
  share: shareSchema,
  sent_to: sensitiveNullable(z.string()),
  send_error: z.nullable(z.string()),
  /** The customer asked for a new quote after this one expired. */
  renewal_requested_at: z._default(z.nullable(z.string()), null),
  /** The reminders of this quote; null while the function is off. */
  follow_up: z._default(z.nullable(z.object({ last_at: z.nullable(z.string()), next_on: z.nullable(z.string()), off: z.boolean() })), null),
  acceptance: z.nullable(acceptanceSchema),
  /** Whether this kind of quote has general terms (PDF); without them the send dialog warns. */
  terms_file_set: z._default(z.boolean(), true),
  locked: z.boolean(),
  /** Fingerprint of the content as it was read; goes back with a save, so another person's changes are not overwritten. */
  draft_version: z.optional(z.string()),
  invoices: z.array(z.object({ id: z.guid(), number: z.nullable(z.string()), status: z.string(), kind: z.string(), total_cents: sensitiveNumber(), deposit: z.boolean(), instalment: z._default(z.boolean(), false) })),
  can_invoice: z.boolean(),
  can_deposit_invoice: z.boolean(),
})
export type Quote = z.infer<typeof quoteSchema>

/** The figures above the overview, over everything the filters select. */
const statsSchema = z.object({ open_cents: sensitiveNumber(), open_count: z.int(), won_cents: sensitiveNumber(), won_count: z.int() })
export type QuoteStats = z.infer<typeof statsSchema>

const pageSchema = z.object({
  data: z.array(summarySchema),
  total: z.int().check(z.nonnegative()),
  page: z.int().check(z.positive()),
  per_page: z.int().check(z.positive()),
  stats: statsSchema,
})
export type QuotePage = z.infer<typeof pageSchema>

const marginLineSchema = z.object({
  counted: z.boolean(),
  margin: z.nullable(z.object({ cost_cents: sensitiveNumber(), margin_cents: sensitiveNumber(), margin_bp: sensitiveNullable(z.int()), low: z.boolean() })),
})
const marginSchema = z.object({
  lines: z.array(marginLineSchema),
  unknown: z.array(z.string()),
  revenue_cents: sensitiveNumber(),
  cost_cents: sensitiveNumber(),
  margin_cents: sensitiveNumber(),
  margin_bp: sensitiveNullable(z.int()),
  min_margin_bp: sensitiveNumber(),
  low: z.boolean(),
  known_lines: z.int(),
})
export type QuoteMargin = z.infer<typeof marginSchema>

const previewSchema = z.object({
  subtotal_cents: sensitiveNumber(),
  discount_total_cents: sensitiveNumber(),
  excl_cents: sensitiveNumber(),
  vat_cents: sensitiveNumber(),
  total_cents: sensitiveNumber(),
  vat: z.array(vatRowSchema),
  sections: z.array(sectionTotalSchema),
  deposit_amount_cents: sensitiveNumber(),
  instalments: z._default(z.array(z.object({ amount_cents: sensitiveNumber() })), []),
  lines: z.array(z.object({ amount_cents: sensitiveNumber(), travel_share_cents: z.optional(z.int()), calc: z.optional(z.nullable(postCalcSchema)), contents: z._default(z.array(postContentSchema), []) })),
  installation: z.optional(z.nullable(installationSchema)),
  /** Internal, never part of a quote; only with the right to margins and the module Nacalculatie. */
  margin: z.optional(marginSchema),
})
export type QuotePreview = z.infer<typeof previewSchema>

/** The preview of the customer page: a line has no amount when the quote shows only the total. */
const publicPreviewSchema = z.extend(previewSchema, { lines: z.array(z.object({ amount_cents: sensitiveNullable(z.int()) })) })
export type PublicQuotePreview = z.infer<typeof publicPreviewSchema>

const mailDraftSchema = z.object({ to: z.nullable(z.string()), subject: z.string(), text: z.string() })
export type MailDraft = z.infer<typeof mailDraftSchema>

const customerHitSchema = z.object({
  id: z.guid(),
  name: z.string(),
  company_name: z.nullable(z.string()),
  contact: z.nullable(z.string()),
  email: sensitiveNullable(z.string()),
  phone: sensitiveNullable(z.string()),
  address: z.nullable(z.string()),
  payment_days: z.nullable(z.int()),
  language: z.nullable(z.string()),
  vat_number: z.nullable(z.string()),
  vat_valid: z.boolean(),
  quote_kind: z.optional(z.enum(QUOTE_KINDS)),
})
export type CustomerHit = z.infer<typeof customerHitSchema>

const articleHitSchema = z.object({
  id: z.string(),
  code: z.nullable(z.string()),
  name: z.string(),
  unit: z.nullable(z.string()),
  unit_price_cents: sensitiveNumber(),
  vat_rate: z.int(),
  minutes_hundredths: z.optional(z.nullable(z.int())),
})
export type ArticleHit = z.infer<typeof articleHitSchema>

export const settingsSchema = z.object({
  number_prefix: z.string(),
  valid_days: z.int(),
  hourly_rate_cents: sensitiveNumber(),
  hourly_cost_cents: sensitiveNullable(z.int()),
  min_margin_bp: sensitiveNullable(z.int()),
  markup_bp: sensitiveNumber(),
  vat_rate: z.int(),
  call_out_cents: sensitiveNumber(),
  intro: z.nullable(z.string()),
  terms: z.nullable(z.string()),
  mail_subject: z.nullable(z.string()),
  mail_text: z.nullable(z.string()),
  deposit_invoice: z.boolean(),
  title: z.string(),
  trade_title: z.string(),
  trade_intro: z.nullable(z.string()),
  trade_terms: z.nullable(z.string()),
  trade_mail_subject: z.nullable(z.string()),
  trade_mail_text: z.nullable(z.string()),
  terms_line: z.nullable(z.string()),
  trade_terms_line: z.nullable(z.string()),
  departure_address: z.string(),
  km_rate_cents: sensitiveNullable(z.int()),
  travel_rate_cents: sensitiveNullable(z.int()),
  day_hours_hundredths: z.int(),
  installers_per_van: z.int(),
  default_installers: z.int(),
  travel_in_day: z.boolean(),
  /** Left out for whoever may not see the nacalculatie. */
  helpers: z.optional(z.array(helperSchema)),
})
export type QuoteSettings = z.infer<typeof settingsSchema>

export interface DraftLine {
  key?: string
  article_id?: string | null
  code?: string | null
  description: string
  quantity: string
  unit?: string | null
  unit_price_cents: number
  discount_type?: 'pct' | 'amount'
  discount_bp?: number
  discount_cents?: number
  vat_rate: number
  section: QuoteSection
  optional?: boolean
  selected?: boolean
  note?: string | null
  note_checked?: boolean
  /** The price was typed: another customer or kind of quote leaves it alone. */
  price_manual?: boolean
  minutes_hundredths?: number | null
  time_manual?: boolean
  prefab?: boolean
  post?: Post | null
}

export interface Draft {
  kind?: QuoteKind
  installation?: DraftInstallation
  customer_id?: string | null
  title?: string | null
  quote_date?: string | null
  valid_until?: string | null
  reference?: string | null
  customer?: QuoteCustomer
  delivery_same?: boolean
  delivery_address?: string | null
  intro?: string | null
  terms?: string | null
  internal_note?: string | null
  discount_type?: 'pct' | 'amount'
  discount_bp?: number
  discount_cents?: number
  discount_note?: string | null
  payment_days?: number | null
  language?: 'nl' | 'en'
  vat_reverse_charge?: boolean
  layout?: 'specificatie' | 'totaal'
  deposit?: { on: boolean; type: 'pct' | 'amount'; bp: number; cents: number }
  /** Left out on a new quote: the default schedule of its kind. */
  payment_plan?: PlanDraft | null
  lines: DraftLine[]
}

/** `verwijderd` shows the deleted quotes only (right `offertes.volledig`). */
export type ArchiveMode = 'verberg' | 'toon' | 'alleen' | 'verwijderd'

/** A status, or a state that follows from the dates and from what was made of the quote (server: QuoteStates). */
export type QuoteStatusFilter = QuoteStatus | 'verloopt' | 'verlopen' | 'opvolgen' | ''

export interface QuoteQuery {
  search?: string
  status?: QuoteStatusFilter
  /** Only the quote requests from the webshop. */
  source?: 'webshop' | ''
  kind?: QuoteKind | ''
  archived?: boolean
  /** Hide, also show or only show the archive (default hide). */
  archive?: ArchiveMode
  /** Quotes of all users (default for a user who may see them) or only the own ones. */
  all?: boolean
  /** A sortable column of the overview and its direction (default: newest first). */
  sort?: { key: string; direction: 'asc' | 'desc' }
  page?: number
}

const base = '/api/quotes'
const one = (id: string): string => `${base}/${encodeURIComponent(id)}`

export function quotesPath(query: QuoteQuery = {}): string {
  const params = new URLSearchParams()
  const search = query.search?.trim() ?? ''
  if (search !== '') params.set('search', search)
  if (query.status) params.set('status', query.status)
  if (query.source) params.set('source', query.source)
  if (query.kind) params.set('kind', query.kind)
  params.set('archived', query.archived === true ? '1' : '0')
  if (query.archive !== undefined) params.set('archive', query.archive)
  if (query.all !== undefined) params.set('all', query.all ? '1' : '0')
  if (query.sort !== undefined) {
    params.set('sort', query.sort.key)
    params.set('dir', query.sort.direction)
  }
  params.set('page', String(query.page ?? 1))
  return `${base}?${params.toString()}`
}

export function fetchQuotes(query: QuoteQuery = {}, client: ApiClient = api, signal?: AbortSignal): Promise<QuotePage> {
  return client.request(quotesPath(query), { schema: pageSchema, signal })
}

/** A concept quote from an approved plan (the planner's "Offerte maken" and the plan picker of the overview). */
export function createQuoteFromPlan(planId: string, client: ApiClient = api): Promise<Quote> {
  return client.request(`${base}/from-plan`, { method: 'POST', body: { plan_id: planId }, schema: quoteSchema })
}

export function fetchQuote(id: string, client: ApiClient = api, signal?: AbortSignal): Promise<Quote> {
  return client.request(one(id), { schema: quoteSchema, signal })
}

/** Creates a quote. With `idempotencyKey` a repeated tap (or a retry after a lost answer) never makes a second quote. */
export function createQuote(draft: Draft, client: ApiClient = api, idempotencyKey?: string): Promise<Quote> {
  const headers = idempotencyKey === undefined ? undefined : { 'Idempotency-Key': idempotencyKey }
  return client.request(base, { method: 'POST', body: draft, schema: quoteSchema, headers })
}

/** Saves a quote; one that somebody else changed after `version` was read gives a 409 `changed_elsewhere`. */
export function updateQuote(id: string, draft: Draft, version?: string, client: ApiClient = api): Promise<Quote> {
  return client.request(one(id), { method: 'PUT', body: { ...draft, draft_version: version }, schema: quoteSchema })
}

/** Deleting an accepted quote needs its number as confirmation (409 `confirm_required` otherwise). */
export function deleteQuote(id: string, confirm?: string, client: ApiClient = api): Promise<void> {
  const query = confirm === undefined ? '' : `?confirm=${encodeURIComponent(confirm)}`
  return client.request(`${one(id)}${query}`, { method: 'DELETE' })
}

export function previewQuote(draft: Draft, client: ApiClient = api): Promise<QuotePreview> {
  return client.request(`${base}/preview`, { method: 'POST', body: draft, schema: previewSchema })
}

/** Takes the changes of the plan over ("Bijwerken uit plan"); a sent quote goes back to concept. */
export function applyPlanChanges(id: string, client: ApiClient = api): Promise<Quote> {
  return client.request(`${one(id)}/plan-update`, { method: 'POST', schema: quoteSchema })
}

const priceChangesSchema = z.object({ changed: z.int(), difference_cents: sensitiveNumber() })
export type PriceChanges = z.infer<typeof priceChangesSchema>

/** How many article prices of a concept differ from today's, and what that does to the total. */
export function fetchPriceChanges(id: string, client: ApiClient = api, signal?: AbortSignal): Promise<PriceChanges> {
  return client.request(`${one(id)}/prices`, { schema: priceChangesSchema, signal })
}

/** Puts today's article prices on a concept; typed prices stay. */
export function applyPriceChanges(id: string, client: ApiClient = api): Promise<Quote> {
  return client.request(`${one(id)}/prices`, { method: 'POST', schema: quoteSchema })
}

/** No reminder for this quote, or the usual ones again. */
export function muteFollowUp(id: string, off: boolean, client: ApiClient = api): Promise<Quote> {
  return client.request(`${one(id)}/follow-up`, { method: 'PUT', body: { off }, schema: quoteSchema })
}

/** Brings a deleted quote back; its link has to be made again. */
export function restoreQuote(id: string, client: ApiClient = api): Promise<Quote> {
  return client.request(`${one(id)}/restore`, { method: 'POST', schema: quoteSchema })
}

/** Makes quotes valid for the usual number of days from today; answers the numbers that were answered already. */
export function extendQuotes(ids: string[], client: ApiClient = api): Promise<{ extended: number; skipped: string[] }> {
  return client.request(`${base}/extend`, { method: 'POST', body: { ids }, schema: z.object({ extended: z.int(), skipped: z.array(z.string()) }) })
}

export function setQuoteStatus(id: string, status: QuoteStatus, reason?: string, client: ApiClient = api): Promise<Quote> {
  return client.request(`${one(id)}/status`, { method: 'POST', body: { status, reason: reason ?? null }, schema: quoteSchema })
}

export function copyQuote(id: string, client: ApiClient = api): Promise<Quote> {
  return client.request(`${one(id)}/copy`, { method: 'POST', schema: quoteSchema })
}

export function archiveQuote(id: string, archived: boolean, client: ApiClient = api): Promise<Quote> {
  return client.request(`${one(id)}/archive`, { method: 'POST', body: { archived }, schema: quoteSchema })
}

export function shareQuote(id: string, client: ApiClient = api): Promise<Quote> {
  return client.request(`${one(id)}/share`, { method: 'POST', schema: quoteSchema })
}

export function revokeQuoteShare(id: string, client: ApiClient = api): Promise<Quote> {
  return client.request(`${one(id)}/share`, { method: 'DELETE', schema: quoteSchema })
}

export function fetchMailDraft(id: string, client: ApiClient = api): Promise<MailDraft> {
  return client.request(`${one(id)}/mail`, { schema: mailDraftSchema })
}

export function sendQuote(id: string, mail: { to: string; subject?: string; text?: string }, client: ApiClient = api): Promise<Quote> {
  return client.request(`${one(id)}/send`, { method: 'POST', body: mail, schema: quoteSchema })
}

export function downloadQuotePdf(id: string, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(`${one(id)}/pdf`)
}

const invoiceMadeSchema = z.object({ invoice_id: z.guid() })

export function makeInvoice(id: string, client: ApiClient = api): Promise<{ invoice_id: string }> {
  return client.request(`${one(id)}/invoice`, { method: 'POST', schema: invoiceMadeSchema })
}

export function makeDepositInvoice(id: string, client: ApiClient = api): Promise<{ invoice_id: string }> {
  return client.request(`${one(id)}/deposit-invoice`, { method: 'POST', schema: invoiceMadeSchema })
}

export function searchQuoteCustomers(search: string, client: ApiClient = api, signal?: AbortSignal): Promise<CustomerHit[]> {
  return client
    .request(`${base}/customers?q=${encodeURIComponent(search)}`, { schema: z.object({ data: z.array(customerHitSchema) }), signal })
    .then((result) => result.data)
}

/** Articles for a quote line; with a customer the price is that customer's price (Prijsafspraken). */
export function searchQuoteArticles(search: string, customerId: string | null = null, client: ApiClient = api, signal?: AbortSignal, kind?: QuoteKind): Promise<ArticleHit[]> {
  const customer = `${customerId === null ? '' : `&customer_id=${encodeURIComponent(customerId)}`}${kind === undefined ? '' : `&kind=${kind}`}`
  return client
    .request(`${base}/articles?q=${encodeURIComponent(search)}${customer}`, { schema: z.object({ data: z.array(articleHitSchema) }), signal })
    .then((result) => result.data)
}

export function fetchQuoteSettings(client: ApiClient = api): Promise<QuoteSettings> {
  return client.request(`${base}/settings`, { schema: settingsSchema })
}

export function saveQuoteSettings(input: QuoteSettings, client: ApiClient = api): Promise<QuoteSettings> {
  return client.request(`${base}/settings`, { method: 'PUT', body: input, schema: settingsSchema })
}

/** First data of the Offertes screen: the first page without filters. */
const templateSchema = z.object({
  id: z.string(),
  name: z.string(),
  intro: z.string(),
  terms: z.string(),
  lines: z.array(z.object({
    code: z.nullable(z.string()),
    description: z.string(),
    quantity: z.string(),
    unit: z.nullable(z.string()),
    unit_price_cents: sensitiveNumber(),
    vat_rate: z.int(),
    section: z.enum(SECTIONS),
    optional: z.boolean(),
  })),
})
export type QuoteTemplate = z.infer<typeof templateSchema>

/** Limits of a template, the same as on the server (ADR 0112). */
export const TEMPLATE_MAX_LINES = 60
export const TEMPLATE_NAME_MAX = 80

const templatesSchema = z.object({ templates: z.array(templateSchema) })

/** The templates of the organisation (right `offertes`; choosing needs nothing more). */
export async function fetchQuoteTemplates(client: ApiClient = api): Promise<QuoteTemplate[]> {
  return (await client.request(`${base}/templates`, { schema: templatesSchema })).templates
}

/** Saves a template (right `beheer`); the same name replaces the old one. Answers the new list. */
export async function saveQuoteTemplate(
  template: { name: string; intro: string; terms: string; lines: DraftLine[] },
  client: ApiClient = api,
): Promise<QuoteTemplate[]> {
  return (await client.request(`${base}/templates`, { method: 'PUT', body: { template }, schema: templatesSchema })).templates
}

export async function deleteQuoteTemplate(id: string, client: ApiClient = api): Promise<QuoteTemplate[]> {
  return (await client.request(`${base}/templates/${encodeURIComponent(id)}`, { method: 'DELETE', schema: templatesSchema })).templates
}

export const quotesPreload = preloaded(() => fetchQuotes({ all: false, kind: partKind() }), partKind)

/** The source filter of the overview. */
export const SOURCE_FILTERS: { value: 'webshop' | ''; label: string }[] = [
  { value: '', label: 'Alle bronnen' },
  { value: 'webshop', label: 'Webshop-aanvraag' },
]

export const STATUS_FILTERS: { value: QuoteStatusFilter; label: string }[] = [
  { value: '', label: 'Alle statussen' },
  { value: 'concept', label: 'Concept' },
  { value: 'verzonden', label: 'Verzonden' },
  { value: 'akkoord', label: 'Akkoord' },
  { value: 'afgewezen', label: 'Afgewezen' },
  { value: 'verloopt', label: 'Verloopt binnen 7 dagen' },
  { value: 'verlopen', label: 'Verlopen' },
  { value: 'opvolgen', label: 'Akkoord, nog niets mee gedaan' },
]

/** Tone of the status pill. */
export function statusTone(quote: Pick<QuoteSummary, 'status' | 'expired'>): 'neutral' | 'success' | 'danger' | 'info' | 'warning' {
  if (quote.status === 'akkoord') return 'success'
  if (quote.status === 'afgewezen') return 'danger'
  if (quote.status === 'verzonden') return quote.expired ? 'warning' : 'info'
  return 'neutral'
}

const dateFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'UTC', dateStyle: 'medium' })
const momentFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'Europe/Amsterdam', dateStyle: 'medium', timeStyle: 'short' })

/** A date of the API ("2026-03-01") as Dutch text ("1 mrt 2026"). */
export function quoteDate(value: string | null | undefined): string {
  if (value === null || value === undefined || value === '') return ''
  const date = new Date(`${value.slice(0, 10)}T00:00:00Z`)
  return Number.isNaN(date.getTime()) ? '' : dateFormat.format(date)
}

/** A moment of the API (ISO time) as Dutch text in Europe/Amsterdam. */
export function quoteMoment(value: string | null | undefined): string {
  if (value === null || value === undefined || value === '') return ''
  const date = new Date(value)
  return Number.isNaN(date.getTime()) ? '' : momentFormat.format(date)
}

/** The draft to send for an existing quote, so an edit starts from what the server has. */
export function draftOf(quote: Quote): Draft {
  const installation = quote.installation ?? null
  return {
    kind: quote.kind,
    ...(installation === null ? {} : {
      installation: {
        hourly_rate_cents: installation.hourly_rate_cents,
        correction_bp: installation.correction_bp,
        workshop_minutes_hundredths: installation.workshop_minutes_hundredths,
        travel: { ...installation.travel },
        ...(installation.own_crew === undefined ? {} : { own_crew: installation.own_crew }),
        unplaced: installation.unplaced,
      },
    }),
    customer_id: quote.customer_id,
    title: quote.title,
    quote_date: quote.quote_date,
    valid_until: quote.valid_until,
    reference: quote.reference,
    customer: { ...quote.customer },
    delivery_same: quote.delivery_same,
    delivery_address: quote.delivery_address,
    intro: quote.intro,
    terms: quote.terms,
    internal_note: quote.internal_note,
    discount_type: quote.discount_type,
    discount_bp: quote.discount_bp,
    discount_cents: quote.discount_cents,
    discount_note: quote.discount_note,
    payment_days: quote.payment_days,
    language: quote.language === 'en' ? 'en' : 'nl',
    vat_reverse_charge: quote.vat_reverse_charge,
    layout: quote.layout,
    deposit: { ...quote.deposit },
    // The line for travel costs is made by the server; the prices here are the ones before the share of the travel costs.
    lines: quote.lines.filter((line) => line.key !== TRAVEL_KEY && line.key !== LOOSE_LABOUR_KEY).map((line) => ({
      key: line.key,
      article_id: line.article_id,
      code: line.code,
      description: line.description,
      quantity: line.quantity,
      unit: line.unit,
      unit_price_cents: line.base_unit_price_cents ?? line.unit_price_cents,
      discount_type: line.discount_type ?? 'pct',
      discount_bp: line.discount_bp ?? 0,
      discount_cents: line.discount_cents ?? 0,
      vat_rate: line.vat_rate,
      section: line.section,
      optional: line.optional,
      selected: line.selected,
      note: line.note,
      note_checked: line.note_checked,
      price_manual: line.price_manual ?? true,
      minutes_hundredths: line.minutes_hundredths ?? null,
      time_manual: line.time_manual ?? false,
      prefab: line.prefab ?? false,
      post: line.post ?? null,
    })),
  }
}

// --- Public page of the customer (no sign-in; the token travels only in the header X-Offerte-Token) ---

const publicLineSchema = z.object({
  key: z.string(),
  section: z.string(),
  section_label: z.string(),
  code: z.nullable(z.string()),
  description: z.string(),
  quantity: z.string(),
  unit: z.nullable(z.string()),
  unit_price_cents: sensitiveNullable(z.int()),
  discount_type: z.optional(z.nullable(z.enum(['pct', 'amount']))),
  discount_bp: z.optional(z.nullable(z.int())),
  discount_cents: z.optional(z.nullable(z.int())),
  net_unit_price_cents: z.optional(z.nullable(z.int())),
  amount_cents: sensitiveNullable(z.int()),
  vat_rate: z.int(),
  optional: z.boolean(),
  selected: z.boolean(),
  contents: z._default(z.array(postContentSchema), []),
})
export type PublicLine = z.infer<typeof publicLineSchema>

export const publicQuoteSchema = z.object({
  number: z.string(),
  kind: z.optional(z.string()),
  title: z.nullable(z.string()),
  status: z.string(),
  status_label: z.string(),
  quote_date: z.string(),
  valid_until: z.nullable(z.string()),
  expired: z.boolean(),
  language: z.string(),
  company: z.object({
    name: z.nullable(z.string()),
    address: z.nullable(z.string()),
    email: sensitiveNullable(z.string()),
    phone: sensitiveNullable(z.string()),
    website: z.nullable(z.string()),
    kvk: z.nullable(z.string()),
    vat_number: z.nullable(z.string()),
    iban: z.nullable(z.string()),
    /** The logo of the kind of quote; `logo_band` = made for a dark band. */
    logo_url: z._default(z.nullable(z.string()), null),
    logo_band: z._default(z.boolean(), false),
    /** Own colours of the documents of this kind; null = the colours of the app. */
    header_color: z._default(z.nullable(z.string()), null),
    accent_color: z._default(z.nullable(z.string()), null),
  }),
  customer: customerSchema,
  delivery_address: z.nullable(z.string()),
  reference: z.optional(z.nullable(z.string())),
  plan: z.optional(z.nullable(z.object({ title: z.nullable(z.string()), lawn_m2: z.number(), sprinklers: z.int(), zones: z.int(), drawing: z._default(z.nullable(planDrawingSchema), null) }))),
  intro: z.nullable(z.string()),
  terms: z.nullable(z.string()),
  terms_file: z._default(z.nullable(z.object({ name: z.string() })), null),
  layout: z.enum(['specificatie', 'totaal']),
  lines: z.array(publicLineSchema),
  sections: z.array(sectionTotalSchema),
  discount_type: z.string(),
  discount_bp: z.int(),
  discount_note: z.nullable(z.string()),
  subtotal_cents: sensitiveNumber(),
  discount_total_cents: sensitiveNumber(),
  excl_cents: sensitiveNumber(),
  vat_cents: sensitiveNumber(),
  total_cents: sensitiveNumber(),
  vat: z.array(vatRowSchema),
  vat_reverse_charge: z.boolean(),
  deposit_amount_cents: sensitiveNumber(),
  payment_days: z.nullable(z.int()),
  version: z.string(),
  can_respond: z.boolean(),
  can_request_renewal: z._default(z.boolean(), false),
  renewal_requested: z._default(z.boolean(), false),
  acceptance: z.nullable(z.object({ answer: z.string(), name: z.string(), at: z.string(), reason: z.nullable(z.string()), total_cents: sensitiveNumber() })),
})
export type PublicQuote = z.infer<typeof publicQuoteSchema>

export interface RespondInput {
  answer: 'akkoord' | 'afgewezen'
  name: string
  terms: boolean
  signature: string | null
  options: string[]
  reason: string | null
  version: string
}

/** Where the page of a quote gets and sends its data: the public link (token) or Mijn portaal (signed in, ADR 0083). */
export interface QuoteSource {
  load(): Promise<PublicQuote>
  preview(options: string[]): Promise<PublicQuotePreview>
  respond(input: RespondInput): Promise<PublicQuote>
  /** Asks for a new quote after this one expired. */
  renew(): Promise<PublicQuote>
  pdf(): Promise<{ blob: Blob; filename: string }>
  /** The general terms (PDF) that go with the quote. */
  terms(): Promise<{ blob: Blob; filename: string }>
}

const tokenHeader = (token: string): Record<string, string> => ({ 'X-Offerte-Token': token })

/** The offer token from the address fragment ("#t=..."); empty when absent. */
export function tokenFromHash(hash: string): string {
  return new URLSearchParams(hash.replace(/^#/, '')).get('t') ?? ''
}

export function fetchPublicQuote(token: string, client: ApiClient = api): Promise<PublicQuote> {
  return client.request('/api/public/quote', { schema: publicQuoteSchema, headers: tokenHeader(token) })
}

export function previewPublicQuote(token: string, options: string[], client: ApiClient = api): Promise<PublicQuotePreview> {
  return client.request('/api/public/quote/preview', { method: 'POST', body: { options }, schema: publicPreviewSchema, headers: tokenHeader(token) })
}

export function respondPublicQuote(token: string, input: RespondInput, client: ApiClient = api): Promise<PublicQuote> {
  return client.request('/api/public/quote/respond', { method: 'POST', body: input, schema: publicQuoteSchema, headers: tokenHeader(token) })
}

export function renewPublicQuote(token: string, client: ApiClient = api): Promise<PublicQuote> {
  return client.request('/api/public/quote/renewal', { method: 'POST', schema: publicQuoteSchema, headers: tokenHeader(token) })
}

export function downloadPublicQuotePdf(token: string, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download('/api/public/quote/pdf', undefined, 'GET', tokenHeader(token))
}

export function downloadPublicQuoteTerms(token: string, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download('/api/public/quote/terms', undefined, 'GET', tokenHeader(token))
}

/** The quote of Mijn portaal (ADR 0083): same data as the public page, looked up by the signed-in customer. */
export function portalQuoteSource(id: string, client: ApiClient = api): QuoteSource {
  const path = `/api/portal/quotes/${encodeURIComponent(id)}`
  return {
    load: () => client.request(path, { schema: publicQuoteSchema }),
    preview: (options) => client.request(`${path}/preview`, { method: 'POST', body: { options }, schema: publicPreviewSchema }),
    respond: (input) => client.request(`${path}/respond`, { method: 'POST', body: input, schema: publicQuoteSchema }),
    renew: () => client.request(`${path}/renewal`, { method: 'POST', schema: publicQuoteSchema }),
    pdf: () => client.download(`${path}/pdf`),
    terms: () => client.download(`${path}/terms`),
  }
}
