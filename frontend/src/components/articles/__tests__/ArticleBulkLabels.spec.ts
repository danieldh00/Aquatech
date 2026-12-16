import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import ArticleBulkLabels from '../ArticleBulkLabels.vue'

const config = {
  templates: [{ key: 'groot', name: 'Groot', width_mm: 102, height_mm: 51, barcode: 'auto', show_name: true, show_code: true, show_price: true, price: 'incl' }],
  default_key: 'groot',
}
const ids = ['0193a1c2-7d4e-7f00-8a00-0000000000d1', '0193a1c2-7d4e-7f00-8a00-0000000000d2']

async function mountIt() {
  const wrapper = mount(ArticleBulkLabels, { props: { ids, open: false }, attachTo: document.body })
  await wrapper.setProps({ open: true })
  await flushPromises()
  return wrapper
}

describe('ArticleBulkLabels', () => {
  beforeEach(() => {
    HTMLDialogElement.prototype.showModal = vi.fn()
    HTMLDialogElement.prototype.close = vi.fn()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('loads the templates when it opens and refuses a wrong number', async () => {
    const calls = stubFetch({ 'GET /api/articles/label-templates': [200, config] })
    const wrapper = await mountIt()
    expect(wrapper.text()).toContain('2 artikelen gekozen')
    expect(wrapper.find('select').element).toHaveProperty('value', 'groot')
    await wrapper.find('input').setValue('0')
    await wrapper.find('form').trigger('submit')
    expect(wrapper.text()).toContain('Kies een aantal van 1 tot 500.')
    expect(calls).not.toContain('POST /api/articles/labels')
  })

  it('shows an error when the templates cannot be read', async () => {
    stubFetch({ 'GET /api/articles/label-templates': [500, { message: 'Stuk' }] })
    const wrapper = await mountIt()
    expect(wrapper.text()).toContain('Er ging iets mis')
    expect(wrapper.find('select').exists()).toBe(false)
  })

  it('opens the PDF in the opened tab and closes the dialog', async () => {
    stubFetch({ 'GET /api/articles/label-templates': [200, config] })
    const opened = { location: { href: '' }, close: vi.fn() }
    vi.stubGlobal('open', () => opened)
    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: () => 'blob:x', revokeObjectURL: vi.fn() }))
    const base = globalThis.fetch
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => (init?.method === 'POST'
      ? Promise.resolve(new Response('%PDF', { status: 200, headers: { 'Content-Disposition': 'inline; filename="e.pdf"' } }))
      : base(input, init)))
    const wrapper = await mountIt()
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(opened.location.href).toBe('blob:x')
    expect(wrapper.emitted("update:open")?.pop()).toEqual([false])
  })

  it('closes the opened tab and shows the refusal of the server', async () => {
    stubFetch({ 'GET /api/articles/label-templates': [200, config], 'POST /api/articles/labels': [422, { message: 'x', errors: { items: ['Geen geldige EAN.'] } }] })
    const close = vi.fn()
    vi.stubGlobal('open', () => ({ close }))
    const wrapper = await mountIt()
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Controleer de invoer.')
    expect(close).toHaveBeenCalled()
  })
})
