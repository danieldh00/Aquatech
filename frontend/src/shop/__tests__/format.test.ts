// The shop formats amounts in Dutch notation even where Node lacks Dutch ICU data (Alpine SSR container).
import { afterEach, describe, expect, it, vi } from 'vitest'
import { formatFileSize, formatPrice } from '../format'

describe('formatPrice', () => {
  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('uses a decimal comma and a thousands point', () => {
    expect(formatPrice(0.36)).toBe('€ 0,36')
    expect(formatPrice(150)).toBe('€ 150,00')
    expect(formatPrice(1234.5)).toBe('€ 1.234,50')
  })

  it('keeps the Dutch notation when the nl-NL locale data is missing', () => {
    // eslint-disable-next-line @typescript-eslint/unbound-method -- called with an explicit this below
    const original = Number.prototype.toLocaleString
    vi.spyOn(Number.prototype, 'toLocaleString').mockImplementation(function (this: number, locale, options) {
      return original.call(this, locale === 'nl-NL' ? 'en-US' : locale, options)
    })
    expect(formatPrice(1234.5)).toBe('€ 1.234,50')
    expect(formatFileSize(1.5 * 1024 * 1024)).toBe('1,5 MB')
  })
})
