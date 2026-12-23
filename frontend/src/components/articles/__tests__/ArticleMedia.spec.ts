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

  it('puts the checkbox back when saving fails (TAK-0391)', async () => {
    const { wrapper } = await mountWith({ [`PATCH /api/articles/${articleId}/documents/${documentId}`]: [500, { message: 'Stuk' }] })
    await wrapper.get('input[type="checkbox"]').setValue(true)
    await flushPromises()
    expect((wrapper.get('input[type="checkbox"]').element as HTMLInputElement).checked).toBe(false)
  })

  it('removes the picture', async () => {
    const { wrapper } = await mountWith({ [`DELETE /api/articles/${articleId}/image`]: [204] })
    await wrapper.findAll('button').find((button) => button.text() === 'Afbeelding verwijderen')?.trigger('click')
    await flushPromises()
    expect(wrapper.find('img').exists()).toBe(false)
  })

  it('sends the picture and its small picture in the fields the server reads', async () => {
    const fields: string[] = []
    const { wrapper } = await mountWith({})
    const real = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'POST' && init.body instanceof FormData) {
        for (const key of init.body.keys()) fields.push(`${typeof input === 'string' ? input : 'url'}:${key}`)
        return Promise.resolve(new Response(JSON.stringify({ image, documents: [] }), { status: 200 }))
      }
      return real(input, init)
    })
    const picture = wrapper.get('input[accept*="image"]')
    Object.defineProperty(picture.element, 'files', { value: [new File(['x'], 'a.png', { type: 'image/png' })] })
    await picture.trigger('change')
    await flushPromises()
    const pdfInput = wrapper.get('input[accept="application/pdf"]')
    Object.defineProperty(pdfInput.element, 'files', { value: [new File(['%PDF-'], 'x.pdf', { type: 'application/pdf' })] })
    await pdfInput.trigger('change')
    await flushPromises()
    expect(fields).toContain(`/api/articles/${articleId}/image:image`)
    expect(fields).toContain(`/api/articles/${articleId}/documents:document`)
  })

  it('shows the reason the server gives for a refused PDF', async () => {
    const { wrapper } = await mountWith({
      [`POST /api/articles/${articleId}/documents`]: [422, { message: 'Controleer de invoer.', errors: { document: ['Deze PDF bevat actieve onderdelen.'] } }],
    })
    const input = wrapper.get('input[accept="application/pdf"]')
    Object.defineProperty(input.element, 'files', { value: [new File(['%PDF-'], 'x.pdf', { type: 'application/pdf' })] })
    await input.trigger('change')
    await flushPromises()
    expect(wrapper.text()).toContain('Deze PDF bevat actieve onderdelen.')
  })
})

describe('ArticleMedia specifications', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('reads specifications from the PDFs and reports them', async () => {
    const calls = stubFetch({
      [`GET /api/articles/${articleId}/media`]: [200, { image: null, documents: [pdf] }],
      [`POST /api/articles/${articleId}/documents/specs`]: [200, { added: [{ name: 'Werkdruk', value: '6 bar', source: 'data.pdf', quote: 'Werkdruk 6 bar' }], skipped: 2, specifications: [{ name: 'Werkdruk', value: '6 bar' }], drafts: [] }],
    })
    const wrapper = mount(ArticleMedia, { props: { articleId, specifications: [{ name: 'Materiaal', value: 'Messing' }] }, attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('Materiaal:')
    await wrapper.findAll('button').find((button) => button.text() === 'Specificaties uit PDF lezen')?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST /api/articles/${articleId}/documents/specs`)
    expect(wrapper.emitted('specifications')?.[0]).toEqual([[{ name: 'Werkdruk', value: '6 bar' }]])
    expect(wrapper.text()).toContain('1 kenmerk(en) gevonden: controleer ze eerst, 2 overgeslagen.')
  })

  it('looks the specifications up on the internet, also without PDFs', async () => {
    const calls = stubFetch({
      [`GET /api/articles/${articleId}/media`]: [200, { image: null, documents: [] }],
      [`POST /api/articles/${articleId}/specs/lookup`]: [200, { added: [{ name: 'Werkdruk', value: '6 bar', source: 'data.pdf', quote: 'Werkdruk 6 bar' }], skipped: 0, specifications: [{ name: 'Werkdruk', value: '6 bar' }], drafts: [] }],
    })
    const wrapper = mount(ArticleMedia, { props: { articleId }, attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).not.toContain('Specificaties uit PDF lezen')
    await wrapper.findAll('button').find((button) => button.text() === 'Kenmerken opzoeken')?.trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST /api/articles/${articleId}/specs/lookup`)
    expect(wrapper.emitted('specifications')?.[0]).toEqual([[{ name: 'Werkdruk', value: '6 bar' }]])
    expect(wrapper.text()).toContain('1 kenmerk(en) gevonden: controleer ze eerst.')
  })

  it('says so when nothing new is proven and hides the button without PDFs', async () => {
    const calls = stubFetch({
      [`GET /api/articles/${articleId}/media`]: [200, { image: null, documents: [pdf] }],
      [`POST /api/articles/${articleId}/documents/specs`]: [200, { added: [], skipped: 0, specifications: [], drafts: [] }],
    })
    const wrapper = mount(ArticleMedia, { props: { articleId }, attachTo: document.body })
    await flushPromises()
    await wrapper.findAll('button').find((button) => button.text() === 'Specificaties uit PDF lezen')?.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Geen nieuwe specificaties')
    expect(calls.length).toBeGreaterThan(1)
    vi.unstubAllGlobals()
    stubFetch({ [`GET /api/articles/${articleId}/media`]: [200, { image: null, documents: [] }] })
    const empty = mount(ArticleMedia, { props: { articleId }, attachTo: document.body })
    await flushPromises()
    expect(empty.text()).not.toContain('Specificaties uit PDF lezen')
  })
})
