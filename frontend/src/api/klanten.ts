import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'
import { QUOTE_KINDS, type QuoteKind } from './quote-installation'
import { record } from './record'
import { sensitiveNullable, sensitiveNumber, sensitiveText } from './sensitive'

/**
 * Client for customers (`/api/customers`, right `klanten`) and debtors (`/api/debtors`, right `facturen`), ADR 0022.
 * Group, wholesale and the sign-in of a customer are for administrators only; the server checks it.
 */

export const LOGIN_STATES = ['geen', 'uitgenodigd', 'actief', 'uitgeschakeld'] as const
export type LoginState = (typeof LOGIN_STATES)[number]

export const customerSchema = z.object({
  id: z.guid(),
  name: z.string(),
  company_name: z.nullable(z.string()),
  email: sensitiveNullable(z.string()),
  phone: sensitiveNullable(z.string()),
  address: z.nullable(z.string()),
  customer_group: z.enum(['particulier', 'zakelijk']),
  kvk_number: z.nullable(z.string()),
  vat_number: z.nullable(z.string()),
  /** Last VIES check of the VAT number. */
  vat_check: z.nullable(
    z.object({
      status: z.enum(['geldig', 'ongeldig', 'onbereikbaar']),
      checked_at: z.nullable(z.string()),
      name: z.nullable(z.string()),
    }),
  ),
  /** Asked in the webshop to become a business customer. */
  business_requested: z.boolean(),
  wholesale: z.boolean(),
  /** Fixed wholesale discount in basis points: 1250 = 12,50%. */
  wholesale_discount_bp: z.int().check(z.nonnegative()),
  /** Payment term in days; null = the default of the invoice settings. */
  payment_days: z.nullable(z.int()),
  document_language: z.enum(['nl', 'en']),
  /** The kind a new quote starts with (Melding: TAK-0360). */
  quote_kind: z.optional(z.enum(QUOTE_KINDS)),
  reminders_off: z.boolean(),
  /** Orders of this customer are invoiced and mailed automatically; off = a concept invoice to check first. */
  auto_invoice: z.boolean(),
  login: z.enum(LOGIN_STATES),
  archived: z.boolean(),
  /** Personal data erased (AVG); the card stays for the invoices and cannot be restored. */
  anonymized: z.boolean(),
  archived_at: z.nullable(z.string()),
  created_at: z.nullable(z.string()),
})
export type Customer = z.infer<typeof customerSchema>

const customerPageSchema = z.object({
  data: z.array(customerSchema),
  total: z.int().check(z.nonnegative()),
  page: z.int().check(z.positive()),
  per_page: z.int().check(z.positive()),
})
export type CustomerPage = z.infer<typeof customerPageSchema>

const cardQuoteSchema = z.object({
  id: z.guid(), number: z.string(), status: z.string(), status_label: z.string(), title: z.string(),
  total_cents: sensitiveNumber(), date: z.nullable(z.string()),
})
const cardOrderSchema = z.object({
  id: z.guid(), number: z.string(), status: z.string(), status_label: z.string(), total_incl_cents: sensitiveNumber(), created_at: z.nullable(z.string()),
})
const cardWorkOrderSchema = z.object({
  id: z.guid(), number: z.string(), status: z.string(), status_label: z.string(), title: z.string(), planned_date: z.nullable(z.string()),
})
const cardInvoiceSchema = z.object({
  /** A concept has no number yet. */
  id: z.guid(), number: z.nullable(z.string()), status: z.string(), status_label: z.string(), kind: z.string(), total_cents: sensitiveNumber(),
  invoice_date: z.nullable(z.string()), due_date: z.nullable(z.string()),
})
export type CardQuote = z.infer<typeof cardQuoteSchema>
export type CardOrder = z.infer<typeof cardOrderSchema>
export type CardWorkOrder = z.infer<typeof cardWorkOrderSchema>
export type CardInvoice = z.infer<typeof cardInvoiceSchema>

