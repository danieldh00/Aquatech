import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import ArticleMedia from '../ArticleMedia.vue'

const articleId = '0193a1c2-7d4e-7f00-8a00-0000000e0006'
const documentId = '0193a1c2-7d4e-7f00-8a00-0000000e0099'
const image = { name: 'sproeier', mime: 'image/jpeg', width: 400, height: 300, size_bytes: 20_000, hash: 'abc123' }
const pdf = { id: documentId, name: 'handleiding', size_bytes: 250_000, public: false }

async function mountWith(routes: Parameters<typeof stubFetch>[0]) {
  const calls = stubFetch({ [`GET /api/articles/${articleId}/media`]: [200, { image, documents: [pdf] }], ...routes })
  const wrapper = mount(ArticleMedia, { props: { articleId }, attachTo: document.body })
  await flushPromises()
  return { wrapper, calls }
}

describe('ArticleMedia', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows the picture with a cache key and the PDFs with their size', async () => {
    const { wrapper } = await mountWith({})
    expect(wrapper.get('img').attributes('src')).toBe(`/api/articles/${articleId}/image?v=abc123`)
    expect(wrapper.text()).toContain('handleiding')
    expect(wrapper.text()).toContain('250 kB')
  })

  it('shows the empty states without a picture or PDF', async () => {
    const { wrapper } = await mountWith({ [`GET /api/articles/${articleId}/media`]: [200, { image: null, documents: [] }] })
    expect(wrapper.find('img').exists()).toBe(false)
    expect(wrapper.text()).toContain('Nog geen afbeelding.')
    expect(wrapper.text()).toContain("Nog geen PDF's.")
  })

  it('makes a PDF public and removes it', async () => {
    const { wrapper, calls } = await mountWith({
      [`PATCH /api/articles/${articleId}/documents/${documentId}`]: [200, { image, documents: [{ ...pdf, public: true }] }],
      [`DELETE /api/articles/${articleId}/documents/${documentId}`]: [204],
    })
    await wrapper.get('input[type="checkbox"]').setValue(true)
    await flushPromises()
    expect(calls).toContain(`PATCH /api/articles/${articleId}/documents/${documentId}`)
    expect((wrapper.get('input[type="checkbox"]').element as HTMLInputElement).checked).toBe(true)

    await wrapper.findAll('button').find((button) => button.text() === 'Verwijderen')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain("Nog geen PDF's.")
  })

  it('removes the picture', async () => {
    const { wrapper } = await mountWith({ [`DELETE /api/articles/${articleId}/image`]: [204] })
    await wrapper.findAll('button').find((button) => button.text() === 'Afbeelding verwijderen')?.trigger('click')
    await flushPromises()
    expect(wrapper.find('img').exists()).toBe(false)
  })

  it('shows the reason the server gives for a refused PDF', async () => {
    const { wrapper } = await mountWith({
      [`POST /api/articles/${articleId}/documents`]: [422, { message: 'Controleer de invoer.', errors: { file: ['Deze PDF bevat actieve onderdelen.'] } }],
    })
    const input = wrapper.get('input[accept="application/pdf"]')
    Object.defineProperty(input.element, 'files', { value: [new File(['%PDF-'], 'x.pdf', { type: 'application/pdf' })] })
    await input.trigger('change')
    await flushPromises()
    expect(wrapper.text()).toContain('Deze PDF bevat actieve onderdelen.')
  })
})
