import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { signIn, stubFetch } from '@/__tests__/fake-api'
import { orderDetail, orderId } from '@/__tests__/purchasing-fixtures'
import { orderSchema } from '@/api/purchasing'

import SupplierOrderPanel from '../SupplierOrderPanel.vue'
import SupplierOrdersBlock from '../SupplierOrdersBlock.vue'

/** Melding: TAK-0022. The panel on a purchase order and the block on a webshop order. */

const webOrderId = '0193a1c2-7d4e-7f00-8a00-0000000f0101'
const address = { name: 'Klant', street: 'Dorpsstraat 1', postcode: '1234 AB', city: 'Nunspeet', country: 'NL' }
const customerConcept = orderSchema.parse(orderDetail({
  status: 'concept', origin: 'klantorder', web_order_id: webOrderId,
  delivery: { kind: 'klant', address, lines: ['Klant', 'Dorpsstraat 1', '1234 AB Nunspeet'] },
  tracking_code: '', tracking_mailed_at: null, mail_sent_at: null, mail_sent_to: '',
}))

function router() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: { template: '<div />' } },
      { path: '/inkooporders/:id', name: 'purchase-order', component: { template: '<div />' } },
    ],
  })
}

beforeEach(() => signIn())

describe('SupplierOrderPanel', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('approves and mails a concept for a customer order', async () => {
    HTMLDialogElement.prototype.showModal = vi.fn()
    HTMLDialogElement.prototype.close = vi.fn()
    const calls = stubFetch({
      [`GET /api/purchasing/orders/${orderId}/mail`]: [200, { to: 'inkoop@leverancier.nl', subject: 'Inkooporder IO2026-0001', text: 'Beste,', sent_at: null, sent_to: '' }],
      [`POST /api/purchasing/orders/${orderId}/send`]: [200, { ...customerConcept, status: 'besteld', mail_sent_at: '2026-12-13T10:00:00Z', mail_sent_to: 'inkoop@leverancier.nl' }],
    })
    const wrapper = mount(SupplierOrderPanel, { props: { order: customerConcept }, attachTo: document.body })
    await flushPromises()

    const open = wrapper.findAll('button').find((button) => button.text() === 'Goedkeuren en versturen')
    expect(open).toBeDefined()
    await open?.trigger('click')
    await flushPromises()

    const send = [...document.body.querySelectorAll('button')].find((button) => button.textContent.trim() === 'Bestellen en versturen')
    expect(send).toBeDefined()
    send?.click()
    await flushPromises()

    expect(calls).toContain(`POST /api/purchasing/orders/${orderId}/send`)
    expect(wrapper.emitted('changed')).toHaveLength(1)
  })

  it('offers only mailing and the PDF for an ordinary order', async () => {
    stubFetch({})
    const wrapper = mount(SupplierOrderPanel, { props: { order: orderSchema.parse(orderDetail()) }, attachTo: document.body })
    await flushPromises()

    expect(wrapper.text()).toContain('Mailen naar leverancier')
    expect(wrapper.text()).toContain('PDF downloaden')
    expect(wrapper.text()).toContain('Excel voor de leverancier')
    expect(wrapper.text()).not.toContain('Goedkeuren en versturen')
  })
})

describe('SupplierOrdersBlock', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('lists the supplier orders and prepares them again', async () => {
    const listed = { ...customerConcept, web_order_number: 'W2026-0001' }
    const calls = stubFetch({
      [`GET /api/purchasing/customer-orders?web_order_id=${webOrderId}`]: [200, { items: [listed] }],
      'POST /api/purchasing/customer-orders/generate': [200, { created: [], existing: [orderId], skipped: [] }],
    })
    const wrapper = mount(SupplierOrdersBlock, { props: { webOrderId }, attachTo: document.body, global: { plugins: [router()] } })
    await flushPromises()

    expect(wrapper.text()).toContain('IO2026-0001')
    expect(wrapper.text()).toContain('Groothandel Noord')
    expect(wrapper.get('a').attributes('href')).toBe(`/inkooporders/${orderId}`)

    const prepare = wrapper.findAll('button').find((button) => button.text() === 'Leveranciersbestelling klaarzetten')
    await prepare?.trigger('click')
    await flushPromises()

    expect(calls).toContain('POST /api/purchasing/customer-orders/generate')
    expect(wrapper.text()).toContain('1 bestond al.')
  })
})

