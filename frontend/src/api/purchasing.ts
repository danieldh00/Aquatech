import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'
import { readyOrdersSchema } from './receipts'
import { record } from './record'
import { sensitiveNullable, sensitiveNumber, sensitiveText } from './sensitive'

/**
 * Client for purchasing (domain Purchasing, ADR 0035), under /api/purchasing: purchase orders with receipts, the
 * purchase proposal, the automatic proposals and supplier price lists. Every route needs the right `voorraad`.
 * Quantities travel as decimal strings ("2.5") and amounts as whole cents; the server does every calculation.
 */

export const ORDER_STATUSES = ['concept', 'besteld', 'deels_ontvangen', 'ontvangen', 'geannuleerd'] as const
export type OrderStatus = (typeof ORDER_STATUSES)[number]

export const ORDER_ORIGINS = ['handmatig', 'voorstel', 'ontvangst', 'klantorder'] as const
export type OrderOrigin = (typeof ORDER_ORIGINS)[number]

/** Dutch labels for the statuses and origins, as the old screen showed them. */
export const STATUS_LABELS: Record<OrderStatus, string> = {
  concept: 'Concept',
  besteld: 'Besteld',
  deels_ontvangen: 'Deels ontvangen',
  ontvangen: 'Ontvangen',
  geannuleerd: 'Geannuleerd',
}
export const ORIGIN_LABELS: Record<OrderOrigin, string> = {
  handmatig: 'Handmatig',
  voorstel: 'Voorstel',
  ontvangst: 'Ontvangst',
  klantorder: 'Klantorder',
}

const quantitySchema = z.string()
const centsSchema = z.nullable(z.int())
const supplierRefSchema = z.object({ id: z.guid(), name: z.string() })

export const orderSummarySchema = z.object({
  id: z.guid(),
  number: z.string(),
  status: z.enum(ORDER_STATUSES),
  origin: z.enum(ORDER_ORIGINS),
  supplier: supplierRefSchema,
  expected_on: z.nullable(z.string()),
  supplier_reference: z.nullable(z.string()),
  created_at: z.nullable(z.string()),
  ordered_at: z.nullable(z.string()),
  closed_at: z.nullable(z.string()),
  line_count: z.int().check(z.nonnegative()),
  total_cents: sensitiveNullable(z.int()),
  open_quantity: quantitySchema,
  /** The parcels in one line (Melding: TAK-0659); null without parcels. */
  tracking: z.optional(z.nullable(z.object({ parcels: z.int(), status: z.string(), expected_on: z.nullable(z.string()) }))),
})
export type OrderSummary = z.infer<typeof orderSummarySchema>

const backupSchema = z.object({
  preferred_supplier_name: z.string(),
  extra_per_unit_cents: sensitiveNullable(z.int()),
  extra_cents: sensitiveNullable(z.int()),
})

export const orderLineSchema = z.object({
  id: z.guid(),
  article_id: z.guid(),
  code: z.string(),
  name: z.string(),
  unit: z.string(),
  supplier_sku: z.nullable(z.string()),
  /** Snapshot of the product name at the manufacturer and the note for the manufacturer (TAK-0086). */
  supplier_product_name: z.optional(z.string()),
  supplier_note: z.optional(z.string()),
  quantity: quantitySchema,
  received_quantity: quantitySchema,
  open_quantity: quantitySchema,
  unit_cost_cents: sensitiveNullable(z.int()),
  amount_cents: sensitiveNullable(z.int()),
  /** Freight share and cost incl. freight of a received line (TAK-0093); null while unknown. */
  freight_cents: z.optional(z.nullable(centsSchema)),
  cost_incl_freight_cents: z.optional(z.nullable(centsSchema)),
  backup: z.nullable(backupSchema),
  pack: z.nullable(z.object({ name: z.string(), qty: z.int(), count: z.nullable(quantitySchema) })),
})
export type OrderLine = z.infer<typeof orderLineSchema>

export const orderDocumentSchema = z.object({ name: z.string(), size: z.int(), created_at: z.nullable(z.string()) })
export type OrderDocument = z.infer<typeof orderDocumentSchema>

