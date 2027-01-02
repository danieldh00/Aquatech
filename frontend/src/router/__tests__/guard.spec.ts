import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { RouteLocationNormalized } from 'vue-router'

import { fakeApi, owner, stubFetch } from '@/__tests__/fake-api'
import { refreshSession, resetSessionForTests } from '@/session'

import { authGuard, onAuthFailure } from '../guard'

function route(name: string, fullPath: string, isPublic = false, meta: Record<string, unknown> = {}): RouteLocationNormalized {
  return { name, fullPath, path: fullPath.split('?')[0], meta: { ...(isPublic ? { public: true } : {}), ...meta } } as unknown as RouteLocationNormalized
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
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, two_factor_enabled: false, two_factor_missing: true }] }))
    expect(await authGuard(route('home', '/'))).toEqual({ name: 'security' })
    expect(await authGuard(route('security', '/beveiliging'))).toBe(true)
  })

  it('lets a fitter without 2FA in: it is not mandatory for everyone (Melding: TAK-0653)', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, two_factor_enabled: false, two_factor_missing: false }] }))
    expect(await authGuard(route('home', '/'))).toBe(true)
  })

  it('sends a user without the needed right home before the screen renders', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, rights: ['plannen'] }] }))
    expect(await authGuard(route('users', '/beheer/gebruikers', false, { right: 'beheer' }))).toEqual({ name: 'home' })
  })

  it('sends a user home from a screen of a module that is switched off, detail screens included', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, modules: { webshop: false, voorraadtelling: false } }] }))
    expect(await authGuard(route('orders', '/bestellingen', false, { right: 'beheer' }))).toEqual({ name: 'home' })
    expect(await authGuard(route('order', '/bestellingen/abc', false, { right: 'beheer' }))).toEqual({ name: 'home' })
    expect(await authGuard(route('stock-counts', '/voorraad/telling', false, { right: 'voorraad' }))).toEqual({ name: 'home' })
    expect(await authGuard(route('suppliers', '/leveranciers'))).toBe(true)
  })

  it('sends a user home from Beheer screens of switched-off modules (DPD, Mollie, webshop settings)', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, modules: { orderpick: false, webshop: false } }] }))
    expect(await authGuard(route('dpd', '/beheer/koppelingen/dpd', false, { right: 'beheer' }))).toEqual({ name: 'home' })
    expect(await authGuard(route('mollie', '/beheer/koppelingen/mollie', false, { right: 'beheer' }))).toEqual({ name: 'home' })
    expect(await authGuard(route('webshop-seo', '/beheer/webshop/zoekmachines', false, { right: 'beheer' }))).toEqual({ name: 'home' })
    expect(await authGuard(route('users', '/beheer/gebruikers', false, { right: 'beheer' }))).toBe(true)
  })

  it('lets a user with the needed right through', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    expect(await authGuard(route('users', '/beheer/gebruikers', false, { right: 'beheer' }))).toBe(true)
  })

  it('still asks for 2FA first on a screen with a right', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, two_factor_enabled: false, two_factor_missing: true }] }))
    expect(await authGuard(route('users', '/beheer/gebruikers', false, { right: 'beheer' }))).toEqual({ name: 'security' })
  })

  it('opens a screen for anyone to guests and signed-in users alike', async () => {
    const page = route('set-password', '/wachtwoord-instellen', true, { anyone: true })
    await refreshSession(fakeApi({ 'GET /api/me': [401, {}] }))
    expect(await authGuard(page)).toBe(true)
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, two_factor_enabled: false, two_factor_missing: true }] }))
    expect(await authGuard(page)).toBe(true)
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

  it('goes to the profile screen for a new password without signing out', () => {
    const session = fakeSession()
    expect(onAuthFailure('password-change-required', current('home', '/'), session)).toEqual({ name: 'security' })
    expect(onAuthFailure('password-change-required', current('security', '/beveiliging'), session)).toBeNull()
    expect(session.forget).not.toHaveBeenCalled()
  })

  it('sends a webshop customer out of the app to the webshop account page (TAK-0170)', () => {
    const session = { ...fakeSession(), leave: vi.fn() }
    expect(onAuthFailure('customer-account', current('home', '/'), session)).toBeNull()
    expect(session.forget).toHaveBeenCalledOnce()
    expect(session.leave).toHaveBeenCalledWith('/account/')
  })

  it('leaves through window.location without an own leave function', () => {
    const replace = vi.fn()
    vi.stubGlobal('window', { location: { replace } })
    expect(onAuthFailure('customer-account', current('home', '/'), fakeSession())).toBeNull()
    expect(replace).toHaveBeenCalledWith('/account/')
    vi.unstubAllGlobals()
  })
})
