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
  /** Sub-articles may leave their main product for the new one (TAK-0647). */
  move?: boolean
}

export function fetchMergeSuggestions(client: ApiClient = api): Promise<MergeSuggestion[]> {
  return client.request('/api/articles/merge-suggestions', { schema: suggestionsSchema }).then((page) => page.data)
}

export function mergeArticles(input: MergeInput, client: ApiClient = api): Promise<{ id: string; code: string }> {
  return client.request('/api/articles/merge', { method: 'POST', body: input, schema: mergedSchema })
}

const groupsMergedSchema = z.object({ id: z.guid(), code: z.string(), moved: z.int(), archived: z.array(z.string()) })

export interface MergeGroupsInput {
  /** The main product that stays. */
  keep_id: string
  /** All chosen main products, the one that stays included. */
  group_ids: string[]
  /** Every sub-article of all of them, in the new order. */
  sub_ids: string[]
  /** One option value per sub-article id. */
  values: Record<string, string>
}

/** Merges main products (article groups) into one: all sub-articles go under `keep_id`, the others are archived. */
export function mergeGroups(input: MergeGroupsInput, client: ApiClient = api): Promise<{ id: string; code: string; moved: number; archived: string[] }> {
  return client.request('/api/articles/merge-groups', { method: 'POST', body: input, schema: groupsMergedSchema })
}
