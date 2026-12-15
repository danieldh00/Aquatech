import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Client for merging loose articles into an article group (domain Articles, right `voorraad`): proposals from the
 * names and the merge itself. The articles keep their id, code, stock and prices and become sub-articles.
 */

const suggestionSchema = z.object({
  attribute_name: z.string(),
  name: z.string(),
  code: z.string(),
  items: z.array(z.object({ id: z.guid(), code: z.string(), name: z.string(), value: z.string() })),
})
export type MergeSuggestion = z.infer<typeof suggestionSchema>

const suggestionsSchema = z.object({ data: z.array(suggestionSchema), max_group_size: z.int() })
const mergedSchema = z.object({ id: z.guid(), code: z.string() })

export interface MergeInput {
  ids: string[]
  code: string
  name: string
  attribute_name: string
  values: Record<string, string>
}

export function fetchMergeSuggestions(client: ApiClient = api): Promise<MergeSuggestion[]> {
  return client.request('/api/articles/merge-suggestions', { schema: suggestionsSchema }).then((page) => page.data)
}

export function mergeArticles(input: MergeInput, client: ApiClient = api): Promise<{ id: string; code: string }> {
  return client.request('/api/articles/merge', { method: 'POST', body: input, schema: mergedSchema })
}
