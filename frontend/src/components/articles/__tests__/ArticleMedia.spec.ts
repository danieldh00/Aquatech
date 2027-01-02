import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import ArticleMedia from '../ArticleMedia.vue'

const articleId = '0193a1c2-7d4e-7f00-8a00-0000000e0006'
const documentId = '0193a1c2-7d4e-7f00-8a00-0000000e0099'
const imageId = '0193a1c2-7d4e-7f00-8a00-0000000e0011'
const secondId = '0193a1c2-7d4e-7f00-8a00-0000000e0012'
const image = { id: imageId, name: 'sproeier', mime: 'image/jpeg', width: 400, height: 300, size_bytes: 20_000, hash: 'abc123' }
const second = { ...image, id: secondId, name: 'typeplaatje', hash: 'def456' }
const pdf = { id: documentId, name: 'handleiding', size_bytes: 250_000, public: false, publish_pending: false, public_problem: '' }

async function mountWith(routes: Parameters<typeof stubFetch>[0]) {
  const calls = stubFetch({ [`GET /api/articles/${articleId}/media`]: [200, { images: [image], group_documents: [], inherited: null, documents: [pdf] }], ...routes })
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
    expect(wrapper.get('img').attributes('src')).toBe(`/api/articles/${articleId}/image?v=abc123&size=thumb`)
    expect(wrapper.text()).toContain('handleiding')
    expect(wrapper.text()).toContain('250 kB')
  })

  it('shows the empty states without a picture or PDF', async () => {
    const { wrapper } = await mountWith({ [`GET /api/articles/${articleId}/media`]: [200, { images: [], group_documents: [], inherited: null, documents: [] }] })
    expect(wrapper.find('img').exists()).toBe(false)
    expect(wrapper.text()).toContain('Nog geen afbeeldingen.')
    expect(wrapper.text()).toContain("Nog geen PDF's.")
  })

  it('shows the PDFs of the main product at a sub-article and opens them there (TAK-0668)', async () => {
    const groupId = '0193a1c2-7d4e-7f00-8a00-0000000e0001'
    const { wrapper, calls } = await mountWith({
      [`GET /api/articles/${articleId}/media`]: [200, { images: [], inherited: null, documents: [], group_documents: [{ id: documentId, name: 'serie', size_bytes: 250_000, public: true }] }],
      [`GET /api/articles/${groupId}/documents/${documentId}`]: [404, {}],
    })
    await wrapper.setProps({ groupId })
    expect(wrapper.text()).toContain("Nog geen eigen PDF's.")
    const row = wrapper.get('.media__document--group')
    expect(row.text()).toContain('serie')
    expect(row.find('button, input').exists()).toBe(false)
    await row.get('a').trigger('click')
    await flushPromises()
    expect(calls).toContain(`GET /api/articles/${groupId}/documents/${documentId}`)
  })

  it('makes a PDF public and removes it', async () => {
    const { wrapper, calls } = await mountWith({
      [`PATCH /api/articles/${articleId}/documents/${documentId}`]: [200, { images: [image], group_documents: [], inherited: null, documents: [{ ...pdf, public: true }] }],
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

  it('says what the customer sees of each PDF and why one could not be made visible (TAK-0644)', async () => {
    const documents = [
      { ...pdf, id: imageId, public: true },
      { ...pdf, id: secondId, publish_pending: true },
      { ...pdf, public_problem: 'Deze PDF kan niet worden gelezen.' },
    ]
    const { wrapper } = await mountWith({ [`GET /api/articles/${articleId}/media`]: [200, { images: [], group_documents: [], inherited: null, documents }] })
    const rows = wrapper.findAll('.media__document')
    expect(rows.map((row) => row.get('.ui-pill').text())).toEqual(['Zichtbaar', 'Wordt zichtbaar', 'Verborgen'])
    expect(rows.map((row) => (row.get('input').element as HTMLInputElement).checked)).toEqual([true, true, false])
    expect(wrapper.findAll('.media__problem').map((line) => line.text())).toEqual(['Niet zichtbaar in de webshop: Deze PDF kan niet worden gelezen.'])
  })

  it('adds several PDFs with the choice for the shop, visible unless switched off (TAK-0644)', async () => {
    const { wrapper } = await mountWith({})
    const real = globalThis.fetch
    const sent: unknown[] = []
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      const file = init?.body instanceof FormData ? init.body.get('document') : null
      if (!(file instanceof File) || !(init?.body instanceof FormData)) return real(input, init)
      sent.push([file.name, init.body.get('public')])
      return Promise.resolve(file.name === 'fout.pdf'
        ? new Response(JSON.stringify({ message: 'x', errors: { document: ['Dit is geen geldige PDF.'] } }), { status: 422 })
        : new Response(JSON.stringify({ images: [], group_documents: [], inherited: null, documents: [{ ...pdf, public: true }] }), { status: 201 }))
    })
    const pick = async (names: string[]): Promise<void> => {
      const input = wrapper.get('input[accept="application/pdf"]')
      Object.defineProperty(input.element, 'files', { configurable: true, value: names.map((name) => new File(['%PDF-'], name, { type: 'application/pdf' })) })
      await input.trigger('change')
      await flushPromises()
    }
    await pick(['fout.pdf', 'goed.pdf'])
    expect(wrapper.text()).toContain('fout.pdf: Dit is geen geldige PDF.')
    const choice = wrapper.findAll('label').find((label) => label.text().startsWith('Nieuwe PDF'))
    await choice?.get('input').setValue(false)
    await pick(['intern.pdf'])
    expect(sent).toEqual([['fout.pdf', '1'], ['goed.pdf', '1'], ['intern.pdf', '0']])
  })

  it('puts the checkbox back when saving fails (TAK-0391)', async () => {
    const { wrapper } = await mountWith({ [`PATCH /api/articles/${articleId}/documents/${documentId}`]: [500, { message: 'Stuk' }] })
    await wrapper.get('input[type="checkbox"]').setValue(true)
    await flushPromises()
    expect((wrapper.get('input[type="checkbox"]').element as HTMLInputElement).checked).toBe(false)
  })

  it('names the main picture, makes another one the main picture and removes one (TAK-0634)', async () => {
    const both = { images: [image, second], group_documents: [], inherited: null, documents: [] }
    const order = `PUT /api/articles/${articleId}/images/order`
    const { wrapper, calls } = await mountWith({
      [`GET /api/articles/${articleId}/media`]: [200, both],
      [order]: [200, { ...both, images: [second, image] }],
      [`DELETE /api/articles/${articleId}/images/${imageId}`]: [204],
    })
    const items = () => wrapper.findAll('.images__item').map((item) => [item.get('img').attributes('alt'), item.text().replace('×', '').trim()])
    expect(items()).toEqual([['Foto 1: sproeier', '★ Hoofdfoto'], ['Foto 2: typeplaatje', 'Maak hoofdfoto']])
    await wrapper.get('.images__choose').trigger('click')
    await flushPromises()
    expect(calls.sent(order)).toEqual({ ids: [secondId] })
    expect(items()).toEqual([['Foto 1: typeplaatje', '★ Hoofdfoto'], ['Foto 2: sproeier', 'Maak hoofdfoto']])
    await wrapper.get('[aria-label="Foto 2 verwijderen"]').trigger('click')
    await flushPromises()
    expect(items()).toEqual([['Foto 1: typeplaatje', '★ Hoofdfoto']])
  })

  it('changes the order by dragging', async () => {
    const order = `PUT /api/articles/${articleId}/images/order`
    const three = { images: [image, second, { ...image, id: documentId, hash: 'ghi789' }], group_documents: [], inherited: null, documents: [] }
    const { wrapper, calls } = await mountWith({ [`GET /api/articles/${articleId}/media`]: [200, three], [order]: [200, three] })
    const items = wrapper.findAll('.images__item')
    await items[0]?.trigger('dragstart')
    await items[2]?.trigger('drop')
    await flushPromises()
    expect(calls.sent(order)).toEqual({ ids: [secondId, documentId, imageId] })
  })

  it('shows the pictures of the main product for a variant without its own', async () => {
    const { wrapper } = await mountWith({ [`GET /api/articles/${articleId}/media`]: [200, { images: [], group_documents: [], inherited: { article_id: documentId, images: [image, second] }, documents: [] }] })
    expect(wrapper.text()).toContain('Dit artikel toont de afbeeldingen van het hoofdproduct.')
    expect(wrapper.findAll('img').map((entry) => entry.attributes('src'))).toEqual([`/api/articles/${documentId}/image?v=abc123&size=thumb`, `/api/articles/${documentId}/image?v=def456&size=thumb`])
    expect(wrapper.find('.images__remove').exists()).toBe(false)
  })

  it('shows the pictures of the main product again after the last own one of a variant is removed', async () => {
    const own = { images: [image], group_documents: [], inherited: null, documents: [] }
    const { wrapper } = await mountWith({ [`GET /api/articles/${articleId}/media`]: [200, own] })
    stubFetch({
      [`DELETE /api/articles/${articleId}/images/${imageId}`]: [204],
      [`GET /api/articles/${articleId}/media`]: [200, { images: [], group_documents: [], inherited: { article_id: documentId, images: [second] }, documents: [] }],
    })
    await wrapper.get('[aria-label="Foto 1 verwijderen"]').trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Dit artikel toont de afbeeldingen van het hoofdproduct.')
  })

  it('adds several files one by one and names the one that is refused', async () => {
    const { wrapper } = await mountWith({})
    const real = globalThis.fetch
    const names: string[] = []
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      const file = init?.body instanceof FormData ? init.body.get('image') : null
      if (!(file instanceof File)) return real(input, init)
      names.push(file.name)
      return Promise.resolve(file.name === 'fout.png'
        ? new Response(JSON.stringify({ message: 'x', errors: { image: ['Dit is geen geldige afbeelding.'] } }), { status: 422 })
        : new Response(JSON.stringify({ images: [image, second], group_documents: [], inherited: null, documents: [] }), { status: 200 }))
    })
    const picker = wrapper.get('input[accept*="image"]')
    Object.defineProperty(picker.element, 'files', { value: ['fout.png', 'goed.png'].map((name) => new File(['x'], name, { type: 'image/png' })) })
    await picker.trigger('change')
    await flushPromises()
    expect(names).toEqual(['fout.png', 'goed.png'])
    expect(wrapper.text()).toContain('fout.png: Dit is geen geldige afbeelding.')
    expect(wrapper.findAll('.images__item')).toHaveLength(2)
  })

  it('sends the picture and its small picture in the fields the server reads', async () => {
    const fields: string[] = []
    const { wrapper } = await mountWith({})
    const real = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'POST' && init.body instanceof FormData) {
        for (const key of init.body.keys()) fields.push(`${typeof input === 'string' ? input : 'url'}:${key}`)
        return Promise.resolve(new Response(JSON.stringify({ images: [image], group_documents: [], inherited: null, documents: [] }), { status: 200 }))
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

  it('shows the free specifications; finding values is in the block Specificaties', async () => {
    stubFetch({ [`GET /api/articles/${articleId}/media`]: [200, { images: [], group_documents: [], inherited: null, documents: [pdf] }] })
    const wrapper = mount(ArticleMedia, { props: { articleId, specifications: [{ name: 'Materiaal', value: 'Messing' }] }, attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('Materiaal:')
    expect(wrapper.text()).not.toContain('Kenmerken opzoeken')
    expect(wrapper.text()).not.toContain('Specificaties uit PDF lezen')
  })
})
