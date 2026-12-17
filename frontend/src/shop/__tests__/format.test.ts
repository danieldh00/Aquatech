// The shop formats amounts in Dutch notation, like the old storefront. The SSR image needs full ICU data for this
// (icu-data-full); ops/smoke-test.sh checks that in the container itself.
import { describe, expect, it } from 'vitest'
import { formatFileSize, formatPrice } from '../format'

describe('formatPrice', () => {
  it('uses a decimal comma and a thousands point', () => {
    expect(formatPrice(0.36)).toBe('€ 0,36')
    expect(formatPrice(150)).toBe('€ 150,00')
    expect(formatPrice(1234.5)).toBe('€ 1.234,50')
    expect(formatFileSize(1.5 * 1024 * 1024)).toBe('1,5 MB')
  })
})