export const DELIVERY_KINDS = ['klant', 'magazijn', 'anders'] as const
export type DeliveryKind = (typeof DELIVERY_KINDS)[number]
export const DELIVERY_LABELS: Record<DeliveryKind, string> = { klant: 'Klant', magazijn: 'Eigen locatie', anders: 'Ander adres' }

const deliveryAddressSchema = z.object({
  name: z.string(),
  street: z.string(),
  postcode: z.string(),
  city: z.string(),
  country: z.string(),
})
export type DeliveryAddress = z.infer<typeof deliveryAddressSchema>

/** A parcel of the supplier (Melding: TAK-0649); `manual_*` is set by hand and wins. */
const parcelSchema = z.object({
  id: z.guid(),
  source: z.string(),
  url: z.string(),
  number: z.string(),
  carrier: z.string(),
  carrier_name: z.string(),
  followed: z.boolean(),
  status: z.string(),
  detail: z.string(),
  status_at: z.nullable(z.string()),
  expected_on: z.nullable(z.string()),
  manual_status: z.nullable(z.string()),
  manual_expected_on: z.nullable(z.string()),
  checked_at: z.nullable(z.string()),
  error: z.string(),
  created_at: z.nullable(z.string()),
})
export type Parcel = z.infer<typeof parcelSchema>

export const orderSchema = z.extend(orderSummarySchema, {
  notes: z.nullable(z.string()),
  document: z.nullable(orderDocumentSchema),
  lines: z.array(orderLineSchema),
  /** The customer order this order was prepared for (Melding: TAK-0022), with where the supplier delivers. */
  web_order_id: z.optional(z.nullable(z.guid())),
  delivery: z.optional(z.nullable(z.object({ kind: z.enum(DELIVERY_KINDS), location_id: z.optional(z.nullable(z.guid())), address: z.nullable(deliveryAddressSchema), lines: z.array(z.string()) }))),
  /** The address of the customer order, for a concept, with the names of what is not filled in there (Melding: TAK-0661). */
  customer_delivery: z.optional(z.nullable(z.object({ number: z.string(), address: deliveryAddressSchema, missing: z.array(z.string()) }))),
  parcels: z.optional(z.array(parcelSchema)),
  /** The link where the supplier enters track & trace (Melding: TAK-0650); null without one that works. */
  supplier_link: z.optional(z.nullable(z.object({ url: z.string(), expires_at: z.string() }))),
  /** The last mail of the order to the supplier. */
  mail_sent_at: z.optional(z.nullable(z.string())),
  mail_sent_to: z.optional(z.string()),
  /** Why the last mail never left; the order then counts as not mailed. */
  mail_error: z.optional(z.nullable(z.string())),
  /** What an order that was (partly) received carries in freight (ADR 0120); null before anything came in. */
  freight: z.optional(z.nullable(z.object({
    declared_cents: sensitiveNullable(z.int()),
    note: z.nullable(z.string()),
    amount_cents: sensitiveNumber(),
    sources: z.array(z.string()),
    invoices: z.array(z.string()),
  }))),
  /** Only in the answer to a receipt: orders that are complete now. */
  ready_orders: z.optional(readyOrdersSchema),
})
export type Order = z.infer<typeof orderSchema>

const orderPageSchema = z.object({
  data: z.array(orderSummarySchema),
  total: z.int().check(z.nonnegative()),
  page: z.int().check(z.positive()),
  per_page: z.int().check(z.positive()),
})
export type OrderPage = z.infer<typeof orderPageSchema>

export const proposalItemSchema = z.object({
  article_id: z.guid(),
  code: z.string(),
  name: z.string(),
  unit: z.string(),
  available: quantitySchema,
  min_qty: quantitySchema,
  target: quantitySchema,
  incoming: quantitySchema,
  backorder: quantitySchema,
  backorder_orders: z.array(z.string()),
  pack_plan: z.array(z.object({ name: z.string(), qty: z.int(), supplier_sku: z.string(), cost_cents: sensitiveNumber(), count: z.int() })),
  order_quantity: quantitySchema,
  unit_cost_cents: sensitiveNullable(z.int()),
  amount_cents: sensitiveNullable(z.int()),
  supplier: z.nullable(supplierRefSchema),
  supplier_sku: z.nullable(z.string()),
})
export type ProposalItem = z.infer<typeof proposalItemSchema>

