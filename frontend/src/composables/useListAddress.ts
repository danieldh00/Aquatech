import { inject, onBeforeUnmount, watch, type Ref } from 'vue'
import { routerKey, type LocationQuery } from 'vue-router'

import type { SortState } from '@/components/ui/sort'

import { rememberList } from './listReturn'

/** Wait after the last keystroke before searching, so typing a name costs one request. */
const SEARCH_DELAY_MS = 300
/** Longest text taken over from the address. */
const MAX_TEXT = 200
/** The page sizes a list may have (UiPager), so an address never asks for a page of any size. */
const PAGE_SIZES = [10, 25, 50, 100, 200, 250, 500]

/** One filter of a list and how it stands in the address. */
export interface ListField {
  /** The value now, as text. */
  read: () => string
  /** Takes over a text that `accepts` let through, or the text the field had at the start. */
  write: (text: string) => void
  accepts: (text: string) => boolean
  /** Typed text: the list waits for a pause in typing. */
  typed?: boolean
  /** The start value when it can change while the list is open; a value other than '' is then always in the address, so a shared link shows the same list. */
  start?: () => string
  /** Changes only how the loaded rows are shown: the list is not loaded again and stays on its page. */
  local?: boolean
}

/** The search text. */
export function textField(value: Ref<string>): ListField {
  return { read: () => value.value, write: (text) => { value.value = text }, accepts: (text) => text.length <= MAX_TEXT, typed: true }
}

/** The id of a chosen record, whose choices are loaded later (a supplier, a category). */
export function idField(value: Ref<string>): ListField {
  return { ...textField(value), typed: false }
}

/** One of a fixed set of choices; another value in the address is ignored. */
export function choiceField<T extends string>(value: Ref<T>, options: readonly { value: string }[]): ListField {
  return {
    read: () => value.value,
    write: (text) => { value.value = text as T },
    accepts: (text) => options.some((option) => option.value === text),
  }
}

/** A checkbox. */
export function flagField(value: Ref<boolean>): ListField {
  return { read: () => (value.value ? '1' : '0'), write: (text) => { value.value = text === '1' }, accepts: (text) => text === '1' || text === '0' }
}

/** A day from a date field (Y-m-d). */
export function dayField(value: Ref<string>): ListField {
  return { ...idField(value), accepts: (text) => text === '' || (/^\d{4}-\d{2}-\d{2}$/.test(text) && !Number.isNaN(Date.parse(text))) }
}

/** The sort the server does: another choice loads the list again from page 1. */
export function sortField(value: Ref<SortState | undefined>, columns: () => readonly { key: string }[]): ListField {
  return {
    read: () => (value.value ? `${value.value.key}.${value.value.direction}` : ''),
    write: (text) => {
      const [key = '', direction] = text.split('.')
      value.value = key === '' ? undefined : { key, direction: direction === 'desc' ? 'desc' : 'asc' }
    },
    accepts: (text) => /^[\w-]+\.(asc|desc)$/.test(text) && columns().some((column) => column.key === text.split('.')[0]),
  }
}

/** The sort of the rows on screen (`v-model:row-sort` of the table, or sorted by the screen itself). */
export function rowSortField(value: Ref<SortState | undefined>, columns: () => readonly { key: string }[]): ListField {
  return { ...sortField(value, columns), local: true }
}

function numberField(value: Ref<number>, accepts: (value: number) => boolean): ListField {
  return { read: () => String(value.value), write: (text) => { value.value = Number(text) }, accepts: (text) => /^[1-9]\d{0,5}$/.test(text) && accepts(Number(text)) }
}

/**
 * Keeps the search, filters, sort and page of a list in the address (Melding: TAK-0545), so going back, reloading or
 * sharing the link shows the same list. Every list screen uses this one instead of its own watchers:
 * - the filters in the address are taken over at once, before the first load; only what differs from the start values
 *   of the screen is in the address, and a value the screen does not know is ignored;
 * - another filter goes back to page 1 and loads; typed text waits for a pause;
 * - a link to the same list with other filters (menu, bell, back) sets the filters and loads once.
 *
 * @param fields the filters, by their (Dutch) name in the address
 * @param options page and page size of a list with a pager, and how to load the list; no `load` for a list that filters its rows itself
 * @returns `filtered`: the address asked for another list than the plain first page, so a page loaded ahead does not fit
 */
