import { beforeEach, describe, expect, it, vi } from 'vitest'

import { ApiError } from '@/api/errors'
import type { WorkOrder } from '@/api/workorders'

import {
  cachedWorkOrder,
  dropBooking,
  enqueueBooking,
  flushBookings,
  isOffline,
  queuedBookings,
  rememberWorkOrder,
  type QueuedBooking,
} from '../werkorders-offline'

const user = 'user-1'

function hours(clientId: string, workOrderId = 'wo-1'): QueuedBooking {
  return { kind: 'hours', clientId, workOrderId, workOrderNumber: 'WO-2026-0001', input: { work_date: '2026-12-12', minutes: 60 }, queuedAt: '2026-12-12T08:00:00Z' }
}

const offline = (): ApiError => new ApiError('Network error', 0, 'De server is niet bereikbaar.')

describe('werkorders offline', () => {
  beforeEach(() => {
    localStorage.clear()
  })

  it('knows a network failure from a refusal', () => {
    expect(isOffline(offline())).toBe(true)
    expect(isOffline(new ApiError('x', 409, 'Bezet'))).toBe(false)
    expect(isOffline(new Error('x'))).toBe(false)
  })

  it('keeps the newest 30 work orders per user', () => {
    for (let i = 0; i < 32; i += 1) {
      rememberWorkOrder(user, { id: `wo-${String(i)}` } as WorkOrder, new Date(Date.UTC(2026, 11, 1, 0, i)))
    }
    expect(cachedWorkOrder(user, 'wo-31')?.value.id).toBe('wo-31')
    expect(cachedWorkOrder(user, 'wo-0')).toBeNull()
    expect(cachedWorkOrder('someone-else', 'wo-31')).toBeNull()
  })

  it('queues a booking once per client id', () => {
    enqueueBooking(user, hours('a'))
    enqueueBooking(user, hours('a'))
    enqueueBooking(user, hours('b', 'wo-2'))
    expect(queuedBookings(user)).toHaveLength(2)
    expect(queuedBookings(user, 'wo-2').map((booking) => booking.clientId)).toEqual(['b'])
    expect(queuedBookings('someone-else')).toEqual([])
    dropBooking(user, 'a')
    expect(queuedBookings(user).map((booking) => booking.clientId)).toEqual(['b'])
  })

  it('sends with the same client id and removes what went through', async () => {
    enqueueBooking(user, hours('a'))
    const send = { hours: vi.fn().mockResolvedValue({}), material: vi.fn() }
    expect(await flushBookings(user, send)).toEqual({ sent: 1, failed: 0, offline: false })
    expect(send.hours).toHaveBeenCalledWith('wo-1', { work_date: '2026-12-12', minutes: 60, client_id: 'a' })
    expect(queuedBookings(user)).toEqual([])
  })

  it('stops at no connection or a server error and keeps the rest', async () => {
    enqueueBooking(user, hours('a'))
    enqueueBooking(user, hours('b'))
    const send = { hours: vi.fn().mockRejectedValueOnce(offline()), material: vi.fn() }
    expect(await flushBookings(user, send)).toEqual({ sent: 0, failed: 0, offline: true })
    expect(send.hours).toHaveBeenCalledTimes(1)
    send.hours.mockRejectedValueOnce(new ApiError('x', 503, 'Onderhoud'))
    expect((await flushBookings(user, send)).offline).toBe(true)
    // Too many at once after the connection came back: try again later, never mark as refused.
    send.hours.mockRejectedValueOnce(new ApiError('x', 429, 'Te veel verzoeken'))
    expect((await flushBookings(user, send)).offline).toBe(true)
    expect(queuedBookings(user)).toHaveLength(2)
    expect(queuedBookings(user)[0]?.error).toBeUndefined()
  })

  it('keeps a refused booking with its reason and does not send it again by itself', async () => {
    enqueueBooking(user, hours('a'))
    const send = { hours: vi.fn().mockRejectedValue(new ApiError('x', 409, 'De werkorder is afgerond.')), material: vi.fn() }
    expect(await flushBookings(user, send)).toEqual({ sent: 0, failed: 1, offline: false })
    expect(queuedBookings(user)[0]?.error).toBe('De werkorder is afgerond.')
    await flushBookings(user, send)
    expect(send.hours).toHaveBeenCalledTimes(1)
  })
})