export const proposalSchema = z.object({ items: z.array(proposalItemSchema), total_cents: sensitiveNullable(z.int()) })
export type Proposal = z.infer<typeof proposalSchema>

const dismissedSchema = z.object({ article_id: z.guid(), code: z.string(), name: z.string(), dismissed_at: z.string() })
export type DismissedArticle = z.infer<typeof dismissedSchema>

export const proposalsSchema = z.object({ orders: z.array(orderSchema), dismissed: z.array(dismissedSchema) })
export type Proposals = z.infer<typeof proposalsSchema>

const countSchema = z.int().check(z.nonnegative())

export const refreshResultSchema = z.object({
  created: countSchema,
  updated: countSchema,
  removed: countSchema,
  skipped: countSchema,
  dismissed_skipped: countSchema,
})
export type RefreshResult = z.infer<typeof refreshResultSchema>

export const approveResultSchema = z.object({
  placed: z.array(z.object({ id: z.guid(), number: z.string() })),
  failed: z.array(z.object({ id: z.guid(), message: z.string() })),
})
export type ApproveResult = z.infer<typeof approveResultSchema>

export const dismissResultSchema = z.object({ order: z.nullable(orderSchema), removed: z.boolean() })
export type DismissResult = z.infer<typeof dismissResultSchema>

const restoreResultSchema = z.object({ restored: countSchema })

export const priceListFieldsSchema = z.object({
  fields: z.array(z.object({ key: z.string(), label: z.string() })),
  max_rows: z.int().check(z.positive()),
})
export type PriceListFields = z.infer<typeof priceListFieldsSchema>

const PRICE_LIST_STATUSES = ['nieuw', 'wijzigt', 'ongewijzigd', 'onbekend', 'fout'] as const

export const priceListPreviewSchema = z.object({
  mapping: record(z.nullable(z.string())),
  discount_pct: sensitiveText(),
  results: z.array(
    z.object({
      line: z.int(),
      code: z.nullable(z.string()),
      name: z.nullable(z.string()),
      status: z.enum(PRICE_LIST_STATUSES),
      manual: z.boolean(),
      problems: z.array(z.string()),
      warnings: z.array(z.string()),
      /** An unchanged row that withdraws the price that still waits for this article, once the list is saved. */
      drops_waiting: z.optional(z.boolean()),
      changes: z.array(z.object({ label: z.string(), from: z.nullable(z.string()), to: z.nullable(z.string()) })),
      article_id: z.nullable(z.guid()),
      article_code: z.nullable(z.string()),
      old_cost_price_cents: sensitiveNullable(z.int()),
      new_cost_price_cents: sensitiveNullable(z.int()),
      old_sale_price_cents: centsSchema,
      new_sale_price_cents: centsSchema,
      /** The discount used for a gross price, with where it came from (artikel, categorie, lijst, leverancier). */
      discount_pct: z.optional(z.nullable(z.string())),
      discount_source: z.optional(z.nullable(z.string())),
      /** For an unknown row: existing articles with a similar name, only a choice for the user. */
      suggestions: z.optional(z.array(z.object({ article_id: z.guid(), code: z.string(), name: z.string() }))),
    }),
  ),
  counts: z.object({ nieuw: countSchema, wijzigt: countSchema, ongewijzigd: countSchema, onbekend: countSchema, fout: countSchema }),
  effective_on: z.optional(z.string()),
  deferred: z.optional(z.boolean()),
  /** Articles an earlier list of this supplier priced that are not in this list. */
  vanished: z.optional(
    z.array(
      z.object({
        article_id: z.guid(),
        code: z.string(),
        name: z.string(),
        supplier_sku: z.string(),
        other_suppliers: countSchema,
        can_archive: z.boolean(),
      }),
    ),
  ),
})
export type PriceListPreview = z.infer<typeof priceListPreviewSchema>

