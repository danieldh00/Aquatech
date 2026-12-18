import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Client for merging categories into one target category (domain Articles, right `beheer`, Melding: TAK-0195): a
 * preview with counts and the merge itself.
 */

const nameSchema = z.object({ id: z.guid(), name: z.string() })

const previewSchema = z.object({
  target: nameSchema,
  removed: z.array(nameSchema),
  moved: z.array(nameSchema),
  groups: z.int(),
  articles: z.int(),
  rules: z.int(),
})
export type CategoryMergePreview = z.infer<typeof previewSchema>

const mergedSchema = z.object({ removed: z.int(), groups: z.int(), articles: z.int(), target: z.string() })
export type CategoryMergeResult = z.infer<typeof mergedSchema>

export interface CategoryMergeInput {
  /** The categories that disappear. */
  ids: string[]
  /** The category that stays. */
  target_id: string
}

/** What the merge would do, without doing it. */
export function previewCategoryMerge(input: CategoryMergeInput, client: ApiClient = api): Promise<CategoryMergePreview> {
  return client.request('/api/articles/categories/merge/preview', { method: 'POST', body: input, schema: previewSchema })
}

/** Merges the categories into the target; the merged ones are deleted. */
export function mergeCategories(input: CategoryMergeInput, client: ApiClient = api): Promise<CategoryMergeResult> {
  return client.request('/api/articles/categories/merge', { method: 'POST', body: input, schema: mergedSchema })
}
