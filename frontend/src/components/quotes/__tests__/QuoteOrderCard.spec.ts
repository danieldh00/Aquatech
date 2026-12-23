import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { fakeApi, owner, stubFetch } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import QuoteOrderCard from '../QuoteOrderCard.vue'

/** ADR 0129, TAK-0144: an accepted quote becomes one or more sales orders, also in parts. */

const quoteId = '0193a1c2-7d4e-7f00-8a00-0000000b0001'
const orderId = '0193a1c2-7d4e-7f00-8a00-0000000f0201'
const pipe = '0193a1c2-7d4e-7f00-8a00-0000000c0001'
const sprinkler = '0193a1c2-7d4e-7f00-8a00-0000000c0002'
const labour = '0193a1c2-7d4e-7f00-8a00-0000000c0003'

const openLines = {
  discounted: false,
  lines: [
    { id: pipe, code: 'PE-32', description: 'PE-buis 32 mm', unit: 'rol', section: 'materiaal', quantity_hundredths: 400, converted_hundredths: 0, open_hundredths: 400, whole: true, to_order: true },
    { id: sprinkler, code: 'RB-5004', description: 'Sproeier 5004', unit: 'st', section: 'materiaal', quantity_hundredths: 4000, converted_hundredths: 1000, open_hundredths: 3000, whole: true, to_order: true },
    { id: labour, code: '', description: 'Arbeid aanleg', unit: 'uur', section: 'arbeid', quantity_hundredths: 1600, converted_hundredths: 0, open_hundredths: 1600, whole: true, to_order: false },
  ],
}

function router() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: { template: '<div />' } },
      { path: '/bestellingen/:id', name: 'order', component: { template: '<div />' } },
    ],
  })
}

describe('QuoteOrderCard', () => {
  beforeEach(async () => {
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
  })

  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('converts the chosen lines and quantities and keeps labour for the work order', async () => {
    const bodies: unknown[] = []
    vi.stubGlobal('fetch', (input: string, init?: RequestInit) => {
      if (init?.method === 'POST') {
        bodies.push(JSON.parse(init.body as string))
        return Promise.resolve(new Response(JSON.stringify({
          order: { id: orderId, number: 'VO-2026-0007', status: 'nieuw', total_incl_cents: 13008 },
          shortages: [{ article_id: '0193a1c2-7d4e-7f00-8a00-0000000a0001', wanted: 2, reserved: 1 }],
        }), { status: 201 }))
      }
      expect(input).toBe(`/api/quotes/${quoteId}/order`)
      return Promise.resolve(new Response(JSON.stringify({ order: null, orders: [], open: openLines }), { status: 200 }))
    })
    document.cookie = 'XSRF-TOKEN=test'
    const wrapper = mount(QuoteOrderCard, { props: { quoteId, accepted: true }, global: { plugins: [router()] } })
    await flushPromises()

    expect(wrapper.text()).toContain('naar werkorder')
    // Not the pipe, 12 of the 30 open sprinklers, no mail.
    await wrapper.find(`input[aria-label="PE-buis 32 mm omzetten"]`).setValue(false)
    await wrapper.find(`input[aria-label="Aantal Sproeier 5004"]`).setValue('12')
    await wrapper.find('label.chk input').setValue(false)
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Omzetten naar bestelling')?.trigger('click')
    await flushPromises()

    expect(bodies).toEqual([{ lines: [{ line_id: sprinkler, quantity_hundredths: 1200 }], mail: false }])
    expect(wrapper.text()).toContain('Verkooporder VO-2026-0007 is aangemaakt')
    expect(wrapper.text()).toContain('1 artikel(en) wachten op voorraad')
  })

  it('links every order of the quote and sends everything for a quote with a discount', async () => {
    const calls = stubFetch({
      [`GET /api/quotes/${quoteId}/order`]: [200, { order: null, orders: [], open: { ...openLines, discounted: true } }],
      [`POST /api/quotes/${quoteId}/order`]: [409, { message: 'Van deze offerte is al een werkorder met materiaal gemaakt.', code: 'has_work_order' }],
    })
    const wrapper = mount(QuoteOrderCard, { props: { quoteId, accepted: true }, global: { plugins: [router()] } })
    await flushPromises()
    expect(wrapper.text()).toContain('in zijn geheel omgezet')
    expect(wrapper.find(`input[aria-label="Aantal Sproeier 5004"]`).exists()).toBe(false)
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Omzetten naar bestelling')?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST /api/quotes/${quoteId}/order`)
    expect(wrapper.text()).toContain('Van deze offerte is al een werkorder met materiaal gemaakt.')

    stubFetch({
      [`GET /api/quotes/${quoteId}/order`]: [200, {
        order: { id: orderId, number: 'VO-2026-0001', status: 'nieuw' },
        orders: [{ id: orderId, number: 'VO-2026-0001', status: 'nieuw', total_incl_cents: 100 }, { id: pipe, number: 'VO-2026-0002', status: 'geannuleerd', total_incl_cents: 50 }],
        open: null,
      }],
    })
    const linked = mount(QuoteOrderCard, { props: { quoteId, accepted: true }, global: { plugins: [router()] } })
    await flushPromises()
    expect(linked.findAll('a').map((link) => link.text())).toEqual(['Verkooporder VO-2026-0001', 'Verkooporder VO-2026-0002'])
    expect(linked.text()).toContain('(geannuleerd)')

    stubFetch({ [`GET /api/quotes/${quoteId}/order`]: [200, { order: null }] })
    const hidden = mount(QuoteOrderCard, { props: { quoteId, accepted: false }, global: { plugins: [router()] } })
    await flushPromises()
    expect(hidden.text()).toBe('')
  })

  it('shows the block as soon as the quote is accepted, without opening it again (TAK-0409)', async () => {
    let accepted = false
    vi.stubGlobal('fetch', () => Promise.resolve(new Response(JSON.stringify({ order: null, orders: [], open: accepted ? openLines : { ...openLines, lines: [] } }), { status: 200 })))
    const wrapper = mount(QuoteOrderCard, { props: { quoteId, accepted: false }, global: { plugins: [router()] } })
    await flushPromises()
    expect(wrapper.text()).toBe('')

    accepted = true
    await wrapper.setProps({ accepted: true })
    await flushPromises()
    expect(wrapper.text()).toContain('Omzetten naar bestelling')
  })
})
