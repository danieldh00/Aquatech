import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { fakeApi, owner, stubFetch } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'
import { formatCents } from '@/utils/money'

import VerzendingenView from '../VerzendingenView.vue'
import VerzendingView from '../VerzendingView.vue'

const shipmentId = '0193a1c2-7d4e-7f00-8a00-0000000f0021'
const orderId = '0193a1c2-7d4e-7f00-8a00-0000000f0001'
const schedule = { ready_on: '2026-12-01', departure_on: '2026-12-01', arrival_on: '2027-01-05', arrival_actual: false, delivery_on: '2027-01-08', pickup_deadline_on: '2027-01-12', days_until_pickup_deadline: 2 }
const summary = {
  id: shipmentId, number: 'ZD2026-0001', status: 'onderweg', transport_type: 'container_40ft',
  container_number: 'MSKU1234567', bill_of_lading: '', shipping_line: '', vessel: '', vessel_imo: '', load_port: '', discharge_port: '',
  tracking_url: '', product_type: '', expected_weight_kg: null, production_start_on: null, production_days: null,
  ready_on_manual: null, departure_on_manual: null, transit_days: null, eta_on_manual: null, arrival_on_actual: null, ais_eta_on: null, ais_seen_at: null,
  handling_days: 3, free_time_days: 7, notes: '', schedule,
}
const freight = { total_cents: 0, expected_cents: 0, invoiced_cents: 0, orders: 0, received_layers: 0, booked_cents: 0 }
const carrierId = '0193a1c2-7d4e-7f00-8a00-0000000f0040'
const carriers = { data: [{ id: carrierId, name: 'Transport Westland', code: null, contact_name: null, email: null, phone: null, city: null, archived: false }], total: 1, page: 1, per_page: 200 }
const transportOrder = {
  id: '0193a1c2-7d4e-7f00-8a00-0000000f0050', number: 'TO2026-0001', status: 'concept', supplier_id: carrierId, supplier_name: 'Transport Westland',
  service: 'Container Rotterdam - magazijn', amount_cents: 45000, invoiced_cents: null, pickup_location: '', pickup_times: '', delivery_to: '',
  delivery_times: '', notes: '', mail_sent_at: null, mail_sent_to: '',
}
const detail = { ...summary, transport_orders: [], freight, orders: [{ id: orderId, number: 'IO2026-0001', status: 'besteld', supplier_id: '0193a1c2-7d4e-7f00-8a00-0000000f0030', supplier_name: 'Groothandel Noord', expected_on: null }] }

function makeRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/zendingen', name: 'shipments', component: VerzendingenView },
      { path: '/zendingen/:id', name: 'shipment', component: VerzendingView },
      { path: '/inkooporders/:id', name: 'purchase-order', component: { template: '<div />' } },
    ],
  })
}