export const customerCardSchema = z.object({
  customer: customerSchema,
  /** The debtor of this customer; only with the right `facturen`. */
  debtor: z.nullable(z.object({ id: z.guid(), number: z.int() })),
  /** May change group, wholesale and the sign-in (right `beheer`). */
  may_manage: z.boolean(),
  /** The documents of the customer; each only with its own right (offertes, verkooporders, werkorders, facturen). */
  quotes: z.optional(z.array(cardQuoteSchema)),
  orders: z.optional(z.array(cardOrderSchema)),
  work_orders: z.optional(z.array(cardWorkOrderSchema)),
  invoices: z.optional(z.array(cardInvoiceSchema)),
})
export type CustomerCard = z.infer<typeof customerCardSchema>

const invitedCardSchema = z.extend(customerCardSchema, { message: z.string() })

const vatLookupSchema = z.object({
  vat_number: z.string(),
  status: z.enum(['geldig', 'ongeldig', 'onbereikbaar']),
  checked_at: z.string(),
  name: z.nullable(z.string()),
})
export type VatLookup = z.infer<typeof vatLookupSchema>

export const debtorSchema = z.object({
  id: z.guid(),
  number: z.int(),
  name: z.string(),
  contact: z.nullable(z.string()),
  address: z.nullable(z.string()),
  email: sensitiveNullable(z.string()),
  phone: sensitiveNullable(z.string()),
  vat_number: z.nullable(z.string()),
  customer_id: z.nullable(z.guid()),
  source: z.string(),
  source_label: z.string(),
  created_at: z.nullable(z.string()),
  updated_at: z.nullable(z.string()),
  /** Invoices of this debtor, the open amount of the final ones and the date of the latest. */
  invoice_count: z.optional(z.int()),
  open_cents: z.optional(z.int()),
  last_invoice: z.optional(z.nullable(z.string())),
})
export type Debtor = z.infer<typeof debtorSchema>

const debtorPageSchema = z.object({
  data: z.array(debtorSchema),
  total: z.int().check(z.nonnegative()),
  page: z.int().check(z.positive()),
  per_page: z.int().check(z.positive()),
})
export type DebtorPage = z.infer<typeof debtorPageSchema>

/** Group filter of the list; empty = everyone. */
export type CustomerGroupFilter = '' | 'particulier' | 'zakelijk' | 'groothandel' | 'aanvraag'
export type ArchiveFilter = 'verberg' | 'alleen' | 'alles'

export interface CustomerQuery {
  search?: string
  group?: CustomerGroupFilter
  archive?: ArchiveFilter
  page?: number
  perPage?: number
}

/** Default page size of the lists in the SPA (the pager offers 25, 50 and 100). */
export const PER_PAGE = 25

/** The query string of the customer list: only the filters that are set, so equal queries give equal paths. */
export function customersPath(query: CustomerQuery = {}): string {
  const params = new URLSearchParams()
  const search = query.search?.trim() ?? ''
  if (search !== '') params.set('q', search)
  if (query.group !== undefined && query.group !== '') params.set('group', query.group)
  if (query.archive !== undefined && query.archive !== 'verberg') params.set('archive', query.archive)
  params.set('page', String(query.page ?? 1))
  params.set('per_page', String(query.perPage ?? PER_PAGE))
  return `/api/customers?${params.toString()}`
}

export function debtorsPath(query: { search?: string; page?: number; perPage?: number } = {}): string {
  const params = new URLSearchParams()
  const search = query.search?.trim() ?? ''
  if (search !== '') params.set('q', search)
  params.set('page', String(query.page ?? 1))
  params.set('per_page', String(query.perPage ?? PER_PAGE))
  return `/api/debtors?${params.toString()}`
}

