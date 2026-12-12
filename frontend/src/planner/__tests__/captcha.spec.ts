import { describe, expect, it } from 'vitest'

import { providerOf, scriptUrl } from '@/planner/captcha'

describe('planner captcha', () => {
  it('knows the provider from the site key and loads only that script', () => {
    expect(providerOf('0x4AAAAAAAAAAAAAAAAAAAAA')).toBe('turnstile')
    expect(providerOf('6LcAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA')).toBe('recaptcha')
    expect(scriptUrl('0x4AAAAAAAAAAAAAAAAAAAAA')).toBe('https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit')
    expect(scriptUrl('6Lc_x')).toBe('https://www.google.com/recaptcha/api.js?render=6Lc_x')
  })
})