export const priceListApplySchema = z.object({
  changed: countSchema,
  added: countSchema,
  unchanged: countSchema,
  skipped: countSchema,
  scheduled: z.optional(countSchema),
  linked: z.optional(countSchema),
  created: z.optional(countSchema),
  archived: z.optional(countSchema),
  effective_on: z.optional(z.string()),
  failed: z.array(z.object({ line: z.int(), message: z.string() })),
})
export type PriceListApplyResult = z.infer<typeof priceListApplySchema>

/** "Open" is every order that still waits for something: concept, besteld and deels ontvangen. */
export type OrderFilter = 'open' | OrderStatus | 'alle'

export interface OrderQuery {
  status?: OrderFilter
  supplierId?: string
  origin?: OrderOrigin
  /** Creation date range, `YYYY-MM-DD`, both included. */
  from?: string
  to?: string
  search?: string
  page?: number
  perPage?: number
}

export const ORDERS_PER_PAGE = 25

export function ordersPath(query: OrderQuery = {}): string {
  const params = new URLSearchParams()
  const status = query.status ?? 'open'
  if (status !== 'alle') params.set('status', status)
  if (query.supplierId !== undefined && query.supplierId !== '') params.set('supplier_id', query.supplierId)
  if (query.origin !== undefined) params.set('origin', query.origin)
  if (query.from !== undefined && query.from !== '') params.set('from', query.from)
  if (query.to !== undefined && query.to !== '') params.set('to', query.to)
  const search = query.search?.trim() ?? ''
  if (search !== '') params.set('q', search)
  params.set('page', String(query.page ?? 1))
  params.set('per_page', String(query.perPage ?? ORDERS_PER_PAGE))
  return `/api/purchasing/orders?${params.toString()}`
}

/** The orders of the current filter as an Excel file. */
export function downloadOrderExport(query: Omit<OrderQuery, 'page' | 'perPage'> = {}, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(ordersPath(query).replace('/api/purchasing/orders?', '/api/purchasing/orders/export?'))
}

/** The live purchase proposal as an Excel file. */
export function downloadProposalExport(client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download('/api/purchasing/proposal/export')
}

const supplierPackSchema = z.object({ name: z.string(), qty: z.int(), supplier_sku: z.string(), cost_price_cents: sensitiveNullable(centsSchema) })
export type SupplierPack = z.infer<typeof supplierPackSchema>

/** The purchase packs of one article at a supplier, to offer when a line is added by hand (Melding: TAK-0030). */
export async function fetchSupplierPacks(supplierId: string, articleId: string, client: ApiClient = api): Promise<SupplierPack[]> {
  const path = `/api/purchasing/suppliers/${encodeURIComponent(supplierId)}/packs?article_id=${encodeURIComponent(articleId)}`
  const answer = await client.request(path, { schema: z.object({ packs: z.array(supplierPackSchema) }) })
  return answer.packs
}

const orderQuantitiesSchema = z.object({ order_quantities: z.array(z.object({ article_id: z.string(), order_qty: z.int() })) })

/** "Bestellen per" of articles at a supplier, by article; an article that is not in it goes per piece (Melding: TAK-0672). */
export async function fetchOrderQuantities(supplierId: string, articleIds: string[], client: ApiClient = api): Promise<Map<string, number>> {
  const found = new Map<string, number>()
  // The API takes 100 articles at a time.
  for (let start = 0; start < articleIds.length; start += 100) {
    const query = articleIds.slice(start, start + 100).map((id) => `article_ids[]=${encodeURIComponent(id)}`).join('&')
    const answer = await client.request(`/api/purchasing/suppliers/${encodeURIComponent(supplierId)}/order-quantities?${query}`, { schema: orderQuantitiesSchema })
    for (const link of answer.order_quantities) found.set(link.article_id, link.order_qty)
  }
  return found
}

