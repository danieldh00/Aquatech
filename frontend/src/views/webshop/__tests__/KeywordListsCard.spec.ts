import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import KeywordListsCard from '../KeywordListsCard.vue'

const ARTICLE_ID = '0193a1c2-7d4e-7f00-8a00-0000000000a1'
const item = { article_id: ARTICLE_ID, code: 'ATN.PF', name: 'Pressflow', seo_description: 'Pressflow, presflo,', keywords_after: 'Pressflow, presflo' }

describe('KeywordListsCard', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('shows the preview and moves the lists only after the button', async () => {
    const calls = stubFetch({
      'GET /api/webshop/keyword-lists': [200, { total: 1, shown: 1, items: [item] }],
      'POST /api/webshop/keyword-lists': [200, { changed: 1 }],
    })
    const wrapper = mount(KeywordListsCard)
    expect(calls).toEqual([])

    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Voorvertoning tonen')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('ATN.PF Pressflow')
    expect(wrapper.text()).toContain('Pressflow, presflo')
    expect(calls).toEqual(['GET /api/webshop/keyword-lists'])

    await wrapper.findAll('button').find((candidate) => candidate.text() === '1 artikel omzetten')?.trigger('click')
    await flushPromises()
    expect(calls).toContain('POST /api/webshop/keyword-lists')
    expect(wrapper.text()).toContain('1 artikel is omgezet.')
  })

  it('says so when there is no list', async () => {
    stubFetch({ 'GET /api/webshop/keyword-lists': [200, { total: 0, shown: 0, items: [] }] })
    const wrapper = mount(KeywordListsCard)
    await wrapper.findAll('button').find((candidate) => candidate.text() === 'Voorvertoning tonen')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Geen kommalijsten gevonden.')
  })
})