describe('SupplierOrderPanel: address, tracking and mailing again', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  const ordered = orderSchema.parse(orderDetail({
    status: 'besteld', origin: 'klantorder', web_order_id: webOrderId,
    delivery: { kind: 'klant', address, lines: ['Klant', 'Dorpsstraat 1', '1234 AB Nunspeet'] },
    tracking_code: '', tracking_mailed_at: null, mail_sent_at: '2026-12-13T10:00:00Z', mail_sent_to: 'inkoop@leverancier.nl',
  }))

  it('saves the delivery address of a concept and shows a refusal', async () => {
    const calls = stubFetch({
      [`PUT /api/purchasing/orders/${orderId}/delivery`]: [200, { ...customerConcept, delivery: { kind: 'magazijn', address: null, lines: ['Eigen magazijn'] } }],
    })
    const wrapper = mount(SupplierOrderPanel, { props: { order: customerConcept }, attachTo: document.body })
    await flushPromises()

    await wrapper.get('input[type="text"], input:not([type])').setValue('Andere naam')
    const save = wrapper.findAll('button').find((button) => button.text() === 'Afleveradres opslaan')
    expect(save).toBeDefined()
    await save?.trigger('click')
    await flushPromises()

    expect(calls).toContain(`PUT /api/purchasing/orders/${orderId}/delivery`)
    expect(wrapper.text()).toContain('Het afleveradres is opgeslagen.')
    expect(wrapper.emitted('changed')).toHaveLength(1)

    vi.unstubAllGlobals()
    stubFetch({ [`PUT /api/purchasing/orders/${orderId}/delivery`]: [409, { message: 'Alleen een concept heeft een ander afleveradres.', code: 'not_concept' }] })
    await save?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Alleen een concept heeft een ander afleveradres.')
  })

  it('saves the tracking code and says when the customer got it', async () => {
    const calls = stubFetch({
      [`POST /api/purchasing/orders/${orderId}/tracking`]: [200, { ...ordered, tracking_code: '05212345678', tracking_mailed_at: '2026-12-13T11:00:00Z', tracking_mailed: true }],
    })
    const wrapper = mount(SupplierOrderPanel, { props: { order: ordered }, attachTo: document.body })
    await flushPromises()

    expect(wrapper.text()).not.toContain('Afleveradres opslaan')
    // The supplier got the order already; the customer has no tracking code yet.
    expect(wrapper.text()).toContain('Gemaild op')
    expect(wrapper.text()).not.toContain('Klant gemaild op')
    const inputs = wrapper.findAll('input')
    const field = inputs[inputs.length - 1]
    await field?.setValue(' 05212345678 ')
    await wrapper.findAll('button').find((button) => button.text() === 'Volgcode opslaan')?.trigger('click')
    await flushPromises()

    expect(calls).toContain(`POST /api/purchasing/orders/${orderId}/tracking`)
    expect(wrapper.text()).toContain('De volgcode is opgeslagen en naar de klant gemaild.')
  })

  it('mails an ordered order again after a check', async () => {
    HTMLDialogElement.prototype.showModal = vi.fn()
    HTMLDialogElement.prototype.close = vi.fn()
    const calls = stubFetch({
      [`GET /api/purchasing/orders/${orderId}/mail`]: [200, { to: 'inkoop@leverancier.nl', subject: 'Inkooporder', text: 'Beste,', sent_at: '2026-12-13T10:00:00Z', sent_to: 'inkoop@leverancier.nl' }],
      [`POST /api/purchasing/orders/${orderId}/send`]: [200, ordered],
    })
    const wrapper = mount(SupplierOrderPanel, { props: { order: ordered }, attachTo: document.body })
    await flushPromises()

    await wrapper.findAll('button').find((button) => button.text() === 'Mailen naar leverancier')?.trigger('click')
    await flushPromises()
    expect(document.body.textContent).toContain('opnieuw versturen')

    const resend = document.body.querySelector<HTMLInputElement>('input[type="checkbox"]')
    resend?.click()
    await flushPromises()
    const send = [...document.body.querySelectorAll('button')].find((button) => button.textContent.trim() === 'Versturen')
    send?.click()
    await flushPromises()

    expect(calls).toContain(`POST /api/purchasing/orders/${orderId}/send`)
    expect(wrapper.text()).toContain('De order is naar de leverancier gemaild.')
  })
})
