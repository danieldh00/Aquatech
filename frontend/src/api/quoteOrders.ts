import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * An accepted quote as a webshop order (ADR 0129), under /api/quotes/{id}/order. Reading needs the right
 * `offertes`; converting also `beheer`. The server copies the amounts of the quote, the browser only shows them.
 */

const quoteOrderSchema = z.object({ id: z.string(), number: z.string(), status: z.string() })
export type QuoteOrder = z.infer<typeof quoteOrderSchema>

const showSchema = z.object({ order: z.nullable(quoteOrderSchema) })

const shortageSchema = z.object({ article_id: z.string(), wanted: z.int(), reserved: z.int() })
const convertSchema = z.object({
  order: z.extend(quoteOrderSchema, { total_incl_cents: z.int() }),
  shortages: z.array(shortageSchema),
})
export type QuoteOrderResult = z.infer<typeof convertSchema>

const orderPath = (quoteId: string): string => `/api/quotes/${encodeURIComponent(quoteId)}/order`

/** The order made from the quote, or null. */
export function fetchQuoteOrder(quoteId: string, client: ApiClient = api): Promise<QuoteOrder | null> {
  return client.request(orderPath(quoteId), { schema: showSchema }).then((answer) => answer.order)
}

/** Converts the accepted quote; free stock is reserved, the rest waits (shortages). */
export function convertQuoteToOrder(quoteId: string, client: ApiClient = api): Promise<QuoteOrderResult> {
  return client.request(orderPath(quoteId), { method: 'POST', schema: convertSchema })
}