export function useListAddress(
  fields: Readonly<Record<string, ListField>>,
  options: { page?: Ref<number>; pageSize?: Ref<number>; load?: () => unknown } = {},
): { filtered: boolean } {
  const { page, pageSize, load } = options
  // A screen in a test without router just does not keep its filters.
  const router = inject(routerKey, null)
  const startSize = pageSize?.value
  const all: Record<string, ListField> = {
    ...fields,
    ...(page ? { pagina: numberField(page, () => true) } : {}),
    ...(pageSize ? { per_pagina: numberField(pageSize, (size) => size === startSize || PAGE_SIZES.includes(size)) } : {}),
  }
  const entries = Object.entries(all)
  const snapshot = (): Record<string, string> => Object.fromEntries(entries.map(([name, field]) => [name, field.read()]))
  const start = snapshot()

  const startOf = (name: string): string => all[name]?.start?.() ?? start[name] ?? ''

  /** The value of every field as this address asks for it. */
  function asked(query: LocationQuery): Record<string, string> {
    return Object.fromEntries(entries.map(([name, field]) => {
      const text = query[name]
      return [name, typeof text === 'string' && field.accepts(text) ? text : startOf(name)]
    }))
  }

  function takeOver(values: Record<string, string>): void {
    for (const [name, field] of entries) {
      const text = values[name] ?? ''
      if (field.read() !== text) field.write(text)
    }
  }

  const same = (left: Record<string, string>, right: Record<string, string>): boolean => entries.every(([name]) => left[name] === right[name])

  const path = router?.currentRoute.value.path
  if (router) {
    takeOver(asked(router.currentRoute.value.query))
    rememberList(router.currentRoute.value)
  }
  /** What the list on screen (and the address) was made for. */
  let handled = snapshot()
  const filtered = !same(handled, start)

  /** The user is on the way to another screen: changing the address now would call that off. */
  let leaving = false
  /** Address changes of this list itself that are under way. */
  const writing = new Set<string>()

  function writeAddress(): void {
    if (!router || leaving) return
    const route = router.currentRoute.value
    const query: LocationQuery = Object.fromEntries(Object.entries(route.query).filter(([name]) => !(name in all)))
    for (const [name, field] of entries) if (handled[name] !== startOf(name) || (field.start && handled[name] !== '')) query[name] = handled[name] ?? ''
    const key = JSON.stringify(handled)
    writing.add(key)
    void router.replace({ path: route.path, query, hash: route.hash }).finally(() => writing.delete(key))
  }

  let timer: ReturnType<typeof setTimeout> | undefined

  const changes = (): ListField[] => entries.filter(([name, field]) => field.read() !== handled[name]).map(([, field]) => field)

  function commit(): void {
    const changed = changes()
    if (page && changed.some((field) => field !== all.pagina && field.local !== true)) page.value = 1
    handled = snapshot()
    writeAddress()
    if (changed.some((field) => field.local !== true)) load?.()
  }

  watch(() => JSON.stringify(snapshot()), () => {
    clearTimeout(timer)
    const changed = changes()
    if (changed.length === 0) return
    if (changed.every((field) => field.typed === true)) timer = setTimeout(commit, SEARCH_DELAY_MS)
    else commit()
  })

  const stopBefore = router?.beforeEach((to) => {
    leaving = to.path !== path
  })
  const stopAfter = router?.afterEach((to, _from, failure) => {
    if (failure !== undefined) {
      leaving = false
      return
    }
    if (to.path !== path) return
    rememberList(to)
    const wanted = asked(to.query)
    if (same(wanted, handled) || writing.has(JSON.stringify(wanted))) return
    clearTimeout(timer)
    takeOver(wanted)
    handled = snapshot()
    load?.()
  })
  onBeforeUnmount(() => {
    clearTimeout(timer)
    stopBefore?.()
    stopAfter?.()
  })

  return { filtered }
}
