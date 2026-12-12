/**
 * Invisible captcha for the drawing form of the planner (ADR 0121): `AquatechCaptcha.token(siteKey, action)` as the
 * old app had it. The provider follows from the site key (Cloudflare Turnstile keys start with 0x, Google reCAPTCHA v3
 * keys with 6L). Nothing of the provider is loaded before the visitor sends the form: without an active captcha the
 * server gives no site key and this file never loads a script.
 */

/** How long (ms) to wait for the provider before sending without a token (the server then gives a clear message). */
const TIMEOUT_MS = 10000

const SCRIPTS = {
  turnstile: 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit',
  recaptcha: 'https://www.google.com/recaptcha/api.js?render=',
} as const

interface Turnstile {
  render: (container: HTMLElement, options: Record<string, unknown>) => string
  execute: (widgetId: string) => void
  remove: (widgetId: string) => void
}

interface Recaptcha {
  ready: (callback: () => void) => void
  execute: (siteKey: string, options: { action: string }) => Promise<string>
}

declare global {
  interface Window {
    turnstile?: Turnstile
    grecaptcha?: Recaptcha
  }
}

export type CaptchaProvider = 'turnstile' | 'recaptcha'

/** The provider of a site key. */
export function providerOf(siteKey: string): CaptchaProvider {
  return siteKey.startsWith('0x') ? 'turnstile' : 'recaptcha'
}

/** The address of the provider's script for this key. */
export function scriptUrl(siteKey: string): string {
  return providerOf(siteKey) === 'turnstile' ? SCRIPTS.turnstile : SCRIPTS.recaptcha + encodeURIComponent(siteKey)
}

const loading = new Map<string, Promise<void>>()

/** Loads the provider's script once per key; a failed attempt (ad blocker) may be retried. */
function load(siteKey: string): Promise<void> {
  const known = loading.get(siteKey)
  if (known !== undefined) return known
  const promise = new Promise<void>((resolve, reject) => {
    const script = document.createElement('script')
    script.src = scriptUrl(siteKey)
    script.async = true
    script.onload = () => { resolve() }
    script.onerror = () => { reject(new Error('captcha')) }
    document.head.appendChild(script)
  })
  promise.catch(() => loading.delete(siteKey))
  loading.set(siteKey, promise)
  return promise
}

/** A fresh Turnstile token: an invisible widget that only shows itself when Cloudflare needs an interaction. */
function turnstileToken(siteKey: string, action: string): Promise<string> {
  return new Promise((resolve, reject) => {
    const api = window.turnstile
    if (api === undefined) {
      reject(new Error('captcha'))
      return
    }
    const container = document.createElement('div')
    container.className = 'captcha-widget'
    document.body.appendChild(container)
    const done = (callback: () => void): void => {
      callback()
      window.setTimeout(() => {
        try { api.remove(widgetId) } catch { /* already gone */ }
        container.remove()
      }, 0)
    }
    const widgetId = api.render(container, {
      sitekey: siteKey,
      action,
      execution: 'execute',
      appearance: 'interaction-only',
      callback: (token: string) => { done(() => { resolve(token) }) },
      'error-callback': () => { done(() => { reject(new Error('captcha')) }) },
    })
    api.execute(widgetId)
  })
}

/** A fresh reCAPTCHA v3 token for one action. */
function recaptchaToken(siteKey: string, action: string): Promise<string> {
  return new Promise((resolve, reject) => {
    const api = window.grecaptcha
    if (api === undefined) {
      reject(new Error('captcha'))
      return
    }
    api.ready(() => { api.execute(siteKey, { action }).then(resolve, reject) })
  })
}

/** A one-time token for one action; every token is short-lived, so ask for it just before sending. */
export function token(siteKey: string, action: string): Promise<string> {
  const run = load(siteKey).then(() => (providerOf(siteKey) === 'turnstile' ? turnstileToken(siteKey, action) : recaptchaToken(siteKey, action)))
  const timeout = new Promise<string>((_, reject) => window.setTimeout(() => { reject(new Error('timeout')) }, TIMEOUT_MS))
  return Promise.race([run, timeout])
}
