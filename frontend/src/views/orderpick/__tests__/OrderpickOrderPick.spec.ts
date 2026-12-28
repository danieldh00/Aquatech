import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { owner, signIn } from '@/__tests__/fake-api'

import OrderpickOrderView from '../OrderpickOrderView.vue'

/** Picking one order on the screen (Melding: TAK-0530): progress, a colleague, the unpaid invoice, camera and labels. */

const orderId = '11111111-1111-4111-8111-111111111111'
const lineA = '22222222-2222-4222-8222-222222222222'
const lineB = '22222222-2222-4222-8222-222222222223'
const shipmentId = '33333333-3333-4333-8333-333333333333'

const line = (id: string, code: string, ready = 2) => ({ id, code, name: `Artikel ${code}`, unit: 'st', location: 'A-01', ordered: 2, shipped: 0, remaining: 2, ready, packaging: null, scan_codes: [] })
const noPicking = { status: 'none', started_at: null, started_by: null, started_by_name: null, picked_at: null }
const colleague = { status: 'in_picking', started_at: '2026-12-28T09:00:00Z', started_by: '99999999-9999-4999-8999-999999999999', started_by_name: 'Piet', picked_at: null }
const shipment = { id: shipmentId, number: 1, shipped_at: null, shipped_by_name: '', carrier: 'dpd', tracking_code: null, has_label: false, lines: [{ line_id: lineA, qty: 2 }, { line_id: lineB, qty: 2 }] }
const noLabel = { available: true, registered: false, reference: '', has_label: false, shipment: null as number | null }

interface Call { url: string; body: Record<string, unknown> }
let calls: Call[]
let order: Record<string, unknown>
/** Answers for a POST whose address ends with the key, one after the other; the last one stays. */
let answers: Record<string, [number, unknown][]>
let wrapper: VueWrapper
let restoreDialog: () => void

const json = (status: number, body: unknown) => new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } })

