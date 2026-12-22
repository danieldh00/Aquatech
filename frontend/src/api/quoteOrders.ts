import * as z from 'zod/mini'

import { api, type ApiClient } from './http'
import { sensitiveNumber } from './sensitive'

/**
 * An accepted quote as sales orders (ADR 0129, TAK-0144), under /api/quotes/{id}/order. Reading needs the right
 * `offertes`; converting (and the open lines) also `beheer`. A quote without discount can be converted in parts: the
 * open lines say per material line how much is still open. The server copies the amounts of the quote.
 */

const quoteOrderSchema = z.object({ id: z.string(), number: z.string(), status: z.string() })
export type QuoteOrder = z.infer<typeof quoteOrderSchema>

const openLineSchema = z.object({
  id: z.string(),
  code: z.string(),
  description: z.string(),
  unit: z.string(),
  section: z.string(),
  quantity_hundredths: z.int(),
  converted_hundredths: z.int(),
  open_hundredths: z.int(),
  whole: z.boolean(),
  to_order: z.boolean(),
})
export type QuoteOpenLine = z.infer<typeof openLineSchema>

const showSchema = z.object({
  order: z.nullable(quoteOrderSchema),
  orders: z.optional(z.array(z.extend(quoteOrderSchema, { total_incl_cents: sensitiveNumber() }))),
  open: z.optional(z.nullable(z.object({ discounted: z.boolean(), lines: z.array(openLineSchema) }))),
})
export type QuoteOrders = z.infer<typeof showSchema>

const shortageSchema = z.object({ article_id: z.string(), wanted: z.int(), reserved: z.int() })
const convertSchema = z.object({
  order: z.extend(quoteOrderSchema, { total_incl_cents: sensitiveNumber() }),
  shortages: z.array(shortageSchema),
})
export type QuoteOrderResult = z.infer<typeof convertSchema>

/** A chosen quote line with the quantity to convert, in hundredths as the quote counts. */
export interface QuoteOrderPick {
  line_id: string
  quantity_hundredths: number
}

const orderPath = (quoteId: string): string => `/api/quotes/${encodeURIComponent(quoteId)}/order`

/** The first order made from the quote, or null. */
export function fetchQuoteOrder(quoteId: string, client: ApiClient = api): Promise<QuoteOrder | null> {
  return client.request(orderPath(quoteId), { schema: showSchema }).then((answer) => answer.order)
}

/** Every order of the quote and, for an administrator of an accepted quote, what is still open per line. */
export function fetchQuoteOrders(quoteId: string, client: ApiClient = api): Promise<QuoteOrders> {
  return client.request(orderPath(quoteId), { schema: showSchema })
}

/**
 * Converts the accepted quote, or only the chosen lines (`lines`); free stock is reserved, the rest waits
 * (shortages). `mail` false: no order confirmation to the customer.
 */
export function convertQuoteToOrder(quoteId: string, choice: { lines?: QuoteOrderPick[]; mail?: boolean } = {}, client: ApiClient = api): Promise<QuoteOrderResult> {
  return client.request(orderPath(quoteId), { method: 'POST', body: choice, schema: convertSchema })
}
