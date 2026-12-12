import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import type { Article } from '@/api/articles'

import ArticleLabels from '../ArticleLabels.vue'
import { article } from './fixtures'

const config = {
  templates: [
    { key: 'klein', name: 'Klein', width_mm: 57, height_mm: 32, barcode: 'auto', show_name: true, show_code: true, show_price: true, price: 'incl' },
    { key: 'groot', name: 'Groot', width_mm: 102, height_mm: 51, barcode: 'auto', show_name: true, show_code: true, show_price: true, price: 'incl' },
  ],
  default_key: 'groot',
}

async function mountIt(routes: Routes = {}, value: Record<string, unknown> = {}) {
  const calls = stubFetch({ 'GET /api/articles/label-templates': [200, config], ...routes })
  const wrapper = mount(ArticleLabels, { props: { article: article(value) as unknown as Article }, attachTo: document.body })
  await flushPromises()
  return { wrapper, calls }
}

describe('ArticleLabels', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('offers the templates with the default chosen', async () => {
    const { wrapper } = await mountIt()
    const select = wrapper.get('select')
    expect(select.findAll('option').map((option) => option.text())).toEqual(['Klein (57 × 32 mm)', 'Groot (102 × 51 mm)'])
    expect(select.element).toHaveProperty('value', 'groot')
  })

  it('shows nothing for an article group', async () => {
    const { wrapper, calls } = await mountIt({}, { is_group: true })
    expect(wrapper.find('form').exists()).toBe(false)
    expect(calls).toContain('GET /api/articles/label-templates')
  })

  it('checks the number before asking for the PDF', async () => {
    const { wrapper, calls } = await mountIt()
    await wrapper.get('input').setValue('0')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Kies een aantal van 1 tot 500.')
    expect(calls).not.toContain('POST /api/articles/labels')
  })

  it('shows what the server refuses', async () => {
    const { wrapper } = await mountIt({ 'POST /api/articles/labels': [422, { message: 'x', errors: { items: ['Niet af te drukken: KBI.25: geen geldige EAN.'] } }] })
    const close = vi.fn()
    vi.stubGlobal('open', () => ({ close }))
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Niet af te drukken: KBI.25: geen geldige EAN.')
    expect(close).toHaveBeenCalled()
  })

  it('opens the PDF in the tab it opened', async () => {
    const calls = stubFetch({ 'GET /api/articles/label-templates': [200, config] })
    const opened = { location: { href: '' }, close: vi.fn() }
    vi.stubGlobal('open', () => opened)
    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: () => 'blob:etiketten', revokeObjectURL: vi.fn() }))
    const pdf = new Response('%PDF', { status: 200, headers: { 'Content-Disposition': 'inline; filename="etiketten.pdf"' } })
    const base = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (init?.method === 'POST') {
        calls.push(`POST body ${typeof init.body === 'string' ? init.body : ''}`)
        return Promise.resolve(pdf)
      }
      return base(input, init)
    })
    const wrapper = mount(ArticleLabels, { props: { article: article() as unknown as Article }, attachTo: document.body })
    await flushPromises()
    await wrapper.get('input').setValue('3')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(opened.location.href).toBe('blob:etiketten')
    expect(calls.some((call) => call.includes('"qty":3') && call.includes('"template":"groot"'))).toBe(true)
  })
})