/** The fields of the customer form, as the API takes them. */
export interface CustomerInput {
  name: string
  email: string | null
  phone: string | null
  address: string | null
  customer_group: 'particulier' | 'zakelijk'
  company_name: string | null
  kvk_number: string | null
  vat_number: string | null
  /** Whole days, or the text as typed when it is not a number: the server answers with its own message. */
  payment_days: number | string | null
  document_language: 'nl' | 'en'
  quote_kind?: QuoteKind
}

/** Changing sends the whole card; group and wholesale only change with the right `beheer`. */
export interface CustomerUpdate extends CustomerInput {
  wholesale: boolean
  wholesale_discount_bp: number
  reminders_off: boolean
  auto_invoice: boolean
  /** Answers an open business request from the webshop (only with the right `beheer`). */
  business_decision?: 'approve' | 'reject'
}

export interface DebtorInput {
  name: string
  contact: string | null
  address: string | null
  email: string | null
  phone: string | null
  vat_number: string | null
}

const customerPath = (id: string): string => `/api/customers/${encodeURIComponent(id)}`

export function fetchCustomers(query: CustomerQuery = {}, client: ApiClient = api): Promise<CustomerPage> {
  return client.request(customersPath(query), { schema: customerPageSchema })
}

export function fetchCustomer(id: string, client: ApiClient = api): Promise<CustomerCard> {
  return client.request(customerPath(id), { schema: customerCardSchema })
}

export async function createCustomer(input: CustomerInput, client: ApiClient = api): Promise<Customer> {
  return (await client.request('/api/customers', { method: 'POST', body: input, schema: z.object({ customer: customerSchema }) })).customer
}

export function updateCustomer(id: string, input: CustomerUpdate, client: ApiClient = api): Promise<CustomerCard> {
  return client.request(customerPath(id), { method: 'PUT', body: input, schema: customerCardSchema })
}

export function archiveCustomer(id: string, client: ApiClient = api): Promise<CustomerCard> {
  return client.request(`${customerPath(id)}/archive`, { method: 'POST', schema: customerCardSchema })
}

export function restoreCustomer(id: string, client: ApiClient = api): Promise<CustomerCard> {
  return client.request(`${customerPath(id)}/restore`, { method: 'POST', schema: customerCardSchema })
}

/** Checks the stored VAT number with VIES again; the result is kept on the customer. */
export function checkCustomerVat(id: string, client: ApiClient = api): Promise<CustomerCard> {
  return client.request(`${customerPath(id)}/vat-check`, { method: 'POST', schema: customerCardSchema })
}

/** Looks up a VAT number with VIES for the form; writes nothing. */
export function lookupVat(vatNumber: string, client: ApiClient = api): Promise<VatLookup> {
  return client.request(`/api/customers/vat-lookup?${new URLSearchParams({ vat_number: vatNumber }).toString()}`, { schema: vatLookupSchema })
}

/** Makes the sign-in account if needed and mails the "wachtwoord instellen" link. */
export function inviteCustomer(id: string, client: ApiClient = api): Promise<CustomerCard & { message: string }> {
  return client.request(`${customerPath(id)}/invite`, { method: 'POST', schema: invitedCardSchema })
}

export function disableCustomerLogin(id: string, client: ApiClient = api): Promise<CustomerCard> {
  return client.request(`${customerPath(id)}/login/disable`, { method: 'POST', schema: customerCardSchema })
}

export function enableCustomerLogin(id: string, client: ApiClient = api): Promise<CustomerCard> {
  return client.request(`${customerPath(id)}/login/enable`, { method: 'POST', schema: customerCardSchema })
}

export function fetchDebtors(query: { search?: string; page?: number; perPage?: number } = {}, client: ApiClient = api): Promise<DebtorPage> {
  return client.request(debtorsPath(query), { schema: debtorPageSchema })
}

/** The debtors of the current search as an Excel file. */
export function downloadDebtorExport(search = '', client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(`/api/debtors/export${search === '' ? '' : `?q=${encodeURIComponent(search)}`}`)
}

export function updateDebtor(id: string, input: DebtorInput, client: ApiClient = api): Promise<Debtor> {
  return client.request(`/api/debtors/${encodeURIComponent(id)}`, { method: 'PUT', body: input, schema: debtorSchema })
}

