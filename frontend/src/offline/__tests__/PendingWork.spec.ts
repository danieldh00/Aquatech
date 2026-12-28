import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { owner, signIn } from '@/__tests__/fake-api'
import { noConnection, serve } from '@/__tests__/json-server'
import { WORK_ORDER_ID as ID, workOrderDetail } from '@/__tests__/work-order-fixtures'
import { enqueueWork } from '../orderpick-offline'
import { pending } from '../pending'
import PendingWork from '../PendingWork.vue'
import { enqueueBooking, queuedBookings } from '../werkorders-offline'

/** The one list of what is still on the device, in the shell (Melding: TAK-0534, TAK-0542). */
const route = `POST /api/workorders/${ID}/hours`

const mounted: { unmount: () => void }[] = []

async function mountCard() {
  const empty = { render: () => null }
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: empty }, { path: '/werkorders/:id', name: 'workorder', component: empty }] })
  const wrapper = mount(PendingWork, { global: { plugins: [router] } })
  await flushPromises()
  mounted.push(wrapper)
  return wrapper
}

describe('work on the device', () => {
  beforeEach(async () => {
    localStorage.clear()
    await signIn()
    enqueueBooking(owner.id, { kind: 'hours', clientId: '0193a1c2-7d4e-7f00-8a00-0000000e0001', workOrderId: ID, workOrderNumber: 'WO-2026-0001', input: { work_date: '2026-12-14', minutes: 60, kind: 'werk' }, queuedAt: '2026-12-14T09:00:00Z' })
  })

  afterEach(() => {
    for (const wrapper of mounted.splice(0)) wrapper.unmount()
    vi.unstubAllGlobals()
  })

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
    expect(wrapper.text()).toContain('Wacht op verbinding: 1')
    serve({ [route]: () => workOrderDetail().hours[0] })
    window.dispatchEvent(new Event('online'))
    await flushPromises()
    expect(wrapper.text()).toBe('')
  })

  it('shows a pick in the same list and sends each kind once, also when two moments come together', async () => {
    enqueueWork(owner.id, { kind: 'pick', clientId: 'pick-0001', orderId: 'o-1', orderNumber: 'W-1', lines: [{ line_id: 'l-1', qty: 1 }], shipmentCount: 0, backorder: [], queuedAt: '2026-12-14T09:05:00Z' })
    serve({ [route]: noConnection, 'POST /api/orderpick/orders/o-1/pick': noConnection })
    const wrapper = await mountCard()
    expect(wrapper.text()).toContain('Wacht op verbinding: 2')
    expect(wrapper.text()).toContain('Gepickt: W-1')

    const tick = pending.tick
    const calls = serve({ [route]: () => workOrderDetail().hours[0], 'POST /api/orderpick/orders/o-1/pick': () => new Response(JSON.stringify({ message: 'De bestelling is gewijzigd.', code: 'changed' }), { status: 409 }) })
    window.dispatchEvent(new Event('online'))
    document.dispatchEvent(new Event('visibilitychange'))
    await flushPromises()
    expect(calls.map((call) => (call.body as { client_id: string }).client_id)).toEqual(['0193a1c2-7d4e-7f00-8a00-0000000e0001', 'pick-0001'])
    expect(pending.tick).toBe(tick + 1)
    expect(wrapper.get('[role="alert"]').text()).toContain('De bestelling is gewijzigd.')
    expect(wrapper.text()).not.toContain('Wacht op verbinding')
  })
})
