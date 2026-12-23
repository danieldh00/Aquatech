import { describe, expect, it, vi } from 'vitest'

import { routeFetcher, type Routes } from '@/__tests__/fake-api'

import { ApiError } from '../errors'
import { createApiClient, type AuthFailure } from '../http'

function clientWith(routes: Routes) {
  const client = createApiClient({ readCookies: () => 'XSRF-TOKEN=test', fetcher: routeFetcher(routes) })
  const handler = vi.fn<(reason: AuthFailure) => void>()
  client.setAuthFailureHandler(handler)
  return { client, handler }
}

describe('auth failure handler', () => {
  it('reports an expired session on a 401 from a normal route, and still throws', async () => {
    const { client, handler } = clientWith({ 'GET /api/projects': [401, { message: 'Unauthenticated.' }] })
    await expect(client.request('/api/projects')).rejects.toBeInstanceOf(ApiError)
    expect(handler).toHaveBeenCalledWith('unauthenticated')
  })

  it('ignores a 401 where it is an expected answer (session check, login, 2FA challenge, logout)', async () => {
    const { client, handler } = clientWith({
      'GET /api/me': [401, {}],
      'POST /api/auth/login': [401, {}],
      'POST /api/auth/two-factor-challenge': [401, {}],
      'POST /api/auth/logout': [401, {}],
    })
    await expect(client.request('/api/me')).rejects.toThrow()
    for (const path of ['/api/auth/login', '/api/auth/two-factor-challenge', '/api/auth/logout']) {
      await expect(client.request(path, { method: 'POST' })).rejects.toThrow()
    }
    expect(handler).not.toHaveBeenCalled()
  })

  it('reports an expired session on the account routes under /api/auth/user', async () => {
    const { client, handler } = clientWith({ 'GET /api/auth/user/confirmed-password-status': [401, {}] })
    await expect(client.request('/api/auth/user/confirmed-password-status')).rejects.toThrow()
    expect(handler).toHaveBeenCalledWith('unauthenticated')
  })

  it('reports a required 2FA on a 403 with code two_factor_required', async () => {
    const { client, handler } = clientWith({
      'GET /api/projects': [403, { message: 'Tweestapsverificatie is verplicht.', code: 'two_factor_required' }],
      'GET /api/other': [403, { message: 'Forbidden' }],
    })
    await expect(client.request('/api/projects')).rejects.toThrow()
    expect(handler).toHaveBeenCalledWith('two-factor-required')
    await expect(client.request('/api/other')).rejects.toThrow()
    expect(handler).toHaveBeenCalledTimes(1)
  })

  it('reports a customer account on a 403 with code customer_account (TAK-0170)', async () => {
    const { client, handler } = clientWith({
      'GET /api/me': [403, { message: 'Dit is het beheer voor medewerkers.', code: 'customer_account', shop: '/account/' }],
    })
    await expect(client.request('/api/me')).rejects.toThrow()
    expect(handler).toHaveBeenCalledWith('customer-account')
  })

  it('works without a handler', async () => {
    const client = createApiClient({ readCookies: () => '', fetcher: routeFetcher({ 'GET /api/x': [401, {}] }) })
    await expect(client.request('/api/x')).rejects.toThrow()
  })

  it('reports that a new password is needed on a 403 with code password_change_required, with the message of the server', async () => {
    const { client, handler } = clientWith({
      'GET /api/projects': [403, { message: 'Kies eerst een nieuw wachtwoord via Beveiliging in het menu.', code: 'password_change_required' }],
    })
    await expect(client.request('/api/projects')).rejects.toMatchObject({ status: 403, code: 'password_change_required', userMessage: 'Kies eerst een nieuw wachtwoord via Beveiliging in het menu.' })
    expect(handler).toHaveBeenCalledWith('password-change-required')
  })
})
