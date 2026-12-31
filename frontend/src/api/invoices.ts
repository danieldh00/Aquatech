import * as z from 'zod/mini'

import { partKind } from '@/part'
import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'
import { QUOTE_KINDS, type QuoteKind } from './quote-installation'
import { record } from './record'

/**
 * Invoices (ADR 0050): list, draft, final, credit, paid, PDF, mail, export and settings. Every amount and total comes
 * from the API in cents (ADR 0016); the screen never calculates money itself, it asks `/api/invoices/preview`.
 */

export const INVOICE_STATUSES = ['concept', 'definitief', 'betaald'] as const
export type InvoiceStatus = (typeof INVOICE_STATUSES)[number]
export type StatusFilter = InvoiceStatus | 'open' | 'te_laat' | 'niet_verstuurd' | ''

export const VAT_RATES = [21, 9, 0] as const
export const REVENUE_GROUPS = ['producten', 'arbeid', 'overig'] as const
export type RevenueGroup = (typeof REVENUE_GROUPS)[number]

export const PER_PAGE = 50

const summarySchema = z.object({
  id: z.guid(),
  number: z.nullable(z.string()),
  status: z.enum(INVOICE_STATUSES),
  status_label: z.string(),
  kind: z.enum(['factuur', 'credit']),
  kind_label: z.string(),
  /** Handel or Installatie, only in the list (ADR 0172). */
  sales_kind: z.optional(z.enum(QUOTE_KINDS)),
  credit_of_id: z.nullable(z.guid()),
  customer_id: z.nullable(z.guid()),
  debtor_id: z.nullable(z.guid()),
  source: z.string(),
  invoice_date: z.string(),
  due_date: z.string(),
  customer_name: z.string(),
  reference: z.nullable(z.string()),
  excl_cents: z.int(),
  vat_cents: z.int(),
  total_cents: z.int(),
  overdue: z.boolean(),
  paid_at: z.nullable(z.string()),
  credited_at: z.nullable(z.string()),
  sent_at: z.nullable(z.string()),
  /** Given to the customer on paper: counts as received, so reminders go out (Melding: TAK-0540). */
  handed_over_at: z.nullable(z.string()),
  exported_at: z.nullable(z.string()),
  created_at: z.nullable(z.string()),
})
export type InvoiceSummary = z.infer<typeof summarySchema>

/** A row of the overview: the summary plus what the overview columns show (send error, latest reminder, Visma). */
const listRowSchema = z.extend(summarySchema, {
  /** What is still to pay; 0 for a draft, a paid invoice and a credit note. */
  open_cents: z.int(),
  send_error: z.nullable(z.string()),
  reminder: z.nullable(z.object({ title: z.string(), sent_at: z.string() })),
  visma: z.nullable(z.object({ number: z.nullable(z.string()), synced: z.boolean(), error: z.nullable(z.string()) })),
})
export type InvoiceListRow = z.infer<typeof listRowSchema>

const customerSchema = z.object({
  name: z.optional(z.nullable(z.string())),
  contact: z.optional(z.nullable(z.string())),
  address: z.optional(z.nullable(z.string())),
  email: z.optional(z.nullable(z.string())),
  phone: z.optional(z.nullable(z.string())),
  vat_number: z.optional(z.nullable(z.string())),
})
export type InvoiceCustomer = z.infer<typeof customerSchema>

const lineSchema = z.object({
  id: z.guid(),
  article_id: z.nullable(z.guid()),
  code: z.nullable(z.string()),
  description: z.string(),
  quantity: z.string(),
  unit: z.nullable(z.string()),
  unit_price_cents: z.int(),
  amount_cents: z.int(),
  vat_rate: z.int(),
  revenue_group: z.string(),
  revenue_group_label: z.string(),
  is_deposit: z.boolean(),
})
export type InvoiceLine = z.infer<typeof lineSchema>

const vatRowSchema = z.object({ rate: z.int(), excl_cents: z.int(), vat_cents: z.int() })
/** Revenue per category and VAT rate (for the bookkeeping), as the server calculated it. */
const breakdownRowSchema = z.object({ group: z.string(), rate: z.int(), excl_cents: z.int(), vat_cents: z.int() })

