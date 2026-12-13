import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'

/**
 * The invisible captcha of the public forms (Beheer > Captcha en spam, ADR 0121). The secret never comes back; the
 * API only says whether it is set, whether the captcha is active and whether the emergency switch is on.
 */

export const CAPTCHA_PROVIDERS = [
  { value: 'turnstile', label: 'Cloudflare Turnstile (aanbevolen)' },
  { value: 'recaptcha', label: 'Google reCAPTCHA v3' },
] as const

const captchaSchema = z.object({
  enabled: z.boolean(),
  provider: z.string(),
  site_key: z.string(),
  min_score: z.number(),
  on_unreachable: z.string(),
  secret_set: z.boolean(),
  active: z.boolean(),
  switched_off: z.boolean(),
})
export type CaptchaSetting = z.infer<typeof captchaSchema>

export interface CaptchaInput {
  enabled: boolean
  provider: string
  site_key: string
  min_score: number
  on_unreachable: string
  /** Empty keeps the stored secret. */
  secret: string
}

const saveSchema = z.object({ captcha: captchaSchema, secret_check: z.nullable(z.string()) })

export async function fetchCaptcha(client: ApiClient = api): Promise<CaptchaSetting> {
  return (await client.request('/api/admin/captcha', { schema: z.object({ captcha: captchaSchema }) })).captcha
}

/** Saves the setting; `secret_check` says whether the provider knows a new secret (ok, invalid, unreachable). */
export function saveCaptcha(input: CaptchaInput, client: ApiClient = api): Promise<z.infer<typeof saveSchema>> {
  return client.request('/api/admin/captcha', { method: 'PUT', body: { ...input, secret: input.secret === '' ? null : input.secret }, schema: saveSchema })
}

/** Asks the provider whether it knows the stored secret: ok, invalid, unreachable or not_set. */
export async function testCaptchaSecret(client: ApiClient = api): Promise<string> {
  return (await client.request('/api/admin/captcha/test', { method: 'POST', schema: z.object({ result: z.string() }) })).result
}

export const captchaPreload = preloaded(() => fetchCaptcha())
