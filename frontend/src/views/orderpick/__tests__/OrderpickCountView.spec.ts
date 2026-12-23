import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { signIn } from '@/__tests__/fake-api'

import OrderpickCountView from '../OrderpickCountView.vue'

const countId = '11111111-1111-4111-8111-111111111111'
const first = '22222222-2222-4222-8222-222222222222'
const second = '33333333-3333-4333-8333-333333333333'

const line = (id: string, code: string, counted: string | null) => ({
  id, code, name: `Artikel ${code}`, unit: 'st', ean: '', location: 'A-01', status: counted === null ? 'open' : 'geteld', counted_qty: counted, packagings: [],
})

function json(body: unknown): Response {
  return new Response(JSON.stringify(body), { headers: { 'Content-Type': 'application/json' } })
}

describe('OrderpickCountView inside a location (TAK-0426)', () => {
  let online = true
  let sent: { quantity: string }[] = []

  beforeEach(async () => {
    await signIn()
    document.cookie = 'XSRF-TOKEN=test'
    online = true
    sent = []
    vi.stubGlobal('fetch', vi.fn((url: string, init?: RequestInit) => {
      if (!online) return Promise.reject(new TypeError('Failed to fetch'))
      if (url.includes('/stock-counts/open')) return Promise.resolve(json({ data: { id: countId, number: 'T-1', kind: 'volledig', reference_date: '2026-12-23', locations: [{ location: 'A-01', lines: 2, open: 2, recount: 0 }] } }))
      if (init?.method === 'POST') {
        sent.push(JSON.parse(init.body as string) as { quantity: string })
        return Promise.resolve(json(line(first, 'A', '5')))
      }
      return Promise.resolve(json({ data: [line(first, 'A', sent.length > 0 ? '5' : null), line(second, 'B', null)] }))
    }))
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    localStorage.clear()
  })

  it('sends a waiting count as soon as there is a connection, and keeps what the counter is typing', async () => {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: ['orderpick', 'orderpick-receive', 'orderpick-count'].map((name) => ({ path: `/${name}`, name, component: { template: '<div />' } })),
    })
    await router.push('/orderpick-count?locatie=A-01')
    const wrapper = mount(OrderpickCountView, { global: { plugins: [router] } })
    await flushPromises()
    const quantity = () => wrapper.find<HTMLInputElement>('input.op-qty')
    const save = () => wrapper.findAll('button').find((button) => button.text().startsWith('Opslaan'))

    online = false
    await quantity().setValue('5')
    await save()?.trigger('click')
    await flushPromises()
    expect(sent).toEqual([])
    expect(wrapper.text()).toContain('Geteld: Artikel A (5)')

    await quantity().setValue('7')
    online = true
    window.dispatchEvent(new Event('online'))
    await flushPromises()

    expect(sent).toEqual([expect.objectContaining({ quantity: '5' })])
    expect(wrapper.text()).not.toContain('Wacht op verbinding')
    expect(wrapper.text()).toContain('Artikel B')
    expect(quantity().element.value).toBe('7')
    wrapper.unmount()
  })
})
