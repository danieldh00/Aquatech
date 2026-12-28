import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'

import { signIn, stubFetch } from '@/__tests__/fake-api'
import { eurosToCents, parseTiersText, tiersText } from '@/api/webshop-settings'
import { provideUnsavedGuard } from '@/composables/useUnsavedChanges'

import VerzendenView from '../webshop/VerzendenView.vue'
import ZoekmachinesView from '../webshop/ZoekmachinesView.vue'

const carrier = (enabled: boolean, label: string) => ({
  enabled, label, lead_days: { min: 1, max: 2 }, day_type: 'calendar',
  zones: enabled ? [{ country: 'NL', name: 'Nederland', free_from_cents: 15000, tiers: [{ up_to_grams: 2000, price_cents: 695 }], qty_tiers: [] }] : [],
})
const shipping = {
  pickup: { enabled: true, label: 'Afhalen in Nunspeet', note: '', lead_days: { min: 0, max: 0 }, day_type: 'calendar' },
  default_weight_grams: 1000,
  carriers: { dpd: carrier(true, 'Bezorging door DPD'), pallet: carrier(false, 'Bezorging per pallet'), eigen: carrier(false, 'Eigen transport') },
}

function putBody(fetchSpy: ReturnType<typeof vi.spyOn>): unknown {
  const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === 'PUT')
  return call === undefined ? undefined : JSON.parse(call[1]?.body as string)
}

afterEach(() => {
  vi.unstubAllGlobals()
  vi.restoreAllMocks()
  document.body.innerHTML = ''
})

describe('shipping helpers', () => {
  it('reads and writes rate classes as the old screen did', () => {
    expect(parseTiersText('2000=6,95; 5000 = 8.95')).toEqual([{ bound: 2000, cents: 695 }, { bound: 5000, cents: 895 }])
    expect(parseTiersText('2000-6,95')).toBeNull()
    expect(parseTiersText('0=1')).toBeNull()
    expect(tiersText([{ bound: 50, cents: 4500 }])).toBe('50=45,00')
    expect(eurosToCents('150')).toBe(15000)
    expect(eurosToCents('1,999')).toBeNull()
  })
})

describe('VerzendenView', () => {
  it('shows the stored rates and saves them in cents', async () => {
    stubFetch({ 'GET /api/webshop/shipping': [200, { shipping }], 'PUT /api/webshop/shipping': [200, { shipping }] })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = mount(VerzendenView, { attachTo: document.body })
    await flushPromises()

    const inputs = wrapper.findAll('input').map((input) => input.element.value)
    expect(inputs).toContain('2000=6,95')
    expect(inputs).toContain('150,00')
    await wrapper.find('input[name="pallet-enabled"]').setValue(true)
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    const body = putBody(fetchSpy) as typeof shipping
    expect(body.carriers.pallet.enabled).toBe(true)
    expect(body.carriers.dpd.zones[0]).toEqual({ country: 'NL', name: 'Nederland', free_from_cents: 15000, tiers: [{ up_to_grams: 2000, price_cents: 695 }], qty_tiers: [] })
    expect(wrapper.text()).toContain('opgeslagen')
  })

  it('does not send rates it cannot read', async () => {
    stubFetch({ 'GET /api/webshop/shipping': [200, { shipping }] })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = mount(VerzendenView, { attachTo: document.body })
    await flushPromises()

    const tiers = wrapper.findAll('input').find((input) => input.element.value === '2000=6,95')
    await tiers?.setValue('zwaar')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(putBody(fetchSpy)).toBeUndefined()
    expect(wrapper.text()).toContain('2000=6,95; 5000=8,95')
  })
})

