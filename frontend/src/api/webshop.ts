import * as z from 'zod/mini'

import { partKind } from '@/part'
import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'
import { QUOTE_KINDS, type QuoteKind } from './quote-installation'
import { record } from './record'
import { sensitiveNullable, sensitiveNumber, sensitiveText } from './sensitive'

/**
 * Webshop orders in the app (ADR 0046): list, detail and cancel. Amounts come from the API in cents; the app only
 * shows them.
 */

export const ORDER_STATUSES = ['nieuw', 'werkorder', 'verzonden', 'geannuleerd'] as const
export type OrderStatus = (typeof ORDER_STATUSES)[number]

/** Where an order came from: the "Bron" column and filter of the list. */
export const ORDER_SOURCES = ['webshop', 'whatsapp', 'telefoon', 'email', 'balie', 'offerte'] as const
export type OrderSource = (typeof ORDER_SOURCES)[number]
export const SOURCE_LABELS: Record<OrderSource, string> = {
  webshop: 'Webshop',
  whatsapp: 'WhatsApp',
  telefoon: 'Telefoon',
  email: 'E-mail',
  balie: 'Balie',
  offerte: 'Offerte',
}

export const PER_PAGE = 50

const orderSummarySchema = z.object({
  id: z.guid(),
  number: z.string(),
  customer_id: z.nullable(z.guid()),
  customer_group: z.enum(['particulier', 'zakelijk']),
  status: z.enum(ORDER_STATUSES),
  payment_method: z.enum(['online', 'rekening']),
  pay_status: z.nullable(z.enum(['open', 'betaald', 'mislukt', 'verlopen'])),
  name: z.string(),
  email: sensitiveText(),
  shipping_method: z.string(),
  total_incl_cents: sensitiveNumber(),
  paid_at: z.nullable(z.string()),
  created_at: z.nullable(z.string()),
  source: z.enum(ORDER_SOURCES),
  /** A shop order that the customer pays up front by bank transfer. */
  bank_transfer: z.optional(z.boolean()),
  /** Handel or Installatie, only in the list (ADR 0172). */
  sales_kind: z.optional(z.enum(QUOTE_KINDS)),
  /** For how many days the order waits for its payment, only in the list; null when it waits for none. */
  waiting_days: z.optional(z.nullable(z.int())),
})
export type OrderSummary = z.infer<typeof orderSummarySchema>

const addressSchema = z.object({
  name: z.string(),
  company: z.optional(z.nullable(z.string())),
  street: z.string(),
  house_number: z.string(),
  postcode: z.string(),
  city: z.string(),
  country: z.string(),
})
export type OrderAddress = z.infer<typeof addressSchema>

const orderLineSchema = z.object({
  id: z.optional(z.guid()),
  position: z.int(),
  article_id: z.nullable(z.guid()),
  code: z.string(),
  name: z.string(),
  unit: z.string(),
  qty: z.int(),
  vat_rate: z.int(),
  unit_excl_cents: sensitiveNumber(),
  unit_incl_cents: sensitiveNumber(),
  line_excl_cents: sensitiveNumber(),
  line_incl_cents: sensitiveNumber(),
})

export const orderSchema = z.extend(orderSummarySchema, {
  guest: z.boolean(),
  wholesale: z.boolean(),
  phone: sensitiveNullable(z.string()),
  address: addressSchema,
  billing_address: z.nullable(addressSchema),
  shipping_excl_cents: sensitiveNumber(),
  shipping_vat_cents: sensitiveNumber(),
  prices_excl: z.boolean(),
  excl_cents: sensitiveNumber(),
  vat_cents: sensitiveNumber(),
  note: z.nullable(z.string()),
  cancelled_at: z.nullable(z.string()),
  allow_partial: z.boolean(),
  /** VAT evidence: the number the customer gave and its VIES check (the VAT of the order never follows a later check). */
  vat_shifted: z.optional(z.boolean()),
  vat_number: z.optional(z.nullable(z.string())),
  vat_check: z.optional(z.nullable(z.object({ status: z.string(), checked_at: z.nullable(z.string()), name: z.optional(z.nullable(z.string())) }))),
  /** How long the order holds its stock (online: 30 minutes while unpaid; on account: the days of Betalen). */
  reserved_until: z.optional(z.nullable(z.string())),
  stock_hold_until: z.optional(z.nullable(z.string())),
  reservation_released_at: z.optional(z.nullable(z.string())),
  lines: z.array(orderLineSchema),
})
export type Order = z.infer<typeof orderSchema>

