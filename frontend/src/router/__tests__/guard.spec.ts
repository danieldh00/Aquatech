import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { RouteLocationNormalized } from 'vue-router'

import { fakeApi, owner, stubFetch } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import { authGuard, onAuthFailure } from '../guard'

function route(name: string, fullPath: string, isPublic = false): RouteLocationNormalized {
  return { name, fullPath, meta: isPublic ? { public: true } : {} } as unknown as RouteLocationNormalized
}

describe('authGuard', () => {
  beforeEach(() => {
    resetSessionForTests()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('shows the page when the API fails, and asks again on the next navigation', async () => {
    const calls = stubFetch({ 'GET /api/me': [503, {}] })
    expect(await authGuard(route('home', '/'))).toBe(true)
    stubFetch({ 'GET /api/me': [200, owner] })
    expect(await authGuard(route('home', '/'))).toBe(true)
    expect(calls).toEqual(['GET /api/me'])
    expect(await authGuard(route('login', '/inloggen', true))).toEqual({ name: 'home' })
  })

  it('sends guests to the sign-in page with a return path', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [401, {}] }))
    expect(await authGuard(route('home', '/?x=1'))).toEqual({ name: 'login', query: { terug: '/?x=1' } })
  })

  it('lets guests open public pages', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [401, {}] }))
    expect(await authGuard(route('login', '/inloggen', true))).toBe(true)
  })

  it('sends a signed-in user away from the sign-in page', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    expect(await authGuard(route('login', '/inloggen', true))).toEqual({ name: 'home' })
  })

  it('forces a user without 2FA to the security page', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, two_factor_enabled: false }] }))
    expect(await authGuard(route('home', '/'))).toEqual({ name: 'security' })
    expect(await authGuard(route('security', '/beveiliging'))).toBe(true)
  })

  it('lets a fully signed-in user through', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    expect(await authGuard(route('home', '/'))).toBe(true)
  })
})

describe('onAuthFailure', () => {
  const current = (name: string, fullPath: string) => ({ name, fullPath }) as unknown as Parameters<typeof onAuthFailure>[1]
  const fakeSession = () => ({ forget: vi.fn(), markTwoFactorMissing: vi.fn() })

  it('forgets the user and returns to the current page after signing in again', () => {
    const session = fakeSession()
    expect(onAuthFailure('unauthenticated', current('home', '/?x=1'), session)).toEqual({ name: 'login', query: { terug: '/?x=1' } })
    expect(session.forget).toHaveBeenCalledOnce()
  })

  it('keeps the first return path when more requests fail on the login page', () => {
    expect(onAuthFailure('unauthenticated', current('login', '/inloggen?terug=/'), fakeSession())).toBeNull()
  })

  it('marks 2FA as missing and goes to the security page without signing out', () => {
    const session = fakeSession()
    expect(onAuthFailure('two-factor-required', current('home', '/'), session)).toEqual({ name: 'security' })
    expect(session.markTwoFactorMissing).toHaveBeenCalledOnce()
    expect(session.forget).not.toHaveBeenCalled()
    expect(onAuthFailure('two-factor-required', current('security', '/beveiliging'), session)).toBeNull()
  })
})
