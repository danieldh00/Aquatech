import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * The chain of documents of a sale (TAK-0144): quote, sales orders, work orders, invoices and shipments that belong
 * together, from GET /api/document-chain. The server leaves out what the user may not open.
 */

export type ChainKind = 'quote' | 'order' | 'work_order' | 'invoice' | 'shipment'

const itemSchema = z.object({
  kind: z.enum(['quote', 'order', 'work_order', 'invoice', 'shipment']),
  id: z.string(),
  number: z.string(),
  status: z.string(),
  label: z.string(),
})
export type ChainItem = z.infer<typeof itemSchema>

/** The general terms the customer accepted with the quote; `id` only for who may open quotes. */
const termsSchema = z.object({ id: z.nullable(z.string()), version: z.int(), name: z.string(), accepted_at: z.nullable(z.string()) })
export type AcceptedTerms = z.infer<typeof termsSchema>

const chainSchema = z.object({ items: z.array(itemSchema), terms: z._default(z.nullable(termsSchema), null) })
export type DocumentChain = z.infer<typeof chainSchema>

/** The documents around this one, itself included. */
export function fetchDocumentChain(kind: ChainKind, id: string, client: ApiClient = api): Promise<DocumentChain> {
  const query = new URLSearchParams({ kind, id })
  return client.request(`/api/document-chain?${query.toString()}`, { schema: chainSchema })
}
