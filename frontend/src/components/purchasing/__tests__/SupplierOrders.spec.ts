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
  parcels: [], supplier_link: null, mail_sent_at: null, mail_sent_to: '',
}))

function router() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: { template: '<div />' } },
      { path: '/inkooporders/:id', name: 'purchase-order', component: { template: '<div />' } },
      { path: '/bestellingen/:id', name: 'order', component: { template: '<div />' } },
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
    // Track & trace is there for every order (TAK-0659).
    expect(wrapper.text()).toContain('+ Pakket toevoegen')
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
    parcels: [], supplier_link: null, mail_sent_at: '2026-12-13T10:00:00Z', mail_sent_to: 'inkoop@leverancier.nl',
  }))

  it('saves the delivery address of a concept and shows a refusal', async () => {
    const calls = stubFetch({
      [`PUT /api/purchasing/orders/${orderId}/delivery`]: [200, { ...customerConcept, delivery: { kind: 'magazijn', address: null, lines: ['Eigen locatie'] } }],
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

  it('fills in and saves the address of the customer as soon as that is chosen, and saves a change before the PDF', async () => {
    const own = { ...customerConcept, delivery: { kind: 'magazijn' as const, location_id: null, address: null, lines: [] }, customer_delivery: { number: 'W2026-0001', address, missing: [] } }
    const put = `PUT /api/purchasing/orders/${orderId}/delivery`
    const saved = { ...own, delivery: { kind: 'klant' as const, location_id: null, address, lines: [] } }
    const routes: Record<string, [number, unknown]> = { [put]: [200, saved] }
    const calls = stubFetch(routes)
    const wrapper = mount(SupplierOrderPanel, { props: { order: orderSchema.parse(own) }, attachTo: document.body })
    await flushPromises()
    await wrapper.get('select').setValue('klant')
    await flushPromises()
    expect(calls.sent(put)).toEqual({ kind: 'klant', location_id: null, address })
    expect(wrapper.text()).toContain('Het afleveradres is opgeslagen.')
    await wrapper.setProps({ order: orderSchema.parse(saved) })
    routes[put] = [422, { message: 'Ongeldig', errors: { 'delivery.postcode': ['Vul dit in: postcode.'] } }]
    const values = (): string[] => wrapper.findAll('input').slice(0, 5).map((input) => input.element.value)
    expect(values()).toEqual(['Klant', 'Dorpsstraat 1', '1234 AB', 'Nunspeet', 'NL'])
    expect(wrapper.text()).not.toContain('wijkt af')
    await wrapper.findAll('input')[2]?.setValue('')
    expect(wrapper.text()).toContain('Dit adres wijkt af van klantorder W2026-0001.')
    await wrapper.findAll('button').find((button) => button.text() === 'PDF downloaden')?.trigger('click')
    await flushPromises()
    expect(calls.filter((call) => call === put)).toHaveLength(2)
    expect(calls).not.toContain(`GET /api/purchasing/orders/${orderId}/pdf`)
    expect(wrapper.text()).toContain('Vul dit in: postcode.')
    await wrapper.findAll('button').find((button) => button.text() === 'Adres uit de klantorder overnemen')?.trigger('click')
    expect(values()[2]).toBe('1234 AB')
  })

  it('tells what is missing on the customer order', async () => {
    stubFetch({})
    const order = orderSchema.parse({ ...customerConcept, customer_delivery: { number: 'W2026-0001', address: { ...address, postcode: '', city: '' }, missing: ['postcode', 'city'] } })
    const wrapper = mount(SupplierOrderPanel, { props: { order }, attachTo: document.body, global: { plugins: [router()] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Op klantorder W2026-0001 is dit niet ingevuld: postcode, plaats.')
    expect(wrapper.get('.ui-alert a').attributes('href')).toBe(`/bestellingen/${webOrderId}`)
  })

  const location = { id: '0193a1c2-7d4e-7f00-8a00-0000000f0201', name: 'Werkplaats', street: 'Loods 1', postcode: '8071 AB', city: 'Nunspeet', country: 'NL', contact_name: '', contact_phone: '', extra_work_days: 1, is_default: true }

  it('sends a stock order to one of our own locations', async () => {
    const stock = orderSchema.parse(orderDetail({ status: 'concept', web_order_id: null, delivery: { kind: 'anders', location_id: null, address, lines: ['Klant'] } }))
    const calls = stubFetch({
      'GET /api/purchasing/delivery-locations': [200, { locations: [location] }],
      [`PUT /api/purchasing/orders/${orderId}/delivery`]: [200, { ...stock, delivery: { kind: 'magazijn', location_id: location.id, address, lines: ['Loods 1'] } }],
    })
    const wrapper = mount(SupplierOrderPanel, { props: { order: stock }, attachTo: document.body })
    await flushPromises()
    expect(wrapper.get('select').text()).toContain('Werkplaats (Loods 1, Nunspeet)')
    expect(wrapper.get('select').text()).not.toContain('Adres van de klant')
    await wrapper.get('select').setValue(location.id)
    expect(wrapper.text()).toContain('1 werkdag na aankomst')
    await wrapper.findAll('button').find((button) => button.text() === 'Afleveradres opslaan')?.trigger('click')
    await flushPromises()
    expect(calls.sent(`PUT /api/purchasing/orders/${orderId}/delivery`)).toEqual({ kind: 'magazijn', location_id: location.id, address: null })
  })

  const parcel = { id: '0193a1c2-7d4e-7f00-8a00-0000000f0301', source: 'leverancier', url: 'https://www.dhl.com/?tracking-id=JD0146', number: 'JD0146', carrier: 'dhl', carrier_name: 'DHL', followed: true, status: 'onderweg', detail: '', status_at: null, expected_on: '2027-01-07', manual_status: null, manual_expected_on: null, checked_at: null, error: '', created_at: null }

  it('adds a parcel by its link and asks for the number only when the link has none', async () => {
    HTMLDialogElement.prototype.showModal = vi.fn()
    HTMLDialogElement.prototype.close = vi.fn()
    const url = `POST /api/purchasing/orders/${orderId}/parcels`
    const routes: Record<string, [number, unknown]> = { [url]: [422, { message: 'Ongeldig', errors: { number: ['In deze link staat geen volgnummer.'] } }] }
    const calls = stubFetch(routes)
    const wrapper = mount(SupplierOrderPanel, { props: { order: ordered }, attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).not.toContain('Afleveradres opslaan')
    const button = (text: string) => wrapper.findAll('button').find((item) => item.text() === text)
    await button('+ Pakket toevoegen')?.trigger('click')
    expect(wrapper.text()).not.toContain('Volgnummer')
    await wrapper.get('input[type="url"]').setValue(' https://www.dhl.com/volgen ')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls.sent(url)).toEqual({ link: 'https://www.dhl.com/volgen', number: '', carrier: '', status: null, expected_on: null })
    expect(wrapper.text()).toContain('In deze link staat geen volgnummer.')
    expect(wrapper.text()).toContain('Volgnummer')

    routes[url] = [201, { ...ordered, parcels: [parcel] }]
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('De klant krijgt geen mail')
    expect(wrapper.emitted('changed')).toHaveLength(1)
  })

  it('shows the parcels, their problems and the link of the supplier', async () => {
    stubFetch({})
    const order = orderSchema.parse({ ...ordered, parcels: [parcel, { ...parcel, id: '0193a1c2-7d4e-7f00-8a00-0000000f0302', url: '', status: '', followed: false, error: 'vervoerder' }], supplier_link: { url: 'https://hub.test/app/track#t=abc', expires_at: '2027-04-01T00:00:00Z' } })
    const wrapper = mount(SupplierOrderPanel, { props: { order }, attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('Onderweg')
    expect(wrapper.text()).toContain('ingevuld door de leverancier')
    expect(wrapper.text()).toContain('We herkennen de vervoerder niet')
    expect(wrapper.text()).toContain('https://hub.test/app/track#t=abc')
    expect(wrapper.get('.parcel a').attributes('rel')).toContain('noopener')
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
