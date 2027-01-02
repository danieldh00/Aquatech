import * as z from 'zod/mini'

import { ApiError, ApiValidationError } from './errors'
import { api, type ApiClient } from './http'

/**
 * Client for the files with a receipt, purchase order or freight invoice (Melding: TAK-0677), under /api/stock/files.
 * Purchase (`inkoop`) and freight (`vracht`) are kept apart. Everything needs `gegevens.inkoopprijzen`.
 */

export type FileBlock = 'inkoop' | 'vracht'

/** What the files belong to; a booking is named by the batch key of "Voorraad boeken". */
export interface FileOwner {
  type: 'movements' | 'bookings' | 'orders' | 'freight-invoices'
  id: string
}

export const FILE_BLOCKS: Record<FileBlock, string> = { inkoop: 'Inkoop', vracht: 'Vracht' }

export const FILE_KINDS: Record<FileBlock, readonly { value: string; label: string }[]> = {
  inkoop: [
    { value: 'factuur', label: 'Factuur' },
    { value: 'pakbon', label: 'Pakbon' },
    { value: 'orderbevestiging', label: 'Orderbevestiging' },
    { value: 'overig', label: 'Overig' },
  ],
  vracht: [
    { value: 'vrachtfactuur', label: 'Vrachtfactuur' },
    { value: 'vrachtbrief', label: 'Vrachtbrief (CMR)' },
    { value: 'overig', label: 'Overig' },
  ],
}

/** What the file picker offers; the server judges the content itself. */
export const FILE_ACCEPT = '.pdf,.jpg,.jpeg,.png,.webp,.xlsx'

const MAX_BYTES = 10 * 1024 * 1024

export const stockFileSchema = z.object({
  id: z.guid(),
  block: z.enum(['inkoop', 'vracht']),
  kind: z.string(),
  name: z.string(),
  size: z.int(),
  created_at: z.string(),
  by: z.string(),
  /** Number of the freight invoice the file belongs to, when it comes along with that. */
  freight_invoice: z.nullable(z.string()),
})
export type StockFile = z.infer<typeof stockFileSchema>

const listSchema = z.object({ data: z.array(stockFileSchema) })

/** A chosen file that is not uploaded yet. */
export interface PendingFile {
  key: string
  file: File
  block: FileBlock
  kind: string
  /** Why the last upload of it failed. */
  error: string | null
}

const GUESSES: [RegExp, string][] = [
  [/vrachtbrief|cmr|waybill/i, 'vrachtbrief'],
  [/pakbon|packing|lieferschein|delivery.?note/i, 'pakbon'],
  [/bevestiging|confirmation|auftrags/i, 'orderbevestiging'],
]

/** A chosen file with the kind its name suggests, else the first of the block. */
export function pendingFile(file: File, block: FileBlock, kind?: string): PendingFile {
  const kinds = FILE_KINDS[block].map((item) => item.value)
  const guess = GUESSES.find(([pattern, value]) => kinds.includes(value) && pattern.test(file.name))?.[1]
  const wanted = kind ?? guess ?? kinds[0] ?? 'overig'
  return { key: crypto.randomUUID(), file, block, kind: kinds.includes(wanted) ? wanted : 'overig', error: null }
}

/** Why a file cannot be added, before it is sent; null when it looks fine. */
export function fileProblem(file: File): string | null {
  if (!FILE_ACCEPT.split(',').some((extension) => file.name.toLowerCase().endsWith(extension))) return `${file.name}: kies een PDF, een foto (JPG of PNG) of een Excel-bestand (.xlsx).`
  if (file.size > MAX_BYTES) return `${file.name}: een bestand is hoogstens 10 MB groot.`
  return null
}

function ownerPath(owner: FileOwner): string {
  return `/api/stock/files/${owner.type}/${encodeURIComponent(owner.id)}`
}

/** Where a file downloads (the session cookie signs the request). */
export function stockFileUrl(id: string): string {
  return `/api/stock/files/${encodeURIComponent(id)}`
}

export async function fetchStockFiles(owner: FileOwner, client: ApiClient = api): Promise<StockFile[]> {
  return (await client.request(ownerPath(owner), { schema: listSchema })).data
}

/** Adds a file; the same file again in the same block changes nothing. */
export async function uploadStockFile(owner: FileOwner, pending: PendingFile, client: ApiClient = api): Promise<StockFile[]> {
  const body = new FormData()
  body.set('file', pending.file)
  body.set('block', pending.block)
  body.set('kind', pending.kind)
  return (await client.request(ownerPath(owner), { method: 'POST', body, schema: listSchema })).data
}

export async function deleteStockFile(id: string, client: ApiClient = api): Promise<void> {
  await client.request(stockFileUrl(id), { method: 'DELETE' })
}

/** Uploads the files one by one. Gives the files that failed, each with the reason, so nothing is lost unseen. */
export async function uploadStockFiles(owner: FileOwner, files: readonly PendingFile[], uploaded?: (list: StockFile[]) => void, client: ApiClient = api): Promise<PendingFile[]> {
  const failed: PendingFile[] = []
  for (const pending of files) {
    try {
      // Apart from the call below: without a callback its argument would never run.
      const list = await uploadStockFile(owner, pending, client)
      uploaded?.(list)
    } catch (error) {
      if (!(error instanceof ApiError)) throw error
      const reason = error instanceof ApiValidationError ? error.fieldErrors.file?.[0] : undefined
      failed.push({ ...pending, error: reason ?? error.userMessage })
    }
  }
  return failed
}