const orderPageSchema = z.object({
  data: z.array(orderSummarySchema),
  total: z.int().check(z.nonnegative()),
  page: z.int().check(z.positive()),
  per_page: z.int().check(z.positive()),
  /** Orders per status over all orders (the line under the filters). */
  counts: z.optional(record(z.int())),
})
export type OrderPage = z.infer<typeof orderPageSchema>

const orderDetailSchema = z.object({
  order: orderSchema,
  payments: z.array(
    z.object({ provider_id: z.string(), status: z.string(), amount_cents: sensitiveNumber(), created_at: z.nullable(z.string()) }),
  ),
  /** The quote this order was made from (staff screen only), for the link back. */
  quote: z.optional(z.nullable(z.object({ id: z.string(), number: z.string() }))),
  /** The work order made from this order (staff screen only); a cancelled one only when there is no other. */
  work_order: z.optional(z.nullable(z.object({ id: z.guid(), number: z.string(), cancelled: z.boolean() }))),
  /** Picking status (TAK-0042): not started, in picking by someone, or picked. */
  picking: z.optional(z.object({
    status: z.enum(['none', 'in_picking', 'picked']),
    started_at: z.nullable(z.string()),
    started_by: z.nullable(z.string()),
    picked_at: z.nullable(z.string()),
  })),
  /** Changing the order afterwards (TAK-0041): can lines still be changed (`full`) or only added, may the customer change it, and the log. */
  edit: z.optional(z.object({
    open: z.boolean(),
    full: z.boolean(),
    paid: z.optional(z.boolean()),
    customer_allowed: z.boolean(),
    changes: z.array(z.object({
      by: z.string(),
      name: z.string(),
      summary: z.array(z.object({ op: z.string(), code: z.string(), name: z.string(), qty: z.int(), from: z.optional(z.int()),
        /** Shipping cost before and after (or by the rates), only on the shipping entries. */
        from_cents: z.optional(z.int()), to_cents: z.optional(z.int()) })),
      total_before_cents: sensitiveNumber(),
      total_after_cents: sensitiveNumber(),
      at: z.string(),
    })),
  })),
  /** What staff entered by hand on a sales order (TAK-0040); only the staff screen gets this. */
  entry: z.optional(z.object({
    customer_reference: z.nullable(z.string()),
    contact_person: z.nullable(z.string()),
    desired_on: z.nullable(z.string()),
    internal_note: z.nullable(z.string()),
    source_message: z.nullable(z.string()),
  })),
  /** Only for an order paid online or up front: what is still due and who registered a bank payment (ADR 0173). */
  prepayment: z.optional(z.nullable(z.object({ due_cents: sensitiveNumber(), covered: z.boolean(), registered_by: z.nullable(z.string()) }))),
  /** When the customer agreed to the terms at the checkout and the version of the texts. */
  terms: z.optional(z.nullable(z.object({ accepted_at: z.string(), version: z.nullable(z.int()) }))),
  /** The customer ticked "Ik bestel zakelijk, zonder bedenktijd". */
  ordered_as_business: z.optional(z.boolean()),
})
export type OrderDetail = z.infer<typeof orderDetailSchema>

