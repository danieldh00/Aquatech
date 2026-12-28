import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { Component } from 'vue'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { signIn, stubFetch } from '@/__tests__/fake-api'
import ReadyOrders from '@/components/stock/ReadyOrders.vue'
import { saveFile } from '@/utils/save-file'

import GereserveerdView from '../GereserveerdView.vue'
import MutatiesView from '../MutatiesView.vue'
import TellingenView from '../TellingenView.vue'
import VoorraadView from '../VoorraadView.vue'

vi.mock('@/utils/save-file', () => ({ saveFile: vi.fn() }))
const push = vi.fn()
vi.mock('vue-router', async (original) => ({ ...(await original<Record<string, unknown>>()), useRouter: () => ({ push }) }))

const uuid = (n: number) => `0193a1c2-7d4e-7f00-8a00-00000000${String(n).padStart(4, '0')}`
const show = (component: Component, props: Record<string, unknown> = {}, router?: Router) => mount(component, { props, attachTo: document.body, global: { stubs: { RouterLink: RouterLinkStub }, plugins: router ? [router] : [] } })
const links = (wrapper: ReturnType<typeof mount>) => wrapper.findAllComponents(RouterLinkStub).map((link) => [link.text(), link.props('to') as unknown])
const button = (wrapper: ReturnType<typeof mount>, text: string) => wrapper.findAll('button').find((candidate) => candidate.text() === text)
const empty = { data: [], total: 0, page: 1, per_page: 50 }

