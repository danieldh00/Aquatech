import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, ref, type Ref } from 'vue'
import { createMemoryHistory, createRouter, RouterView, type Router } from 'vue-router'

import type { SortState } from '@/components/ui/sort'

import { backToList } from '../listReturn'
import { choiceField, dayField, flagField, rowSortField, textField, useListAddress } from '../useListAddress'

/** Melding: TAK-0545 (V-001). */
describe('useListAddress', () => {
  let router: Router
  let list: { search: Ref<string>; status: Ref<string>; all: Ref<boolean>; from: Ref<string>; sort: Ref<SortState | undefined>; page: Ref<number>; pageSize: Ref<number>; filtered: boolean }
  const load = vi.fn()

  const List = defineComponent({
    setup() {
      const [search, status, all, from] = [ref(''), ref('open'), ref(false), ref('')]
      const sort = ref<SortState | undefined>(undefined)
      const [page, pageSize] = [ref(1), ref(25)]
      const { filtered } = useListAddress({
        zoek: textField(search),
        status: choiceField(status, [{ value: 'open' }, { value: 'klaar' }]),
        alle: flagField(all),
        van: dayField(from),
        sorteer: rowSortField(sort, () => [{ key: 'name' }]),
      }, { page, pageSize, load })
      list = { search, status, all, from, sort, page, pageSize, filtered }
      return () => h('div')
    },
  })

  async function open(path: string) {
    router = createRouter({ history: createMemoryHistory(), routes: [
      { path: '/lijst', name: 'lijst', component: List },
      { path: '/lijst/:id', name: 'item', component: { render: () => h('p') } },
    ] })
    await router.push(path)
    const wrapper = mount({ render: () => h(RouterView) }, { global: { plugins: [router] } })
    await flushPromises()
    return wrapper
  }

  /** Lets the pause in typing pass. */
  async function pause(): Promise<void> {
    await vi.advanceTimersByTimeAsync(300)
    await flushPromises()
  }

  beforeEach(() => {
    vi.useFakeTimers()
    load.mockReset()
  })
  afterEach(() => vi.useRealTimers())

  it('takes the filters, sort and page over from the address before the first load', async () => {
    await open('/lijst?zoek=pomp&status=klaar&alle=1&van=2026-12-01&sorteer=name.desc&pagina=3&per_pagina=50')
    expect([list.search.value, list.status.value, list.all.value, list.from.value, list.page.value, list.pageSize.value]).toEqual(['pomp', 'klaar', true, '2026-12-01', 3, 50])
    expect(list.sort.value).toEqual({ key: 'name', direction: 'desc' })
    expect(list.filtered).toBe(true)
    // The screen does the first load itself.
    expect(load).not.toHaveBeenCalled()
  })

  it('ignores what the list does not know', async () => {
    await open('/lijst?status=onzin&alle=ja&van=2026-99-99&sorteer=geheim.asc&pagina=0&per_pagina=99999&zoek=a&zoek=b')
    expect([list.search.value, list.status.value, list.all.value, list.from.value, list.sort.value, list.page.value, list.pageSize.value]).toEqual(['', 'open', false, '', undefined, 1, 25])
    expect(list.filtered).toBe(false)
  })

  it('writes only what differs from the start and keeps the rest of the address', async () => {
    await open('/lijst?anders=1#kop')
    list.status.value = 'klaar'
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/lijst?anders=1&status=klaar#kop')
    list.status.value = 'open'
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/lijst?anders=1#kop')
    expect(load).toHaveBeenCalledTimes(2)
  })

  it('waits for a pause in typing and goes back to page 1 with one load', async () => {
    await open('/lijst?pagina=4')
    list.search.value = 'po'
    await vi.advanceTimersByTimeAsync(200)
    list.search.value = 'pomp'
    await vi.advanceTimersByTimeAsync(200)
    expect(load).not.toHaveBeenCalled()
    await pause()
    expect(load).toHaveBeenCalledTimes(1)
    expect(list.page.value).toBe(1)
    expect(router.currentRoute.value.query).toEqual({ zoek: 'pomp' })
  })

  it('loads once for another page and not at all for a sort of the rows on screen', async () => {
    await open('/lijst')
    list.page.value = 2
    await flushPromises()
    expect(load).toHaveBeenCalledTimes(1)
    list.sort.value = { key: 'name', direction: 'asc' }
    await flushPromises()
    expect(load).toHaveBeenCalledTimes(1)
    expect(router.currentRoute.value.query).toEqual({ pagina: '2', sorteer: 'name.asc' })
  })

  it('takes a link to the same list over with one load', async () => {
    await open('/lijst?zoek=pomp&pagina=2')
    await router.push('/lijst?status=klaar')
    await flushPromises()
    expect([list.search.value, list.status.value, list.page.value]).toEqual(['', 'klaar', 1])
    expect(load).toHaveBeenCalledTimes(1)
    expect(router.currentRoute.value.fullPath).toBe('/lijst?status=klaar')
  })

  it('shows the same list after going back', async () => {
    await open('/lijst')
    list.status.value = 'klaar'
    list.search.value = 'pomp'
    await pause()
    list.page.value = 2
    await flushPromises()
    await router.push('/lijst/7')
    await flushPromises()
    // The trail of the top bar goes to the same list too, and to the plain one for another list.
    expect(backToList('lijst')).toEqual({ name: 'lijst', query: { status: 'klaar', zoek: 'pomp', pagina: '2' } })
    expect(backToList('anders')).toEqual({ name: 'anders' })
    router.back()
    await flushPromises()
    expect([list.search.value, list.status.value, list.page.value, list.filtered]).toEqual(['pomp', 'klaar', 2, true])
  })

  it('does not call off the way to another screen', async () => {
    await open('/lijst')
    list.search.value = 'pomp'
    await vi.advanceTimersByTimeAsync(299)
    // The screen of the item is still being fetched when the pause in typing ends.
    let arrive = () => {}
    router.beforeEach(() => new Promise<void>((resolve) => { arrive = resolve }))
    void router.push('/lijst/7')
    await vi.advanceTimersByTimeAsync(50)
    arrive()
    await flushPromises()
    expect(router.currentRoute.value.path).toBe('/lijst/7')
  })

  it('works without a router', async () => {
    mount(List)
    list.status.value = 'klaar'
    await flushPromises()
    expect(load).toHaveBeenCalledTimes(1)
  })
})
