import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import TransportUnitsPanel from '../TransportUnitsPanel.vue'

const id = '0193a1c2-7d4e-7f00-8a00-0000000a0009'
const route = `/api/purchasing/transport-orders/${id}/units`
const roll = { kind: 'colli', quantity: 1, length_mm: 500, width_mm: 500, height_mm: 200, weight_grams: 8000, contents: 'Slang', parts: [] }
const limits = { max_girth_mm: 3000, max_length_mm: null, max_weight_grams: null, max_pallet_weight_grams: null }
const units = (list: unknown[], warnings: unknown[] = []) => ({ transport_order_id: id, units: list, limits, warnings })

/** Records the JSON bodies of PUT requests. */
function recordBodies(): unknown[] {
  const bodies: unknown[] = []
  const realFetch = globalThis.fetch
  vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
    if (init?.method === 'PUT' && typeof init.body === 'string') bodies.push(JSON.parse(init.body))
    return realFetch(input, init)
  })
  return bodies
}

/** Clicks the button with this exact text. */
async function click(wrapper: ReturnType<typeof mount>, text: string): Promise<void> {
  await wrapper.findAll('button').find((button) => button.text() === text)?.trigger('click')
  await flushPromises()
}

describe('TransportUnitsPanel', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('merges two colli into the smallest stacking with the weight added up, and can take it apart again', async () => {
    const stack = { options: [{ label: 'Op elkaar', length_mm: 500, width_mm: 500, height_mm: 400, girth_mm: 2300 }, { label: 'Naast elkaar', length_mm: 1000, width_mm: 500, height_mm: 200, girth_mm: 2400 }] }
    const calls = stubFetch({ [`GET ${route}`]: [200, units([roll, roll])], 'POST /api/purchasing/transport-units/stack': [200, stack], [`PUT ${route}`]: [200, units([roll])] })
    const bodies = recordBodies()
    const wrapper = mount(TransportUnitsPanel, { props: { transportOrderId: id }, attachTo: document.body })
    await flushPromises()
    for (const box of wrapper.findAll('input[type="checkbox"]')) await box.setValue(true)
    await click(wrapper, 'Samenvoegen (2 geselecteerd)')
    expect(wrapper.text()).toContain('Op elkaar (kleinste): 50 × 50 × 40 cm')
    expect(wrapper.text()).toContain('Gewicht (opgeteld): 16 kg')
    await click(wrapper, 'Samenvoegen')
    expect(wrapper.text()).toContain('Samengevoegd uit 2 regels')
    await click(wrapper, 'Zendingseenheden opslaan')
    expect(calls).toContain(`PUT ${route}`)
    expect(bodies[0]).toMatchObject({ units: [{ kind: 'colli', quantity: 1, length_mm: 500, width_mm: 500, height_mm: 400, weight_grams: 16000, parts: [{ weight_grams: 8000 }, { weight_grams: 8000 }] }] })
  })

  it('shows a warning with a split proposal and splits the weight per piece, keeping the count', async () => {
    const big = { ...roll, quantity: 3, length_mm: 950, width_mm: 950, height_mm: 250, weight_grams: 27500 }
    stubFetch({ [`GET ${route}`]: [200, units([big], [{ index: 0, message: 'Collo 1: gordelmaat 335 cm, max 300 cm.', split_into: 2 }])] })
    const wrapper = mount(TransportUnitsPanel, { props: { transportOrderId: id }, attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('gordelmaat 335 cm, max 300 cm')
    expect(wrapper.text()).toContain('te groot')
    await click(wrapper, 'Splitsen in 2')
    expect(wrapper.text()).toContain('Collo 2')
    const values = wrapper.findAll('input').map((input) => (input.element as HTMLInputElement).value)
    expect(values.filter((value) => value === '13,75')).toHaveLength(2)
    expect(values.filter((value) => value === '3')).toHaveLength(2)
  })

  it('drops the stacking options when the selection or a measure changes (Melding: TAK-0395)', async () => {
    const stack = { options: [{ label: 'Op elkaar', length_mm: 500, width_mm: 500, height_mm: 400, girth_mm: 2300 }] }
    stubFetch({ [`GET ${route}`]: [200, units([roll, roll])], 'POST /api/purchasing/transport-units/stack': [200, stack] })
    const wrapper = mount(TransportUnitsPanel, { props: { transportOrderId: id }, attachTo: document.body })
    await flushPromises()
    for (const box of wrapper.findAll('input[type="checkbox"]')) await box.setValue(true)
    await click(wrapper, 'Samenvoegen (2 geselecteerd)')
    expect(wrapper.text()).toContain('Op elkaar (kleinste)')

    const height = wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value === '20')
    await height?.setValue('90')
    await flushPromises()
    expect(wrapper.text()).not.toContain('Op elkaar (kleinste)')
  })

  it('registers at GO! only what is stored: changed units must be saved first (Melding: TAK-0530)', async () => {
    const party = { name: '', street: '', house_number: '', postcode: '', city: '', country: 'NL', phone: '', email: '' }
    const defaults = { service: 'overnight', pickup_on: '2026-12-21', pickup_from: '13:00', pickup_to: '17:00', instructions: '', consignor: party, consignee: party }
    const go = {
      go: true, ready: true, test: true, reference: '', registered_at: null, service: 'overnight', services: [{ key: 'overnight', label: 'Overnight' }], pickup_on: null, pickup_from: '13:00', pickup_to: '17:00',
      status: '', status_text: '', status_at: null, has_label: false, cancellable: false, tracking_url: null, defaults,
    }
    const calls = stubFetch({ [`GET ${route}`]: [200, units([roll])], [`PUT ${route}`]: [200, units([{ ...roll, quantity: 4 }])], [`GET /api/purchasing/transport-orders/${id}/go`]: [200, go] })
    const wrapper = mount(TransportUnitsPanel, { props: { transportOrderId: id }, attachTo: document.body })
    const register = () => wrapper.findAll('button').find((button) => button.text() === 'Aanmelden bij GO!')
    await vi.waitFor(() => { expect(register()).toBeDefined() })
    expect(register()?.attributes('disabled')).toBeUndefined()

    await wrapper.findAll('input').find((input) => (input.element as HTMLInputElement).value === '1')?.setValue('4')
    expect(register()?.attributes('disabled')).toBeDefined()
    expect(wrapper.text()).toContain('Sla eerst de zendingseenheden op.')
    await wrapper.get('.go form').trigger('submit')
    await flushPromises()
    expect(calls.some((call) => call.includes('/register'))).toBe(false)

    await click(wrapper, 'Zendingseenheden opslaan')
    expect(register()?.attributes('disabled')).toBeUndefined()
  })
})
