import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import { formatAdjustment, inheritedAdjustment, parseAdjustment } from '@/api/price-agreements'

import PrijsafsprakenView from '../PrijsafsprakenView.vue'

const BEREGENING = '0193a1c2-7d4e-7f00-8a00-00000000c001'
const SPROEIERS = '0193a1c2-7d4e-7f00-8a00-00000000c002'
const BASIS = '0193a1c2-7d4e-7f00-8a00-00000000d001'
const SERVICE = '0193a1c2-7d4e-7f00-8a00-00000000d002'

const category = (id: string, name: string, parent: string | null) => ({
  id, parent_id: parent, level: parent === null ? 1 : 2, name, sort: 0, price_factor: null, archived: false, article_count: 0,
})

const catalogue = {
  categories: [category(BEREGENING, 'Beregening', null), category(SPROEIERS, 'Pop-up sproeiers', BEREGENING)],
  brands: [], kinds: [], units: [], suppliers: [], vat_rates: [21],
  kpis: { articles: 0, article_groups: 0, without_category: 0, following_factor: 0, archived: 0 },
  price_settings: { default_factor: null, rounding_mode: 'cent', rounding_direction: 'dichtstbij' },
}

const overview = {
  groups: [{ id: BASIS, name: 'Basis', sort: 0, customer_count: 14 }, { id: SERVICE, name: 'Installatieservice', sort: 1, customer_count: 2 }],
  rules: [{ price_group_id: BASIS, category_id: BEREGENING, adjustment_bp: -500 }],
}

async function mountWith(routes: Routes) {
  stubFetch({ 'GET /api/articles/catalogue': [200, catalogue], 'GET /api/price-agreements': [200, overview], ...routes })
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const wrapper = mount(PrijsafsprakenView, { attachTo: document.body })
  await flushPromises()
  return { wrapper, fetchSpy }
}

function bodyOf(fetchSpy: ReturnType<typeof vi.spyOn>, method: string): unknown {
  const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === method)
  return JSON.parse(call?.[1]?.body as string)
}

describe('price agreement helpers', () => {
  it('reads discounts and surcharges unmistakably', () => {
    expect(parseAdjustment('15')).toBe(-1500)
    expect(parseAdjustment('−15')).toBe(-1500)
    expect(parseAdjustment('+10')).toBe(1000)
    expect(parseAdjustment('-')).toBeNull()
    expect(parseAdjustment('+')).toBeNull()
    expect(parseAdjustment('+12,5%')).toBe(1250)
    expect(parseAdjustment('0')).toBe(0)
    expect(parseAdjustment('')).toBeUndefined()
    expect(parseAdjustment('91')).toBeNull()
    expect(parseAdjustment('+101')).toBeNull()
    expect(parseAdjustment('abc')).toBeNull()
    expect(formatAdjustment(-1500)).toBe('−15')
    expect(formatAdjustment(1000)).toBe('+10')
    expect(formatAdjustment(0)).toBe('0')
  })

  it('inherits the nearest parent value', () => {
    const parents = new Map<string, string | null>([['a', null], ['b', 'a'], ['c', 'b']])
    expect(inheritedAdjustment('c', parents, new Map([['a', -500]]))).toBe(-500)
    expect(inheritedAdjustment('c', parents, new Map([['a', -500], ['b', 0]]))).toBe(0)
    expect(inheritedAdjustment('a', parents, new Map([['a', -500]]))).toBeNull()
  })
})

describe('PrijsafsprakenView', () => {
  beforeEach(() => {
    HTMLDialogElement.prototype.showModal = vi.fn()
    HTMLDialogElement.prototype.close = vi.fn()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('shows groups with customer counts, inherits greyed, and saves signed basis points', async () => {
    const { wrapper, fetchSpy } = await mountWith({
      'PUT /api/price-agreements/rules': [200, { ...overview, rules: [...overview.rules, { price_group_id: SERVICE, category_id: BEREGENING, adjustment_bp: 1000 }] }],
    })
    expect(wrapper.text()).toContain('Installatieservice')
    expect(wrapper.text()).toContain('14')
    await wrapper.findAll('button').find((button) => button.text().includes('Beregening'))?.trigger('click')
    const sub = wrapper.get('input[aria-label="Basis, Pop-up sproeiers"]')
    expect(sub.attributes('placeholder')).toBe('−5')
    const service = wrapper.get('input[aria-label="Installatieservice, Beregening"]')
    await service.setValue('+10')
    expect(service.classes()).toContain('matrix__cell--surcharge')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(bodyOf(fetchSpy, 'PUT')).toEqual({ rules: [
      { price_group_id: BASIS, category_id: BEREGENING, adjustment_bp: -500 },
      { price_group_id: SERVICE, category_id: BEREGENING, adjustment_bp: 1000 },
    ] })
    expect(wrapper.text()).toContain('opgeslagen')
  })

  it('refuses an invalid cell without saving', async () => {
    const { wrapper, fetchSpy } = await mountWith({})
    await wrapper.get('input[aria-label="Basis, Beregening"]').setValue('95')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('korting tot 90')
    expect((fetchSpy.mock.calls as [string, RequestInit | undefined][]).some(([, init]) => init?.method === 'PUT')).toBe(false)
  })

  it('deletes a group and moves its customers', async () => {
    const { wrapper, fetchSpy } = await mountWith({
      'DELETE /api/price-agreements/groups/0193a1c2-7d4e-7f00-8a00-00000000d002': [200, { groups: [overview.groups[0]], rules: overview.rules }],
    })
    const removeButtons = wrapper.findAll('button').filter((button) => button.text() === 'Verwijderen')
    await removeButtons[1]?.trigger('click')
    await flushPromises()
    await wrapper.get('select').setValue(BASIS)
    await wrapper.get('#price-group-form').trigger('submit')
    await flushPromises()
    expect(bodyOf(fetchSpy, 'DELETE')).toEqual({ move_to: BASIS })
    expect(wrapper.find('input[aria-label="Installatieservice, Beregening"]').exists()).toBe(false)
  })

  it('shows what somebody else saved meanwhile and keeps the typed cells (Melding: TAK-0525)', async () => {
    const { wrapper } = await mountWith({})
    await wrapper.get('input[aria-label="Installatieservice, Beregening"]').setValue('+10')
    const theirs = { ...overview, version: 'v2', rules: [{ price_group_id: BASIS, category_id: BEREGENING, adjustment_bp: -2500 }] }
    stubFetch({ 'PUT /api/price-agreements/rules': [409, { message: 'De prijsafspraken zijn intussen gewijzigd.', code: 'changed' }], 'GET /api/price-agreements': [200, theirs] })
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('intussen gewijzigd')
    expect((wrapper.get('input[aria-label="Basis, Beregening"]').element as HTMLInputElement).value).toBe('−25')
    expect((wrapper.get('input[aria-label="Installatieservice, Beregening"]').element as HTMLInputElement).value).toBe('+10')

    stubFetch({ 'PUT /api/price-agreements/rules': [200, theirs] })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(bodyOf(fetchSpy, 'PUT')).toEqual({ version: 'v2', rules: [
      { price_group_id: BASIS, category_id: BEREGENING, adjustment_bp: -2500 },
      { price_group_id: SERVICE, category_id: BEREGENING, adjustment_bp: 1000 },
    ] })
  })
})
