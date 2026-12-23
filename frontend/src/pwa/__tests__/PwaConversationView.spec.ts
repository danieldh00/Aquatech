import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { fakeApi, owner, routeFetcher, type Routes } from '@/__tests__/fake-api'
import { orderDetail, orderId, supplierId } from '@/__tests__/purchasing-fixtures'
import { refreshSession, resetSessionForTests } from '@/session'

import { pwaRoutes } from '../router'
import PwaConversationView from '../views/PwaConversationView.vue'

const recognizePath = 'POST /api/purchasing/conversations/recognize'
const savePath = 'POST /api/purchasing/conversations'
const eventId = '0193a1c2-7d4e-7f00-8a00-0000000000e2'

/** An open order of the supplier as the recognition gives it. */
function openOrder(extra: Record<string, unknown> = {}) {
  return {
    id: orderId,
    number: 'IO2026-0001',
    status: 'besteld',
    milestone: null,
    supplier_reference: null,
    dates: { confirmed_on: null, ready_on: null, shipped_on: null, expected_on: '2026-12-12' },
    mentioned: false,
    ...extra,
  }
}

/** Stubs fetch, keeping the request bodies per route. */
function stub(routes: Routes) {
  const calls: string[] = []
  const bodies: { key: string; body: unknown }[] = []
  const answer = routeFetcher(routes, calls)
  document.cookie = 'XSRF-TOKEN=test'
  vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
    const url = typeof input === 'string' ? input : input instanceof URL ? input.pathname : input.url
    if (typeof init?.body === 'string') bodies.push({ key: `${init.method ?? 'GET'} ${url}`, body: JSON.parse(init.body) })
    return answer(input, init)
  })
  return { calls, bodies }
}

async function mountConversation(rights: string[], routes: Routes, query: Record<string, string> = {}) {
  resetSessionForTests()
  await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, rights: [...owner.rights.filter((right) => !right.startsWith('mobiel.')), ...rights], modules: {} }] }))
  const stubbed = stub(routes)
  const router = createRouter({ history: createMemoryHistory(), routes: pwaRoutes })
  await router.push({ name: 'pwa-conversation', query })
  await router.isReady()
  const wrapper = mount(PwaConversationView, { attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  return { wrapper, router, ...stubbed }
}

function button(wrapper: ReturnType<typeof mount>, text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text().startsWith(text))
  if (found === undefined) throw new Error(`button "${text}" not found`)
  return found
}