export const invoiceSchema = z.extend(summarySchema, {
  /** Fingerprint of a draft as it was read; goes back with a save, so another person's changes are not overwritten. */
  version: z.optional(z.nullable(z.string())),
  payment_days: z.nullable(z.int()),
  language: z.string(),
  customer: customerSchema,
  intro: z.nullable(z.string()),
  notes: z.nullable(z.string()),
  prices_incl: z.boolean(),
  vat_reverse_charge: z.boolean(),
  /** The customer has an approved foreign VAT number, so the choice "Btw verlegd" shows (TAK-0434). */
  reverse_charge_allowed: z.optional(z.boolean()),
  discount_type: z.nullable(z.string()),
  discount_bp: z.int(),
  discount_cents: z.int(),
  discount_note: z.nullable(z.string()),
  subtotal_cents: z.int(),
  discount_total_cents: z.int(),
  vat: z.array(vatRowSchema),
  categories: z.optional(z.array(breakdownRowSchema)),
  paid_via: z.nullable(z.string()),
  sent_to: z.nullable(z.string()),
  send_error: z.nullable(z.string()),
  no_reminder_until: z.nullable(z.string()),
  credit_of_number: z.nullable(z.string()),
  credits: z.array(z.object({ id: z.guid(), number: z.nullable(z.string()), status: z.string() })),
  lines: z.array(lineSchema),
  online_payments: z.optional(
    z.array(
      z.object({
        id: z.guid(),
        status: z.string(),
        amount_cents: z.int(),
        method: z.nullable(z.string()),
        created_at: z.nullable(z.string()),
        paid_at: z.nullable(z.string()),
      }),
    ),
  ),
  reminders: z.optional(
    z.array(
      z.object({
        step_key: z.string(),
        title: z.string(),
        status: z.string(),
        sent_at: z.string(),
        sent_to: z.nullable(z.string()),
        reason: z.nullable(z.string()),
        days_overdue: z.int(),
      }),
    ),
  ),
})
export type Invoice = z.infer<typeof invoiceSchema>

/** The figures above the overview, over all invoices (the filters do not change them). */
const statsSchema = z.object({
  open_cents: z.int(),
  open_count: z.int(),
  overdue_cents: z.int(),
  overdue_count: z.int(),
  month_excl_cents: z.int(),
  draft_count: z.int(),
})
export type InvoiceStats = z.infer<typeof statsSchema>

const pageSchema = z.object({
  data: z.array(listRowSchema),
  total: z.int().check(z.nonnegative()),
  page: z.int().check(z.positive()),
  per_page: z.int().check(z.positive()),
  open_cents: z.int(),
  stats: statsSchema,
})
export type InvoicePage = z.infer<typeof pageSchema>

const previewSchema = z.object({
  subtotal_cents: z.int(),
  discount_total_cents: z.int(),
  excl_cents: z.int(),
  vat_cents: z.int(),
  total_cents: z.int(),
  vat: z.array(vatRowSchema),
  categories: z.optional(z.array(breakdownRowSchema)),
  /** The amount of every line of the draft, in the order sent. */
  lines: z.optional(z.array(z.int())),
})
export type InvoicePreview = z.infer<typeof previewSchema>

const profileSchema = z.object({
  id: z.guid(),
  customer: customerSchema,
  payment_days: z.nullable(z.int()),
  language: z.nullable(z.string()),
  reverse_charge_allowed: z.boolean(),
})
export type CustomerProfile = z.infer<typeof profileSchema>

const mailDraftSchema = z.object({ to: z.nullable(z.string()), subject: z.string(), text: z.string() })
export type MailDraft = z.infer<typeof mailDraftSchema>

const categorySchema = z.object({ name: z.string(), account: z.string() })

export const settingsSchema = z.object({
  settings: z.object({
    prefix: z.string(),
    payment_days: z.int(),
    payment_text: z.string(),
    footer: z.string(),
    auto_send: z.boolean(),
    mail_subject: z.string(),
    mail_text: z.string(),
    /** Empty = the text of Handel above (TAK-0406). */
    installation_mail_subject: z.string(),
    installation_mail_text: z.string(),
    web_orders: z.boolean(),
    web_orders_finalize: z.boolean(),
    supplement_pay_link_from_cents: z.nullable(z.int()),
    web_credit_on_approval: z.boolean(),
    debtor_start: z.int(),
    draft_on_done: z.boolean(),
    categories: record(categorySchema),
  }),
  profile: record(z.nullable(z.string())),
  groups: record(z.string()),
  vat_rates: z.array(z.int()),
})
export type InvoiceSettings = z.infer<typeof settingsSchema>