export const BULK_ACTIONS = ['archive', 'restore', 'delete'] as const
export type BulkAction = (typeof BULK_ACTIONS)[number]

const bulkResultSchema = z.object({
  action: z.enum(BULK_ACTIONS),
  done: z.int().check(z.nonnegative()),
  /** Customers that were left alone, with the reason. */
  blocked: z.array(z.object({ id: z.string(), name: z.string(), reason: z.string() })),
})
export type BulkResult = z.infer<typeof bulkResultSchema>

/** Archives or restores up to 100 customers at once; the server says which ones it left alone. */
export function bulkCustomers(action: Exclude<BulkAction, 'delete'>, ids: readonly string[], client: ApiClient = api): Promise<BulkResult> {
  return client.request('/api/customers/bulk', { method: 'POST', body: { action, ids }, schema: bulkResultSchema })
}

/** Deletes up to 100 customers for good (administrator, password again); customers with a sign-in or documents stay. */
export function deleteCustomers(ids: readonly string[], password: string, client: ApiClient = api): Promise<BulkResult> {
  return client.request('/api/customers/bulk-delete', { method: 'POST', body: { ids, password }, schema: bulkResultSchema })
}

const addressLookupSchema = z.object({
  found: z.boolean(),
  message: z.optional(z.string()),
  street: z.optional(z.string()),
  house_number: z.optional(z.string()),
  suffix: z.optional(z.string()),
  postcode: z.optional(z.string()),
  city: z.optional(z.string()),
  /** The address as the BAG writes it ("Straat 12A\n8071 AB Plaats"); this is what the customer form stores. */
  text: z.optional(z.string()),
})
export type AddressLookup = z.infer<typeof addressLookupSchema>

/** Looks up an address in the BAG by postcode and house number; writes nothing. */
export function lookupAddress(postcode: string, houseNumber: string, suffix: string, client: ApiClient = api): Promise<AddressLookup> {
  const params = new URLSearchParams({ postcode, house_number: houseNumber })
  if (suffix.trim() !== '') params.set('suffix', suffix)
  return client.request(`/api/address-lookup?${params.toString()}`, { schema: addressLookupSchema })
}

const IMPORT_STATUSES = ['nieuw', 'wijzigt', 'ongewijzigd', 'fout'] as const
export type ImportStatus = (typeof IMPORT_STATUSES)[number]

export const importPreviewSchema = z.object({
  /** Columns in the file that are not used. */
  unknown: z.array(z.string()),
  counts: z.object({ nieuw: z.int(), wijzigt: z.int(), ongewijzigd: z.int(), fout: z.int() }),
  rows: z.array(
    z.object({
      line: z.int(),
      status: z.enum(IMPORT_STATUSES),
      name: z.string(),
      email: sensitiveText(),
      matched_by: z.nullable(z.string()),
      problems: z.array(z.string()),
      changes: z.array(z.object({ field: z.string(), label: z.string(), from: z.string(), to: z.string() })),
    }),
  ),
})
export type ImportPreview = z.infer<typeof importPreviewSchema>

const importDoneSchema = z.object({
  created: z.int(),
  updated: z.int(),
  skipped: z.int(),
  unchanged: z.int(),
  failed: z.array(z.object({ line: z.int(), message: z.string() })),
})
export type ImportDone = z.infer<typeof importDoneSchema>

/** The Excel file goes up as it is; the server reads it (no spreadsheet library in the browser). */
function importBody(file: File, apply: boolean, skipErrors: boolean): FormData {
  const body = new FormData()
  body.set('file', file)
  if (apply) body.set('apply', '1')
  if (skipErrors) body.set('skip_errors', '1')
  return body
}

/** Checks an Excel file with customers; writes nothing. */
export function previewCustomerImport(file: File, client: ApiClient = api): Promise<ImportPreview> {
  return client.request('/api/customers/import', { method: 'POST', body: importBody(file, false, false), schema: importPreviewSchema })
}

