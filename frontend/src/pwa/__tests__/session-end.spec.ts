import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { owner, signIn } from '@/__tests__/fake-api'
import { noConnection, serve } from '@/__tests__/json-server'
import { createApiClient } from '@/api/http'
import { session } from '@/session'

import { keepPushInStep, pausePush } from '../push'
import PwaUpdateBanner from '../PwaUpdateBanner.vue'
import { leaveWhenSessionEnds } from '../session-end'

/** The app stays open for days: an ended session, a new release and signing out with notifications on (Melding: TAK-0393). */
describe('a mobile app that stays open', () => {
  beforeEach(async () => {
    localStorage.clear()
    await signIn()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    vi.useRealTimers()
  })

  it('goes to the sign-in and back to the same screen when the session has ended', async () => {
    const replace = vi.fn()
    const client = createApiClient({ readCookies: () => 'XSRF-TOKEN=test', fetcher: () => Promise.resolve(new Response(JSON.stringify({ message: 'Unauthenticated.' }), { status: 401 })) })
    leaveWhenSessionEnds(client, { pathname: '/pwa/planning', search: '?dag=1', replace })
    localStorage.setItem('aquatech_offline_x', '1')
    await client.request('/api/workorders').catch(() => undefined)
    expect(replace).toHaveBeenCalledWith('/app/inloggen?terug=%2Fpwa%2Fplanning%3Fdag%3D1')
    expect(session.user).toBeNull()
    expect(localStorage.getItem('aquatech_offline_x')).toBeNull()
  })

  it('loads a release that was noticed during use when the app comes back to the foreground', async () => {
    vi.useFakeTimers({ toFake: ['setInterval', 'clearInterval'] })
    const reload = vi.fn()
    vi.stubGlobal('location', { reload, pathname: '/pwa/', search: '' })
    let release = '1.0.0'
    serve({ 'GET /api/release': () => ({ version: release }) })
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { render: () => null } }] })
    const wrapper = mount(PwaUpdateBanner, { global: { plugins: [router] } })
    await flushPromises()
    release = '1.0.1'
    vi.advanceTimersByTime(10 * 60 * 1000)
    await flushPromises()
    expect(reload).not.toHaveBeenCalled()
    document.dispatchEvent(new Event('visibilitychange'))
    expect(reload).toHaveBeenCalledTimes(1)
    wrapper.unmount()
  })

  describe('notifications', () => {
    const subscription = { endpoint: 'https://push.example/1', options: { applicationServerKey: null }, toJSON: () => ({ endpoint: 'https://push.example/1', keys: { p256dh: 'a', auth: 'b' } }), unsubscribe: vi.fn(() => { current = null; return Promise.resolve(true) }) }
    let current: typeof subscription | null = null
    const subscribe = vi.fn(() => { current = subscription; return Promise.resolve(subscription) })

    beforeEach(() => {
      current = subscription
      subscribe.mockClear()
      subscription.unsubscribe.mockClear()
      vi.stubGlobal('PushManager', () => undefined)
      vi.stubGlobal('Notification', { permission: 'granted' })
      const worker = Promise.resolve({ pushManager: { getSubscription: () => Promise.resolve(current), subscribe } })
      Object.defineProperty(navigator, 'serviceWorker', { configurable: true, value: { ready: worker, getRegistration: () => worker } })
    })

    afterEach(() => { Reflect.deleteProperty(navigator, 'serviceWorker') })

    it('stops them on signing out, and brings them back for the same user only', async () => {
      const calls = serve({ 'GET /api/push': () => ({ on: true, public_key: 'AQID', quiet: false, devices: 0, topics: [] }), 'DELETE /api/push/subscriptions': () => ({}), 'POST /api/push/subscriptions': () => ({ devices: 1 }) })
      await pausePush(owner.id)
      expect(subscription.unsubscribe).toHaveBeenCalledTimes(1)
      expect(calls.some((call) => call.method === 'DELETE' && call.path === '/api/push/subscriptions')).toBe(true)

      await keepPushInStep('0193a1c2-7d4e-7f00-8a00-000000000099')
      expect(subscribe).not.toHaveBeenCalled()

      current = subscription
      await pausePush(owner.id)
      await keepPushInStep(owner.id)
      expect(subscribe).toHaveBeenCalledTimes(1)
    })

    it('tries again at the next open when turning them on again fails', async () => {
      let online = true
      serve({ 'GET /api/push': () => (online ? { on: true, public_key: 'AQID', quiet: false, devices: 0, topics: [] } : noConnection()), 'DELETE /api/push/subscriptions': () => ({}), 'POST /api/push/subscriptions': () => ({ devices: 1 }) })
      await pausePush(owner.id)
      online = false
      await keepPushInStep(owner.id)
      expect(subscribe).not.toHaveBeenCalled()
      online = true
      await keepPushInStep(owner.id)
      expect(subscribe).toHaveBeenCalledTimes(1)
    })

    it('never keeps the user signed in when the push service does not answer', async () => {
      vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
      serve({ 'DELETE /api/push/subscriptions': () => noConnection() })
      subscription.unsubscribe.mockImplementationOnce(() => new Promise(() => undefined))
      const done = vi.fn()
      void pausePush(owner.id).then(done)
      await vi.advanceTimersByTimeAsync(3000)
      expect(done).toHaveBeenCalled()
    })
  })
})
