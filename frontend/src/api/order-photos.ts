import * as z from 'zod/mini'

import { api, type ApiClient } from './http'
import { record } from './record'

/**
 * Photos of a purchase order (Melding: TAK-0036): the packing slip, the CMR and damage. The same API lives under
 * /api/orderpick/receipts/{id} (the receipt, right orderpick) and /api/purchasing/orders/{id} (the order in the mobile
 * app); `base` picks which. Every photo is also a line in the logbook of the order.
 */

export type PhotoBase = 'receipt' | 'order'

export const ORDER_PHOTO_KINDS = { pakbon: 'Pakbon', cmr: 'CMR', schade: 'Schade' } as const
export type OrderPhotoKind = keyof typeof ORDER_PHOTO_KINDS

const photoSchema = z.object({
  id: z.guid(),
  kind: z.string(),
  caption: z.string(),
  width: z.int(),
  height: z.int(),
  created_at: z.nullable(z.string()),
  by: z.string(),
})
export type OrderPhoto = z.infer<typeof photoSchema>

const listSchema = z.object({ data: z.array(photoSchema), max: z.int(), kinds: record(z.string()) })
export type OrderPhotoList = z.infer<typeof listSchema>

/** Address of the photos of an order under the chosen API. */
export function photosPath(base: PhotoBase, orderId: string): string {
  const root = base === 'receipt' ? '/api/orderpick/receipts' : '/api/purchasing/orders'
  return `${root}/${encodeURIComponent(orderId)}/photos`
}

export function fetchOrderPhotos(base: PhotoBase, orderId: string, client: ApiClient = api): Promise<OrderPhotoList> {
  return client.request(photosPath(base, orderId), { schema: listSchema })
}

/** Uploads a photo the browser already made smaller, with its thumbnail. */
export function uploadOrderPhoto(
  base: PhotoBase,
  orderId: string,
  photo: { image: Blob; thumb: Blob; kind: OrderPhotoKind; caption: string },
  client: ApiClient = api,
): Promise<OrderPhoto> {
  const form = new FormData()
  form.append('photo', photo.image, 'foto.jpg')
  form.append('thumb', photo.thumb, 'mini.jpg')
  form.append('kind', photo.kind)
  if (photo.caption !== '') form.append('caption', photo.caption)
  return client.request(photosPath(base, orderId), { method: 'POST', body: form, schema: photoSchema })
}

/** Address of the picture (the session cookie goes along, so an <img> can show it). */
export function orderPhotoUrl(base: PhotoBase, orderId: string, photoId: string, thumb: boolean): string {
  return `${photosPath(base, orderId)}/${encodeURIComponent(photoId)}${thumb ? '?thumb=1' : ''}`
}
