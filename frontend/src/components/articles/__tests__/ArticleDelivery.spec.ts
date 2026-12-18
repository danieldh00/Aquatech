import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import ArticleDelivery from '../ArticleDelivery.vue'

const articleId = '0193a1c2-7d4e-7f00-8a00-0000000a0001'
const route = `/api/articles/${articleId}/delivery`
const delivery = (extra: Record<string, unknown> = {}) => ({
  data: { article_id: articleId, delivery_rules: [], lead_days_min: null, lead_days_max: null, ...extra },
})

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

describe('ArticleDelivery', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('adds a pallet rule and an own lead time and saves them', async () => {
    const saved = delivery({ delivery_rules: [{ method: 'pallet', min_qty: 10, max_qty: null }], lead_days_min: 3, lead_days_max: 5 })
    const calls = stubFetch({ [`GET ${route}`]: [200, delivery()], [`PUT ${route}`]: [200, saved] })
    const bodies = recordBodies()
    const wrapper = mount(ArticleDelivery, { props: { articleId, inheritsFromGroup: false }, attachTo: document.body })
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Regel toevoegen')?.trigger('click')
    await wrapper.get('select').setValue('pallet')
    const inputs = wrapper.findAll('input')
    await inputs[0]?.setValue('10')
    await inputs[2]?.setValue('3')
    await inputs[3]?.setValue('5')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls).toContain(`PUT ${route}`)
    expect(bodies[0]).toEqual({ delivery_rules: [{ method: 'pallet', min_qty: 10, max_qty: null }], lead_days_min: 3, lead_days_max: 5 })
    expect(wrapper.text()).toContain('zijn opgeslagen')
  })

  it('asks for both lead time fields or neither, and shows the group hint for a subartikel', async () => {
    const calls = stubFetch({ [`GET ${route}`]: [200, delivery()] })
    const wrapper = mount(ArticleDelivery, { props: { articleId, inheritsFromGroup: true }, attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('volgt dit subartikel de regels van zijn artikelgroep')
    await wrapper.findAll('input')[0]?.setValue('4')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('zowel vanaf als tot')
    expect(calls).not.toContain(`PUT ${route}`)
  })
})
