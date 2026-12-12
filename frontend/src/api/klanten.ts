import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'

/**
 * Client for customers (`/api/customers`, right `klanten`) and debtors (`/api/debtors`, right `facturen`), ADR 0022.
 * Group, wholesale and the sign-in of a customer are for administrators only; the server checks it.
 */

export const LOGIN_STATES = ['geen', 'uitgenodigd', 'actief', 'uitgeschakeld'] as const
export type LoginState = (typeof LOGIN_STATES)[number]

export const customerSchema = z.object({
  id: z.uuid(),
  name: z.string(),
  company_name: z.nullable(z.string()),
  email: z.nullable(z.string()),
  phone: z.nullable(z.string()),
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
  reminders_off: z.boolean(),
  login: z.enum(LOGIN_STATES),
  archived: z.boolean(),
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

export const customerCardSchema = z.object({
  customer: customerSchema,
  /** The debtor of this customer; only with the right `facturen`. */
  debtor: z.nullable(z.object({ id: z.uuid(), number: z.int() })),
  /** May change group, wholesale and the sign-in (right `beheer`). */
  may_manage: z.boolean(),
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
  id: z.uuid(),
  number: z.int(),
  name: z.string(),
  contact: z.nullable(z.string()),
  address: z.nullable(z.string()),
  email: z.nullable(z.string()),
  phone: z.nullable(z.string()),
  vat_number: z.nullable(z.string()),
  customer_id: z.nullable(z.uuid()),
  source: z.string(),
  source_label: z.string(),
  created_at: z.nullable(z.string()),
  updated_at: z.nullable(z.string()),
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
}

/** Changing sends the whole card; group and wholesale only change with the right `beheer`. */
export interface CustomerUpdate extends CustomerInput {
  wholesale: boolean
  wholesale_discount_bp: number
  reminders_off: boolean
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

export function updateDebtor(id: string, input: DebtorInput, client: ApiClient = api): Promise<Debtor> {
  return client.request(`/api/debtors/${encodeURIComponent(id)}`, { method: 'PUT', body: input, schema: debtorSchema })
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

/** A typed Dutch percentage ("12,5") as basis points, or null when it is not a number. */
export function parsePercent(text: string): number | null {
  const value = Number(text.trim().replace(',', '.'))
  return text.trim() === '' || !Number.isFinite(value) ? null : Math.round(value * 100)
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