describe('Zendingen', () => {
  let restoreDialog: () => void

  beforeEach(async () => {
    restoreDialog = stubDialogMethods()
    resetSessionForTests()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
  })

  afterEach(() => {
    restoreDialog()
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('lists open shipments with status, arrival and a pick-up warning', async () => {
    const calls = stubFetch({ 'GET /api/purchasing/shipments?status=open': [200, { shipments: [summary] }] })
    const router = makeRouter()
    await router.push('/zendingen')
    const wrapper = mount(VerzendingenView, { global: { plugins: [router] } })
    await flushPromises()
    expect(calls).toContain('GET /api/purchasing/shipments?status=open')
    const row = wrapper.find('tbody tr')
    expect(row.text()).toContain('ZD2026-0001')
    expect(row.text()).toContain('Onderweg')
    expect(row.text()).toContain('MSKU1234567')
    expect(row.text()).toContain('Nog 2 dagen tot de uiterste ophaaldatum')
    expect(row.find('a').attributes('href')).toBe(`/zendingen/${shipmentId}`)
  })

  it('shows an error when the list cannot load', async () => {
    stubFetch({ 'GET /api/purchasing/shipments?status=open': [500, { message: 'Serverfout' }] })
    const router = makeRouter()
    await router.push('/zendingen')
    const wrapper = mount(VerzendingenView, { global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.text()).toContain('De zendingen konden niet worden geladen')
  })

  it('shows one shipment with its calculated dates and saves changes with the linked orders', async () => {
    const calls = stubFetch({
      [`GET /api/purchasing/shipments/${shipmentId}`]: [200, detail],
      [`PUT /api/purchasing/shipments/${shipmentId}`]: [200, { ...detail, free_time_days: 10 }],
    })
    const router = makeRouter()
    await router.push(`/zendingen/${shipmentId}`)
    const wrapper = mount(VerzendingView, { global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Zending ZD2026-0001')
    expect(wrapper.text()).toContain('Levering magazijn: 8 jan')
    expect(wrapper.text()).toContain('Nog 2 dagen tot de uiterste ophaaldatum')
    expect(wrapper.text()).toContain('IO2026-0001')
    const save = wrapper.findAll('button').find((button) => button.text() === 'Opslaan')
    await save?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`PUT /api/purchasing/shipments/${shipmentId}`)
    expect(wrapper.text()).toContain('De zending is opgeslagen.')
  })

  it('refuses to save a non-numeric number of days instead of clearing the field', async () => {
    const calls = stubFetch({ [`GET /api/purchasing/shipments/${shipmentId}`]: [200, detail] })
    const router = makeRouter()
    await router.push(`/zendingen/${shipmentId}`)
    const wrapper = mount(VerzendingView, { global: { plugins: [router] } })
    await flushPromises()
    const field = wrapper.findAll('input').find((input) => input.element.value === '7')
    await field?.setValue('abc')
    await wrapper.findAll('button').find((button) => button.text() === 'Opslaan')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('alleen hele getallen')
    expect(calls.some((call) => call.startsWith('PUT'))).toBe(false)
  })

  it('starts a new shipment for an order and creates it with that order', async () => {
    const calls = stubFetch({
      [`GET /api/purchasing/orders/${orderId}`]: [200, {
        id: orderId, number: 'IO2026-0001', status: 'besteld', origin: 'handmatig',
        supplier: { id: '0193a1c2-7d4e-7f00-8a00-0000000f0030', name: 'Groothandel Noord' }, expected_on: null,
        supplier_reference: null, created_at: null, ordered_at: null, closed_at: null, line_count: 0, total_cents: null, open_quantity: '0',
        notes: null, document: null, lines: [],
      }],
      'POST /api/purchasing/shipments': [201, detail],
      [`GET /api/purchasing/shipments/${shipmentId}`]: [200, detail],
    })
    const router = makeRouter()
    await router.push(`/zendingen/nieuw?order=${orderId}`)
    const wrapper = mount(VerzendingView, { global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.text()).toContain('IO2026-0001')
    const save = wrapper.findAll('button').find((button) => button.text() === 'Opslaan')
    await save?.trigger('click')
    await flushPromises()
    expect(calls).toContain('POST /api/purchasing/shipments')
    expect(router.currentRoute.value.params.id).toBe(shipmentId)
  })

  it('makes a transport order and shows it with the total freight', async () => {
    const withOrder = { ...detail, transport_orders: [transportOrder], freight: { ...freight, total_cents: 45000, expected_cents: 45000, orders: 1 } }
    const calls = stubFetch({
      [`GET /api/purchasing/shipments/${shipmentId}`]: [200, detail],
      'GET /api/suppliers?page=1&per_page=200': [200, carriers],
      [`POST /api/purchasing/shipments/${shipmentId}/transport-orders`]: [201, withOrder],
    })
    const router = makeRouter()
    await router.push(`/zendingen/${shipmentId}`)
    const wrapper = mount(VerzendingView, { global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Nog geen transportopdrachten.')
    const select = wrapper.findAll('select').find((element) => element.find(`option[value="${carrierId}"]`).exists())
    await select?.setValue(carrierId)
    const amount = wrapper.findAll('label').filter((label) => label.text().startsWith('Prijs excl. btw')).pop()
    await wrapper.get(`[id="${amount?.attributes('for') ?? ''}"]`).setValue('450,00')
    await wrapper.findAll('button').find((button) => button.text() === 'Transportopdracht maken')?.trigger('click')
    await flushPromises()
    expect(calls.sent(`POST /api/purchasing/shipments/${shipmentId}/transport-orders`)).toMatchObject({ supplier_id: carrierId, amount_cents: 45000 })
    expect(wrapper.text()).toContain('TO2026-0001')
    expect(wrapper.text()).toContain(`Totaal vracht: ${formatCents(45000)}`)
  })
  it('shows the deviation, the route average and the documents, and edits the mail text before sending', async () => {
    const documentId = '0193a1c2-7d4e-7f00-8a00-0000000f0060'
    const rich = {
      ...detail,
      transport_orders: [transportOrder],
      deviation_days: 5,
      deviation_flagged: true,
      route_average: { count: 3, average_transit_days: 32, average_deviation_days: 1.5 },
      documents: [{ id: documentId, name: 'packing.pdf', size: 2048, with_transport_order: false }],
      legs: [],
    }
    const calls = stubFetch({
      [`GET /api/purchasing/shipments/${shipmentId}`]: [200, rich],
      'GET /api/suppliers?page=1&per_page=200': [200, carriers],
      [`PUT /api/purchasing/shipment-documents/${documentId}`]: [200, { ...rich, documents: [{ ...rich.documents[0], with_transport_order: true }] }],
      [`GET /api/purchasing/transport-orders/${transportOrder.id}/mail`]: [200, { to: 'planning@westland.test', subject: 'Transportopdracht TO2026-0001', text: 'Beste Kees', sent_at: null, sent_to: '' }],
      [`POST /api/purchasing/transport-orders/${transportOrder.id}/send`]: [200, rich],
    })
    const router = makeRouter()
    await router.push(`/zendingen/${shipmentId}`)
    const wrapper = mount(VerzendingView, { global: { plugins: [router] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Aankomst 5 dagen te laat')
    expect(wrapper.text()).toContain('gemiddeld 32 dagen onderweg')
    expect(wrapper.text()).toContain('packing.pdf')

    await wrapper.find('input[type="checkbox"]').setValue(true)
    await flushPromises()
    expect(calls.sent(`PUT /api/purchasing/shipment-documents/${documentId}`)).toEqual({ with_transport_order: true })

    await wrapper.findAll('button').find((button) => button.text() === 'Mailtekst aanpassen')?.trigger('click')
    await flushPromises()
    const text = wrapper.findAll('textarea').find((element) => (element.element as HTMLTextAreaElement).value === 'Beste Kees')
    expect(text).toBeDefined()
    await text?.setValue('Beste Kees, graag vrijdag laden.')
    await wrapper.findAll('button').find((button) => button.text() === 'Versturen')?.trigger('click')
    await flushPromises()
    expect(calls.sent(`POST /api/purchasing/transport-orders/${transportOrder.id}/send`)).toEqual({ to: 'planning@westland.test', subject: 'Transportopdracht TO2026-0001', text: 'Beste Kees, graag vrijdag laden.', resend: false })
  })

  it('reads a weight of "24.000" as twenty-four thousand kilos', async () => {
    stubFetch({
      [`GET /api/purchasing/shipments/${shipmentId}`]: [200, { ...detail, expected_weight_kg: 18000 }],
      [`PUT /api/purchasing/shipments/${shipmentId}`]: [200, detail],
    })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const router = makeRouter()
    await router.push(`/zendingen/${shipmentId}`)
    const wrapper = mount(VerzendingView, { attachTo: document.body, global: { plugins: [router] } })
    await flushPromises()
    await wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value === '18000')?.setValue('24.000')
    await wrapper.findAll('button').find((button) => button.text() === 'Opslaan')?.trigger('click')
    await flushPromises()
    const put = fetchSpy.mock.calls.find(([, init]) => init?.method === 'PUT')
    expect(JSON.parse(put?.[1]?.body as string)).toMatchObject({ expected_weight_kg: 24000 })
  })

  /** Opens the shipment with one booked and one invoiced transport order, and keeps the request bodies. */
  async function open(shown: Record<string, unknown>, routes: Record<string, [number, unknown]> = {}) {
    routes[`GET /api/purchasing/shipments/${shipmentId}`] ??= [200, shown]
    routes['GET /api/suppliers?page=1&per_page=200'] ??= [200, carriers]
    const calls = stubFetch(routes)
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const router = makeRouter()
    await router.push(`/zendingen/${shipmentId}`)
    const wrapper = mount(VerzendingView, { attachTo: document.body, global: { plugins: [router] } })
    await flushPromises()
    const press = async (label: string): Promise<void> => {
      await wrapper.findAll('button').find((button) => button.text() === label)?.trigger('click')
      await flushPromises()
    }
    const lastBody = (): unknown => JSON.parse(fetchSpy.mock.calls.filter(([, init]) => init?.method !== undefined && init.method !== 'GET').pop()?.[1]?.body as string)
    /** The last field with this label: the legs come after the form of the shipment. */
    const field = (label: string) => {
      const found = wrapper.findAll('label').filter((candidate) => candidate.text().startsWith(label)).pop()
      return wrapper.get<HTMLInputElement>(`[id="${found?.attributes('for') ?? ''}"]`)
    }
    return { wrapper, router, calls, press, lastBody, field }
  }

  it('saves the shown invoice amount again and hides cancelling for an order booked at GO! (TAK-0388)', async () => {
    const invoiced = { ...detail, transport_orders: [{ ...transportOrder, status: 'gefactureerd', invoiced_cents: 260000, carrier_booked: true, carrier_cancellable: true }] }
    const { wrapper, press, lastBody } = await open(invoiced, { [`PUT /api/purchasing/transport-orders/${transportOrder.id}`]: [200, invoiced] })
    await press('Factuurbedrag opslaan')
    expect(lastBody()).toEqual({ invoiced_cents: 260000 })
    expect(wrapper.text()).toContain('annuleren kan onder Zendingseenheden')
    expect(wrapper.findAll('button').some((button) => button.text() === 'Annuleren')).toBe(false)
  })

  it('closes an order GO! no longer cancels after a phone call (TAK-0388)', async () => {
    const late = { ...detail, transport_orders: [{ ...transportOrder, carrier_booked: true, carrier_cancellable: false }] }
    const { press, lastBody, calls } = await open(late, { [`PUT /api/purchasing/transport-orders/${transportOrder.id}`]: [200, late] })
    const restore = stubDialogMethods()
    const answer = async (name: string) => {
      const buttons = [...document.querySelectorAll<HTMLButtonElement>('dialog[open] button')]
      buttons.find((entry) => entry.textContent.trim() === name)?.click()
      await flushPromises()
    }
    const before = calls.length
    await press('GO! gebeld, geannuleerd')
    await answer('Annuleren')
    expect(calls).toHaveLength(before)
    await press('GO! gebeld, geannuleerd')
    await answer('Ja, geannuleerd')
    restore()
    expect(lastBody()).toEqual({ status: 'geannuleerd', carrier_called: true })
  })

  it('names the shipments whose freight was spread along (TAK-0388)', async () => {
    const ready = { ...detail, freight: { ...freight, total_cents: 80000, received_layers: 1 } }
    const { wrapper, press } = await open(ready, { [`POST /api/purchasing/shipments/${shipmentId}/apply-freight`]: [200, { ...ready, applied: { layers: 1, amount_cents: 180000, with_shipments: ['ZD2026-0002'] } }] })
    await press('Vracht verdelen over ontvangen goederen')
    expect(wrapper.text()).toContain('samen met de vracht van ZD2026-0002')
  })

  it('keeps the average transit time and typed legs through other actions on the page (TAK-0388)', async () => {
    const average = { ...detail, legs: [], documents: [], route_average: { count: 3, average_transit_days: 32, average_deviation_days: 1.5 } }
    const { wrapper, router, press, lastBody, field } = await open(average, { [`PUT /api/purchasing/shipments/${shipmentId}`]: [200, { ...average, transit_days: 32 }] })
    await press('Etappe toevoegen')
    await field('Laadhaven').setValue('Shanghai')
    await press('Gemiddelde als transittijd overnemen')
    expect(field('Transporttijd').element.value).toBe('32')
    await press('Opslaan')
    expect(lastBody()).toMatchObject({ transit_days: 32 })
    expect(wrapper.findAll('input').some((input) => input.element.value === 'Shanghai')).toBe(true)

    void router.push('/zendingen')
    await flushPromises()
    expect(router.currentRoute.value.params.id).toBe(shipmentId)
    expect(document.body.textContent).toContain('niet-opgeslagen wijzigingen in: Etappes.')
  })

  it('shows the cancelled status right after "Annuleren bij GO!" (Melding: TAK-0438)', async () => {
    const sent = { ...transportOrder, status: 'verstuurd', carrier_booked: true, carrier_cancellable: true }
    const units = `/api/purchasing/transport-orders/${sent.id}/units`
    const go = `/api/purchasing/transport-orders/${sent.id}/go`
    const state = {
      go: true, ready: true, test: true, reference: '123456789012', registered_at: null, service: 'overnight', services: [], pickup_on: null, pickup_from: '13:00', pickup_to: '17:00',
      status: 'aangemeld', status_text: 'Aangemeld bij GO!', status_at: null, has_label: true, cancellable: true, tracking_url: null, defaults: null,
    }
    const shipmentRoute = `GET /api/purchasing/shipments/${shipmentId}`
    const routes: Record<string, [number, unknown]> = {
      [shipmentRoute]: [200, { ...detail, transport_orders: [sent] }],
      [`GET ${units}`]: [200, { transport_order_id: sent.id, units: [], limits: { max_girth_mm: null, max_length_mm: null, max_weight_grams: null, max_pallet_weight_grams: null }, warnings: [] }],
      [`GET ${go}`]: [200, state],
      [`POST ${go}/cancel`]: [200, { ...state, status: 'geannuleerd', status_text: 'Geannuleerd bij GO!', cancellable: false }],
    }
    const { wrapper, press } = await open({ ...detail, transport_orders: [sent] }, routes)
    await press('Zendingseenheden')
    await vi.waitFor(() => {
      expect(wrapper.text()).toContain('Annuleren bij GO!')
    }, 5000)
    const pill = () => wrapper.get('.transport-list .facts strong + *').text()
    expect(pill()).toBe('Verstuurd')

    routes[shipmentRoute] = [200, { ...detail, transport_orders: [{ ...sent, status: 'geannuleerd', carrier_booked: false, carrier_cancellable: false }] }]
    await press('Annuleren bij GO!')
    expect(pill()).toBe('Geannuleerd')
  })
})
