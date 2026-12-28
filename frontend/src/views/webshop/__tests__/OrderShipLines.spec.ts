import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubDialogMethods } from '@/__tests__/dialog-stub'
import { signIn } from '@/__tests__/fake-api'
import type { PickOrder } from '@/api/orderpick'

import OrderShipLines from '../OrderShipLines.vue'

const lineId = '22222222-2222-4222-8222-222222222222'
const order: PickOrder = {
  id: '11111111-1111-4111-8111-111111111111', number: 'W-1', created_at: '2026-12-23T10:00:00Z', shipping_method: 'dpd', pickup: false, pickable: true, allow_partial: true, shipment_count: 0,
  lines: [{ id: lineId, code: 'A', name: 'Artikel A', unit: 'st', location: 'A-01', ordered: 1, shipped: 0, remaining: 1, ready: 1, packaging: null, scan_codes: [] }],
  shipments: [], label: { needed: false, available: false },
}

/** Shipping from the pc follows the same rules as the orderpick app (Melding: TAK-0530). */
describe('OrderShipLines', () => {
  let bodies: unknown[]
  let restoreDialog: () => void

  beforeEach(async () => {
    await signIn()
    document.cookie = 'XSRF-TOKEN=test'
    restoreDialog = stubDialogMethods()
    bodies = []
    const shipment = { id: '33333333-3333-4333-8333-333333333333', number: 1, shipped_at: null, shipped_by_name: '', carrier: 'dpd', tracking_code: null, has_label: false, lines: [] }
    vi.stubGlobal('fetch', vi.fn((_url: string, init?: RequestInit) => {
      bodies.push(JSON.parse(init?.body as string))
      return Promise.resolve(new Response(JSON.stringify({ shipment, complete: true, number: 'W-1' })))
    }))
  })

  afterEach(() => {
    restoreDialog()
    vi.unstubAllGlobals()
    document.body.innerHTML = ''
  })

  const click = async (text: string) => {
    const button = [...document.querySelectorAll('button')].find((item) => item.textContent.trim() === text)
    if (button === undefined) throw new Error(`button "${text}" not found`)
    button.click()
    await flushPromises()
  }

  it('asks before it ships what a colleague is picking', async () => {
    const picking = { status: 'in_picking' as const, started_at: null, started_by: '99999999-9999-4999-8999-999999999999', started_by_name: 'Piet', picked_at: null }
    const wrapper = mount(OrderShipLines, { props: { order: { ...order, picking } }, attachTo: document.body })
    expect(wrapper.text()).toContain('In picking door Piet')
    await click('Verzenden')
    expect(bodies).toEqual([])
    await click('Overnemen en verzenden')
    expect(bodies).toEqual([expect.objectContaining({ take_over: true })])
    expect(wrapper.emitted('shipped')).toHaveLength(1)
  })

  it('does not ship with an unpaid additional invoice', () => {
    const wrapper = mount(OrderShipLines, { props: { order: { ...order, supplement_unpaid: true } }, attachTo: document.body })
    expect(wrapper.text()).toContain('bijfactuur open')
    expect(wrapper.findAll('button').find((button) => button.text() === 'Verzenden')?.attributes('disabled')).toBeDefined()
  })
})
