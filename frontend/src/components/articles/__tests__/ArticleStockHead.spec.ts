import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { beforeEach, afterEach, describe, expect, it, vi } from 'vitest'

import { signIn, stubFetch } from '@/__tests__/fake-api'
import type { StockArticle } from '@/api/stock'

import ArticleStockHead from '../ArticleStockHead.vue'
import ArticleStockHistory from '../ArticleStockHistory.vue'

const articleId = '0193a1c2-7d4e-7f00-8a00-0000000000a1'
const uuid = (n: number) => `0193a1c2-7d4e-7f00-8a00-00000000${String(n).padStart(4, '0')}`

function stock(overrides: Partial<StockArticle> = {}): StockArticle {
  return {
    article_id: articleId, code: 'KBI.20.12', name: 'Koppeling', unit: 'stuk', on_hand: '12', reserved: '2', available: '10', min_qty: '5', reorder_qty: null,
    location: 'A-01-2', below_minimum: false, shortage: false, value_cents: 1440, value_complete: true,
    layers: [
      { id: uuid(1), received_at: '2026-12-13T19:36:00Z', quantity: '12', remaining: '12', unit_cost_cents: 120, source: 'Beginvoorraad' },
      { id: uuid(2), received_at: '2026-12-12T09:00:00Z', quantity: '5', remaining: '0', unit_cost_cents: null, source: 'inkoop:IO1' },
    ],
    movements: [{ id: uuid(3), article_id: articleId, code: null, name: null, unit: null, kind: 'ontvangst', quantity: '12', balance: '12', source: 'x', note: null, user_name: 'Beheer', created_at: '2026-12-13T19:36:00Z' }],
    reservations: [{ id: uuid(4), article_id: articleId, code: null, name: null, unit: null, owner: 'werkorder', owner_id: uuid(5), owner_number: 'WO-2026-0001', customer: 'Testklant', quantity: '2', updated_at: null }],
    ...overrides,
  } as unknown as StockArticle
}

beforeEach(() => signIn())

describe('ArticleStockHead', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows the five figures', () => {
    const wrapper = mount(ArticleStockHead, { props: { stock: stock() } })
    const text = wrapper.text()
    expect(text).toContain('12 stuk')
    expect(text).toContain('gereserveerd (1 werkorder)')
    expect(text).toContain('A-01-2')
    expect(text).toContain('€')
  })

  it('shows a dash without location and marks an incomplete value', () => {
    const wrapper = mount(ArticleStockHead, { props: { stock: stock({ location: '', value_cents: 500, value_complete: false, reservations: [] }) } })
    expect(wrapper.text()).toContain('gereserveerd (0 werkorders)')
    expect(wrapper.text()).toContain('*')
    const empty = mount(ArticleStockHead, { props: { stock: stock({ value_cents: 0, value_complete: false }) } })
    expect(empty.text()).toContain('–')
  })

  it('refuses a booking without quantity', async () => {
    const calls = stubFetch({})
    const wrapper = mount(ArticleStockHead, { props: { stock: stock() } })
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Geef een geldig aantal.')
    expect(calls).toEqual([])
  })

  it('refuses an unreadable price', async () => {
    const wrapper = mount(ArticleStockHead, { props: { stock: stock() } })
    const inputs = wrapper.findAll('input')
    await inputs[0]?.setValue('3')
    await inputs[1]?.setValue('abc')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Geen geldig bedrag.')
  })

  it('books a receipt and tells the screen to reload', async () => {
    const calls = stubFetch({
      [`POST /api/stock/articles/${articleId}/movements`]: [201, { id: uuid(9), article_id: articleId, code: null, name: null, unit: null, kind: 'ontvangst', quantity: '3', balance: '15', source: 'handmatig', note: null, user_name: null, created_at: '2026-12-13T20:00:00Z' }],
    })
    const wrapper = mount(ArticleStockHead, { props: { stock: stock() } })
    await wrapper.findAll('input')[0]?.setValue('3')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls).toContain(`POST /api/stock/articles/${articleId}/movements`)
    expect(wrapper.emitted('booked')).toHaveLength(1)
    expect(wrapper.text()).toContain('De mutatie is geboekt.')
  })

  it('sends a booking whose answer was lost again under the same key', async () => {
    document.cookie = 'XSRF-TOKEN=test'
    const keys: unknown[] = []
    vi.stubGlobal('fetch', vi.fn((_url: string, init?: RequestInit) => {
      keys.push((JSON.parse(init?.body as string) as { client_id?: string }).client_id)
      return Promise.reject(new TypeError('offline'))
    }))
    const wrapper = mount(ArticleStockHead, { props: { stock: stock() } })
    const quantity = wrapper.findAll('input')[0]
    for (const typed of ['3', '3', '4']) {
      await quantity?.setValue(typed)
      await wrapper.get('form').trigger('submit')
      await flushPromises()
    }
    expect(keys[0]).toMatch(/^[0-9a-f-]{36}$/)
    expect(keys[1]).toBe(keys[0])
    expect(keys[2]).not.toBe(keys[0])
  })

  it('shows what a composed product can still make and assembles whole pieces (Melding: TAK-0373)', async () => {
    const calls = stubFetch({ [`POST /api/stock/articles/${articleId}/assemblies`]: [204, null] })
    const wrapper = mount(ArticleStockHead, { props: { stock: stock({ assembly: { makeable: 4, total: 14, limited_by: 'KRAAN' } }) } })
    expect(wrapper.text()).toContain('nog te maken (eerst op: KRAAN)')
    expect(wrapper.text()).toContain('14')
    await wrapper.findAll('input')[0]?.setValue('1,5')
    await wrapper.get('form').trigger('submit')
    expect(wrapper.text()).toContain('Geef een heel aantal van 1 of meer.')
    expect(calls).toEqual([])
    await wrapper.findAll('input')[0]?.setValue('3')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls).toEqual([`POST /api/stock/articles/${articleId}/assemblies`])
    expect(wrapper.text()).toContain('Samengesteld')
    expect(wrapper.emitted('booked')).toHaveLength(1)
    await wrapper.get('select').setValue('uit_elkaar')
    await wrapper.findAll('input')[0]?.setValue('1')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Uit elkaar gehaald')
  })

  it('offers no assembling for a normal article', () => {
    const wrapper = mount(ArticleStockHead, { props: { stock: stock({ assembly: null }) } })
    expect(wrapper.text()).not.toContain('Samenstellen')
  })

  it('asks for a reason with a correction and shows what the server refuses', async () => {
    stubFetch({ [`POST /api/stock/articles/${articleId}/movements`]: [422, { message: 'Geef een reden op.', errors: { note: ['Geef een reden op.'] } }] })
    const wrapper = mount(ArticleStockHead, { props: { stock: stock() } })
    await wrapper.get('select').setValue('correctie')
    expect(wrapper.text()).toContain('Reden')
    expect(wrapper.text()).not.toContain('Inkoopprijs per eenheid')
    await wrapper.findAll('input')[0]?.setValue('-1')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Geef een reden op.')
    expect(wrapper.emitted('booked')).toBeUndefined()
  })

  it('labels the count', async () => {
    const wrapper = mount(ArticleStockHead, { props: { stock: stock() } })
    await wrapper.get('select').setValue('telling')
    expect(wrapper.text()).toContain('Geteld aantal')
  })

  it('tells who counts what is off the shelf and not booked off yet (Melding: TAK-0548)', async () => {
    const goods = [{ type: 'job' as const, id: uuid(8), number: 'WO-2026-0004', quantity: '4' }, { type: 'order' as const, id: uuid(9), number: 'W-7', quantity: '1.5' }]
    const wrapper = mount(ArticleStockHead, { props: { stock: stock({ off_shelf: goods }) } })
    expect(wrapper.text()).not.toContain('Uit het schap')
    await wrapper.get('select').setValue('telling')
    expect(wrapper.text()).toContain('Uit het schap maar nog niet afgeboekt: 4 bij werkorder WO-2026-0004. De app telt dit erbij.')
    expect(wrapper.text()).toContain('hoogstens 1,5 bij bestelling W-7')
  })
})

