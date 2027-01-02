import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import ArticleRelated from '../ArticleRelated.vue'
import { article, ids } from './fixtures'

const other = '0193a1c2-7d4e-7f00-8a00-0000000000b1'
const third = '0193a1c2-7d4e-7f00-8a00-0000000000b2'

interface Call { method: string; path: string; body: unknown }

/** Answers the list, a search and the save; records every call. */
function stubApi(options: { list?: unknown; listStatus?: number; search?: unknown[]; max?: number; saveStatus?: number } = {}): Call[] {
  const calls: Call[] = []
  document.cookie = 'XSRF-TOKEN=test'
  vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
    const path = typeof input === 'string' ? input : input instanceof URL ? input.pathname + input.search : input.url
    const method = init?.method ?? 'GET'
    const raw = init?.body
    calls.push({ method, path, body: typeof raw === 'string' ? JSON.parse(raw) : undefined })
    if (path.startsWith('/api/articles?')) {
      const data = options.search ?? []
      return Promise.resolve(new Response(JSON.stringify({ data, total: data.length, page: 1, per_page: 10 }), { status: 200 }))
    }
    if (method === 'PUT') {
      const body = typeof raw === 'string' ? (JSON.parse(raw) as { related: string[] }) : { related: [] }
      if (options.saveStatus === 422) return Promise.resolve(new Response(JSON.stringify({ message: 'Fout', errors: { related: ['Een artikel past niet bij zichzelf.'] } }), { status: 422 }))
      return Promise.resolve(new Response(JSON.stringify({ related: body.related.map((id) => ({ id, code: 'X', name: 'Saved', archived: false })), max: options.max ?? 8 }), { status: 200 }))
    }
    const status = options.listStatus ?? 200
    return Promise.resolve(new Response(JSON.stringify(status === 200 ? (options.list ?? { related: [], max: options.max ?? 8 }) : { message: 'Kapot' }), { status }))
  })
  return calls
}

function hit(id: string, code: string, extra: Record<string, unknown> = {}) {
  return { ...article({ id, code, name: `Naam ${code}` }), ...extra }
}

describe('ArticleRelated', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('shows the list, removes one and saves the order', async () => {
    const calls = stubApi({ list: { related: [{ id: other, code: 'B-1', name: 'Bij', archived: true }, { id: third, code: 'C-1', name: 'Ook', archived: false }], max: 8 } })
    const wrapper = mount(ArticleRelated, { props: { articleId: ids.article }, attachTo: document.body })
    await flushPromises()
    expect(wrapper.text()).toContain('(gearchiveerd)')
    // One way only (TAK-0690): the explanation may not promise the other direction.
    expect(wrapper.html()).toContain('op de pagina van dit artikel')
    await wrapper.get('button[aria-label="B-1 verwijderen"]').trigger('click')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls[calls.length - 1]).toEqual({ method: 'PUT', path: `/api/articles/${ids.article}/related`, body: { related: [third] } })
    expect(wrapper.text()).toContain('De Past bij-lijst is opgeslagen.')
  })

  it('searches, hides sub-articles, itself and chosen ones, and adds up to the maximum', async () => {
    stubApi({
      max: 1,
      search: [hit(ids.article, 'SELF'), hit(other, 'B-1'), hit(third, 'SUB', { group_id: ids.group })],
    })
    const wrapper = mount(ArticleRelated, { props: { articleId: ids.article }, attachTo: document.body })
    await flushPromises()
    await wrapper.get('input').setValue('  ')
    await wrapper.get('input').trigger('keydown.enter')
    await wrapper.get('input').setValue('B')
    await wrapper.get('input').trigger('keydown.enter')
    await flushPromises()
    const found = wrapper.findAll('.related__found button')
    expect(found).toHaveLength(1)
    await found[0]?.trigger('click')
    expect(wrapper.findAll('.related__item')).toHaveLength(1)
    expect(wrapper.find('.related__found').exists()).toBe(false)
  })

  it('does not add past the maximum', async () => {
    stubApi({ max: 1, list: { related: [{ id: third, code: 'C-1', name: 'Ook', archived: false }], max: 1 }, search: [hit(other, 'B-1')] })
    const wrapper = mount(ArticleRelated, { props: { articleId: ids.article }, attachTo: document.body })
    await flushPromises()
    await wrapper.get('input').setValue('B')
    await wrapper.findAll('button').find((button) => button.text() === 'Zoeken')?.trigger('click')
    await flushPromises()
    const button = wrapper.get('.related__found button')
    expect(button.attributes('disabled')).toBeDefined()
    ;(button.element as HTMLButtonElement).disabled = false
    await button.trigger('click')
    expect(wrapper.findAll('.related__item')).toHaveLength(1)
  })

  it('tells when nothing can be added', async () => {
    stubApi({ search: [] })
    const wrapper = mount(ArticleRelated, { props: { articleId: ids.article }, attachTo: document.body })
    await flushPromises()
    await wrapper.get('input').setValue('zzz')
    await wrapper.get('input').trigger('keydown.enter')
    await flushPromises()
    expect(wrapper.text()).toContain('Geen artikel gevonden')
  })

  it('shows a load error and a save error', async () => {
    stubApi({ listStatus: 500 })
    const broken = mount(ArticleRelated, { props: { articleId: ids.article }, attachTo: document.body })
    await flushPromises()
    expect(broken.text()).toContain('kon niet worden geladen')

    stubApi({ saveStatus: 422 })
    const wrapper = mount(ArticleRelated, { props: { articleId: ids.article }, attachTo: document.body })
    await flushPromises()
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('past niet bij zichzelf')
  })
})
