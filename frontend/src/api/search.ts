import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/** Global search of the sidebar (`/api/search`): hits per kind, only what the user's rights and modules allow. */

const itemSchema = z.object({ id: z.string(), title: z.string(), subtitle: z.string(), href: z.string() })
const groupSchema = z.object({ key: z.string(), title: z.string(), items: z.array(itemSchema) })
const resultSchema = z.object({ groups: z.array(groupSchema) })

export type SearchGroup = z.infer<typeof groupSchema>

export async function search(text: string, signal?: AbortSignal, client: ApiClient = api): Promise<SearchGroup[]> {
  const result = await client.request(`/api/search?q=${encodeURIComponent(text)}`, { schema: resultSchema, signal })
  return result.groups
}
