import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import { parseRulesText, rulesText } from '@/api/webshop-settings'

import LevermethodesView from '../webshop/LevermethodesView.vue'

const SPROEIERS = '0193a1c2-7d4e-7f00-8a00-00000000c001'
const ROTORS = '0193a1c2-7d4e-7f00-8a00-00000000c002'

const category = (id: string, name: string, parent: string | null) => ({
  id, parent_id: parent, level: parent === null ? 1 : 2, name, sort: 0, price_factor: null, archived: false, article_count: 0,
})

const catalogue = {
  categories: [category(SPROEIERS, 'Sproeiers', null), category(ROTORS, 'Rotors', SPROEIERS)],
  brands: [], kinds: [], units: [], suppliers: [], vat_rates: [21],
  kpis: { articles: 0, article_groups: 0, without_category: 0, following_factor: 0, archived: 0 },
  price_settings: { default_factor: null, rounding_mode: 'cent', rounding_direction: 'dichtstbij' },
}

function putBody(fetchSpy: ReturnType<typeof vi.spyOn>): unknown {
  const call = (fetchSpy.mock.calls as [string, RequestInit | undefined][]).find(([, init]) => init?.method === 'PUT')
  return JSON.parse(call?.[1]?.body as string)
}

async function mountWith(component: typeof LevermethodesView, routes: Routes) {
  stubFetch({ 'GET /api/articles/catalogue': [200, catalogue], ...routes })
  const fetchSpy = vi.spyOn(globalThis, 'fetch')
  const wrapper = mount(component, { attachTo: document.body })
  await flushPromises()
  return { wrapper, fetchSpy }
}

describe('webshop rules helpers', () => {
  it('reads and writes the rules text of the old screen', () => {
    expect(parseRulesText('dpd:1-99, PALLET:100-')).toEqual([{ method: 'dpd', min_qty: 1, max_qty: 99 }, { method: 'pallet', min_qty: 100, max_qty: null }])
    expect(parseRulesText('drone:1-2')).toBeNull()
    expect(parseRulesText('dpd 1-2')).toBeNull()
    expect(rulesText([{ method: 'eigen', min_qty: 5, max_qty: null }])).toBe('eigen:5-')
  })
})

describe('LevermethodesView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('shows the stored rules with the category path and saves them per category', async () => {
    const stored = { categories: [{ category_id: ROTORS, rules: [{ method: 'pallet', min_qty: 100, max_qty: null }] }] }
    const { wrapper, fetchSpy } = await mountWith(LevermethodesView, {
      'GET /api/webshop/delivery-rules': [200, stored],
      'PUT /api/webshop/delivery-rules': [200, stored],
    })
    expect(wrapper.text()).toContain('Sproeiers › Rotors')
    expect((wrapper.get('input').element as HTMLInputElement).value).toBe('pallet:100-')
    await wrapper.get('input').setValue('dpd:1-99, pallet:100-')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(putBody(fetchSpy)).toEqual({ categories: [{ category_id: ROTORS, rules: [{ method: 'dpd', min_qty: 1, max_qty: 99 }, { method: 'pallet', min_qty: 100, max_qty: null }] }] })
    expect(wrapper.text()).toContain('De levermethodes zijn opgeslagen.')
  })

  it('refuses unreadable rules without calling the server', async () => {
    const { wrapper, fetchSpy } = await mountWith(LevermethodesView, { 'GET /api/webshop/delivery-rules': [200, { categories: [{ category_id: ROTORS, rules: [] }] }] })
    await wrapper.get('input').setValue('per post')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('minstens één regel')
    expect((fetchSpy.mock.calls as [string, RequestInit | undefined][]).some(([, init]) => init?.method === 'PUT')).toBe(false)
  })
})
