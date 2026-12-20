import { describe, expect, it } from 'vitest'

import { createApiClient } from '../http'
import { fetchRelease, fetchStatus } from '../status'

function clientAnswering(status: number, body: unknown) {
  return createApiClient({
    fetcher: () => Promise.resolve(new Response(JSON.stringify(body), { status })),
    readCookies: () => '',
  })
}

describe('fetchStatus', () => {
  it('returns the parsed status when the API answers ok', async () => {
    await expect(fetchStatus(clientAnswering(200, { status: 'ok' }))).resolves.toEqual({
      status: 'ok',
    })
  })

  it('rejects on a non-2xx response', async () => {
    await expect(fetchStatus(clientAnswering(500, {}))).rejects.toThrow('HTTP 500')
  })

  it('rejects when the body has an unexpected shape', async () => {
    await expect(fetchStatus(clientAnswering(200, { status: 'down' }))).rejects.toThrow('unexpected shape')
  })
})

describe('fetchRelease', () => {
  it('returns the release from the health answer', async () => {
    await expect(fetchRelease(clientAnswering(200, { ok: true, version: '1.98.8', maintenance: false }))).resolves.toBe('1.98.8')
  })

  it('rejects when the health answer has no version', async () => {
    await expect(fetchRelease(clientAnswering(200, { ok: true }))).rejects.toThrow('unexpected shape')
  })
})