/** Writes the new and changed rows of the same file; `skipErrors` leaves the wrong rows out. */
export function applyCustomerImport(file: File, skipErrors: boolean, client: ApiClient = api): Promise<ImportDone> {
  return client.request('/api/customers/import', { method: 'POST', body: importBody(file, true, skipErrors), schema: importDoneSchema })
}

/** The customers of the current filter as an Excel file. */
export function downloadCustomerExport(query: Omit<CustomerQuery, 'page' | 'perPage'> = {}, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(customersPath(query).replace('/api/customers?', '/api/customers/export?'))
}

/** The example Excel file for the import. */
export function downloadImportTemplate(client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download('/api/customers/import/template')
}

/** All personal data of one customer as an Excel file (AVG: inzage en overdraagbaarheid). */
export function downloadPrivacyExport(id: string, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(`${customerPath(id)}/privacy-export`)
}

const anonymizePreviewSchema = z.object({ anonymized: z.boolean(), blockers: z.array(z.string()), warnings: z.array(z.string()) })

/** Whether the customer can be erased now, what blocks it and what to know first (an open invoice). */
export function fetchAnonymizePreview(id: string, client: ApiClient = api): Promise<z.infer<typeof anonymizePreviewSchema>> {
  return client.request(`${customerPath(id)}/anonymize-preview`, { schema: anonymizePreviewSchema })
}

/** Erases the personal data of a customer for good; needs the exact name and the password of the administrator. */
export function anonymizeCustomer(id: string, confirm: string, password: string, client: ApiClient = api): Promise<CustomerCard> {
  return client.request(`${customerPath(id)}/anonymize`, { method: 'POST', body: { confirm, password }, schema: customerCardSchema })
}

/** All personal data of a webshop guest without customer card, found by e-mail address, as an Excel file (TAK-0334). */
export function downloadGuestPrivacyExport(email: string, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(`/api/customers/guest-privacy-export?email=${encodeURIComponent(email)}`)
}

const guestErasedSchema = z.object({ counts: record(z.int()) })

/** Erases the personal data of a guest for good; needs the address typed again and the password of the administrator. */
export function anonymizeGuest(email: string, confirm: string, password: string, client: ApiClient = api): Promise<z.infer<typeof guestErasedSchema>> {
  return client.request('/api/customers/guest-anonymize', { method: 'POST', body: { email, confirm, password }, schema: guestErasedSchema })
}

/** Dutch label of the sign-in state, with the tone of its pill (never colour alone). */
export function loginLabel(state: LoginState): { label: string; tone: 'neutral' | 'success' | 'warning' | 'danger' } {
  switch (state) {
    case 'actief':
      return { label: 'Kan inloggen', tone: 'success' }
    case 'uitgenodigd':
      return { label: 'Uitnodiging open', tone: 'warning' }
    case 'uitgeschakeld':
      return { label: 'Inlog uit', tone: 'danger' }
    default:
      return { label: 'Geen inlog', tone: 'neutral' }
  }
}

/** Basis points as a Dutch percentage: 1250 → "12,5%". */
export function percentLabel(basisPoints: number): string {
  return `${(basisPoints / 100).toLocaleString('nl-NL', { maximumFractionDigits: 2 })}%`
}

/** First data of the Klanten screen: the first page without filters. */
export const customersPreload = preloaded(() => fetchCustomers())

/** First data of the Debiteuren screen. */
export const debtorsPreload = preloaded(() => fetchDebtors())

const momentFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'Europe/Amsterdam', dateStyle: 'medium', timeStyle: 'short' })

/** A moment from the API (UTC) as Dutch text in Europe/Amsterdam. */
export function momentLabel(iso: string | null): string {
  if (iso === null) return ''
  const date = new Date(iso)
  return Number.isNaN(date.getTime()) ? '' : momentFormat.format(date)
}