async function open(): Promise<void> {
  const page = { template: '<div />' }
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/orderpick', name: 'orderpick', component: page }, { path: '/orderpick/:id', component: page }] })
  await router.push(`/orderpick/${orderId}`)
  wrapper = mount(OrderpickOrderView, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
}

async function click(text: string): Promise<void> {
  const found = [...document.querySelectorAll('button')].find((button) => button.textContent.trim() === text)
  if (found === undefined) throw new Error(`button "${text}" not found`)
  found.click()
  await flushPromises()
}

async function pickBoth(): Promise<void> {
  await click('OK')
  await click('OK')
}

const sentTo = (end: string): Record<string, unknown>[] => calls.filter((call) => call.url.endsWith(end)).map((call) => call.body)

beforeEach(async () => {
  await signIn()
  document.cookie = 'XSRF-TOKEN=test'
  restoreDialog = stubDialogMethods()
  calls = []
  answers = { '/pick': [[200, { shipment, complete: true, number: 'W-1' }]] }
  order = {
    id: orderId, number: 'W-1', created_at: '2026-12-23T10:00:00Z', shipping_method: 'dpd', pickup: false, pickable: true, allow_partial: true, shipment_count: 0,
    lines: [line(lineA, 'A'), line(lineB, 'B')], shipments: [], label: { needed: false, available: false }, picking: noPicking, supplement_unpaid: false,
  }
  vi.stubGlobal('fetch', vi.fn((url: string, init?: RequestInit) => {
    if (init?.method !== 'POST') return Promise.resolve(json(200, { order }))
    calls.push({ url, body: typeof init.body === 'string' ? JSON.parse(init.body) as Record<string, unknown> : {} })
    const key = Object.keys(answers).find((end) => url.endsWith(end)) ?? ''
    const list = answers[key] ?? [[404, {}]]
    const [status, body] = (list.length > 1 ? list.shift() : list[0]) ?? [404, {}]
    return Promise.resolve(json(status, body))
  }))
})

afterEach(() => {
  wrapper.unmount()
  restoreDialog()
  vi.unstubAllGlobals()
  localStorage.clear()
  document.body.innerHTML = ''
})

describe('progress of a pick', () => {
  it('is still there after the page was loaded again, and gone once the order is picked', async () => {
    await open()
    await wrapper.get('.op-stepper-input').setValue('1')
    await click('OK')
    wrapper.unmount()

    await open()
    expect(wrapper.findAll('.op-row').map((row) => row.get('.op-row-qty').text())).toEqual(['1 st', '2 st'])
    expect(wrapper.findAll('.op-row--ok')).toHaveLength(1)
    await click('OK')
    await click('Order gepickt')
    expect(sentTo('/pick')[0]).toMatchObject({ lines: [{ line_id: lineA, qty: 1 }, { line_id: lineB, qty: 2 }] })
    expect(localStorage.getItem(`aquatech_orderpick_progress:${owner.id}`)).toBeNull()
  })

  it('does not come back after another shipment, a day, or when fewer pieces are left', async () => {
    await open()
    await pickBoth()
    wrapper.unmount()

    order = { ...order, lines: [line(lineA, 'A', 1), line(lineB, 'B')] }
    await open()
    expect(wrapper.findAll('.op-row--ok')).toHaveLength(1)
    await click('OK')
    wrapper.unmount()

    order = { ...order, shipment_count: 1 }
    await open()
    expect(wrapper.findAll('.op-row--ok')).toHaveLength(0)
    await pickBoth()
    wrapper.unmount()

    const later = Date.now() + 25 * 60 * 60 * 1000
    const clock = vi.spyOn(Date, 'now').mockReturnValue(later)
    await open()
    expect(wrapper.findAll('.op-row--ok')).toHaveLength(0)
    clock.mockRestore()
  })
})

describe('a colleague who is picking', () => {
  it('is named, and the order is only finished after confirming to take it over', async () => {
    order = { ...order, picking: colleague }
    await open()
    expect(wrapper.text()).toContain('In picking door Piet')
    await pickBoth()
    await click('Order gepickt')
    expect(document.body.textContent).toContain('Piet is deze bestelling aan het picken')
    await click('Annuleren')
    expect(sentTo('/pick')).toHaveLength(0)
    await click('Order gepickt')
    await click('Overnemen en afmelden')
    expect(sentTo('/pick')).toEqual([expect.objectContaining({ take_over: true })])
  })

  it('who starts meanwhile is shown after the refusal, with the picked lines still there', async () => {
    answers['/pick'] = [[409, { message: 'Een collega is deze bestelling aan het picken.', code: 'picking_taken', picker: 'Piet' }]]
    await open()
    await pickBoth()
    order = { ...order, picking: colleague }
    await click('Order gepickt')
    expect(sentTo('/pick')[0]).not.toHaveProperty('take_over')
    expect(wrapper.text()).toContain('Een collega is deze bestelling aan het picken.')
    expect(wrapper.text()).toContain('In picking door Piet')
    expect(wrapper.findAll('.op-row--ok')).toHaveLength(2)
  })
})

it('says that a quantity is no whole number, also to a screen reader', async () => {
  await open()
  const field = wrapper.get('.op-stepper-input')
  expect(field.attributes('aria-describedby')).toBeUndefined()
  await field.setValue('1,5')
  expect(field.attributes('aria-invalid')).toBe('true')
  expect(wrapper.get(`#${field.attributes('aria-describedby') ?? ''}`).text()).toBe('Vul een heel aantal in.')
  await field.setValue('1')
  expect(wrapper.text()).not.toContain('Vul een heel aantal in.')
})

it('does not ship an order with an unpaid additional invoice', async () => {
  order = { ...order, supplement_unpaid: true }
  await open()
  expect(wrapper.text()).toContain('Er staat nog een bijfactuur open bij deze bestelling.')
  await pickBoth()
  expect(wrapper.findAll('button').find((button) => button.text() === 'Order gepickt')?.attributes('disabled')).toBeDefined()
})

it('offers the camera without a detector in the browser, and focuses the scan field only with a mouse or scanner', async () => {
  Object.defineProperty(navigator, 'mediaDevices', { configurable: true, value: { getUserMedia: vi.fn() } })
  await open()
  expect(wrapper.text()).toContain('Camera gebruiken')
  await click('OK')
  expect(document.activeElement?.getAttribute('aria-label')).not.toBe('Streepjescode')
  vi.stubGlobal('matchMedia', () => ({ matches: true }))
  await click('OK')
  expect(document.activeElement?.getAttribute('aria-label')).toBe('Streepjescode')
  Reflect.deleteProperty(navigator, 'mediaDevices')
})

describe('the GO! label', () => {
  it('can still be made after "Order gepickt", for the shipment that left', async () => {
    answers['/go/prepare'] = [[200, { go: { ...noLabel, shipment: 1, units: [], missing: ['Artikel A'], warnings: [] } }]]
    order = { ...order, go: noLabel }
    await open()
    await pickBoth()
    expect(wrapper.text()).toContain('Er is nog geen GO!-label.')
    order = { ...order, pickable: false, shipment_count: 1, go: { ...noLabel, shipment: 1 } }
    await click('Order gepickt')
    expect(wrapper.text()).toContain('Verzendlabel GO! voor zending 1 (al gepickt)')
    await click('Label maken')
    expect(sentTo('/go/prepare')[0]).toEqual({ lines: shipment.lines })
  })

  it('does not send the waybill of the first shipment with the second', async () => {
    order = { ...order, shipment_count: 1, shipments: [shipment], go: { ...noLabel, registered: true, reference: '111', shipment: 1 } }
    await open()
    await pickBoth()
    await click('Order gepickt')
    expect(sentTo('/pick')[0]).not.toHaveProperty('tracking_code')
  })

  it('asks for a parcel that is too large and for an earlier attempt, and sends both answers', async () => {
    const unit = { kind: 'colli', quantity: 1, length_mm: 2000, width_mm: 100, height_mm: 100, weight_grams: 1000, contents: 'Buis', parts: [] }
    answers['/go/prepare'] = [[200, { go: { ...noLabel, units: [unit], missing: [], warnings: [] } }]]
    answers['/go'] = [
      [409, { message: 'Te groot. Bevestig om toch aan te melden.', code: 'go_oversize' }],
      [409, { message: 'Een eerdere aanmelding bij GO! is niet bevestigd.', code: 'go_pending' }],
      [200, { go: { ...noLabel, registered: true, reference: '222' } }],
    ]
    order = { ...order, go: noLabel, picking: { ...noPicking, status: 'picked' } }
    await open()
    await pickBoth()
    await click('Label maken')
    await click('Toch aanmelden (te groot)')
    await click('Opnieuw aanmelden (eerst bij GO! controleren)')
    expect(sentTo('/go').map((body) => [body.confirm_oversize, body.confirm_pending])).toEqual([[false, false], [true, false], [true, true]])
    expect(wrapper.text()).toContain('vrachtbrief 222')
  })
})

it('asks DPD for a second label only after the picker has checked for the first', async () => {
  answers['/label'] = [[409, { message: 'DPD gaf geen antwoord. Zoek in het DPD-portaal naar referentie W-1.', code: 'label_pending', reference: 'W-1' }]]
  order = { ...order, pickable: false, shipments: [shipment], label: { needed: true, available: true } }
  await open()
  await click('DPD-label')
  expect(wrapper.text()).toContain('Zoek in het DPD-portaal naar referentie W-1.')
  await click('Staat niet bij DPD: maak nieuw label')
  expect(sentTo('/label')).toEqual([{}, { confirm_pending: true }])
})