/** Melding: TAK-0543. */
describe('stock that adds up', () => {
  let restoreDialog: () => void

  beforeEach(async () => {
    await signIn()
    restoreDialog = stubDialogMethods()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    vi.useRealTimers()
    vi.clearAllMocks()
    restoreDialog()
    document.body.innerHTML = ''
  })

  it('shows for whom stock is reserved with a link, and searches on the article', async () => {
    const reservation = { id: uuid(1), article_id: uuid(2), code: 'KBI.20.12', name: 'Koppeling', unit: 'st', owner: 'webshopbestelling', owner_id: uuid(3), owner_number: 'VO-1', customer: 'Testklant', quantity: '2', part_of: null, updated_at: null }
    const calls = stubFetch({
      'GET /api/stock/reservations?per_page=50': [200, { ...empty, data: [reservation, { ...reservation, id: uuid(4), owner: 'werkorder', owner_number: 'WO-1', customer: null }], total: 2 }],
      'GET /api/stock/reservations?q=slang&per_page=50': [200, empty],
    })
    const wrapper = show(GereserveerdView)
    await flushPromises()
    expect(links(wrapper)).toEqual([['Order VO-1', { name: 'order', params: { id: uuid(3) } }], ['Werkorder WO-1', { name: 'workorder', params: { id: uuid(3) } }]])
    expect(wrapper.findAll('tbody tr')[0]?.text()).toContain('Testklant')

    vi.useFakeTimers()
    await wrapper.get('input[type="search"]').setValue('slang')
    await vi.advanceTimersByTimeAsync(400)
    expect(calls).toContain('GET /api/stock/reservations?q=slang&per_page=50')
    expect(wrapper.text()).toContain('Van dit artikel is niets gereserveerd.')
  })

  it('opens the movements of one article, links the source, and goes back to every article', async () => {
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/artikelen/mutaties', component: MutatiesView }] })
    await router.push(`/artikelen/mutaties?artikel=${uuid(2)}`)
    const movement = { id: uuid(1), article_id: uuid(2), code: 'KBI.20.12', name: 'Koppeling', unit: 'st', kind: 'ontvangst', quantity: '4', balance: '4', source: 'inkoop:IO-1', document: { type: 'purchase_order', id: uuid(5), number: 'IO-1' }, note: null, user_name: null, created_at: '2026-12-12T09:00:00Z' }
    const calls = stubFetch({
      [`GET /api/stock/movements?article=${uuid(2)}&per_page=50`]: [200, { ...empty, data: [movement, { ...movement, id: uuid(6), source: 'handmatig', document: null }], total: 2, article: { id: uuid(2), code: 'KBI.20.12', name: 'Koppeling' } }],
      'GET /api/stock/movements?per_page=50': [200, { ...empty, article: null }],
      [`GET /api/stock/movements/export?article=${uuid(2)}`]: [200, { x: 1 }],
    })
    const wrapper = show(MutatiesView, {}, router)
    await flushPromises()
    expect(wrapper.text()).toContain('Artikel KBI.20.12 Koppeling')
    expect(links(wrapper)).toEqual([['Inkooporder IO-1', { name: 'purchase-order', params: { id: uuid(5) } }]])
    expect(wrapper.findAll('tbody tr')[1]?.text()).toContain('handmatig')
    await button(wrapper, 'Exporteer naar Excel')?.trigger('click')
    await flushPromises()
    expect(saveFile).toHaveBeenCalledTimes(1)
    await button(wrapper, 'Alle artikelen')?.trigger('click')
    await flushPromises()
    expect(calls[calls.length - 1]).toBe('GET /api/stock/movements?per_page=50')
    expect(wrapper.text()).toContain('Geen mutaties gevonden.')
  })

  it('shows and exports the stock of an earlier day', async () => {
    const kpis = { in_stock: 3, below_minimum: 1, shortage: 0, value_cents: 123456, unknown_quantity: '0', unknown_articles: 0 }
    const then = { article_id: uuid(2), code: 'OUD.1', name: 'Oude koppeling', unit: 'st', archived: true, on_hand: '7', value_cents: 7000, value_complete: true }
    const calls = stubFetch({
      'GET /api/stock?per_page=50': [200, { ...empty, kpis }],
      'GET /api/stock?date=2025-12-31&per_page=50': [200, { ...empty, date: '2025-12-31', data: [then], total: 1, kpis: { value_cents: 7000, unknown_quantity: '0', unknown_articles: 0 } }],
      'GET /api/stock/export?date=2025-12-31': [200, { x: 1 }],
    })
    const wrapper = show(VoorraadView)
    await flushPromises()
    await wrapper.get('#v-date').setValue('2025-12-31')
    await flushPromises()
    expect(wrapper.find('#v-show').exists()).toBe(false)
    expect(wrapper.findAll('.ui-stat').map((tile) => tile.text()).join(' ')).toContain('70,00')
    expect(wrapper.get('tbody tr').text()).toContain('OUD.1')
    await button(wrapper, 'Exporteer naar Excel')?.trigger('click')
    await flushPromises()
    expect(calls).toContain('GET /api/stock/export?date=2025-12-31')
    await button(wrapper, 'Stand van nu')?.trigger('click')
    expect(wrapper.find('#v-show').exists()).toBe(true)
  })

  it('starts a count of the locations that were ticked, also of articles without one', async () => {
    const sent: unknown[] = []
    stubFetch({
      'GET /api/stock-counts?per_page=25': [200, { data: [], total: 0, page: 1, per_page: 25 }],
      'GET /api/stock-counts/locations': [200, { data: [{ location: 'A-01', articles: 12 }, { location: 'B-02', articles: 1 }, { location: '', articles: 3 }] }],
    })
    const plain = fetch
    vi.stubGlobal('fetch', (input: string, init?: RequestInit) => {
      if (init?.method === 'POST') sent.push(JSON.parse(init.body as string))
      return plain(input, init)
    })
    const wrapper = show(TellingenView)
    await flushPromises()
    await button(wrapper, '+ Telling')?.trigger('click')
    await flushPromises()
    const choices = wrapper.findAll('.choice')
    expect(choices.map((choice) => choice.text())).toEqual(['A-0112 artikelen', 'B-021 artikel', 'Zonder locatie3 artikelen'])
    expect(wrapper.text()).toContain('Niets gekozen = alle locaties.')
    await choices[0]?.get('input').setValue(true)
    await choices[2]?.get('input').setValue(true)
    expect(wrapper.text()).toContain('2 gekozen, 15 artikelen.')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(sent).toEqual([expect.objectContaining({ kind: 'tussentijds', locations: ['A-01', ''] })])
  })

  it('names the orders a receipt made complete; the link to pick needs the right', async () => {
    const orders = [{ id: uuid(7), number: 'VO-7' }]
    expect(links(show(ReadyOrders, { orders }))).toEqual([['VO-7 picken', { name: 'orderpick-order', params: { id: uuid(7) } }]])
    expect(show(ReadyOrders, { orders: [] }).text()).toBe('')
    await signIn(['voorraad.inzien', 'voorraad.bewerken'])
    const wrapper = show(ReadyOrders, { orders })
    expect(wrapper.text()).toContain('Order VO-7 is nu compleet.')
    expect(links(wrapper)).toEqual([])
  })
})
