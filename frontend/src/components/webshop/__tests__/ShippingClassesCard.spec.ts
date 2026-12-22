import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import ShippingClassesCard from '../ShippingClassesCard.vue'

const route = '/api/webshop/shipping-classes'
const box = { id: '0193a1c2-7d4e-7f00-8a00-0000000c0001', name: 'Doos/rol (DPD)', sort: 0, rate_cents: 740, free_private_cents: 15000, free_business_cents: 30000, free_wholesale_cents: 75000, pickup_only: false, island_rule: 'toeslag', island_surcharge_cents: 1000, max_weight_grams: 31500, max_girth_mm: 3000, max_length_mm: null }
const pallet = { id: '0193a1c2-7d4e-7f00-8a00-0000000c0002', name: 'Europallet', sort: 1, rate_cents: 6500, free_private_cents: null, free_business_cents: 150000, free_wholesale_cents: 150000, pickup_only: false, island_rule: 'niet', island_surcharge_cents: 0, max_weight_grams: null, max_girth_mm: null, max_length_mm: null }
const category = { id: '0193a1c2-7d4e-7f00-8a00-0000000c0010', parent_id: null, level: 1, sort: 0, name: 'Pompen', shipping_class_id: null }
const settings = { data: { classes: [box, pallet], islands: [{ name: 'Texel', from: 1791, to: 1797 }], categories: [category] } }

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

describe('ShippingClassesCard', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('lists the categories in tree order, not per level (TAK-0368)', async () => {
    const row = (suffix: string, parent: string | null, level: number, sort: number, name: string) => ({ ...category, id: `0193a1c2-7d4e-7f00-8a00-0000000c00${suffix}`, parent_id: parent === null ? null : `0193a1c2-7d4e-7f00-8a00-0000000c00${parent}`, level, sort, name })
    const mixed = [row('21', null, 1, 10, 'Beregening'), row('22', null, 1, 20, 'Pomp en techniek'), row('24', '22', 2, 10, 'Bronpompen'), row('23', '21', 2, 20, 'Sproeiers')]
    stubFetch({ [`GET ${route}`]: [200, { data: { ...settings.data, categories: mixed } }] })
    const wrapper = mount(ShippingClassesCard, { attachTo: document.body })
    await flushPromises()

    const labels = wrapper.findAll('select[aria-label^="Standaard verzendklasse"]').map((select) => select.attributes('aria-label')?.replace('Standaard verzendklasse ', ''))
    expect(labels).toEqual(['Beregening', 'Sproeiers', 'Pomp en techniek', 'Bronpompen'])
  })

  it('shows the classes with an empty threshold as never free and saves the new order in cents', async () => {
    stubFetch({ [`GET ${route}`]: [200, settings], [`PUT ${route}`]: [200, settings] })
    const bodies = recordBodies()
    const wrapper = mount(ShippingClassesCard, { attachTo: document.body })
    await flushPromises()

    const inputs = wrapper.findAll('tbody tr')[1]?.findAll('input') ?? []
    expect((inputs[0]?.element as HTMLInputElement).value).toBe('Europallet')
    expect((inputs[2]?.element as HTMLInputElement).value).toBe('')

    await wrapper.find('button[aria-label="Europallet omhoog"]').trigger('click')
    await wrapper.find(`select[aria-label="Standaard verzendklasse Pompen"]`).setValue(pallet.id)
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    const body = bodies[0] as { classes: { id: string; free_private_cents: number | null; island_surcharge_cents: number }[]; categories: { shipping_class_id: string | null }[]; islands: unknown[] }
    expect(body.classes.map((shippingClass) => shippingClass.id)).toEqual([pallet.id, box.id])
    expect(body.classes[0]?.free_private_cents).toBeNull()
    expect(body.classes[1]?.island_surcharge_cents).toBe(1000)
    expect(body.categories[0]?.shipping_class_id).toBe(pallet.id)
    expect(body.islands).toEqual([{ name: 'Texel', from: 1791, to: 1797 }])
    expect(body.classes[1]).toMatchObject({ max_weight_grams: 31500, max_girth_mm: 3000, max_length_mm: null })
    expect(wrapper.text()).toContain('De verzendklassen zijn opgeslagen.')
  })

  it('shows the limits in kg and cm, every amount with (Ex. BTW), and saves a typed limit in grams', async () => {
    stubFetch({ [`GET ${route}`]: [200, settings], [`PUT ${route}`]: [200, settings] })
    const bodies = recordBodies()
    const wrapper = mount(ShippingClassesCard, { attachTo: document.body })
    await flushPromises()

    expect((wrapper.find('input[aria-label="Max gewicht in kg Doos/rol (DPD)"]').element as HTMLInputElement).value).toBe('31,5')
    expect((wrapper.find('input[aria-label="Max gordelmaat in cm Doos/rol (DPD)"]').element as HTMLInputElement).value).toBe('300')
    // Rate, three thresholds and the surcharge of the first class; rate and thresholds of the second.
    expect(wrapper.findAll('.vat').map((suffix) => suffix.text())).toEqual(Array(9).fill('(Ex. BTW)'))

    await wrapper.find('input[aria-label="Max lengte in cm Europallet"]').setValue('120')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    const body = bodies[0] as { classes: { max_length_mm: number | null }[] }
    expect(body.classes[1]?.max_length_mm).toBe(1200)
  })

  it('refuses an unreadable limit before sending', async () => {
    const calls = stubFetch({ [`GET ${route}`]: [200, settings] })
    const wrapper = mount(ShippingClassesCard, { attachTo: document.body })
    await flushPromises()
    await wrapper.find('input[aria-label="Max gewicht in kg Europallet"]').setValue('zwaar')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Max gewicht, Max gordelmaat en Max lengte')
    expect(calls.filter((call) => call.startsWith('PUT'))).toEqual([])
  })

  it('refuses an unreadable amount before sending', async () => {
    const calls = stubFetch({ [`GET ${route}`]: [200, settings] })
    const wrapper = mount(ShippingClassesCard, { attachTo: document.body })
    await flushPromises()
    await wrapper.find('input[aria-label="Tarief Doos/rol (DPD)"]').setValue('zeven')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Vul bij Doos/rol (DPD) een naam, een tarief en geldige bedragen in')
    expect(calls.filter((call) => call.startsWith('PUT'))).toEqual([])
  })
})
