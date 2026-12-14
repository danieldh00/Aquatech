import type { RouteLocationNormalized, RouteLocationRaw } from 'vue-router'

/**
 * Links of the old app that still circulate in mails and bookmarks: `<module>/?id=<uuid>` opened an item on the list
 * page there. The new app has an own address per item (`/<module>/<uuid>`), so such a link redirects to it.
 */
const ITEM_LISTS = ['/werkorders', '/offertes', '/facturen', '/bestellingen', '/meldingen', '/inkooporders', '/retouren', '/zendingen'] as const

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i

/** The item address for an old `?id=` link, or true when the navigation is not such a link. */
export function legacyItemLink(to: RouteLocationNormalized): true | RouteLocationRaw {
  const id = to.query.id
  if (typeof id !== 'string' || !UUID.test(id)) return true
  const list = to.path.replace(/\/+$/, '')
  if (!(ITEM_LISTS as readonly string[]).includes(list)) return true
  const query = { ...to.query }
  delete query.id
  return { path: `${list}/${id.toLowerCase()}`, query, hash: to.hash, replace: true }
}