export interface DraftLine {
  article_id?: string | null
  code?: string | null
  description: string
  quantity: string
  unit?: string | null
  unit_price_cents: number
  vat_rate: number
  revenue_group?: RevenueGroup
  /** Settles a deposit: stays outside the discount. The server keeps it only for a line that already did. */
  is_deposit?: boolean
}

export interface Draft {
  customer_id?: string | null
  invoice_date?: string | null
  due_date?: string | null
  payment_days?: number | null
  language?: 'nl' | 'en'
  reference?: string | null
  customer: InvoiceCustomer
  intro?: string | null
  notes?: string | null
  prices_incl?: boolean
  vat_reverse_charge?: boolean
  discount_type?: 'pct' | 'amount'
  discount_bp?: number
  discount_cents?: number
  discount_note?: string | null
  lines: DraftLine[]
}

export interface InvoiceQuery {
  search?: string
  status?: StatusFilter
  kind?: 'factuur' | 'credit' | ''
  salesKind?: QuoteKind | ''
  from?: string
  to?: string
  /** A sortable column of the overview and its direction (default: newest first). */
  sort?: { key: string; direction: 'asc' | 'desc' }
  page?: number
  perPage?: number
}

const base = '/api/invoices'
const one = (id: string): string => `${base}/${encodeURIComponent(id)}`

export function invoicesPath(query: InvoiceQuery = {}): string {
  const params = new URLSearchParams()
  const search = query.search?.trim() ?? ''
  if (search !== '') params.set('q', search)
  if (query.status) params.set('status', query.status)
  if (query.kind) params.set('kind', query.kind)
  if (query.salesKind) params.set('sales_kind', query.salesKind)
  if (query.from) params.set('from', query.from)
  if (query.to) params.set('to', query.to)
  if (query.sort !== undefined) {
    params.set('sort', query.sort.key)
    params.set('dir', query.sort.direction)
  }
  params.set('page', String(query.page ?? 1))
  params.set('per_page', String(query.perPage ?? PER_PAGE))
  return `${base}?${params.toString()}`
}

export function fetchInvoices(query: InvoiceQuery = {}, client: ApiClient = api, signal?: AbortSignal): Promise<InvoicePage> {
  return client.request(invoicesPath(query), { schema: pageSchema, signal })
}

export function fetchInvoice(id: string, client: ApiClient = api, signal?: AbortSignal): Promise<Invoice> {
  return client.request(one(id), { schema: invoiceSchema, signal })
}

export function createInvoice(draft: Draft, client: ApiClient = api): Promise<Invoice> {
  return client.request(base, { method: 'POST', body: draft, schema: invoiceSchema })
}

/** Saves a draft; a draft that somebody else changed after `version` was read gives a 409 `changed_elsewhere`. */
export function updateInvoice(id: string, draft: Draft, version: string | null = null, client: ApiClient = api): Promise<Invoice> {
  return client.request(one(id), { method: 'PUT', body: { ...draft, version }, schema: invoiceSchema })
}

export function deleteInvoice(id: string, client: ApiClient = api): Promise<void> {
  return client.request(one(id), { method: 'DELETE' })
}

const articleHitSchema = z.object({
  id: z.string(),
  code: z.nullable(z.string()),
  name: z.string(),
  unit: z.nullable(z.string()),
  unit_price_cents: z.int(),
  vat_rate: z.int(),
})
export type InvoiceArticleHit = z.infer<typeof articleHitSchema>

/** Sellable articles with their sale price, to turn into an invoice line. */
export function searchInvoiceArticles(search: string, client: ApiClient = api): Promise<InvoiceArticleHit[]> {
  return client
    .request(`${base}/articles?q=${encodeURIComponent(search)}`, { schema: z.object({ data: z.array(articleHitSchema) }) })
    .then((result) => result.data)
}

export function previewInvoice(draft: Draft, client: ApiClient = api): Promise<InvoicePreview> {
  return client.request(`${base}/preview`, { method: 'POST', body: draft, schema: previewSchema })
}

