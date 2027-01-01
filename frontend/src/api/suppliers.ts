import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'
import { sensitiveNullable } from './sensitive'

/** Client for the suppliers (domain Suppliers), under /api/suppliers. Every route needs the right `voorraad`. */

/** Without the right `inkoop.inzien` the server gives the id, the name and `archived` only. */
export const supplierSummarySchema = z.object({
  id: z.guid(),
  name: z.string(),
  code: z.optional(z.nullable(z.string())),
  contact_name: z.optional(z.nullable(z.string())),
  email: z.optional(z.nullable(z.string())),
  phone: z.optional(z.nullable(z.string())),
  city: z.optional(z.nullable(z.string())),
  archived: z.boolean(),
})
export type SupplierSummary = z.infer<typeof supplierSummarySchema>

export const SUPPLIER_CONTACT_ROLES = [
  { value: 'inkoop', label: 'Inkoop' },
  { value: 'verkoop', label: 'Verkoop' },
  { value: 'administratie', label: 'Administratie' },
  { value: 'logistiek', label: 'Logistiek' },
  { value: 'overig', label: 'Overig' },
] as const

const contactSchema = z.object({
  id: z.guid(),
  name: z.string(),
  role: z.string(),
  email: z.nullable(z.string()),
  phone: z.nullable(z.string()),
  mobile: z.optional(z.nullable(z.string())),
})

export const supplierSchema = z.object({
  id: z.guid(),
  name: z.string(),
  code: z.nullable(z.string()),
  contact_name: z.nullable(z.string()),
  email: z.nullable(z.string()),
  order_email: z.nullable(z.string()),
  phone: z.nullable(z.string()),
  website: z.nullable(z.string()),
  address: z.nullable(z.string()),
  postal_code: z.nullable(z.string()),
  city: z.nullable(z.string()),
  country: z.nullable(z.string()),
  /** Language of the purchase order: nl, en or de; null = automatic by country (Melding: TAK-0022). */
  language: z.optional(z.nullable(z.string())),
  /** Where this supplier delivers by default (Melding: TAK-0651); null = the general default. */
  delivery_location_id: z.optional(z.nullable(z.guid())),
  customer_no: z.nullable(z.string()),
  vat_no: z.nullable(z.string()),
  chamber_no: z.nullable(z.string()),
  iban: z.nullable(z.string()),
  pickup_address: z.optional(z.nullable(z.string())),
  bank: z.optional(z.nullable(z.string())),
  bic: z.optional(z.nullable(z.string())),
  creditor_no: z.optional(z.nullable(z.string())),
  currency: z.optional(z.nullable(z.string())),
  prepayment: z.optional(z.boolean()),
  deposit_pct: z.optional(z.nullable(z.string())),
  production_days: z.optional(z.nullable(z.int())),
  transport_days: z.optional(z.nullable(z.int())),
  incoterm: z.optional(z.nullable(z.string())),
  discount_note: z.optional(z.nullable(z.string())),
  payment_days: z.nullable(z.int()),
  min_order_amount_cents: z.nullable(z.int()),
  franco_amount_cents: z.nullable(z.int()),
  default_discount_pct: sensitiveNullable(z.string()),
  notes: z.nullable(z.string()),
  price_factor: sensitiveNullable(z.string()),
  vat_status: z.nullable(z.string()),
  vat_checked_at: z.nullable(z.string()),
  vat_name: z.nullable(z.string()),
  archived: z.boolean(),
  contacts: z.array(contactSchema),
})
export type Supplier = z.infer<typeof supplierSchema>

const supplierPageSchema = z.object({
  data: z.array(supplierSummarySchema),
  total: z.int().check(z.nonnegative()),
  page: z.int().check(z.positive()),
  per_page: z.int().check(z.positive()),
})
export type SupplierPage = z.infer<typeof supplierPageSchema>

export type SupplierStatus = 'actief' | 'archief'

export interface SupplierQuery {
  search?: string
  status?: SupplierStatus
  page?: number
  perPage?: number
}

export const SUPPLIERS_PER_PAGE = 25

