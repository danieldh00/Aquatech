import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import { pwaActions } from '../in-pwa'
import PwaPushView from '../views/PwaPushView.vue'

const state = { on: true, public_key: 'x', quiet: false, devices: 1, topics: [] }

afterEach(() => vi.unstubAllGlobals())

/** Melding: TAK-0666: it said "verstuurd" while nothing could arrive. */
it.each([
  [{ phones: 1, problems: [] }, 'Proefmelding verstuurd', 'niet bereiken'],
  [{ phones: 0, problems: ['De server kan de meldingsdienst niet bereiken.'] }, 'niet bereiken', 'Proefmelding verstuurd'],
  [{ phones: 0, problems: [] }, 'Er is geen telefoon met meldingen aan.', 'Proefmelding verstuurd'],
])('says whether the test notification went out: %o', async (answer, shown, hidden) => {
  stubFetch({ 'GET /api/push': [200, state], 'POST /api/push/test': [200, answer] })
  const wrapper = mount(PwaPushView)
  await flushPromises()
  await wrapper.get('button').trigger('click')
  await flushPromises()
  expect(wrapper.text()).toContain(shown)
  expect(wrapper.text()).not.toContain(hidden)
})

it('says why the server refuses a browser', async () => {
  const subscription = { unsubscribe: () => Promise.resolve(true), options: { applicationServerKey: null }, toJSON: () => ({ endpoint: 'https://push.example/1', keys: { p256dh: 'p', auth: 'a' } }) }
  Object.defineProperty(navigator, 'serviceWorker', { configurable: true, value: { ready: Promise.resolve({ pushManager: { getSubscription: () => Promise.resolve(null), subscribe: () => Promise.resolve(subscription) } }) } })
  document.cookie = 'XSRF-TOKEN=test'
  vi.stubGlobal('PushManager', Object)
  vi.stubGlobal('Notification', { permission: 'granted' })
  stubFetch({
    'GET /api/push': [200, { ...state, public_key: 'AQID', devices: 0 }],
    'POST /api/push/subscriptions': [422, { message: 'x', errors: { endpoint: ['Meldingen werken niet in Edge op een computer.'] } }],
  })
  const wrapper = mount(PwaPushView)
  await flushPromises()
  pwaActions.value.find((action) => action.label === 'Meldingen aanzetten')?.run?.()
  await flushPromises()
  expect(wrapper.text()).toContain('Meldingen werken niet in Edge op een computer.')
  Reflect.deleteProperty(navigator, 'serviceWorker')
})
