import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import ArticleSpecDrafts from '../ArticleSpecDrafts.vue'

const articleId = '0193a1c2-7d4e-7f00-8a00-0000000e0006'
const drafts = [
  { name: 'Werkdruk', value: '6 bar', source: 'https://a.example/p', quote: 'Werkdruk 6 bar' },
  { name: 'Inlaat', value: '3/4"', source: 'data.pdf', quote: 'Inlaat 3/4"' },
]

describe('ArticleSpecDrafts', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows every draft with its source and quote, and a link only for an https source', () => {
    const wrapper = mount(ArticleSpecDrafts, { props: { articleId, drafts } })
    expect(wrapper.text()).toContain('De AI vond 2 kenmerken. Ze staan pas in de webshop als je ze accepteert.')
    expect(wrapper.text()).toContain('Werkdruk: 6 bar')
    expect(wrapper.text()).toContain('Werkdruk 6 bar')
    expect(wrapper.findAll('a').map((link) => link.attributes('href'))).toEqual(['https://a.example/p'])
  })

  it('accepts one draft by name and reports the new lists', async () => {
    const calls = stubFetch({
      [`POST /api/articles/${articleId}/specs/drafts`]: [200, { accepted: 1, rejected: 0, specifications: [{ name: 'Werkdruk', value: '6 bar' }], drafts: [drafts[1]] }],
    })
    const wrapper = mount(ArticleSpecDrafts, { props: { articleId, drafts } })
    await wrapper.findAll('button').find((button) => button.text() === 'Accepteren')?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST /api/articles/${articleId}/specs/drafts`)
    expect(wrapper.emitted('decided')?.[0]?.[0]).toMatchObject({ accepted: 1, drafts: [drafts[1]] })
    expect(wrapper.text()).toContain('1 kenmerk(en) geaccepteerd')
  })

  it('rejects all drafts at once', async () => {
    stubFetch({
      [`POST /api/articles/${articleId}/specs/drafts`]: [200, { accepted: 0, rejected: 2, specifications: [], drafts: [] }],
    })
    const wrapper = mount(ArticleSpecDrafts, { props: { articleId, drafts } })
    await wrapper.findAll('button').find((button) => button.text() === 'Alles weggooien')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('2 kenmerk(en) weggegooid.')
  })
})