export interface OrderLineInput {
  article_id: string
  /** Decimal with a dot, at most 4 decimals, more than 0. */
  quantity: string
  unit_cost_cents: number | null
  supplier_sku: string
  /** Purchase pack the supplier delivers in; quantity and price stay per piece. */
  pack_name?: string
  pack_qty?: number
}

export interface OrderInput {
  supplier_id: string
  expected_on: string | null
  notes: string
  supplier_reference: string
  lines: OrderLineInput[]
  /** Only for goods received at once: freight on the slip, in cents. */
  freight_cents?: number | null
  freight_note?: string
}

export interface ReceiveLineInput {
  line_id: string
  quantity: string
  /** The received quantity as the screen loaded it; the server refuses with `changed` if it moved meanwhile. */
  seen: string
}

const keyHeader = (key: string | undefined): Record<string, string> | undefined => (key === undefined ? undefined : { 'Idempotency-Key': key })

const orderPath = (id: string): string => `/api/purchasing/orders/${encodeURIComponent(id)}`

export function fetchOrders(query: OrderQuery = {}, client: ApiClient = api, signal?: AbortSignal): Promise<OrderPage> {
  return client.request(ordersPath(query), { schema: orderPageSchema, signal })
}

export function fetchOrder(id: string, client: ApiClient = api, signal?: AbortSignal): Promise<Order> {
  return client.request(orderPath(id), { schema: orderSchema, signal })
}

/** With `idempotencyKey` a retry after a lost answer gives the first order back instead of making a second one. */
export function createOrder(input: OrderInput, client: ApiClient = api, idempotencyKey?: string): Promise<Order> {
  return client.request('/api/purchasing/orders', { method: 'POST', body: input, schema: orderSchema, headers: keyHeader(idempotencyKey) })
}

/** A receipt without an order: created and booked at once. With `idempotencyKey` a retry never books it twice. */
export function createReceivedOrder(input: OrderInput, client: ApiClient = api, idempotencyKey?: string): Promise<Order> {
  return client.request('/api/purchasing/orders/received', { method: 'POST', body: input, schema: orderSchema, headers: keyHeader(idempotencyKey) })
}

export function updateOrder(id: string, input: OrderInput, client: ApiClient = api): Promise<Order> {
  return client.request(orderPath(id), { method: 'PUT', body: input, schema: orderSchema })
}

/** Only a concept can be thrown away. */
export function deleteOrder(id: string, client: ApiClient = api): Promise<void> {
  return client.request(orderPath(id), { method: 'DELETE' })
}

export function placeOrder(id: string, client: ApiClient = api): Promise<Order> {
  return client.request(`${orderPath(id)}/place`, { method: 'POST', schema: orderSchema })
}

export function closeOrder(id: string, client: ApiClient = api): Promise<Order> {
  return client.request(`${orderPath(id)}/close`, { method: 'POST', schema: orderSchema })
}

export function cancelOrder(id: string, client: ApiClient = api): Promise<Order> {
  return client.request(`${orderPath(id)}/cancel`, { method: 'POST', schema: orderSchema })
}

/** Finishes an order the supplier delivered straight to the customer: no stock and no cost price. */
export function deliverOrder(id: string, client: ApiClient = api): Promise<Order> {
  return client.request(`${orderPath(id)}/delivered`, { method: 'POST', schema: orderSchema })
}

/** Books received quantities. 409 `over_received` asks for `allowOver`; 409 `changed` means: reload first. */
export function receiveOrder(id: string, lines: ReceiveLineInput[], allowOver = false, client: ApiClient = api): Promise<Order> {
  const body = allowOver ? { lines, allow_over: true } : { lines }
  return client.request(`${orderPath(id)}/receive`, { method: 'POST', body, schema: orderSchema })
}

export function fetchProposal(client: ApiClient = api): Promise<Proposal> {
  return client.request('/api/purchasing/proposal', { schema: proposalSchema })
}

export function fetchProposals(client: ApiClient = api): Promise<Proposals> {
  return client.request('/api/purchasing/proposals', { schema: proposalsSchema })
}

