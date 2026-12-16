import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { fakeApi, owner, routeFetcher, type Routes } from '@/__tests__/fake-api'
import { orderDetail, orderId } from '@/__tests__/purchasing-fixtures'
import { refreshSession, resetSessionForTests } from '@/session'

import { pwaRoutes } from '../router'
import PwaOrderView from '../views/PwaOrderView.vue'

const timelinePath = `/api/purchasing/orders/${orderId}/timeline`
const milestonePath = `/api/purchasing/orders/${orderId}/milestone`
const datesPath = `/api/purchasing/orders/${orderId}/dates`
const eventId = '0193a1c2-7d4e-7f00-8a00-0000000000e1'

/** A timeline as the API gives it, with the given dates and logbook lines. */
function timeline(overrides: Record<string, unknown> = {}) {
  return {
    order_id: orderId,
    status: 'besteld',
    milestone: null,
    dates: { confirmed_on: null, ready_on: null, shipped_on: null, expected_on: '2026-12-12' },
    events: [],
    ...overrides,
  }
}

/** Stubs fetch, keeping the request bodies. */
function stub(routes: Routes) {
  const calls: string[] = []
  const bodies: unknown[] = []
  const answer = routeFetcher(routes, calls)
  document.cookie = 'XSRF-TOKEN=test'
  vi.stubGlobal('fetch', (input: RequestInfo | URL, init?: RequestInit) => {
    if (typeof init?.body === 'string') bodies.push(JSON.parse(init.body))
    return answer(input, init)
  })
  return { calls, bodies }
}

async function mountOrder(rights: string[], routes: Routes) {
  resetSessionForTests()
  await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, rights: [...owner.rights, ...rights], modules: {} }] }))
  const calls = stub({ [`GET /api/purchasing/orders/${orderId}`]: [200, orderDetail({ status: 'besteld' })], ...routes })
  const router = createRouter({ history: createMemoryHistory(), routes: pwaRoutes })
  await router.push({ name: 'pwa-order', params: { id: orderId } })
  await router.isReady()
  // The action bar of the app shell, where the screen puts its main actions.
  const slot = document.createElement('div')
  slot.id = 'pwa-action-slot'
  document.body.appendChild(slot)
  const wrapper = mount(PwaOrderView, { props: { id: orderId }, attachTo: document.body, global: { plugins: [router] } })
  await flushPromises()
  return { wrapper, ...calls }
}

function button(wrapper: ReturnType<typeof mount>, text: string) {
  const found = wrapper.findAll('button').find((candidate) => candidate.text().startsWith(text))
  if (found === undefined) throw new Error(`button "${text}" not found`)
  return found
}

describe('PwaOrderView', () => {
  beforeEach(() => {
    resetSessionForTests()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  it('says so and asks nothing without the right Mobiele app: inkoop', async () => {
    const { wrapper, calls } = await mountOrder(['pwa', 'voorraad'], {})
    expect(wrapper.text()).toContain('geen toegang tot inkoop')
    expect(calls).toEqual([])
  })

  it('presses a status button with one tap and shows the new date', async () => {
    const { wrapper, calls, bodies } = await mountOrder(['pwa', 'voorraad', 'pwa.inkoop'], {
      [`GET ${timelinePath}`]: [200, timeline()],
      [`POST ${milestonePath}`]: [200, timeline({ milestone: 'bevestigd', dates: { confirmed_on: '2026-12-16', ready_on: null, shipped_on: null, expected_on: '2026-12-12' } })],
    })
    await button(wrapper, 'Bevestigd').trigger('click')
    await flushPromises()
    expect(calls).toContain(`POST ${milestonePath}`)
    expect(bodies).toContainEqual({ milestone: 'bevestigd' })
    expect(button(wrapper, 'Bevestigd').attributes('aria-pressed')).toBe('true')
    expect(button(wrapper, 'Gereed').attributes('aria-pressed')).toBe('false')
  })

  it('saves a new date from the supplier and shows the old one in the logbook', async () => {
    const { wrapper, bodies } = await mountOrder(['pwa', 'voorraad', 'pwa.inkoop'], {
      [`GET ${timelinePath}`]: [200, timeline()],
      [`PUT ${datesPath}`]: [200, timeline({
        dates: { confirmed_on: null, ready_on: null, shipped_on: null, expected_on: '2026-12-18' },
        events: [{ id: eventId, kind: 'datums', topic: '', channel: '', body: 'Belde net', changes: [{ field: 'expected_on', from: '2026-12-12', to: '2026-12-18' }], occurred_at: '2026-12-16T10:00:00Z', by: 'Eigenaar' }],
      })],
    })
    const action = [...document.querySelectorAll<HTMLButtonElement>('#pwa-action-slot button')].find((candidate) => candidate.textContent.trim() === 'Nieuwe datum')
    expect(action).toBeDefined()
    action?.click()
    await flushPromises()
    await wrapper.get('input[type="date"]').setValue('2026-12-18')
    await wrapper.get('textarea').setValue('Belde net')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(bodies).toContainEqual({ dates: { expected_on: '2026-12-18' }, note: 'Belde net' })
    expect(wrapper.text()).toContain('was 12 dec 2026')
    expect(wrapper.text()).toContain('Eigenaar')
  })

  it('offers no status buttons for an order that is in completely', async () => {
    const { wrapper } = await mountOrder(['pwa', 'voorraad', 'pwa.inkoop'], {
      [`GET ${timelinePath}`]: [200, timeline({ status: 'ontvangen' })],
    })
    expect(button(wrapper, 'Bevestigd').attributes('disabled')).toBeDefined()
    expect(wrapper.text()).not.toContain('Nieuwe datum van leverancier')
  })

  it('shows a photo of the packing slip in the logbook with its thumbnail', async () => {
    const photoId = '0193a1c2-7d4e-7f00-8a00-0000000000f1'
    const { wrapper } = await mountOrder(['pwa', 'voorraad', 'pwa.inkoop'], {
      [`GET ${timelinePath}`]: [200, timeline({
        events: [{ id: eventId, kind: 'foto', topic: 'schade', channel: '', body: 'Doos ingedeukt', changes: [], occurred_at: '2026-12-16T10:00:00Z', by: 'Piet', photo_id: photoId }],
      })],
      [`GET /api/purchasing/orders/${orderId}/photos`]: [200, { data: [], max: 50, kinds: { pakbon: 'Pakbon', cmr: 'CMR', schade: 'Schade' } }],
    })
    expect(wrapper.text()).toContain('Foto · Schade')
    expect(wrapper.text()).toContain('Doos ingedeukt')
    const thumb = wrapper.get('.pwa-log-photo img')
    expect(thumb.attributes('src')).toBe(`/api/purchasing/orders/${orderId}/photos/${photoId}?thumb=1`)
    expect(button(wrapper, 'Pakbon / CMR').exists()).toBe(true)
    expect(button(wrapper, 'Schade + foto').exists()).toBe(true)
  })
})
