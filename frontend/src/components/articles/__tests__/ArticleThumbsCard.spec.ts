import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import ArticleThumbsCard from '../ArticleThumbsCard.vue'

const makeThumb = vi.hoisted(() => vi.fn())
vi.mock('@/utils/resize-image', () => ({ thumbnailImage: makeThumb }))

const first = '0193a1c2-7d4e-7f00-8a00-0000000e0001'
const second = '0193a1c2-7d4e-7f00-8a00-0000000e0002'
const media = { image: null, documents: [] }

describe('ArticleThumbsCard', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    makeThumb.mockReset()
    document.body.innerHTML = ''
  })

  it('makes the missing small pictures portion by portion and reports the result', async () => {
    makeThumb.mockResolvedValueOnce(new File(['x'], 'a.webp', { type: 'image/webp' })).mockResolvedValueOnce(null)
    const calls = stubFetch({
      'GET /api/articles/image-thumbs': [200, { pending: 2, ids: [first], next: first }],
      [`GET /api/articles/image-thumbs?after=${first}`]: [200, { pending: 2, ids: [second], next: null }],
      [`GET /api/articles/${first}/image`]: [200, {}],
      [`GET /api/articles/${second}/image`]: [200, {}],
      [`PUT /api/articles/${first}/image/thumb`]: [200, media],
    })
    const wrapper = mount(ArticleThumbsCard, { attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('2 afbeeldingen hebben nog geen miniatuur.')
    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(calls).toContain(`PUT /api/articles/${first}/image/thumb`)
    expect(calls).not.toContain(`PUT /api/articles/${second}/image/thumb`)
    expect(wrapper.text()).toContain('Klaar: 1 miniatuur gemaakt, 1 niet gelukt')
  })

  it('counts a failing download or upload as failed and says when nothing is pending', async () => {
    makeThumb.mockResolvedValue(new File(['x'], 'a.webp', { type: 'image/webp' }))
    stubFetch({
      'GET /api/articles/image-thumbs': [200, { pending: 1, ids: [first], next: null }],
      [`GET /api/articles/${first}/image`]: [200, {}],
      [`PUT /api/articles/${first}/image/thumb`]: [422, { message: 'Nee' }],
    })
    const wrapper = mount(ArticleThumbsCard, { attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('1 afbeelding heeft nog geen miniatuur.')
    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Klaar: 0 miniaturen gemaakt, 1 niet gelukt')

    vi.unstubAllGlobals()
    stubFetch({ 'GET /api/articles/image-thumbs': [200, { pending: 0, ids: [], next: null }] })
    const empty = mount(ArticleThumbsCard, { attachTo: document.body })
    await flushPromises()
    expect(empty.text()).toContain('Alle afbeeldingen hebben een miniatuur.')
    expect(empty.get('button').attributes('disabled')).toBeDefined()
  })

  it('shows an error when the list cannot be read, also while running', async () => {
    stubFetch({})
    const broken = mount(ArticleThumbsCard, { attachTo: document.body })
    await flushPromises()
    expect(broken.findComponent({ name: 'UiAlert' }).exists()).toBe(true)
    await broken.get('button').trigger('click')
    await flushPromises()
    expect(broken.text()).not.toContain('Klaar')
  })
})
