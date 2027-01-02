import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import ArticleThumbsCard from '../ArticleThumbsCard.vue'

const makeThumb = vi.hoisted(() => vi.fn())
vi.mock('@/utils/resize-image', () => ({ shopImages: makeThumb }))

const first = '0193a1c2-7d4e-7f00-8a00-0000000e0001'
const second = '0193a1c2-7d4e-7f00-8a00-0000000e0002'
const sizes = { thumb: new File(['x'], 'thumb.webp', { type: 'image/webp' }), medium: new File(['xx'], 'medium.webp', { type: 'image/webp' }) }
const media = { images: [], group_documents: [], inherited: null, documents: [] }
const entry = (id: string) => ({ article_id: id, hash: 'a1'.repeat(32) })

describe('ArticleThumbsCard', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    makeThumb.mockReset()
    document.body.innerHTML = ''
  })

  it('makes the missing small pictures portion by portion and reports the result', async () => {
    makeThumb.mockResolvedValueOnce(sizes).mockResolvedValueOnce(null)
    const calls = stubFetch({
      'GET /api/articles/image-thumbs': [200, { pending: 2, images: [entry(first)], next: first }],
      [`GET /api/articles/image-thumbs?after=${first}`]: [200, { pending: 2, images: [entry(second)], next: null }],
      [`GET /api/articles/${first}/image?v=${'a1'.repeat(32)}`]: [200, {}],
      [`GET /api/articles/${second}/image?v=${'a1'.repeat(32)}`]: [200, {}],
      [`PUT /api/articles/${first}/image/thumb`]: [200, media],
    })
    const wrapper = mount(ArticleThumbsCard, { attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('2 afbeeldingen hebben nog niet alle miniaturen.')
    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(calls).toContain(`PUT /api/articles/${first}/image/thumb`)
    expect(Object.keys(calls.sent(`PUT /api/articles/${first}/image/thumb`) as object)).toEqual(['thumb', 'medium', 'hash'])
    expect(calls).not.toContain(`PUT /api/articles/${second}/image/thumb`)
    expect(wrapper.text()).toContain('Klaar: 1 afbeelding verkleind, 1 niet gelukt')
  })

  it('counts a failing download or upload as failed and says when nothing is pending', async () => {
    makeThumb.mockResolvedValue(sizes)
    stubFetch({
      'GET /api/articles/image-thumbs': [200, { pending: 1, images: [entry(first)], next: null }],
      [`GET /api/articles/${first}/image?v=${'a1'.repeat(32)}`]: [200, {}],
      [`PUT /api/articles/${first}/image/thumb`]: [422, { message: 'Nee' }],
    })
    const wrapper = mount(ArticleThumbsCard, { attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('1 afbeelding heeft nog niet alle miniaturen.')
    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Klaar: 0 afbeeldingen verkleind, 1 niet gelukt')

    vi.unstubAllGlobals()
    stubFetch({ 'GET /api/articles/image-thumbs': [200, { pending: 0, images: [], next: null }] })
    const empty = mount(ArticleThumbsCard, { attachTo: document.body })
    await flushPromises()
    expect(empty.text()).toContain('Alle afbeeldingen hebben miniaturen.')
    expect(empty.get('button').attributes('disabled')).toBeDefined()
  })

  it('waits as long as the server says when it is asked too often, and counts no failure', async () => {
    vi.useFakeTimers()
    try {
      makeThumb.mockResolvedValue(sizes)
      let uploads = 0
      vi.stubGlobal('fetch', vi.fn((path: string, init?: RequestInit) => {
        if (init?.method !== 'PUT') return Promise.resolve(Response.json(path.includes('image-thumbs') ? { pending: 1, images: [entry(first)], next: null } : {}))
        uploads += 1
        return Promise.resolve(uploads === 1 ? Response.json({ message: 'Too Many Attempts.' }, { status: 429, headers: { 'Retry-After': '42' } }) : Response.json(media))
      }))
      const wrapper = mount(ArticleThumbsCard, { attachTo: document.body })
      await flushPromises()
      await wrapper.get('button').trigger('click')
      await flushPromises()
      expect(wrapper.text()).toContain('Even wachten')
      await vi.advanceTimersByTimeAsync(41_000)
      expect(uploads).toBe(1)
      await vi.advanceTimersByTimeAsync(1_000)
      await flushPromises()
      expect(uploads).toBe(2)
      expect(wrapper.text()).toContain('Klaar: 1 afbeelding verkleind.')
      expect(wrapper.text()).not.toContain('Even wachten')
    } finally {
      vi.useRealTimers()
    }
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
