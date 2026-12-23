import { describe, expect, it } from 'vitest'

import { centsToInput, formatFactor, inputToCents, inputToFactor } from '../money'

describe('money', () => {
  it('reads typed euro amounts as whole cents', () => {
    expect(inputToCents('12,34')).toBe(1234)
    expect(inputToCents('12.34')).toBe(1234)
    expect(inputToCents('1.234,5')).toBe(123450)
    expect(inputToCents('1.250')).toBe(125000)
    expect(inputToCents('€ 7')).toBe(700)
    expect(inputToCents('-7')).toBeUndefined()
    expect(inputToCents('')).toBeNull()
    expect(inputToCents('12,345')).toBeUndefined()
    expect(inputToCents('twaalf')).toBeUndefined()
  })

  it('writes cents back for an input field', () => {
    expect(centsToInput(1234)).toBe('12,34')
    expect(centsToInput(5)).toBe('0,05')
    expect(centsToInput(null)).toBe('')
  })

  it('shows and reads factors with a comma', () => {
    expect(formatFactor('1.8500')).toBe('1,85')
    expect(formatFactor(null)).toBe('–')
    expect(inputToFactor('1,85')).toBe('1.85')
    expect(inputToFactor('1.850')).toBe('1.850')
    expect(inputToFactor(' ')).toBeNull()
  })
})
