import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubFetch } from '@/__tests__/fake-api'

import DocumentChain from '../DocumentChain.vue'

/** TAK-0144: quote, order, work order, invoice and shipment link to each other. */

const quoteId = '0193a1c2-7d4e-7f00-8a00-0000000b0001'
const orderId = '0193a1c2-7d4e-7f00-8a00-0000000f0201'
const invoiceId = '0193a1c2-7d4e-7f00-8a00-0000000e0001'
const shipmentId = '0193a1c2-7d4e-7f00-8a00-0000000d0001'

/** A router with the names the chain links to. */
function router() {
  const blank = { template: '<div />' }
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: blank },
      { path: '/offertes/:id', name: 'quote', component: blank },
      { path: '/bestellingen/:id', name: 'order', component: blank },
      { path: '/werkorders/:id', name: 'workorder', component: blank },
      { path: '/facturen/:id', name: 'invoice', component: blank },
      { path: '/zendingen/:id', name: 'shipment', component: blank },
    ],
  })
}

describe('DocumentChain', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('links the other documents and shows the current one without a link', async () => {
    const calls = stubFetch({
      [`GET /api/document-chain?kind=order&id=${orderId}`]: [200, {
        items: [
          { kind: 'quote', id: quoteId, number: 'OF2026-0003', status: 'akkoord', label: 'Offerte' },
          { kind: 'order', id: orderId, number: 'VO2026-0007', status: 'nieuw', label: 'Verkooporder' },
          { kind: 'invoice', id: invoiceId, number: 'F2026-0010', status: 'definitief', label: 'Aanbetalingsfactuur' },
          { kind: 'shipment', id: shipmentId, number: 'VZ2026-0001', status: 'verzonden', label: 'Zending' },
        ],
      }],
    })
    const wrapper = mount(DocumentChain, { props: { kind: 'order', id: orderId }, global: { plugins: [router()] } })
    await flushPromises()

    expect(calls.length).toBe(1)
    const links = wrapper.findAll('a').map((link) => [link.text(), link.attributes('href')])
    expect(links).toEqual([
      ['Offerte OF2026-0003', `/offertes/${quoteId}`],
      ['Aanbetalingsfactuur F2026-0010', `/facturen/${invoiceId}`],
      ['Zending VZ2026-0001', `/zendingen/${shipmentId}?soort=verkoop`],
    ])
    expect(wrapper.find('[aria-current="page"]').text()).toBe('Verkooporder VO2026-0007')
  })

  it('stays hidden when the document stands alone or the chain cannot load', async () => {
    stubFetch({
      [`GET /api/document-chain?kind=quote&id=${quoteId}`]: [200, {
        items: [{ kind: 'quote', id: quoteId, number: 'OF2026-0003', status: 'concept', label: 'Offerte' }],
      }],
    })
    const alone = mount(DocumentChain, { props: { kind: 'quote', id: quoteId }, global: { plugins: [router()] } })
    await flushPromises()
    expect(alone.find('nav').exists()).toBe(false)

    stubFetch({ [`GET /api/document-chain?kind=invoice&id=${invoiceId}`]: [403, { message: 'Geen toegang.' }] })
    const refused = mount(DocumentChain, { props: { kind: 'invoice', id: invoiceId }, global: { plugins: [router()] } })
    await flushPromises()
    expect(refused.find('nav').exists()).toBe(false)
  })

  it('names the general terms the customer accepted, as a link only for who may open quotes (TAK-0400)', async () => {
    const terms = { id: quoteId, version: 3, name: 'Voorwaarden.pdf', accepted_at: '2026-12-01T09:00:00Z' }
    stubFetch({ [`GET /api/document-chain?kind=order&id=${orderId}`]: [200, { items: [], terms }] })
    const wrapper = mount(DocumentChain, { props: { kind: 'order', id: orderId }, global: { plugins: [router()] } })
    await flushPromises()
    expect(wrapper.text()).toContain('versie 3')
    expect(wrapper.get('button').text()).toBe('Voorwaarden.pdf')

    stubFetch({ [`GET /api/document-chain?kind=order&id=${orderId}`]: [200, { items: [], terms: { ...terms, id: null } }] })
    const reader = mount(DocumentChain, { props: { kind: 'order', id: orderId }, global: { plugins: [router()] } })
    await flushPromises()
    expect(reader.text()).toContain('Voorwaarden.pdf')
    expect(reader.find('button').exists()).toBe(false)
  })

  it('drops a late answer for the document that was shown before', async () => {
    const item = (number: string) => ({ kind: 'order', id: orderId, label: 'Verkooporder', number, created_at: null })
    const answers = new Map<string, (response: Response) => void>()
    vi.stubGlobal('fetch', vi.fn((url: string) => new Promise<Response>((resolve) => answers.set(url.includes(quoteId) ? 'old' : 'copy', resolve))))
    const reply = (items: unknown[]) => new Response(JSON.stringify({ items, terms: null }), { status: 200, headers: { 'Content-Type': 'application/json' } })
    const wrapper = mount(DocumentChain, { props: { kind: 'quote', id: quoteId }, global: { plugins: [router()] } })
    await wrapper.setProps({ id: '0193a1c2-7d4e-7f00-8a00-0000000000c9' })
    await flushPromises()
    answers.get('copy')?.(reply([]))
    await flushPromises()
    answers.get('old')?.(reply([item('VO-2026-0001')]))
    await flushPromises()
    expect(wrapper.text()).not.toContain('VO-2026-0001')
  })
})
