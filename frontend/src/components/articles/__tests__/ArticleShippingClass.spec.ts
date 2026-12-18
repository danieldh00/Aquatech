import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import ArticleShippingClass from '../ArticleShippingClass.vue'

const articleId = '0193a1c2-7d4e-7f00-8a00-0000000a0001'
const route = `/api/articles/${articleId}/shipping-class`
const box = '0193a1c2-7d4e-7f00-8a00-0000000c0001'
const pallet = '0193a1c2-7d4e-7f00-8a00-0000000c0002'
const unit = { code: null, shape: 'rol', length_mm: null, width_mm: null, height_mm: 200, outer_diameter_mm: 500, weight_grams: 8000, girth_mm: 1900 }
const data = (fields: Record<string, unknown> = {}) => ({
  data: {
    article_id: articleId,
    is_sub_item: false,
    shipping_class_id: null,
    auto: false,
    switch_qty: null,
    switch_class_id: null,
    packagings: [{ code: 'PAL', name: 'Pallet', factor: 40, shipping_class_id: null }],
    applies: { class_id: box, source: 'categorie', source_name: 'Pompen', reason: 'van categorie Pompen', flagged: false },
    units: [
      { ...unit, applies: { class_id: box, source: 'categorie', source_name: 'Pompen', reason: 'van categorie Pompen', flagged: false } },
      { ...unit, code: 'PAL', shape: null, length_mm: null, weight_grams: null, girth_mm: null, applies: { class_id: null, source: 'geen', source_name: null, reason: 'volgt artikel', flagged: false } },
    ],
    classes: [{ id: box, name: 'Doos/rol (DPD)', pickup_only: false }, { id: pallet, name: 'Europallet', pickup_only: false }],
    ...fields,
  },
})

describe('ArticleShippingClass', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows where the class comes from and saves a quantity switch and a packaging class', async () => {
    stubFetch({ [`GET ${route}`]: [200, data()], [`PUT ${route}`]: [200, data({ switch_qty: 20, switch_class_id: pallet })] })
    const bodies: unknown[] = []
    const realFetch = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'PUT' && typeof init.body === 'string') bodies.push(JSON.parse(init.body))
      return realFetch(input, init)
    })
    const wrapper = mount(ArticleShippingClass, { props: { articleId }, attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('Doos/rol (DPD) (van categorie Pompen)')
    expect(wrapper.text()).toContain('Ø 50 × 20')
    expect(wrapper.text()).toContain('8,0 kg')
    expect(wrapper.text()).toContain('190')

    const selects = wrapper.findAll('select')
    await wrapper.find('input').setValue('20')
    await selects[1]?.setValue(pallet)
    await selects[2]?.setValue(pallet)
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(bodies[0]).toEqual({ shipping_class_id: null, auto: false, switch_qty: 20, switch_class_id: pallet, packagings: [{ code: 'PAL', shipping_class_id: pallet }] })
    expect(wrapper.text()).toContain('De verzendklasse is opgeslagen.')
  })

  it('saves Automatisch and flags a unit without measures', async () => {
    const flagged = { class_id: box, source: 'categorie', source_name: 'Pompen', reason: 'van categorie Pompen (maten of gewicht ontbreken)', flagged: true }
    stubFetch({ [`GET ${route}`]: [200, data({ auto: true, applies: flagged, units: [{ ...unit, outer_diameter_mm: null, girth_mm: null, applies: flagged }] })], [`PUT ${route}`]: [200, data({ auto: true })] })
    const bodies: unknown[] = []
    const realFetch = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'PUT' && typeof init.body === 'string') bodies.push(JSON.parse(init.body))
      return realFetch(input, init)
    })
    const wrapper = mount(ArticleShippingClass, { props: { articleId }, attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('Controleren')
    expect((wrapper.find('select').element as HTMLSelectElement).value).toBe('auto')

    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(bodies[0]).toEqual({ shipping_class_id: null, auto: true, switch_qty: null, switch_class_id: null, packagings: [{ code: 'PAL', shipping_class_id: null }] })
  })

  it('asks for both switch fields', async () => {
    const calls = stubFetch({ [`GET ${route}`]: [200, data()] })
    const wrapper = mount(ArticleShippingClass, { props: { articleId }, attachTo: document.body })
    await flushPromises()
    await wrapper.find('input').setValue('20')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Vul Vanaf aantal én Verzendklasse vanaf dat aantal in')
    expect(calls.filter((call) => call.startsWith('PUT'))).toEqual([])
  })
})
