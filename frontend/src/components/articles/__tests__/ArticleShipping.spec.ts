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

const article = { id: articleId, unit: 'rol', weight_grams: null as number | null, packagings: [] }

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
    const wrapper = mount(ArticleShipping, { props: { article }, attachTo: document.body })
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
    const wrapper = mount(ArticleShipping, { props: { article }, attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('gebruikt dit subartikel die van zijn artikelgroep')
    await wrapper.get('select').setValue('doos')
    await wrapper.findAll('input')[0]?.setValue('abc')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('maten in cm')
    expect(calls).not.toContain(`PUT ${route}`)
  })

  it('shows a refusal at its own field and in an alert, also when an earlier unit was left out (Melding: TAK-0525)', async () => {
    const message = 'De binnendiameter moet kleiner zijn dan de buitendiameter.'
    stubFetch({ [`GET ${route}`]: [200, shipping([baseUnit, boxUnit])], [`PUT ${route}`]: [422, { message: 'x', errors: { 'units.0.inner_diameter_mm': [message] } }] })
    const wrapper = mount(ArticleShipping, { props: { article }, attachTo: document.body })
    await flushPromises()
    // Only the second unit has data, so it is number 0 in the request.
    await wrapper.findAll('select')[1]?.setValue('rol')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.get('[role="alert"]').text()).toContain(message)
    const box = wrapper.findAll('.unit')[1]
    expect(box?.findAll('input')[1]?.attributes('aria-invalid')).toBe('true')
    expect(box?.findAll('input')[0]?.attributes('aria-invalid')).not.toBe('true')
  })

  it('starts with the weight of the article, tells the page the saved weight and follows a new one (Melding: TAK-0525)', async () => {
    const box = { ...empty, shape: 'doos', length_mm: 100, width_mm: 100, height_mm: 100 }
    stubFetch({ [`GET ${route}`]: [200, shipping([baseUnit])], [`PUT ${route}`]: [200, shipping([{ ...baseUnit, own: { ...box, weight_grams: 25000 } }])] })
    const wrapper = mount(ArticleShipping, { props: { article: { ...article, weight_grams: 5000 } }, attachTo: document.body })
    await flushPromises()
    await wrapper.get('select').setValue('doos')
    const value = (index: number) => (wrapper.findAll('input')[index]?.element as HTMLInputElement).value
    expect(value(3)).toBe('5')
    await wrapper.findAll('input')[3]?.setValue('25')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.emitted('saved')).toEqual([[25000]])

    // The page saves another weight while a measure is typed here: the weight follows, the measure stays.
    await wrapper.findAll('input')[0]?.setValue('12')
    stubFetch({ [`GET ${route}`]: [200, shipping([{ ...baseUnit, own: { ...box, weight_grams: 26000 } }])] })
    await wrapper.setProps({ article: { ...article, weight_grams: 26000 } })
    await flushPromises()
    expect([value(0), value(3)]).toEqual(['12', '26'])
  })
})
