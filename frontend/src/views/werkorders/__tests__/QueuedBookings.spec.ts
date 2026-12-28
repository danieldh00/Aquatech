import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { owner, signIn } from '@/__tests__/fake-api'
import { noConnection, serve } from '@/__tests__/json-server'
import { WORK_ORDER_ID as ID, workOrderDetail } from '@/__tests__/work-order-fixtures'
import { enqueueBooking, queuedBookings } from '@/offline/werkorders-offline'

import QueuedBookings from '../QueuedBookings.vue'

/** Bookings that are still on the device, on the start screens (Melding: TAK-0534). */
const route = `POST /api/workorders/${ID}/hours`

async function mountCard() {
  const empty = { render: () => null }
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: empty }, { path: '/werkorders/:id', name: 'workorder', component: empty }] })
  const wrapper = mount(QueuedBookings, { props: { workOrderRoute: 'workorder' }, global: { plugins: [router] } })
  await flushPromises()
  return wrapper
}

describe('bookings on the device', () => {
  beforeEach(async () => {
    localStorage.clear()
    await signIn()
    enqueueBooking(owner.id, { kind: 'hours', clientId: '0193a1c2-7d4e-7f00-8a00-0000000e0001', workOrderId: ID, workOrderNumber: 'WO-2026-0001', input: { work_date: '2026-12-14', minutes: 60, kind: 'werk' }, queuedAt: '2026-12-14T09:00:00Z' })
  })

  afterEach(() => { vi.unstubAllGlobals() })

  it('names what the server refused, with the reason and the work order, until it is thrown away', async () => {
    serve({ [route]: () => new Response(JSON.stringify({ message: 'De werkorder is afgesloten.', code: 'closed' }), { status: 409 }) })
    const wrapper = await mountCard()
    expect(wrapper.get('[role="alert"]').text()).toContain('De werkorder is afgesloten.')
    expect(wrapper.get('a').attributes('href')).toBe(`/werkorders/${ID}`)

    // Also the next time the screen opens.
    expect((await mountCard()).text()).toContain('WO-2026-0001')

    await wrapper.get('button').trigger('click')
    expect(wrapper.text()).toBe('')
    expect(queuedBookings(owner.id)).toHaveLength(0)
  })

  it('says how many wait, and sends them when the connection is back', async () => {
    serve({ [route]: noConnection })
    const wrapper = await mountCard()
    expect(wrapper.text()).toContain('1 boeking wacht op verbinding.')
    serve({ [route]: () => workOrderDetail().hours[0] })
    window.dispatchEvent(new Event('online'))
    await flushPromises()
    expect(wrapper.text()).toBe('')
  })
})