export function refreshProposals(client: ApiClient = api): Promise<RefreshResult> {
  return client.request('/api/purchasing/proposals/refresh', { method: 'POST', schema: refreshResultSchema })
}

export function approveProposals(ids: string[], client: ApiClient = api): Promise<ApproveResult> {
  return client.request('/api/purchasing/proposals/approve', { method: 'POST', body: { ids }, schema: approveResultSchema })
}

/** Dismisses the given articles of a proposal, or the whole proposal without `articleIds`. */
export function dismissProposal(orderId: string, articleIds?: string[], client: ApiClient = api): Promise<DismissResult> {
  const body = articleIds === undefined ? {} : { article_ids: articleIds }
  return client.request(`/api/purchasing/proposals/${encodeURIComponent(orderId)}/dismiss`, { method: 'POST', body, schema: dismissResultSchema })
}

export function restoreDismissed(articleIds: string[], client: ApiClient = api): Promise<number> {
  return client
    .request('/api/purchasing/proposals/restore', { method: 'POST', body: { article_ids: articleIds }, schema: restoreResultSchema })
    .then((result) => result.restored)
}

export interface PriceListInput {
  headers: string[]
  rows: (string | number | null)[][]
  mapping?: Record<string, string>
  discount_pct?: number
}

export interface PriceListApplyInput extends PriceListInput {
  exclude?: number[]
  overwrite?: number[]
  file_name?: string
}

export function fetchPriceListFields(client: ApiClient = api): Promise<PriceListFields> {
  return client.request('/api/purchasing/price-lists/fields', { schema: priceListFieldsSchema })
}

export function previewPriceList(supplierId: string, input: PriceListInput, client: ApiClient = api): Promise<PriceListPreview> {
  return client.request(`/api/purchasing/price-lists/${encodeURIComponent(supplierId)}/preview`, { method: 'POST', body: input, schema: priceListPreviewSchema })
}

export function applyPriceList(supplierId: string, input: PriceListApplyInput, client: ApiClient = api): Promise<PriceListApplyResult> {
  return client.request(`/api/purchasing/price-lists/${encodeURIComponent(supplierId)}/apply`, { method: 'POST', body: input, schema: priceListApplySchema })
}

/**
 * What goes with an uploaded price list: lines to skip, lines whose hand-changed price may be overwritten, the effective
 * date (a date in the future puts the prices aside), unknown lines to link or add, and vanished articles to archive.
 */
export interface PriceListFileOptions {
  exclude?: number[]
  overwrite?: number[]
  effectiveOn?: string
  links?: { line: number; articleId: string }[]
  creates?: number[]
  archive?: string[]
}

/** The Excel file goes up as it is (multipart `file`); the server reads it, no spreadsheet library in the browser. */
function priceListForm(file: File, options: PriceListFileOptions): FormData {
  const form = new FormData()
  form.set('file', file)
  for (const line of options.exclude ?? []) form.append('exclude[]', String(line))
  for (const line of options.overwrite ?? []) form.append('overwrite[]', String(line))
  if (options.effectiveOn !== undefined && options.effectiveOn !== '') form.set('effective_on', options.effectiveOn)
  options.links?.forEach((link, index) => {
    form.append(`links[${String(index)}][line]`, String(link.line))
    form.append(`links[${String(index)}][article_id]`, link.articleId)
  })
  for (const line of options.creates ?? []) form.append('creates[]', String(line))
  for (const articleId of options.archive ?? []) form.append('archive[]', articleId)
  return form
}

/** Checks an Excel price list of a supplier; writes nothing. */
export function previewPriceListFile(supplierId: string, file: File, effectiveOn = '', client: ApiClient = api): Promise<PriceListPreview> {
  return client.request(`/api/purchasing/price-lists/${encodeURIComponent(supplierId)}/preview`, {
    method: 'POST',
    body: priceListForm(file, { effectiveOn }),
    schema: priceListPreviewSchema,
  })
}

