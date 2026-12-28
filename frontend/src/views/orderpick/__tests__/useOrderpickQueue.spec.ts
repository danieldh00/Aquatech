import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { signIn, stubFetch } from '@/__tests__/fake-api'
import { enqueueWork } from '@/offline/orderpick-offline'

import { flushQueue, userId } from '../useOrderpickQueue'

describe('useOrderpickQueue', () => {
  beforeEach(() => signIn())

  afterEach(() => {
    vi.unstubAllGlobals()
    localStorage.clear()
  })

  it('sends the tracking code of the GO! label with a pick that waited for a connection', async () => {
    document.cookie = 'XSRF-TOKEN=test'
    const bodies: unknown[] = []
    vi.stubGlobal('fetch', vi.fn((_url: string, init?: RequestInit) => {
      bodies.push(JSON.parse(init?.body as string))
      return Promise.resolve(new Response('{}', { status: 422, headers: { 'Content-Type': 'application/json' } }))
    }))
    enqueueWork(userId(), {
      kind: 'pick', clientId: 'client-0001', orderId: 'o-1', orderNumber: 'WO-1', lines: [{ line_id: 'l-1', qty: 1 }],
      shipmentCount: 0, backorder: [], trackingCode: 'GO-123', queuedAt: '2026-12-23T10:00:00Z',
    })

    await flushQueue()

    expect(bodies).toEqual([expect.objectContaining({ client_id: 'client-0001', tracking_code: 'GO-123' })])
  })

  it('sends a count with the moment of counting, not of sending (TAK-0547)', async () => {
    const calls = stubFetch({ 'POST /api/stock-counts/blind/c-1/lines/l-1': [422, { message: 'x' }] })
    enqueueWork(userId(), { kind: 'count', clientId: 'client-0002', countId: 'c-1', lineId: 'l-1', lineName: 'Slang', quantity: '4', countedAt: '2026-12-13T10:00:00Z', queuedAt: '2026-12-13T11:00:00Z' })
    await flushQueue()
    expect(calls).toHaveLength(1)
    expect(calls.sent(calls[0] ?? '')).toEqual({ quantity: '4', client_id: 'client-0002', counted_at: '2026-12-13T10:00:00Z' })
  })
})
