import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { signIn } from '@/__tests__/fake-api'
import { pending, sendPending } from '@/offline/pending'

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
  /** Set to let the list of lines wait: called with the function that lets it through. */
  let hold: ((release: () => void) => void) | null = null
  let counted: Record<string, string> = {}

  beforeEach(async () => {
    await signIn()
    document.cookie = 'XSRF-TOKEN=test'
    online = true
    sent = []
    hold = null
    counted = {}
    vi.stubGlobal('fetch', vi.fn((url: string, init?: RequestInit) => {
      if (!online) return Promise.reject(new TypeError('Failed to fetch'))
      if (url.includes('/stock-counts/open')) return Promise.resolve(json({ data: { id: countId, number: 'T-1', kind: 'volledig', reference_date: '2026-12-23', locations: [{ location: 'A-01', lines: 2, open: 2, recount: 0 }] } }))
      if (init?.method === 'POST') {
        const body = JSON.parse(init.body as string) as { quantity: string }
        const id = url.includes(second) ? second : first
        sent.push(body)
        counted[id] = body.quantity
        return Promise.resolve(json(line(id, id === first ? 'A' : 'B', body.quantity)))
      }
      const answer = json({ data: [line(first, 'A', counted[first] ?? null), line(second, 'B', counted[second] ?? null)] })
      if (hold === null) return Promise.resolve(answer)
      const wait = hold
      hold = null
      return new Promise<Response>((resolve) => { wait(() => { resolve(answer) }) })
    }))
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    localStorage.clear()
  })

  async function open() {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: ['orderpick', 'orderpick-receive', 'orderpick-count'].map((name) => ({ path: `/${name}`, name, component: { template: '<div />' } })),
    })
    await router.push('/orderpick-count?locatie=A-01')
    const wrapper = mount(OrderpickCountView, { global: { plugins: [router] } })
    await flushPromises()
    const quantity = () => wrapper.find<HTMLInputElement>('input.op-qty')
    const save = () => wrapper.findAll('button').find((button) => button.text().startsWith('Opslaan'))
    return { wrapper, router, quantity, save }
  }

  it('sends a waiting count as soon as there is a connection, and keeps what the counter is typing', async () => {
    const { wrapper, quantity, save } = await open()

    online = false
    await quantity().setValue('5')
    await save()?.trigger('click')
    await flushPromises()
    expect(sent).toEqual([])
    expect(pending.work).toEqual([expect.objectContaining({ lineName: 'Artikel A', quantity: '5' })])

    await quantity().setValue('7')
    online = true
    void sendPending()
    await flushPromises()

    expect(sent).toEqual([expect.objectContaining({ quantity: '5' })])
    expect(pending.work).toHaveLength(0)
    expect(wrapper.text()).toContain('Artikel B')
    expect(quantity().element.value).toBe('7')
    wrapper.unmount()
  })

  it('keeps a count that is saved while the list is loading again', async () => {
    const { wrapper, quantity, save } = await open()
    online = false
    await quantity().setValue('5')
    await save()?.trigger('click')
    await flushPromises()

    let release: (() => void) | undefined
    hold = (letThrough) => { release = letThrough }
    online = true
    void sendPending()
    await flushPromises()
    expect(release).toBeDefined()
    await quantity().setValue('7')
    await save()?.trigger('click')
    await flushPromises()
    release?.()
    await flushPromises()

    expect(sent.map((count) => count.quantity)).toEqual(['5', '7'])
    expect(wrapper.text()).toContain('2 van 2 geteld')
    wrapper.unmount()
  })

  it('reads "1.250" as a thousand and refuses what is no number (TAK-0530)', async () => {
    const { wrapper, quantity, save } = await open()
    expect(quantity().attributes('type')).toBe('text')
    await quantity().setValue('12a')
    await save()?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Geen geldig getal.')
    expect(sent).toEqual([])
    await quantity().setValue('1.250')
    await save()?.trigger('click')
    await flushPromises()
    expect(sent).toEqual([expect.objectContaining({ quantity: '1250' })])
    wrapper.unmount()
  })

  it('leaves the article the counter chose while the answer was on its way (TAK-0530)', async () => {
    const { wrapper, quantity, save } = await open()
    const answer = globalThis.fetch
    let release: (() => void) | undefined
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
      if (init?.method === 'POST') await new Promise<void>((resolve) => { release = resolve })
      return answer(url, init)
    }))
    await quantity().setValue('5')
    await save()?.trigger('click')
    await flushPromises()
    await wrapper.findAll('.op-row')[1]?.trigger('click')
    await quantity().setValue('128')
    release?.()
    await flushPromises()
    expect(quantity().element.value).toBe('128')
    expect(wrapper.get('.op-current').text()).toContain('Artikel B')
    wrapper.unmount()
  })

  it('throws away a slow list of another location (TAK-0530)', async () => {
    let release: (() => void) | undefined
    const { wrapper, router } = await open()
    hold = (letThrough) => { release = letThrough }
    await router.push('/orderpick-count?locatie=B-01')
    await flushPromises()
    await router.push('/orderpick-count?locatie=A-01')
    await flushPromises()
    await wrapper.get('input.op-qty').setValue('12')
    release?.()
    await flushPromises()
    expect(wrapper.get<HTMLInputElement>('input.op-qty').element.value).toBe('12')
    wrapper.unmount()
  })
})