export interface OrderQuery {
  search?: string
  status?: OrderStatus | ''
  source?: OrderSource | ''
  salesKind?: QuoteKind | ''
  /** Only the orders that wait for their payment. */
  waiting?: boolean
  /** First and last day of the period (Y-m-d), in Amsterdam time. */
  from?: string
  to?: string
  page?: number
  perPage?: number
}

export function ordersPath(query: OrderQuery = {}): string {
  const params = new URLSearchParams()
  const search = query.search?.trim() ?? ''
  if (search !== '') params.set('q', search)
  if (query.status) params.set('status', query.status)
  if (query.source) params.set('source', query.source)
  if (query.salesKind) params.set('sales_kind', query.salesKind)
  if (query.waiting) params.set('payment', 'waiting')
  if (query.from) params.set('from', query.from)
  if (query.to) params.set('to', query.to)
  params.set('page', String(query.page ?? 1))
  params.set('per_page', String(query.perPage ?? PER_PAGE))
  return `/api/webshop/orders?${params.toString()}`
}

export function fetchOrders(query: OrderQuery = {}, client: ApiClient = api): Promise<OrderPage> {
  return client.request(ordersPath(query), { schema: orderPageSchema })
}

/** The orders of the list as Excel (orders and lines): the same search and status, no paging. */
export function downloadOrdersExcel(query: OrderQuery = {}, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(ordersPath(query).replace('/api/webshop/orders?', '/api/webshop/orders.xlsx?'))
}

export function fetchOrder(id: string, client: ApiClient = api): Promise<OrderDetail> {
  return client.request(`/api/webshop/orders/${encodeURIComponent(id)}`, { schema: orderDetailSchema })
}

/** Cancels an order; `mailed` says whether the customer gets a mail about it, with the reason when there is one. */
export function cancelOrder(id: string, notice: { send_mail: boolean; reason?: string }, client: ApiClient = api): Promise<{ order: Order; mailed: boolean }> {
  return client.request(`/api/webshop/orders/${encodeURIComponent(id)}/cancel`, { method: 'POST', body: notice, schema: z.object({ order: orderSchema, mailed: z.boolean() }) })
}

/** What was made with the old address and does not follow a change by itself. */
const staleSchema = z.object({ labels: z.array(z.int()), slip: z.boolean(), shipments: z.array(z.string()), purchase_orders: z.array(z.string()) })
export type StaleAddress = z.infer<typeof staleSchema>

/** Corrects the delivery address and contact details of an order that is not shipped yet. */
export async function updateOrderDetails(id: string, details: { address: OrderAddress; email: string; phone: string }, client: ApiClient = api): Promise<StaleAddress> {
  const result = await client.request(`/api/webshop/orders/${encodeURIComponent(id)}/details`, { method: 'PUT', body: details, schema: z.object({ stale: staleSchema }) })
  return result.stale
}

/** Mails the confirmation to the customer once more. */
export async function resendConfirmation(id: string, client: ApiClient = api): Promise<void> {
  await client.request(`/api/webshop/orders/${encodeURIComponent(id)}/confirmation`, { method: 'POST', body: {}, schema: z.object({}) })
}

/** Registers that a bank transfer for a prepaid order came in: the order is paid and can be picked. */
export async function registerPayment(id: string, dueCents: number, client: ApiClient = api): Promise<Order> {
  const result = await client.request(`/api/webshop/orders/${encodeURIComponent(id)}/payment-received`, { method: 'POST', body: { due_cents: dueCents }, schema: z.object({ order: orderSchema }) })
  return result.order
}

const agreedTermsSchema = z.object({ number: z.int(), since: z.nullable(z.string()), texts: z.array(z.object({ title: z.string(), text: z.string() })) })
export type AgreedTerms = z.infer<typeof agreedTermsSchema>

/** The texts the customer agreed to, as they were when ordering. */
export function fetchOrderTerms(id: string, client: ApiClient = api): Promise<AgreedTerms> {
  return client.request(`/api/webshop/orders/${encodeURIComponent(id)}/terms`, { schema: agreedTermsSchema })
}