/** Applies the same Excel price list: new and changed rows, hand-changed prices only for the lines in `overwrite`. */
export function applyPriceListFile(supplierId: string, file: File, options: PriceListFileOptions, client: ApiClient = api): Promise<PriceListApplyResult> {
  return client.request(`/api/purchasing/price-lists/${encodeURIComponent(supplierId)}/apply`, { method: 'POST', body: priceListForm(file, options), schema: priceListApplySchema })
}

/** "2.5" from the API as "2,5" for the screen. */
export function formatQuantity(quantity: string): string {
  return quantity.replace('.', ',')
}

const dateFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'Europe/Amsterdam', dateStyle: 'medium' })

/** A moment (ISO) or a day ("2026-12-12") as a Dutch date; empty shows a dash. */
export function formatDate(value: string | null): string {
  if (value === null || value === '') return '–'
  const date = /^\d{4}-\d{2}-\d{2}$/.test(value) ? new Date(`${value}T12:00:00Z`) : new Date(value)
  return Number.isNaN(date.getTime()) ? value : dateFormat.format(date)
}

/** First data of the Inkooporders screen: the first page of open orders. */
export const ordersPreload = preloaded(() => fetchOrders())

/** First data of the Bestelvoorstel screen: the live proposal (the screen refreshes the automatic proposals itself). */
export const proposalPreload = preloaded(() => fetchProposal())

const documentLineSchema = z.object({
  description: z.string(),
  supplier_sku: z.string(),
  ean: z.string(),
  quantity: z.nullable(z.string()),
  unit: z.string(),
  unit_cost_cents: sensitiveNullable(z.int()),
  discount_pct: sensitiveNullable(z.string()),
  article_id: z.nullable(z.guid()),
  article_code: z.nullable(z.string()),
  article_name: z.nullable(z.string()),
  article_unit: z.nullable(z.string()),
  /** `sure`: linked on a code or EAN; `suggestion`: lookalike description, to confirm; `none`. */
  match: z.enum(['sure', 'suggestion', 'none']),
  /** Packs of the supplier, each with the quantity and price per piece when the document counts in that pack. */
  packs: z.optional(z.array(z.extend(supplierPackSchema, { quantity: z.nullable(z.string()), unit_cost_cents: sensitiveNullable(z.int()) }))),
})
export type DocumentLine = z.infer<typeof documentLineSchema>

const documentProposalSchema = z.object({
  proposal: z.object({
    kind: z.string(),
    supplier_id: z.nullable(z.guid()),
    supplier_name: z.string(),
    document_number: z.string(),
    document_date: z.nullable(z.string()),
    freight_cents: sensitiveNullable(z.int()),
    lines: z.array(documentLineSchema),
  }),
})
export type DocumentProposal = z.infer<typeof documentProposalSchema>['proposal']

/** Reads a supplier PDF with the AI: a proposal for the receipt form; nothing is stored or booked. */
export async function readOrderDocument(file: File, supplierId: string, client: ApiClient = api): Promise<DocumentProposal> {
  const form = new FormData()
  form.set('file', file)
  if (supplierId !== '') form.set('supplier_id', supplierId)
  const answer = await client.request('/api/purchasing/documents/read', { method: 'POST', body: form, schema: documentProposalSchema })
  return answer.proposal
}

/** The address of the supplier PDF kept with an order (opens in the browser). */
export function orderDocumentPath(orderId: string): string {
  return `/api/purchasing/orders/${orderId}/document`
}

/** Keeps a supplier PDF with the order; a new one replaces the old. */
export async function uploadOrderDocument(orderId: string, file: File, client: ApiClient = api): Promise<OrderDocument> {
  const form = new FormData()
  form.set('file', file)
  const answer = await client.request(orderDocumentPath(orderId), { method: 'POST', body: form, schema: z.object({ document: orderDocumentSchema }) })
  return answer.document
}

/** A supplier document picked on the order list ("Inlezen uit document"): the new order opens with it and reads it. */
let handedDocument: File | null = null

export function handDocumentToNewOrder(file: File): void {
  handedDocument = file
}

/** Takes the document handed over by the list (once). */
export function takeHandedDocument(): File | null {
  const file = handedDocument
  handedDocument = null
  return file
}
