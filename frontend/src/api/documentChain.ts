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

const chainSchema = z.object({ items: z.array(itemSchema) })

/** The documents around this one, itself included. */
export function fetchDocumentChain(kind: ChainKind, id: string, client: ApiClient = api): Promise<ChainItem[]> {
  const query = new URLSearchParams({ kind, id })
  return client.request(`/api/document-chain?${query.toString()}`, { schema: chainSchema }).then((answer) => answer.items)
}
