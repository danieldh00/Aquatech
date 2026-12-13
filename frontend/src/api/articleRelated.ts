import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Client for the manual "Past bij" list of an article (module gerelateerde-artikelen, right `voorraad`). The list
 * belongs to the article group or a loose article, never to a sub-article.
 */

const relatedSchema = z.object({
  related: z.array(z.object({ id: z.uuid(), code: z.string(), name: z.string(), archived: z.boolean() })),
  max: z.int(),
})
export type RelatedList = z.infer<typeof relatedSchema>
export type RelatedArticle = RelatedList['related'][number]

export function fetchRelated(articleId: string, client: ApiClient = api): Promise<RelatedList> {
  return client.request(`/api/articles/${articleId}/related`, { schema: relatedSchema })
}

/** Replaces the list; the order of the ids is the order in the webshop. */
export function updateRelated(articleId: string, ids: string[], client: ApiClient = api): Promise<RelatedList> {
  return client.request(`/api/articles/${articleId}/related`, { method: 'PUT', body: { related: ids }, schema: relatedSchema })
}