/** Turns "deellevering toestaan" of a new order on or off (off: shipped in one go or not at all). */
const orderInvoiceItemSchema = z.object({ id: z.guid(), number: z.nullable(z.string()), status: z.string(), status_label: z.string(), total_cents: sensitiveNumber(), credited_at: z.optional(z.nullable(z.string())) })
const orderInvoiceSchema = z.object({
  invoice: z.nullable(orderInvoiceItemSchema),
  // Every invoice of the order, oldest first (one per shipment for an order on account); absent on the create answer.
  invoices: z.optional(z.array(orderInvoiceItemSchema)),
  // Deliveries of an order on account that still have no invoice.
  missing_deliveries: z._default(z.int(), 0),
})
export type OrderInvoice = NonNullable<z.infer<typeof orderInvoiceSchema>['invoice']>

/** The amount of the invoices that are final, not yet paid and not credited (concepts are not yet owed). */
export function openInvoiceCents(invoices: readonly OrderInvoice[]): number {
  return invoices.filter((invoice) => invoice.status === 'definitief' && (invoice.credited_at ?? null) === null).reduce((sum, invoice) => sum + invoice.total_cents, 0)
}

/** The invoice of an order, or null while there is none (an order on account gets it at shipping). */
export async function fetchOrderInvoice(id: string, client: ApiClient = api): Promise<OrderInvoice | null> {
  const result = await client.request(`/api/webshop/orders/${encodeURIComponent(id)}/invoice`, { schema: orderInvoiceSchema })
  return result.invoice
}

export interface OrderInvoices {
  /** Oldest first; empty while there is none. */
  invoices: OrderInvoice[]
  /** How many deliveries still have no invoice of their own. */
  missing: number
}

function invoicesOf(result: z.infer<typeof orderInvoiceSchema>): OrderInvoices {
  return { invoices: result.invoices ?? (result.invoice === null ? [] : [result.invoice]), missing: result.missing_deliveries }
}

/** All invoices of an order. */
export async function fetchOrderInvoices(id: string, client: ApiClient = api): Promise<OrderInvoices> {
  return invoicesOf(await client.request(`/api/webshop/orders/${encodeURIComponent(id)}/invoice`, { schema: orderInvoiceSchema }))
}

/** Makes the missing invoice(s) of an order by hand: of a paid or shipped order, or of a delivery that has none yet. */
export async function makeOrderInvoice(id: string, client: ApiClient = api): Promise<OrderInvoices> {
  return invoicesOf(await client.request(`/api/webshop/orders/${encodeURIComponent(id)}/invoice`, { method: 'POST', body: {}, schema: orderInvoiceSchema }))
}

/** What goes back to the customer after dropping the rest of an order: online, and what staff pay back themselves. */
const droppedSchema = z.object({ refund_cents: sensitiveNumber(), by_hand_cents: sensitiveNumber(), already_cents: sensitiveNumber() })
export type DroppedRest = z.infer<typeof droppedSchema>

/** Drops what a partly shipped order still has open; the order ends with what was delivered. */
export function dropOrderRest(id: string, client: ApiClient = api): Promise<DroppedRest> {
  return client.request(`/api/webshop/orders/${encodeURIComponent(id)}/drop-rest`, { method: 'POST', body: {}, schema: droppedSchema })
}

/** Checks the VAT number of the order with VIES again; only the evidence changes. */
export async function recheckOrderVat(id: string, client: ApiClient = api): Promise<Order> {
  const result = await client.request(`/api/webshop/orders/${encodeURIComponent(id)}/vat-check`, { method: 'POST', body: {}, schema: z.object({ order: orderSchema }) })
  return result.order
}

export type OrderChange =
  | { op: 'add'; code: string; qty: number; unit_excl_cents?: number }
  | { op: 'qty'; line_id: string; qty: number }
  | { op: 'remove'; line_id: string }

