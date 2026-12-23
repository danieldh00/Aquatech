import { describe, expect, it } from 'vitest'

import { formatQuantity, inputToPositiveQuantity, inputToQuantity, isNegative, quantityToInput } from '../quantity'

describe('formatQuantity', () => {
  it.each([
    ['12', '12'],
    ['12.5', '12,5'],
    ['-3.25', '-3,25'],
    ['1250', '1.250'],
    ['-1250000.0001', '-1.250.000,0001'],
  ])('shows %s as %s', (quantity, expected) => {
    expect(formatQuantity(quantity)).toBe(expected)
  })

  it('shows nothing as a dash', () => {
    expect(formatQuantity(null)).toBe('–')
    expect(formatQuantity('')).toBe('–')
  })
})

describe('inputToQuantity', () => {
  it.each([
    ['12', '12'],
    ['12,5', '12.5'],
    [' 12.50 ', '12.5'],
    ['007', '7'],
    ['0,0001', '0.0001'],
    ['1.250', '1250'],
    ['1.250,5', '1250.5'],
  ])('reads %s', (text, expected) => {
    expect(inputToQuantity(text)).toBe(expected)
  })

  it('gives null for empty and undefined for nonsense', () => {
    expect(inputToQuantity(' ')).toBeNull()
    expect(inputToQuantity('12,34567')).toBeUndefined()
    expect(inputToQuantity('twaalf')).toBeUndefined()
  })

  it('only accepts a negative quantity when asked', () => {
    expect(inputToQuantity('-2')).toBeUndefined()
    expect(inputToQuantity('-2,5', true)).toBe('-2.5')
  })
})

describe('inputToPositiveQuantity', () => {
  it('wants a number above 0', () => {
    expect(inputToPositiveQuantity('1.250')).toBe('1250')
    expect(inputToPositiveQuantity('2,5')).toBe('2.5')
    expect(inputToPositiveQuantity('0')).toBeUndefined()
    expect(inputToPositiveQuantity('')).toBeUndefined()
    expect(inputToPositiveQuantity('twee')).toBeUndefined()
  })
})

describe('helpers', () => {
  it('turns API text into input text and spots a shortage', () => {
    expect(quantityToInput('2.5')).toBe('2,5')
    expect(quantityToInput(null)).toBe('')
    expect(isNegative('-1')).toBe(true)
    expect(isNegative('0')).toBe(false)
  })
})
