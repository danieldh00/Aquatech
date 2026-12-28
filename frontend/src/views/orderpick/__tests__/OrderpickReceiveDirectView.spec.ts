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

  describe('booking again and scanning on (TAK-0530)', () => {
    const second = '22222222-2222-4222-8222-222222222223'
    let answer: () => Promise<Response>
    let posts: { key: string | null; body: unknown }[]

    async function start() {
      posts = []
      vi.stubGlobal('fetch', vi.fn((input: RequestInfo | URL, init?: RequestInit) => {
        const url = urlOf(input)
        if (url.includes('/direct/suppliers')) return Promise.resolve(json({ data: [{ id: supplierId, name: 'Leverancier A' }] }))
        if (url.includes('/direct/article')) return Promise.resolve(json({ article: url.includes('code=B') ? { id: second, code: 'B', name: 'Buis', unit: 'm' } : { id: articleId, code: 'A', name: 'Koppeling', unit: 'stuk' } }))
        posts.push({ key: new Headers(init?.headers).get('Idempotency-Key'), body: JSON.parse(init?.body as string) })
        return answer()
      }))
      const wrapper = await mountView()
      const scan = async (code: string) => {
        await wrapper.find('input[aria-label="Scan artikel"]').setValue(code)
        await wrapper.find('form').trigger('submit')
        await flushPromises()
      }
      const book = async () => {
        await wrapper.findAll('button').find((button) => button.text() === 'Ontvangst boeken')?.trigger('click')
        await flushPromises()
      }
      await wrapper.find('select').setValue(supplierId)
      await scan('A')
      return { wrapper, scan, book, quantity: (code: string) => wrapper.find<HTMLInputElement>(`input[aria-label="Aantal ${code}"]`) }
    }

    it('keeps what was scanned while the receipt was being booked', async () => {
      let release: (() => void) | undefined
      answer = () => new Promise((resolve) => { release = () => { resolve(json({ number: 'ON2026-0001', pieces: '1', lines: 1 }, 201)) } })
      const { wrapper, scan, book, quantity } = await start()
      await book()
      await scan('A')
      await scan('B')
      release?.()
      await vi.waitFor(() => { expect(wrapper.text()).toContain('Ontvangen als ON2026-0001') })
      expect(quantity('A').element.value).toBe('1')
      expect(quantity('B').element.value).toBe('1')
    })

    it('says that the lost receipt was booked and keeps only what came after it', async () => {
      answer = () => Promise.reject(new TypeError('offline'))
      const { wrapper, scan, book, quantity } = await start()
      await book()
      answer = () => Promise.resolve(json({ message: 'De vorige ontvangst is al geboekt als ON2026-0001.', code: 'already_booked', number: 'ON2026-0001', lines: [{ article_id: articleId, quantity: '1' }] }, 409))
      await scan('B')
      await book()
      expect(wrapper.text()).toContain('De vorige ontvangst is al geboekt als ON2026-0001.')
      expect(quantity('A').exists()).toBe(false)
      expect(quantity('B').element.value).toBe('1')
      answer = () => Promise.resolve(json({ number: 'ON2026-0002', pieces: '1', lines: 1 }, 201))
      await book()
      expect(posts[1]?.key).toBe(posts[0]?.key)
      expect(posts[2]?.key).not.toBe(posts[0]?.key)
      expect(posts[2]?.body).toMatchObject({ lines: [{ article_id: second, quantity: '1' }] })
    })
  })
})
