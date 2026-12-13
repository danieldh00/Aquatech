import { describe, expect, it } from 'vitest'

import type { ReceiptOrder } from '@/api/receipts'

import { canFinish, clampQuantity, findLine, initialStates, nextOpenLine, receiveBody, summarize } from '../receiving-core'

const order: ReceiptOrder = {
  id: '00000000-0000-4000-8000-000000000001',
  number: 'IO2026-0001',
  supplier_name: 'Bosta',
  supplier_reference: 'R-1',
  expected_on: null,
  ordered_at: null,
  line_count: 3,
  open_quantity: '12',
  partial: false,
  lines: [
    { id: '00000000-0000-4000-8000-0000000000a1', code: 'A-1', name: 'Koppeling', unit: 'stuks', supplier_sku: 'S1', location: 'A-01', ordered: '10', received: '2', open: '8', scan_codes: ['4006381333931', 'A-1'] },
    { id: '00000000-0000-4000-8000-0000000000a2', code: 'B-1', name: 'Slang', unit: 'm', supplier_sku: '', location: '', ordered: '4', received: '0', open: '4', scan_codes: ['B-1'] },
    { id: '00000000-0000-4000-8000-0000000000a3', code: 'C-1', name: 'Klaar', unit: '', supplier_sku: '', location: '', ordered: '1', received: '1', open: '0', scan_codes: [] },
  ],
}
const A1 = '00000000-0000-4000-8000-0000000000a1'
const A2 = '00000000-0000-4000-8000-0000000000a2'

describe('receiving core', () => {
  it('starts with every open line pending at its open quantity', () => {
    const states = initialStates(order)
    expect(Object.keys(states)).toHaveLength(2)
    expect(states[A1]).toEqual({ status: 'pending', qty: 8, scanned: false })
  })

  it('clamps a typed quantity', () => {
    expect(clampQuantity('abc')).toBe(0)
    expect(clampQuantity(-3)).toBe(0)
    expect(clampQuantity('2.34567')).toBe(2.346)
    expect(clampQuantity(99_999_999)).toBe(1_000_000)
  })

  it('finds a scanned line and the next open one', () => {
    const states = initialStates(order)
    expect(findLine(order, states, ' 4006381333931 ')?.line.id).toBe(A1)
    expect(findLine(order, states, 'nope')).toBeNull()
    states[A1] = { status: 'received', qty: 8, scanned: true }
    expect(findLine(order, states, 'a-1')?.open).toBe(false)
    expect(nextOpenLine(order, states, A1)?.id).toBe(A2)
  })

  it('summarizes short and over quantities and only finishes when nothing is open', () => {
    const states = initialStates(order)
    expect(canFinish(order, states).ok).toBe(false)
    states[A1] = { status: 'received', qty: 10, scanned: true }
    states[A2] = { status: 'skipped', qty: 0, scanned: false }
    expect(summarize(order, states)).toMatchObject({ open: 0, received: 1, skipped: 1, pieces: 10, shortPieces: 4, overLines: 1, overPieces: 2 })
    expect(canFinish(order, states).ok).toBe(true)
  })

  it('builds the receive body with seen and allowOver', () => {
    const states = initialStates(order)
    states[A1] = { status: 'received', qty: 9, scanned: true }
    states[A2] = { status: 'skipped', qty: 0, scanned: false }
    expect(receiveBody(order, states)).toEqual({ lines: [{ line_id: A1, quantity: '9', seen: '2' }], allowOver: true })
  })
})
