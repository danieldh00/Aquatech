import { describe, expect, it } from 'vitest'

import type { ApiClient } from '@/api/http'
import { createQuote } from '@/api/quotes'

import { addNote } from '../api/notes'

/** A client that only remembers the options of each request (Melding: TAK-0147). */
function recordingClient(): { client: ApiClient; seen: { path: string; headers?: Record<string, string> }[] } {
  const seen: { path: string; headers?: Record<string, string> }[] = []
  const client = {
    request: (path: string, options: { headers?: Record<string, string> }) => {
      seen.push({ path, headers: options.headers })
      return Promise.resolve({})
    },
  } as unknown as ApiClient
  return { client, seen }
}

describe('idempotency keys of the mobile app', () => {
  it('sends the key with a new quote and a new note', async () => {
    const { client, seen } = recordingClient()
    await createQuote({ lines: [] }, client, 'offerte-sleutel-1').catch(() => null)
    await addNote({ kind: 'notitie', body: 'Klep', dueOn: null, photo: null }, client, 'notitie-sleutel-1').catch(() => null)
    expect(seen.map((entry) => entry.headers)).toEqual([
      { 'Idempotency-Key': 'offerte-sleutel-1' },
      { 'Idempotency-Key': 'notitie-sleutel-1' },
    ])
  })

  it('sends no header without a key, like before', async () => {
    const { client, seen } = recordingClient()
    await createQuote({ lines: [] }, client).catch(() => null)
    expect(seen[0]?.headers).toBeUndefined()
  })
})
