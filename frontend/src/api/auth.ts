import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Client for sign-in, two-factor authentication and password management.
 * The backend runs Laravel Fortify headless under /api/auth (ADR 0013); /api/me returns the signed-in user.
 */

export { meSchema } from './me-schema'
export { fetchMe, logout, type Me } from './me'

const loginResultSchema = z.object({ two_factor: z.boolean() })
export type LoginResult = z.infer<typeof loginResultSchema>

const qrCodeSchema = z.object({ svg: z.string().check(z.startsWith('<svg')), url: z.string().check(z.startsWith('otpauth://')) })
export type TwoFactorQrCode = z.infer<typeof qrCodeSchema>

const recoveryCodesSchema = z.array(z.string().check(z.minLength(1)))
const passwordStatusSchema = z.object({ confirmed: z.boolean() })

/**
 * First sign-in step. `remember` = "Ingelogd blijven" (ADR 0013): after the 2FA step the browser gets a cookie that keeps
 * this device signed in for at most 30 days.
 */
export function login(email: string, password: string, remember: boolean, client: ApiClient = api): Promise<LoginResult> {
  return client.request('/api/auth/login', { method: 'POST', body: { email, password, remember }, schema: loginResultSchema })
}

/** Second sign-in step: either a TOTP code from the authenticator app or a one-time recovery code. */
export function completeTwoFactorChallenge(input: { code: string } | { recovery_code: string }, client: ApiClient = api): Promise<void> {
  return client.request('/api/auth/two-factor-challenge', { method: 'POST', body: input })
}

const endedSessionsSchema = z.object({ ended_sessions: z.int().check(z.nonnegative()) })

/** "Overal elders uitloggen" (ADR 0013): withdraws "Ingelogd blijven" everywhere and ends the other sessions. */
export async function endOtherSessions(client: ApiClient = api): Promise<number> {
  const result = await client.request('/api/account/sessions/end-others', { method: 'POST', schema: endedSessionsSchema })
  return result.ended_sessions
}

/** Whether the password was confirmed recently; 2FA changes require that (Fortify `confirmPassword`). */
export async function isPasswordConfirmed(client: ApiClient = api): Promise<boolean> {
  const status = await client.request('/api/auth/user/confirmed-password-status', { schema: passwordStatusSchema })
  return status.confirmed
}

export function confirmPassword(password: string, client: ApiClient = api): Promise<void> {
  return client.request('/api/auth/user/confirm-password', { method: 'POST', body: { password } })
}

export function enableTwoFactor(client: ApiClient = api): Promise<void> {
  return client.request('/api/auth/user/two-factor-authentication', { method: 'POST' })
}

export function fetchTwoFactorQrCode(client: ApiClient = api): Promise<TwoFactorQrCode> {
  return client.request('/api/auth/user/two-factor-qr-code', { schema: qrCodeSchema })
}

export function confirmTwoFactor(code: string, client: ApiClient = api): Promise<void> {
  return client.request('/api/auth/user/confirmed-two-factor-authentication', { method: 'POST', body: { code } })
}

/** The recovery codes during the set-up; once 2FA is confirmed the server refuses them (409). */
export function fetchRecoveryCodes(client: ApiClient = api): Promise<string[]> {
  return client.request('/api/auth/user/two-factor-recovery-codes', { schema: recoveryCodesSchema })
}

const newCodesSchema = z.object({ codes: recoveryCodesSchema })

/** Makes new recovery codes once 2FA is on: the password and a code the app shows now (no recovery code). The old ones stop working. */
export async function renewRecoveryCodes(input: { password: string; code: string }, client: ApiClient = api): Promise<string[]> {
  const result = await client.request('/api/account/two-factor/recovery-codes', { method: 'POST', body: input, schema: newCodesSchema })
  return result.codes
}

/** Turns the own 2FA off after the current password and a code from the app (or a recovery code). */
export function disableTwoFactor(input: { password: string; code: string }, client: ApiClient = api): Promise<void> {
  return client.request('/api/account/two-factor/disable', { method: 'POST', body: input })
}

export function updatePassword(
  input: { current_password: string; password: string; password_confirmation: string },
  client: ApiClient = api,
): Promise<void> {
  return client.request('/api/auth/user/password', { method: 'PUT', body: input })
}

/** The manual-entry key from an otpauth:// URL, for authenticator apps that cannot scan the QR code. */
export function secretFromOtpauthUrl(url: string): string | null {
  try {
    return new URL(url).searchParams.get('secret')
  } catch {
    return null
  }
}
