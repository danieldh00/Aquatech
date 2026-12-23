import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { signIn } from '@/__tests__/fake-api'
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
})
