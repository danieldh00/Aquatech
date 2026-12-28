import { beforeEach, describe, expect, it, vi } from 'vitest'

import { ApiError } from '@/api/errors'
import type { PickOrder } from '@/api/orderpick'

import {
  cachedPickList,
  cachedPickOrder,
  enqueueWork,
  flushWork,
  isOffline,
  queuedCounts,
  queuedPickOrderIds,
  queuedWork,
  rememberPickList,
  rememberPickOrder,
  type QueuedWork,
} from '../orderpick-offline'

const user = 'user-1'
const offline = (): ApiError => new ApiError('Network error', 0, 'De server is niet bereikbaar.')

function count(clientId: string, lineId = 'line-1'): QueuedWork {
  return { kind: 'count', clientId, countId: 'c-1', lineId, lineName: 'Slang', quantity: '4', countedAt: '2026-12-13T08:00:00Z', queuedAt: '2026-12-13T08:00:00Z' }
}

function pick(clientId: string, orderId = 'o-1'): QueuedWork {
  return { kind: 'pick', clientId, orderId, orderNumber: 'W2026-1', lines: [{ line_id: 'l-1', qty: 2 }], shipmentCount: 0, backorder: [], queuedAt: '2026-12-13T08:00:00Z' }
}

describe('orderpick offline', () => {
  beforeEach(() => {
    localStorage.clear()
  })

  it('knows a network failure from a refusal', () => {
    expect(isOffline(offline())).toBe(true)
    expect(isOffline(new ApiError('x', 409, 'Gewijzigd'))).toBe(false)
  })

  it('keeps the list and the newest 40 orders per user', () => {
    rememberPickList(user, { data: [], truncated: false })
    expect(cachedPickList(user)?.value.truncated).toBe(false)
    for (let i = 0; i < 42; i += 1) rememberPickOrder(user, { id: `o-${String(i)}` } as PickOrder, new Date(Date.UTC(2026, 11, 1, 0, i)))
    expect(cachedPickOrder(user, 'o-41')?.value.id).toBe('o-41')
    expect(cachedPickOrder(user, 'o-0')).toBeNull()
    expect(cachedPickList(user)).not.toBeNull()
    expect(cachedPickOrder('someone-else', 'o-41')).toBeNull()
  })

  it('queues work once per client id and knows what is waiting', () => {
    enqueueWork(user, count('k-1'))
    enqueueWork(user, count('k-1'))
    enqueueWork(user, pick('k-2', 'o-9'))
    expect(queuedWork(user)).toHaveLength(2)
    expect([...queuedPickOrderIds(user)]).toEqual(['o-9'])
    expect(queuedCounts(user, 'c-1').get('line-1')).toBe('4')
  })

  it('sends oldest first and drops what was sent', async () => {
    enqueueWork(user, count('k-1'))
    enqueueWork(user, pick('k-2'))
    enqueueWork(user, count('k-3', 'line-2'))
    const order: string[] = []
    const keep = (work: QueuedWork) => { order.push(work.clientId); return Promise.resolve({}) }
    expect(await flushWork(user, { pick: keep, count: keep })).toEqual({ sent: 3, failed: 0, offline: false })
    expect(order).toEqual(['k-1', 'k-2', 'k-3'])
    expect(queuedWork(user)).toHaveLength(0)
  })

  it('stops at no connection and keeps everything', async () => {
    enqueueWork(user, count('k-1'))
    enqueueWork(user, count('k-2', 'line-2'))
    const send = { pick: vi.fn(), count: vi.fn().mockRejectedValue(offline()) }
    expect(await flushWork(user, send)).toEqual({ sent: 0, failed: 0, offline: true })
    expect(send.count).toHaveBeenCalledTimes(1)
    expect(queuedWork(user)).toHaveLength(2)
  })

  it('keeps a refused pick with its reason and does not send it again', async () => {
    enqueueWork(user, pick('k-1'))
    const send = { pick: vi.fn().mockRejectedValue(new ApiError('x', 409, 'De bestelling is intussen gewijzigd.', 'changed')), count: vi.fn() }
    expect(await flushWork(user, send)).toEqual({ sent: 0, failed: 1, offline: false })
    expect(queuedWork(user)[0]?.error).toBe('De bestelling is intussen gewijzigd.')
    await flushWork(user, send)
    expect(send.pick).toHaveBeenCalledTimes(1)
  })
})