export function suppliersPath(query: SupplierQuery = {}): string {
  const params = new URLSearchParams()
  const search = query.search?.trim() ?? ''
  if (search !== '') params.set('q', search)
  if (query.status === 'archief') params.set('status', 'archief')
  params.set('page', String(query.page ?? 1))
  params.set('per_page', String(query.perPage ?? SUPPLIERS_PER_PAGE))
  return `/api/suppliers?${params.toString()}`
}

/** What the form sends: every field, empty ones as null; contacts replace the old list. */
export interface SupplierInput {
  name: string
  code: string | null
  contact_name: string | null
  email: string | null
  order_email: string | null
  phone: string | null
  website: string | null
  address: string | null
  postal_code: string | null
  city: string | null
  country: string | null
  language?: string | null
  delivery_location_id?: string | null
  customer_no: string | null
  vat_no: string | null
  chamber_no: string | null
  iban: string | null
  pickup_address: string | null
  bank: string | null
  bic: string | null
  creditor_no: string | null
  currency: string | null
  prepayment: boolean
  deposit_pct: string | null
  production_days: number | null
  transport_days: number | null
  incoterm: string | null
  discount_note: string | null
  payment_days: number | null
  min_order_amount_cents: number | null
  franco_amount_cents: number | null
  default_discount_pct: string | null
  notes: string | null
  contacts: { name: string; role: string; email: string | null; phone: string | null; mobile: string | null }[]
}

const path = (id: string): string => `/api/suppliers/${encodeURIComponent(id)}`

export function fetchSuppliers(query: SupplierQuery = {}, client: ApiClient = api): Promise<SupplierPage> {
  return client.request(suppliersPath(query), { schema: supplierPageSchema })
}

export function fetchSupplier(id: string, client: ApiClient = api): Promise<Supplier> {
  return client.request(path(id), { schema: supplierSchema })
}

export function createSupplier(input: SupplierInput, client: ApiClient = api): Promise<Supplier> {
  return client.request('/api/suppliers', { method: 'POST', body: input, schema: supplierSchema })
}

export function updateSupplier(id: string, input: SupplierInput, client: ApiClient = api): Promise<Supplier> {
  return client.request(path(id), { method: 'PUT', body: input, schema: supplierSchema })
}

/** Checks the stored VAT number with VIES and keeps the result on the supplier. */
export function checkSupplierVat(id: string, client: ApiClient = api): Promise<Supplier> {
  return client.request(`/api/suppliers/${encodeURIComponent(id)}/vat-check`, { method: 'POST', schema: supplierSchema })
}

const vatLookupSchema = z.object({
  vat_number: z.string(),
  status: z.enum(['geldig', 'ongeldig', 'onbereikbaar']),
  checked_at: z.string(),
  name: z.nullable(z.string()),
  address: z.nullable(z.string()),
})
export type SupplierVatLookup = z.infer<typeof vatLookupSchema>

/** Looks up a VAT number with VIES for the form, also for a supplier that is not saved yet; writes nothing. */
export function lookupSupplierVat(vatNumber: string, client: ApiClient = api): Promise<SupplierVatLookup> {
  return client.request(`/api/suppliers/vat-lookup?${new URLSearchParams({ vat_number: vatNumber }).toString()}`, { schema: vatLookupSchema })
}

export function archiveSupplier(id: string, client: ApiClient = api): Promise<Supplier> {
  return client.request(`${path(id)}/archive`, { method: 'POST', schema: supplierSchema })
}

export function restoreSupplier(id: string, client: ApiClient = api): Promise<Supplier> {
  return client.request(`${path(id)}/restore`, { method: 'POST', schema: supplierSchema })
}

/** Only for a supplier no article or order uses; otherwise the server answers 422 and archiving is the way. */
export function deleteSupplier(id: string, client: ApiClient = api): Promise<void> {
  return client.request(path(id), { method: 'DELETE' })
}

/** First data of the Leveranciers screen: the first page of active suppliers. */
export const suppliersPreload = preloaded(() => fetchSuppliers())