export function finalizeInvoice(id: string, client: ApiClient = api): Promise<Invoice> {
  return client.request(`${one(id)}/finalize`, { method: 'POST', schema: invoiceSchema })
}

export function creditInvoice(id: string, client: ApiClient = api): Promise<Invoice> {
  return client.request(`${one(id)}/credit`, { method: 'POST', schema: invoiceSchema })
}

/** When the customer may be reminded: the invoice was given on paper, or no reminder before a day (null = no pause). */
export function saveFollowUp(id: string, changes: { handed_over?: boolean; no_reminder_until?: string | null }, client: ApiClient = api): Promise<Invoice> {
  return client.request(`${one(id)}/follow-up`, { method: 'PUT', body: changes, schema: invoiceSchema })
}

export function setInvoicePaid(id: string, paid: boolean, date: string | null, confirmOnline = false, client: ApiClient = api): Promise<Invoice> {
  return client.request(`${one(id)}/paid`, { method: 'POST', body: { paid, date, confirm_online: confirmOnline }, schema: invoiceSchema })
}

export function fetchMailDraft(id: string, client: ApiClient = api): Promise<MailDraft> {
  return client.request(`${one(id)}/mail`, { schema: mailDraftSchema })
}

export function sendInvoice(id: string, mail: { to: string; subject?: string; text?: string }, client: ApiClient = api): Promise<Invoice> {
  return client.request(`${one(id)}/send`, { method: 'POST', body: mail, schema: invoiceSchema })
}

export function downloadInvoicePdf(id: string, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(`${one(id)}/pdf`)
}

export function fetchCustomerProfile(customerId: string, client: ApiClient = api): Promise<CustomerProfile> {
  return client.request(`${base}/customer-profile/${encodeURIComponent(customerId)}`, { schema: profileSchema })
}

function periodQuery(period: { from?: string; to?: string; onlyNew?: boolean }): string {
  const params = new URLSearchParams()
  if (period.from) params.set('from', period.from)
  if (period.to) params.set('to', period.to)
  if (period.onlyNew) params.set('only_new', '1')
  return params.toString()
}

/** The Excel for the bookkeeping; `exportedAt` is the moment of the file, to mark exactly its invoices as exported. */
export async function downloadInvoiceExport(period: { from?: string; to?: string; onlyNew?: boolean }, client: ApiClient = api): Promise<{ blob: Blob; filename: string; exportedAt: string | null }> {
  const { blob, filename, headers } = await client.download(`${base}/export?${periodQuery(period)}`)
  return { blob, filename, exportedAt: headers.get('X-Exported-At') }
}

export function markInvoicesExported(period: { from?: string; to?: string; onlyNew?: boolean }, exportedAt: string, client: ApiClient = api): Promise<void> {
  return client.request(`${base}/export/mark`, { method: 'POST', body: { from: period.from || null, to: period.to || null, only_new: period.onlyNew ?? false, exported_at: exportedAt } })
}

export function fetchInvoiceSettings(client: ApiClient = api): Promise<InvoiceSettings> {
  return client.request(`${base}/settings`, { schema: settingsSchema })
}

export function saveInvoiceSettings(input: Pick<InvoiceSettings, 'settings' | 'profile'>, client: ApiClient = api): Promise<InvoiceSettings> {
  return client.request(`${base}/settings`, { method: 'PUT', body: input, schema: settingsSchema })
}

const reminderStepSchema = z.object({
  key: z.string(),
  title: z.string(),
  enabled: z.boolean(),
  days: z.int(),
  subject: z.string(),
  text: z.string(),
  /** Empty = the text of Handel above (TAK-0406). */
  installation_subject: z.string(),
  installation_text: z.string(),
})
export type ReminderStep = z.infer<typeof reminderStepSchema>

export const reminderSettingsSchema = z.object({
  stop_after_days: z.int(),
  steps: z.array(reminderStepSchema),
  module_on: z.boolean(),
  mail_ready: z.boolean(),
  iban_ready: z.boolean(),
  placeholders: z.array(z.string()),
})
export type ReminderSettings = z.infer<typeof reminderSettingsSchema>

