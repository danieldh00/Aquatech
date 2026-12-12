import { describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'

import { decideConsent, fetchConnections, fetchConsentRequest, revokeConnection } from '../ai-connector'
import { ApiContractError } from '../errors'

const REQUEST = 'a'.repeat(32)
const consent = { data: { app: 'Claude', host: 'claude.ai', account: 'Eigenaar', scopes: [{ key: 'offertes.concept', label: 'Concept-offertes' }] } }
const connection = {
  id: '0193a1c2-7d4e-7f00-8a00-00000000c001',
  app: 'Claude',
  host: 'claude.ai',
  scopes: [],
  created_at: '2026-12-01T09:00:00Z',
  last_used_at: null,
  valid_until: '2027-06-01T09:00:00Z',
}
const page = { data: [connection], available: true, url: 'https://aquatech.example/app/mcp', can_manage_all: false }

describe('ai-connector api', () => {
  it('reads a consent request and posts the decision', async () => {
    const client = fakeApi({
      [`GET /api/ai-connector/requests/${REQUEST}`]: [200, consent],
      [`POST /api/ai-connector/requests/${REQUEST}`]: [200, { redirect: 'https://claude.ai/api/mcp/auth_callback?code=x&state=y' }],
    })
    await expect(fetchConsentRequest(REQUEST, client)).resolves.toEqual(consent.data)
    await expect(decideConsent(REQUEST, true, client)).resolves.toBe('https://claude.ai/api/mcp/auth_callback?code=x&state=y')
  })

  it('refuses a return address that is not http(s)', async () => {
    const client = fakeApi({ [`POST /api/ai-connector/requests/${REQUEST}`]: [200, { redirect: 'javascript:alert(1)' }] })
    await expect(decideConsent(REQUEST, false, client)).rejects.toBeInstanceOf(ApiContractError)
  })

  it('reads own or all connections and revokes one', async () => {
    const client = fakeApi({
      'GET /api/ai-connector/connections': [200, page],
      'GET /api/ai-connector/connections?all=1': [200, { ...page, data: [{ ...connection, user: { id: connection.id, name: 'Ina' } }], can_manage_all: true }],
      [`DELETE /api/ai-connector/connections/${connection.id}`]: [204],
    })
    await expect(fetchConnections(false, client)).resolves.toEqual(page)
    expect((await fetchConnections(true, client)).data[0]?.user?.name).toBe('Ina')
    await expect(revokeConnection(connection.id, client)).resolves.toBeUndefined()
  })
})