describe('VerzendenView numbers (Melding: TAK-0529)', () => {
  it('reads a weight of 1.500 as fifteen hundred grams and refuses an empty one', async () => {
    stubFetch({ 'GET /api/webshop/shipping': [200, { shipping }], 'PUT /api/webshop/shipping': [200, { shipping }] })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = mount(VerzendenView, { attachTo: document.body })
    await flushPromises()
    const label = wrapper.findAll('label').find((candidate) => candidate.text().startsWith('Gewicht per artikel'))
    const weight = wrapper.get(`[id="${label?.attributes('for') ?? ''}"]`)

    await weight.setValue('')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(putBody(fetchSpy)).toBeUndefined()
    expect(wrapper.text()).toContain('Vul het standaardgewicht in hele grammen in')

    await weight.setValue('1.500')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect((putBody(fetchSpy) as typeof shipping).default_weight_grams).toBe(1500)
  })

  it('asks before leaving with typed tariffs or classes', async () => {
    const shippingClass = { id: '0193a1c2-7d4e-7f00-8a00-0000000000f1', name: 'Doos', sort: 1, rate_cents: 740, free_private_cents: null, free_business_cents: null, free_wholesale_cents: null, pickup_only: false, island_rule: 'normaal', island_surcharge_cents: 0, max_weight_grams: null, max_girth_mm: null, max_length_mm: null }
    stubFetch({ 'GET /api/webshop/shipping': [200, { shipping }], 'GET /api/webshop/shipping-classes': [200, { data: { classes: [shippingClass], islands: [], categories: [] } }] })
    let labels: () => string[] = () => []
    const Screen = defineComponent({
      setup() {
        labels = provideUnsavedGuard().dirtyLabels
        return () => h(VerzendenView)
      },
    })
    const routes = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { render: () => null } }] })
    const wrapper = mount(Screen, { attachTo: document.body, global: { plugins: [routes] } })
    await flushPromises()
    expect(labels()).toEqual([])
    await wrapper.findAll('input').find((input) => input.element.value === '2000=6,95')?.setValue('2000=7,95')
    expect(labels()).toEqual(['Verzending'])
    await wrapper.findAll('input').find((input) => input.element.value === 'Doos')?.setValue('Pakket')
    expect(labels()).toEqual(['Verzending', 'Verzendklassen'])
  })
})

describe('ZoekmachinesView', () => {
  it('stays closed until the switch is saved', async () => {
    stubFetch({
      'GET /api/webshop/seo': [200, { seo: { indexing: false } }], 'PUT /api/webshop/seo': [200, { seo: { indexing: true } }],
      'GET /api/webshop/measurement': [200, { measurement: { analytics_id: '', clarity_id: '', analytics_on: false, clarity_on: false } }],
    })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = mount(ZoekmachinesView, { attachTo: document.body })
    await flushPromises()

    expect((wrapper.get('input[name="indexing"]').element as HTMLInputElement).checked).toBe(false)
    await wrapper.find('input[name="indexing"]').setValue(true)
    expect(wrapper.text()).toContain('Doe dit alleen bij de livegang')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(putBody(fetchSpy)).toEqual({ indexing: true })
    expect(wrapper.text()).toContain('De webshop is vrijgegeven voor zoekmachines.')
    expect((wrapper.get('input[name="indexing"]').element as HTMLInputElement).checked).toBe(true)
  })

  it('saves the measurement IDs and shows a refused one', async () => {
    await signIn()
    stubFetch({
      'GET /api/webshop/seo': [200, { seo: { indexing: false } }],
      'GET /api/webshop/measurement': [200, { measurement: { analytics_id: '', clarity_id: '', analytics_on: false, clarity_on: true } }],
      'PUT /api/webshop/measurement': [200, { measurement: { analytics_id: 'G-ABC123DEF4', clarity_id: '', analytics_on: false, clarity_on: true } }],
    })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const wrapper = mount(ZoekmachinesView, { attachTo: document.body })
    await flushPromises()

    expect(wrapper.text()).toContain('Google Analytics staat uit, Clarity staat aan')
    await wrapper.get('input[name="analytics_id"]').setValue(' G-ABC123DEF4 ')
    await wrapper.findAll('form')[1]?.trigger('submit')
    await flushPromises()

    expect(putBody(fetchSpy)).toEqual({ analytics_id: 'G-ABC123DEF4', clarity_id: '' })
    expect(wrapper.text()).toContain('De meet-ID’s zijn opgeslagen.')
  })
})
