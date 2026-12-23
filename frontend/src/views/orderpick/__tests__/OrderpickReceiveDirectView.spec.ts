import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import OrderpickReceiveDirectView from '../OrderpickReceiveDirectView.vue'
import { signIn } from '@/__tests__/fake-api'

const supplierId = '11111111-1111-4111-8111-111111111111'
const articleId = '22222222-2222-4222-8222-222222222222'

function json(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } })
}

function urlOf(input: RequestInfo | URL): string {
  if (typeof input === 'string') return input
  return input instanceof URL ? input.href : input.url
}

async function mountView() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: { template: '<div />' } },
      { path: '/orderpick', name: 'orderpick', component: { template: '<div />' } },
      { path: '/orderpick/ontvangen', name: 'orderpick-receive', component: { template: '<div />' } },
      { path: '/orderpick/tellen', name: 'orderpick-count', component: { template: '<div />' } },
    ],
  })
  await router.push('/')
  const wrapper = mount(OrderpickReceiveDirectView, { global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

document.cookie = 'XSRF-TOKEN=test'

beforeEach(() => signIn())

afterEach(() => { vi.unstubAllGlobals() })

describe('OrderpickReceiveDirectView', () => {
  it('scans an article and books the receipt', async () => {
    const calls: { url: string; body: string }[] = []
    vi.stubGlobal('fetch', vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
      const url = urlOf(input)
      const body = typeof init?.body === 'string' ? init.body : input instanceof Request ? await input.clone().text() : ''
      calls.push({ url, body })
      if (url.includes('/direct/suppliers')) return json({ data: [{ id: supplierId, name: 'Leverancier A' }] })
      if (url.includes('/direct/article')) return json({ article: { id: articleId, code: 'UD.KBI.20', name: 'Koppeling', unit: 'stuk' } })
      return json({ number: 'ON2026-0001', pieces: '3', lines: 1 }, 201)
    }))
    const wrapper = await mountView()
    await wrapper.find('select').setValue(supplierId)
    await wrapper.find('input[aria-label="Scan artikel"]').setValue('UD.KBI.20')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Koppeling')
    await wrapper.find('input[aria-label="Aantal UD.KBI.20"]').setValue('3')
    const book = wrapper.findAll('button').find((button) => button.text() === 'Ontvangst boeken')
    await book?.trigger('click')
    await vi.waitFor(() => { expect(wrapper.text()).toContain('Ontvangen als ON2026-0001') })
    const post = calls.find((call) => call.body.includes('supplier_id'))
    expect(JSON.parse(post?.body ?? '{}')).toMatchObject({ supplier_id: supplierId, lines: [{ article_id: articleId, quantity: '3' }] })
    expect(wrapper.text()).toContain('Ontvangen als ON2026-0001')
  })

  it('shows unknown articles and keeps the button disabled without lines', async () => {
    vi.stubGlobal('fetch', vi.fn((input: RequestInfo | URL) => Promise.resolve(urlOf(input).includes('/direct/suppliers') ? json({ data: [] }) : json({ article: null }))))
    const wrapper = await mountView()
    await wrapper.find('input[aria-label="Scan artikel"]').setValue('999')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('Onbekend artikel: 999')
    const book = wrapper.findAll('button').find((button) => button.text() === 'Ontvangst boeken')
    expect(book?.attributes('disabled')).toBeDefined()
  })

  it('says why the camera does not open', async () => {
    Object.defineProperty(navigator, 'mediaDevices', { configurable: true, value: { getUserMedia: vi.fn().mockRejectedValue(new Error('denied')) } })
    vi.stubGlobal('fetch', vi.fn(() => Promise.resolve(json({ data: [] }))))
    const wrapper = await mountView()
    await wrapper.findAll('button').find((button) => button.text() === 'Camera')?.trigger('click')
    await flushPromises()
    expect(wrapper.get('[role="alert"]').text()).toContain('De camera kon niet worden geopend')
    Reflect.deleteProperty(navigator, 'mediaDevices')
  })
})