/** Betalingsherinneringen (ADR 0053): steps, days past the due date, texts, and what they still wait for. */
export function fetchReminderSettings(client: ApiClient = api): Promise<ReminderSettings> {
  return client.request(`${base}/reminders/settings`, { schema: reminderSettingsSchema })
}

export function saveReminderSettings(
  input: { stop_after_days: number; steps: Pick<ReminderStep, 'key' | 'enabled' | 'days' | 'subject' | 'text'>[] },
  client: ApiClient = api,
): Promise<ReminderSettings> {
  return client.request(`${base}/reminders/settings`, { method: 'PUT', body: input, schema: reminderSettingsSchema })
}

/** First data of the Facturen screen: the first page in the part somebody works in. */
export const invoicesPreload = preloaded(() => fetchInvoices({ salesKind: partKind() }), partKind)

export const STATUS_FILTERS: { value: StatusFilter; label: string }[] = [
  { value: '', label: 'Alle facturen' },
  { value: 'concept', label: 'Concepten' },
  { value: 'open', label: 'Openstaand' },
  { value: 'te_laat', label: 'Over de vervaldatum' },
  { value: 'niet_verstuurd', label: 'Nog niet verstuurd' },
  { value: 'betaald', label: 'Betaald' },
]

export const GROUP_LABELS: Record<RevenueGroup, string> = { producten: 'Producten', arbeid: 'Arbeid', overig: 'Overig' }

/** Tone of the status pill: concept neutral, overdue red, paid green, open blue. */
export function statusTone(invoice: Pick<InvoiceSummary, 'status' | 'overdue'>): 'neutral' | 'success' | 'danger' | 'info' {
  if (invoice.status === 'concept') return 'neutral'
  if (invoice.status === 'betaald') return 'success'
  return invoice.overdue ? 'danger' : 'info'
}

const dateFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'UTC', dateStyle: 'medium' })

/** A date of the API ("2026-03-01") as Dutch text ("1 mrt 2026"). */
export function invoiceDate(value: string | null): string {
  if (value === null || value === '') return ''
  const date = new Date(`${value.slice(0, 10)}T00:00:00Z`)
  return Number.isNaN(date.getTime()) ? '' : dateFormat.format(date)
}

/** Today in Europe/Amsterdam as YYYY-MM-DD. */
export function today(now: Date = new Date()): string {
  return new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Amsterdam' }).format(now)
}

/** The draft to send for an existing invoice, so an edit starts from what the server has. */
export function draftOf(invoice: Invoice): Draft {
  return {
    customer_id: invoice.customer_id,
    invoice_date: invoice.invoice_date,
    due_date: invoice.due_date,
    payment_days: invoice.payment_days,
    language: invoice.language === 'en' ? 'en' : 'nl',
    reference: invoice.reference,
    customer: { ...invoice.customer },
    intro: invoice.intro,
    notes: invoice.notes,
    prices_incl: invoice.prices_incl,
    vat_reverse_charge: invoice.vat_reverse_charge,
    discount_type: invoice.discount_type === 'amount' ? 'amount' : 'pct',
    discount_bp: invoice.discount_bp,
    discount_cents: invoice.discount_cents,
    discount_note: invoice.discount_note,
    lines: invoice.lines.map((line) => ({
      article_id: line.article_id,
      code: line.code,
      description: line.description,
      quantity: line.quantity,
      unit: line.unit,
      unit_price_cents: line.unit_price_cents,
      vat_rate: line.vat_rate,
      revenue_group: (REVENUE_GROUPS as readonly string[]).includes(line.revenue_group) ? (line.revenue_group as RevenueGroup) : 'producten',
      is_deposit: line.is_deposit,
    })),
  }
}

/** Saves a downloaded file under its server name (PDF or Excel). */
export function saveFile(file: { blob: Blob; filename: string }): void {
  const url = URL.createObjectURL(file.blob)
  const link = document.createElement('a')
  link.href = url
  link.download = file.filename
  link.click()
  setTimeout(() => {
    URL.revokeObjectURL(url)
  }, 1000)
}

const momentFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'Europe/Amsterdam', dateStyle: 'medium' })

/** A moment of the API (ISO with time zone) as the Dutch date in Amsterdam. */
export function momentDate(value: string | null): string {
  if (value === null || value === '') return ''
  const date = new Date(value)
  return Number.isNaN(date.getTime()) ? '' : momentFormat.format(date)
}
