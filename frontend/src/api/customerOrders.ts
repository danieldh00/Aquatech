import * as z from 'zod/mini'

import { api, type ApiClient } from './http'
import { orderSchema, type DeliveryAddress, type DeliveryKind, type Order } from './purchasing'

/**
 * Purchase orders for customer orders and mailing a purchase order (Melding: TAK-0022, ADR 0128), under
 * /api/purchasing. A concept for a customer order is ordered and mailed in one step; nothing goes to the supplier
 * without a click. Every route needs the right `voorraad`.
 */

const customerOrderSchema = z.extend(orderSchema, { web_order_number: z.string() })
export type CustomerOrder = z.infer<typeof customerOrderSchema>

const customerOrdersSchema = z.object({ items: z.array(customerOrderSchema) })

const skippedSchema = z.object({ code: z.string(), name: z.string(), reason: z.string() })
const generateSchema = z.object({ created: z.array(z.string()), existing: z.array(z.string()), skipped: z.array(skippedSchema) })
export type GenerateResult = z.infer<typeof generateSchema>

const mailDraftSchema = z.object({
  to: z.string(),
  subject: z.string(),
  text: z.string(),
  sent_at: z.nullable(z.string()),
  sent_to: z.string(),
})
export type MailDraft = z.infer<typeof mailDraftSchema>

const trackingSchema = z.extend(orderSchema, { tracking_mailed: z.boolean() })

const orderPath = (id: string): string => `/api/purchasing/orders/${encodeURIComponent(id)}`

/** The orders for one customer order (or all, newest first). */
export function fetchCustomerOrders(webOrderId: string | null, client: ApiClient = api): Promise<CustomerOrder[]> {
  const query = webOrderId === null ? '' : `?web_order_id=${encodeURIComponent(webOrderId)}`
  return client.request(`/api/purchasing/customer-orders${query}`, { schema: customerOrdersSchema }).then((page) => page.items)
}

/** Prepares the concepts for a customer order again; an existing order stays. */
export function generateCustomerOrders(webOrderId: string, client: ApiClient = api): Promise<GenerateResult> {
  return client.request('/api/purchasing/customer-orders/generate', { method: 'POST', body: { web_order_id: webOrderId }, schema: generateSchema })
}

export function fetchOrderMail(id: string, client: ApiClient = api): Promise<MailDraft> {
  return client.request(`${orderPath(id)}/mail`, { schema: mailDraftSchema })
}

export interface SendInput {
  to?: string
  subject?: string
  text?: string
  resend?: boolean
}

/** Mails the order with its PDF; a concept for a customer order is ordered in the same step. */
export function sendOrder(id: string, input: SendInput, client: ApiClient = api): Promise<Order> {
  return client.request(`${orderPath(id)}/send`, { method: 'POST', body: input, schema: orderSchema })
}

export function updateOrderDelivery(id: string, kind: DeliveryKind, address: Partial<DeliveryAddress> | null, client: ApiClient = api): Promise<Order> {
  return client.request(`${orderPath(id)}/delivery`, { method: 'PUT', body: { kind, address }, schema: orderSchema })
}

/** Stores the tracking code; `tracking_mailed` says whether the customer got it now. */
export function updateOrderTracking(id: string, code: string, client: ApiClient = api): Promise<Order & { tracking_mailed: boolean }> {
  return client.request(`${orderPath(id)}/tracking`, { method: 'POST', body: { code }, schema: trackingSchema })
}

/** The lines as an Excel sheet for the supplier. */
export function downloadOrderExcel(id: string, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(`${orderPath(id)}/excel`)
}

/** The PDF as the supplier gets it. */
export function downloadOrderPdf(id: string, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(`${orderPath(id)}/pdf`)
}
