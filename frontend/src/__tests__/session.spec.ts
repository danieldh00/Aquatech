import { beforeEach, describe, expect, it } from 'vitest'

import { preloadGeneration } from '../preload-generation'
import { can, forgetUser, markTwoFactorMissing, moduleOn, primeSession, refreshSession, resetSessionForTests, session, signOut } from '../session'
import { safeRedirect } from '../utils/safe-redirect'
import { fakeApi, owner, stubFetch } from './fake-api'

describe('session', () => {
  beforeEach(() => {
    resetSessionForTests()
  })

  it('loads the signed-in user', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    expect(session.user).toEqual(owner)
    expect(session.loaded).toBe(true)
  })

  it('treats 401 as signed out', async () => {
    await expect(refreshSession(fakeApi({ 'GET /api/me': [401, { message: 'Unauthenticated.' }] }))).resolves.toBeNull()
    expect(session.user).toBeNull()
    expect(session.loaded).toBe(true)
  })

  it('propagates other errors and leaves the session unloaded, so the guard retries', async () => {
    await expect(refreshSession(fakeApi({ 'GET /api/me': [500, {}] }))).rejects.toThrow('HTTP 500')
    expect(session.loaded).toBe(false)
  })

  it('clears the user after the server confirmed the sign-out', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    await signOut(fakeApi({ 'POST /api/auth/logout': [204] }))
    expect(session.user).toBeNull()
  })

  it('removes the offline copies of work orders on sign-out but keeps unsent bookings', async () => {
    localStorage.setItem('aquatech_offline_werkorders:u', '{}')
    localStorage.setItem('aquatech_wachtrij_werkorders:u', '[]')
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    await signOut(fakeApi({ 'POST /api/auth/logout': [204] }))
    expect(localStorage.getItem('aquatech_offline_werkorders:u')).toBeNull()
    expect(localStorage.getItem('aquatech_wachtrij_werkorders:u')).toBe('[]')
  })

  it('removes the offline copies when the session expired elsewhere', async () => {
    localStorage.setItem('aquatech_offline_vandaag:u', '{}')
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    forgetUser()
    expect(session.user).toBeNull()
    expect(localStorage.getItem('aquatech_offline_vandaag:u')).toBeNull()
  })

  it('removes the offline copies when the session check says that the session is gone', async () => {
    localStorage.setItem('aquatech_offline_vandaag:u', '{}')
    await refreshSession(fakeApi({ 'GET /api/me': [401, {}] }))
    expect(localStorage.getItem('aquatech_offline_vandaag:u')).toBeNull()
  })

  it.each([
    ['signing out', () => signOut(fakeApi({ 'POST /api/auth/logout': [204] }))],
    ['a session that ended elsewhere', () => Promise.resolve().then(forgetUser)],
    ['a session check with 401', () => refreshSession(fakeApi({ 'GET /api/me': [401, {}] })).then(() => undefined)],
  ])('drops what was loaded ahead on %s', async (_name, end) => {
    const before = preloadGeneration()
    await end()
    expect(preloadGeneration()).toBeGreaterThan(before)
  })

  it('treats a 401 on sign-out as already signed out', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    await signOut(fakeApi({ 'POST /api/auth/logout': [401, {}] }))
    expect(session.user).toBeNull()
  })

  it('keeps the user when the sign-out fails, so the UI does not pretend', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    await expect(signOut(fakeApi({ 'POST /api/auth/logout': [500, {}] }))).rejects.toThrow()
    expect(session.user).toEqual(owner)
  })
})

describe('can', () => {
  beforeEach(() => {
    resetSessionForTests()
  })

  it('answers from the rights of the signed-in user, and no for a guest', async () => {
    expect(can('beheer')).toBe(false)
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, rights: ['plannen.inzien', 'plannen.bewerken'] }] }))
    expect(can('plannen.inzien')).toBe(true)
    expect(can('beheer')).toBe(false)
    // `|` asks for one of them, `+` for both.
    expect(can('beheer|plannen.bewerken')).toBe(true)
    expect(can('plannen.inzien+plannen.bewerken')).toBe(true)
    expect(can('plannen.inzien+beheer')).toBe(false)
  })
})

describe('markTwoFactorMissing', () => {
  beforeEach(() => {
    resetSessionForTests()
  })

  it('turns the local 2FA flag off and leaves a guest alone', async () => {
    markTwoFactorMissing()
    expect(session.user).toBeNull()
    await refreshSession(fakeApi({ 'GET /api/me': [200, owner] }))
    markTwoFactorMissing()
    expect(session.user?.two_factor_enabled).toBe(false)
  })
})

describe('safeRedirect', () => {
  it.each([
    ['/beveiliging', '/beveiliging'],
    ['/?a=1', '/?a=1'],
    ['https://evil.example', '/'],
    ['//evil.example', '/'],
    ['/\\evil.example', '/'],
    [undefined, '/'],
    [['/x'], '/'],
  ])('maps %j to %s', (input, expected) => {
    expect(safeRedirect(input)).toBe(expected)
  })

  it('primes the session with one shared request', async () => {
    resetSessionForTests()
    const calls = stubFetch({ 'GET /api/me': [200, owner] })

    await Promise.all([primeSession(), primeSession()])
    await primeSession()

    expect(calls).toHaveLength(1)
    expect(session.user).toEqual(owner)
  })
})

describe('moduleOn', () => {
  beforeEach(() => {
    resetSessionForTests()
  })

  it('follows the module switches of /api/me and treats an unknown module as on', async () => {
    await refreshSession(fakeApi({ 'GET /api/me': [200, { ...owner, modules: { nieuws: false, offertes: true } }] }))
    expect(moduleOn('nieuws')).toBe(false)
    expect(moduleOn('offertes')).toBe(true)
    expect(moduleOn('onbekend')).toBe(true)
  })
})
