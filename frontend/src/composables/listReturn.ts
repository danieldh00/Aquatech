import type { LocationQuery, RouteLocationNormalizedLoaded, RouteLocationRaw } from 'vue-router'

import { preloadGeneration } from '@/preload-generation'

/*
 * The list the user came from, with its search, filters and page (Melding: TAK-0545). The trail in the top bar and a
 * screen that closes itself (after deleting, for example) go back to that same list. A file of its own, because the top
 * bar needs only this and not the composable of the list screens.
 */
let last: { name: string; query: LocationQuery; generation: number } | null = null

/** Keeps the address of the list that is open now. An item page with a list in it is no list to go back to. */
export function rememberList(route: Pick<RouteLocationNormalizedLoaded, 'name' | 'query' | 'params'>): void {
  if (typeof route.name !== 'string' || Object.keys(route.params).length > 0) return
  last = { name: route.name, query: route.query, generation: preloadGeneration() }
}

/**
 * The way back to a list: with the filters it had when it was the last list on screen in this session, otherwise the
 * plain list.
 */
export function backToList(name: string): RouteLocationRaw {
  if (last?.name !== name || last.generation !== preloadGeneration()) return { name }
  return { name, query: last.query }
}