/** Changes an open order (TAK-0041): lines added, changed or removed in one call; the confirmation mail is optional. */
export async function changeOrder(id: string, changes: OrderChange[], sendConfirmation: boolean, client: ApiClient = api): Promise<Order> {
  const result = await client.request(`/api/webshop/orders/${encodeURIComponent(id)}/changes`, {
    method: 'POST',
    body: { changes, send_confirmation: sendConfirmation },
    schema: z.object({ order: orderSchema }),
  })
  return result.order
}

const changePreviewSchema = z.object({
  prices_excl: z.boolean(),
  total_before_cents: z.int(),
  total_after_cents: z.int(),
  lines: z.array(z.object({ id: z.string(), new: z.boolean(), code: z.string(), qty: z.int(), unit_excl_cents: z.int(), unit_incl_cents: z.int(), line_excl_cents: z.int(), line_incl_cents: z.int() })),
})
export type ChangePreview = z.infer<typeof changePreviewSchema>

/** The prices and the total an order would get with these changes; nothing is saved. */
export function previewOrderChange(id: string, changes: OrderChange[], client: ApiClient = api): Promise<ChangePreview> {
  return client.request(`/api/webshop/orders/${encodeURIComponent(id)}/changes/preview`, { method: 'POST', body: { changes }, schema: changePreviewSchema })
}

/** Lets staff lock an open order for changes by the customer, or allow them again. */
export async function setCustomerEdit(id: string, allow: boolean, client: ApiClient = api): Promise<void> {
  await client.request(`/api/webshop/orders/${encodeURIComponent(id)}/customer-edit`, {
    method: 'PUT',
    body: { allow },
    schema: z.object({ allow: z.boolean() }),
  })
}

export async function setAllowPartial(id: string, allow: boolean, client: ApiClient = api): Promise<Order> {
  const result = await client.request(`/api/webshop/orders/${encodeURIComponent(id)}/allow-partial`, {
    method: 'PUT',
    body: { allow },
    schema: z.object({ order: orderSchema }),
  })
  return result.order
}

/** First data of the Bestellingen screen: the first page without filters. */
export const ordersPreload = preloaded(() => fetchOrders({ salesKind: partKind() }), partKind)

export const STATUS_LABELS: Record<OrderStatus, string> = { nieuw: 'Nieuw', werkorder: 'Via werkorder', verzonden: 'Verzonden', geannuleerd: 'Geannuleerd' }

const PAY_LABELS: Record<string, string> = { open: 'Open', betaald: 'Betaald', mislukt: 'Mislukt', verlopen: 'Verlopen' }

/** How the order is paid, in Dutch: "Op rekening", "Online: Betaald" or, when it is paid up front by bank, "Vooraf betalen: Open". */
export function paymentLabel(order: Pick<OrderSummary, 'payment_method' | 'pay_status' | 'bank_transfer'> & { source?: string | undefined }): string {
  if (order.payment_method === 'rekening') return 'Op rekening'
  if (order.bank_transfer || (order.source !== undefined && order.source !== 'webshop')) return `Vooraf betalen: ${PAY_LABELS[order.pay_status ?? 'open'] ?? 'Open'}`
  return `Online: ${PAY_LABELS[order.pay_status ?? 'open'] ?? 'Open'}`
}

const SHIPPING_LABELS: Record<string, string> = { dpd: 'DPD', pallet: 'Pallet', eigen: 'Eigen transport', ophalen: 'Afhalen' }

export function shippingLabel(method: string): string {
  return SHIPPING_LABELS[method] ?? method
}

const momentFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'Europe/Amsterdam', dateStyle: 'medium', timeStyle: 'short' })

/** A moment from the API (UTC) as Dutch text in Europe/Amsterdam. */
export function orderMoment(iso: string | null): string {
  if (iso === null) return ''
  const date = new Date(iso)
  return Number.isNaN(date.getTime()) ? '' : momentFormat.format(date)
}