describe('PwaConversationView', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('takes a message shared from WhatsApp, proposes supplier, order and date, and saves it on the order', async () => {
    const { wrapper, router, bodies } = await mountConversation(
      ['mobiel.app', 'mobiel.inkoop'],
      {
        [recognizePath]: [200, { suppliers: [{ id: supplierId, name: 'Groothandel Noord', reasons: ['telefoon'], orders: [openOrder()] }] }],
        [savePath]: [201, { id: eventId, supplier_id: supplierId, purchase_order_id: orderId }],
      },
      { text: '[16-12-2026 10:15] Kees: de pompen komen 18-12-2026 binnen' },
    )

    expect((wrapper.get('textarea').element).value).toContain('de pompen komen')
    expect(bodies[0]).toEqual({ key: recognizePath, body: { text: '[16-12-2026 10:15] Kees: de pompen komen 18-12-2026 binnen' } })
    expect(wrapper.text()).toContain('Groothandel Noord')
    expect(wrapper.text()).toContain('telefoonnummer')
    // The only open order is proposed; the date is proposed as arrival, with the current arrival next to it.
    expect((wrapper.get(`input[name="order"][value="${orderId}"]`).element as HTMLInputElement).checked).toBe(true)
    expect(wrapper.text()).toContain('Aankomst nu 12 dec 2026')

    await button(wrapper, 'Opslaan').trigger('click')
    await flushPromises()
    expect(bodies.find((entry) => entry.key === savePath)?.body).toMatchObject({
      supplier_id: supplierId,
      purchase_order_id: orderId,
      topic: 'nieuwe_datum',
      channel: 'whatsapp',
      dates: { expected_on: '2026-12-18' },
    })
    await vi.waitFor(() => {
      expect(router.currentRoute.value.name).toBe('pwa-order')
    })
  })

  it('saves on the supplier only when no order is chosen, without dates', async () => {
    const { wrapper, bodies } = await mountConversation(
      ['mobiel.app', 'mobiel.inkoop'],
      {
        [recognizePath]: [200, { suppliers: [{ id: supplierId, name: 'Groothandel Noord', reasons: ['naam'], orders: [openOrder(), openOrder({ id: '0193a1c2-7d4e-7f00-8a00-0000000f0009', number: 'IO2026-0002' })] }] }],
        [savePath]: [201, { id: eventId, supplier_id: supplierId, purchase_order_id: null }],
      },
      { text: 'Groothandel Noord: prijs wordt € 12,50 vanaf 1-1-2027' },
    )

    // Two open orders and none named: nothing is picked for the user, so the line goes on the supplier.
    expect((wrapper.get('input[name="order"][value=""]').element as HTMLInputElement).checked).toBe(true)
    expect(wrapper.text()).not.toContain('Datums in het gesprek')

    await button(wrapper, 'Opslaan').trigger('click')
    await flushPromises()
    expect(bodies.find((entry) => entry.key === savePath)?.body).toMatchObject({ purchase_order_id: null, dates: {} })
    expect(wrapper.text()).toContain('Vastgelegd bij Groothandel Noord.')
  })

  it('opened from an order, the order and its supplier are chosen', async () => {
    const { wrapper, bodies } = await mountConversation(
      ['mobiel.app', 'mobiel.inkoop'],
      {
        [`GET /api/purchasing/orders/${orderId}`]: [200, orderDetail({ status: 'besteld' })],
        [recognizePath]: [200, { suppliers: [{ id: supplierId, name: 'Groothandel Noord', reasons: ['gekozen'], orders: [openOrder(), openOrder({ id: '0193a1c2-7d4e-7f00-8a00-0000000f0009', number: 'IO2026-0002' })] }] }],
      },
      { order: orderId },
    )

    expect(bodies[0]).toEqual({ key: recognizePath, body: { text: '', supplier_id: supplierId } })
    expect((wrapper.get(`input[name="order"][value="${orderId}"]`).element as HTMLInputElement).checked).toBe(true)
    // Nothing typed yet: saving waits for the text.
    expect(button(wrapper, 'Opslaan').attributes('disabled')).toBeDefined()
  })

  it('keeps the chosen supplier and order while the text is typed', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
    const other = { id: '0193a1c2-7d4e-7f00-8a00-0000000e0009', name: 'Zuid', reasons: ['naam'], orders: [] }
    const second = openOrder({ id: '0193a1c2-7d4e-7f00-8a00-0000000f0009', number: 'IO2026-0002' })
    const { wrapper, bodies } = await mountConversation(
      ['mobiel.app', 'mobiel.inkoop'],
      { [`GET /api/purchasing/orders/${orderId}`]: [200, orderDetail({ status: 'besteld' })] },
      { order: orderId },
    )
    const answer = globalThis.fetch
    // Like the server: without a chosen supplier only the ones the text points at.
    vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
      if (typeof input !== 'string' || !input.endsWith('/recognize')) return answer(input, init)
      const body = JSON.parse(init?.body as string) as { supplier_id?: string }
      bodies.push({ key: recognizePath, body })
      const chosen = { id: supplierId, name: 'Groothandel Noord', reasons: ['gekozen'], orders: [openOrder(), second] }
      return Promise.resolve(new Response(JSON.stringify({ suppliers: body.supplier_id === undefined ? [other] : [chosen, other] }), { status: 200 }))
    })
    wrapper.unmount()
    const router = createRouter({ history: createMemoryHistory(), routes: pwaRoutes })
    await router.push({ name: 'pwa-conversation', query: { order: orderId } })
    const view = mount(PwaConversationView, { attachTo: document.body, global: { plugins: [router] } })
    await flushPromises()
    await view.get('textarea').setValue('Zuid: goederen klaar vrijdag')
    await vi.advanceTimersByTimeAsync(400)
    await flushPromises()
    expect(bodies[bodies.length - 1]?.body).toEqual({ text: 'Zuid: goederen klaar vrijdag', supplier_id: supplierId })
    expect(view.get<HTMLInputElement>(`input[name="order"][value="${orderId}"]`).element.checked).toBe(true)

    // "Alleen leverancier" chosen by hand stays as well.
    await view.get('input[name="order"][value=""]').setValue(true)
    await view.get('textarea').setValue('Zuid: goederen klaar maandag')
    await vi.advanceTimersByTimeAsync(400)
    await flushPromises()
    expect(view.get<HTMLInputElement>('input[name="order"][value=""]').element.checked).toBe(true)
    vi.useRealTimers()
  })

  it('without the right of the app part, it says so and asks nothing', async () => {
    const { wrapper, calls } = await mountConversation(['mobiel.app'], {}, { text: 'hoi' })

    expect(wrapper.text()).toContain('geen toegang')
    expect(calls).toEqual([])
  })
})
