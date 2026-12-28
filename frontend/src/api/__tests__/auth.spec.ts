import { describe, expect, it } from 'vitest'

import { fakeApi, owner, routeFetcher } from '@/__tests__/fake-api'

import { createApiClient } from '../http'

import {
  completeTwoFactorChallenge,
  confirmPassword,
  confirmTwoFactor,
  enableTwoFactor,
  endOtherSessions,
  fetchMe,
  fetchRecoveryCodes,
  fetchTwoFactorQrCode,
  isPasswordConfirmed,
  login,
  logout,
  renewRecoveryCodes,
  secretFromOtpauthUrl,
  updatePassword,
} from '../auth'
import { ApiContractError } from '../errors'

describe('auth api', () => {
  it('reads the signed-in user including the 2FA flag', async () => {
    await expect(fetchMe(fakeApi({ 'GET /api/me': [200, owner] }))).resolves.toEqual(owner)
  })

  it('rejects a /me answer without the 2FA flag', async () => {
    const withoutFlag = { id: owner.id, name: owner.name, email: owner.email }
    await expect(fetchMe(fakeApi({ 'GET /api/me': [200, withoutFlag] }))).rejects.toBeInstanceOf(ApiContractError)
  })

  it('reports whether a second step is needed after the password', async () => {
    await expect(login('a@b.nl', 'x', false, fakeApi({ 'POST /api/auth/login': [200, { two_factor: true }] }))).resolves.toEqual({ two_factor: true })
  })

  it('reports how many other sessions were ended', async () => {
    await expect(endOtherSessions(fakeApi({ 'POST /api/account/sessions/end-others': [200, { ended_sessions: 2 }] }))).resolves.toBe(2)
    await expect(endOtherSessions(fakeApi({ 'POST /api/account/sessions/end-others': [200, { ended_sessions: -1 }] }))).rejects.toBeInstanceOf(ApiContractError)
  })

  it('validates the QR code answer', async () => {
    const client = fakeApi({ 'GET /api/auth/user/two-factor-qr-code': [200, { svg: '<svg/>', url: 'otpauth://totp/x?secret=ABC' }] })
    await expect(fetchTwoFactorQrCode(client)).resolves.toEqual({ svg: '<svg/>', url: 'otpauth://totp/x?secret=ABC' })
    const bad = fakeApi({ 'GET /api/auth/user/two-factor-qr-code': [200, { svg: '<script/>', url: 'https://x' }] })
    await expect(fetchTwoFactorQrCode(bad)).rejects.toBeInstanceOf(ApiContractError)
  })

  it('reads recovery codes and the password confirmation status', async () => {
    const client = fakeApi({
      'GET /api/auth/user/two-factor-recovery-codes': [200, ['a-1', 'b-2']],
      'GET /api/auth/user/confirmed-password-status': [200, { confirmed: false }],
    })
    await expect(fetchRecoveryCodes(client)).resolves.toEqual(['a-1', 'b-2'])
    await expect(isPasswordConfirmed(client)).resolves.toBe(false)
  })

  it('sends each mutation to its Fortify endpoint with the right method', async () => {
    const calls: string[] = []
    const ok: [number] = [204]
    const client = createApiClient({
      readCookies: () => 'XSRF-TOKEN=test',
      fetcher: routeFetcher(
        {
          'POST /api/auth/two-factor-challenge': ok,
          'POST /api/auth/logout': ok,
          'POST /api/auth/user/confirm-password': ok,
          'POST /api/auth/user/two-factor-authentication': ok,
          'POST /api/auth/user/confirmed-two-factor-authentication': ok,
          'POST /api/account/two-factor/recovery-codes': [200, { codes: ['aaaa-1111'] }],
          'PUT /api/auth/user/password': ok,
        },
        calls,
      ),
    })
    await completeTwoFactorChallenge({ code: '123456' }, client)
    await logout(client)
    await confirmPassword('x', client)
    await enableTwoFactor(client)
    await confirmTwoFactor('123456', client)
    expect(await renewRecoveryCodes({ password: 'x', code: '123456' }, client)).toEqual(['aaaa-1111'])
    await updatePassword({ current_password: 'a', password: 'b', password_confirmation: 'b' }, client)
    expect(calls).toEqual([
      'POST /api/auth/two-factor-challenge',
      'POST /api/auth/logout',
      'POST /api/auth/user/confirm-password',
      'POST /api/auth/user/two-factor-authentication',
      'POST /api/auth/user/confirmed-two-factor-authentication',
      'POST /api/account/two-factor/recovery-codes',
      'PUT /api/auth/user/password',
    ])
  })
})

describe('secretFromOtpauthUrl', () => {
  it('extracts the secret', () => {
    expect(secretFromOtpauthUrl('otpauth://totp/Dashboard:me?secret=JBSWY3DP&issuer=Dashboard')).toBe('JBSWY3DP')
  })

  it('returns null for an invalid URL', () => {
    expect(secretFromOtpauthUrl('geen url')).toBeNull()
  })
})