describe('ArticleStockHistory', () => {
  it('lists layers, reservations and movements', () => {
    const wrapper = mount(ArticleStockHistory, { global: { stubs: { RouterLink: RouterLinkStub } }, props: { stock: stock() } })
    const text = wrapper.text()
    expect(text).toContain('Beginvoorraad')
    expect(text).toContain('onbekend')
    expect(text).toContain('WO-2026-0001')
    expect(text).toContain('Ontvangst')
    expect(text).toContain('Beheer')
  })

  it('fills in an unknown layer price and tells the screen to reload', async () => {
    const calls = stubFetch({ [`PUT /api/stock/articles/${articleId}/layers/${uuid(2)}`]: [200, { layer_id: uuid(2), unit_cost_cents: 275 }] })
    const wrapper = mount(ArticleStockHistory, { global: { stubs: { RouterLink: RouterLinkStub } }, props: { stock: stock() } })
    // Only the unknown layer gets a price field: the receipt price is fixed.
    expect(wrapper.findAll('.layer-price')).toHaveLength(1)
    await wrapper.get('.layer-price input').setValue('2,75')
    await wrapper.get('.layer-price button').trigger('click')
    await flushPromises()
    expect(calls).toContain(`PUT /api/stock/articles/${articleId}/layers/${uuid(2)}`)
    expect(wrapper.emitted('saved')).toHaveLength(1)
  })

  it('refuses an unreadable layer price without asking the server', async () => {
    const calls = stubFetch({})
    const wrapper = mount(ArticleStockHistory, { global: { stubs: { RouterLink: RouterLinkStub } }, props: { stock: stock() } })
    await wrapper.get('.layer-price input').setValue('abc')
    await wrapper.get('.layer-price button').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Vul een bedrag in')
    expect(calls).toEqual([])
  })

  it('says so when there is nothing yet', () => {
    const wrapper = mount(ArticleStockHistory, { global: { stubs: { RouterLink: RouterLinkStub } }, props: { stock: stock({ layers: [], reservations: [], movements: [] }) } })
    expect(wrapper.text()).toContain('Nog geen voorraadlagen.')
    expect(wrapper.text()).toContain('Niet gereserveerd.')
    expect(wrapper.text()).toContain('Nog geen mutaties.')
  })

  it('shows an unknown kind as it is', () => {
    const wrapper = mount(ArticleStockHistory, { global: { stubs: { RouterLink: RouterLinkStub } }, props: { stock: stock({ movements: [{ ...stock().movements[0] as StockArticle['movements'][number], kind: 'afboeking-x' }] }) } })
    expect(wrapper.text()).toContain('afboeking-x')
  })
  it('links a reservation to its work order and the log to every movement of the article (Melding: TAK-0543)', async () => {
    await signIn()
    const wrapper = mount(ArticleStockHistory, { global: { stubs: { RouterLink: RouterLinkStub } }, props: { stock: stock() } })
    const links = wrapper.findAllComponents(RouterLinkStub).map((link) => [link.text(), link.props('to') as unknown])
    expect(links).toEqual([
      ['Werkorder WO-2026-0001', { name: 'workorder', params: { id: uuid(5) } }],
      ['Alle mutaties van dit artikel', { name: 'stock-movements', query: { artikel: articleId } }],
    ])
    expect(wrapper.text()).toContain('Testklant')
  })
})
