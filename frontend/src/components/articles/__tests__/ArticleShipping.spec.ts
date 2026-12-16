import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import ArticleShipping from '../ArticleShipping.vue'

const articleId = '0193a1c2-7d4e-7f00-8a00-0000000a0001'
const route = `/api/articles/${articleId}/shipping`
const empty = { packaging_code: null, shape: 'stuk', length_mm: null, width_mm: null, height_mm: null, outer_diameter_mm: null, inner_diameter_mm: null, weight_grams: null }
const shipping = (units: unknown[], inherits = false) => ({ data: { article_id: articleId, inherits_from_group: inherits, units } })
const baseUnit = { packaging_code: null, name: 'rol', factor: 1, own: null, applies: null }
const boxUnit = { packaging_code: 'DOOS4', name: 'Doos 4 rollen', factor: 4, own: null, applies: { ...empty, packaging_code: 'DOOS4', weight_grams: 32000, source: 'berekend' } }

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

describe('ArticleShipping', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('saves a roll in millimetres and grams and leaves an empty packaging out', async () => {
    const saved = shipping([{ ...baseUnit, own: { ...empty, shape: 'rol', outer_diameter_mm: 500, inner_diameter_mm: 200, height_mm: 200, weight_grams: 8000 } }, boxUnit])
    const calls = stubFetch({ [`GET ${route}`]: [200, shipping([baseUnit, boxUnit])], [`PUT ${route}`]: [200, saved] })
    const bodies = recordBodies()
    const wrapper = mount(ArticleShipping, { props: { articleId }, attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('Berekend (4 × basiseenheid): 32 kg.')
    await wrapper.findAll('select')[0]?.setValue('rol')
    const inputs = wrapper.findAll('input')
    await inputs[0]?.setValue('50')
    await inputs[1]?.setValue('20')
    await inputs[2]?.setValue('20')
    await inputs[3]?.setValue('8')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls).toContain(`PUT ${route}`)
    expect(bodies[0]).toEqual({ units: [{ packaging_code: null, shape: 'rol', length_mm: null, width_mm: null, height_mm: 200, outer_diameter_mm: 500, inner_diameter_mm: 200, weight_grams: 8000 }] })
    expect(wrapper.text()).toContain('zijn opgeslagen')
  })

  it('refuses an unreadable measure without calling the server', async () => {
    const calls = stubFetch({ [`GET ${route}`]: [200, shipping([baseUnit], true)] })
    const wrapper = mount(ArticleShipping, { props: { articleId }, attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('gebruikt dit subartikel die van zijn artikelgroep')
    await wrapper.get('select').setValue('doos')
    await wrapper.findAll('input')[0]?.setValue('abc')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('maten in cm')
    expect(calls).not.toContain(`PUT ${route}`)
  })
})
