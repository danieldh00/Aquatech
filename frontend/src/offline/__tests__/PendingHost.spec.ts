import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { owner, signIn } from '@/__tests__/fake-api'
import { noConnection, serve } from '@/__tests__/json-server'
import { WORK_ORDER_ID as ID, workOrderDetail } from '@/__tests__/work-order-fixtures'
import { ApiError } from '@/api/errors'

import { keepBooking } from '../pending'
import PendingHost from '../PendingHost.vue'
import { queuedBookings } from '../werkorders-offline'

/** The code of the list can only be fetched with a connection: `/app/` has no service worker (Melding: TAK-0542). */
const network = vi.hoisted(() => ({ online: true }))
vi.mock('../PendingWork.vue', async (original) => {
  if (!network.online) throw new TypeError('Failed to fetch dynamically imported module')
  return await original()
})

beforeEach(async () => {
  localStorage.clear()
  await signIn()
})
afterEach(() => {
  network.online = true
  vi.unstubAllGlobals()
})

it('shows and sends work that was queued after the connection was lost', async () => {
  const route = `POST /api/workorders/${ID}/hours`
  serve({ [route]: noConnection })
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { render: () => null } }] })
  const wrapper = mount(PendingHost, { global: { plugins: [router] } })
  await vi.dynamicImportSettled()

  network.online = false
  expect(keepBooking(new ApiError('offline', 0, 'Geen verbinding.'), { kind: 'hours', clientId: '0193a1c2-7d4e-7f00-8a00-0000000e0001', workOrderId: ID, workOrderNumber: 'WO-2026-0001', input: { work_date: '2026-12-14', minutes: 60, kind: 'werk' } })).toBe(true)
  await vi.dynamicImportSettled()
  await flushPromises()
  expect(wrapper.text()).toContain('Wacht op verbinding: 1')

  const calls = serve({ [route]: () => workOrderDetail().hours[0] })
  window.dispatchEvent(new Event('online'))
  await flushPromises()
  expect(calls).toHaveLength(1)
  expect(queuedBookings(owner.id)).toHaveLength(0)
  wrapper.unmount()
})
