import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { fakeApi, owner, stubFetch } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import QuoteOrderCard from '../QuoteOrderCard.vue'

/** ADR 0129: an accepted quote becomes a webshop order. */

const quoteId = '0193a1c2-7d4e-7f00-8a00-0000000b0001'
const orderId = '0193a1c2-7d4e-7f00-8a00-0000000f0201'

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

  it('converts an accepted quote and links to the order', async () => {
    const calls = stubFetch({
      [`GET /api/quotes/${quoteId}/order`]: [200, { order: null }],
      [`POST /api/quotes/${quoteId}/order`]: [201, {
        order: { id: orderId, number: 'W2026-0007', status: 'nieuw', total_incl_cents: 13008 },
        shortages: [{ article_id: '0193a1c2-7d4e-7f00-8a00-0000000a0001', wanted: 2, reserved: 1 }],
      }],
    })
    const wrapper = mount(QuoteOrderCard, { props: { quoteId, accepted: true }, global: { plugins: [router()] } })
    await flushPromises()

    const button = wrapper.findAll('button').find((candidate) => candidate.text() === 'Omzetten naar bestelling')
    expect(button).toBeDefined()
    await button?.trigger('click')
    await flushPromises()

    expect(calls).toContain(`POST /api/quotes/${quoteId}/order`)
    expect(wrapper.text()).toContain('Bestelling W2026-0007')
    expect(wrapper.text()).toContain('1 artikel(en) wachten op voorraad')
  })

  it('shows the refusal of the server and stays hidden for a quote that is not accepted', async () => {
    stubFetch({
      [`GET /api/quotes/${quoteId}/order`]: [200, { order: null }],
      [`POST /api/quotes/${quoteId}/order`]: [409, { message: 'Van deze offerte is al een werkorder gemaakt.', code: 'has_work_order' }],
    })
    const wrapper = mount(QuoteOrderCard, { props: { quoteId, accepted: true }, global: { plugins: [router()] } })
    await flushPromises()
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Omzetten naar bestelling')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Van deze offerte is al een werkorder gemaakt.')

    const hidden = mount(QuoteOrderCard, { props: { quoteId, accepted: false }, global: { plugins: [router()] } })
    await flushPromises()
    expect(hidden.text()).toBe('')
  })
})
