import { describe, expect, it } from 'vitest'

import { inputToBp, inputToHundredths, inputToInt, inputToScaled, readNumber } from '../number-input'

describe('readNumber', () => {
  it.each([
    ['1.250', '1250'],
    ['1.250,5', '1250.5'],
    ['12,5', '12.5'],
    ['12.5', '12.5'],
    ['1.250.000', '1250000'],
    ['-1.250,25', '-1250.25'],
    ['1 250,5', '1250.5'],
    ['1250.500', '1250.500'],
    ['0.125', '0.125'],
    ['1.2345', '1.2345'],
    ['12,', '12'],
    ['0', '0'],
  ])('reads %s as %s', (text, expected) => {
    expect(readNumber(text)).toBe(expected)
  })

  it('gives null for an empty field', () => {
    expect(readNumber(' ')).toBeNull()
  })

  it.each(['twaalf', '12abc', '1.25,5', '1,250.5', '1,2,3', '1.2.3', '12-', '-', ',', '1e3', '12%'])('does not guess at %s', (text) => {
    expect(readNumber(text)).toBeUndefined()
  })
})

describe('readers on top of it', () => {
  it('reads whole numbers', () => {
    expect(inputToInt('24.000')).toBe(24000)
    expect(inputToInt('')).toBeNull()
    expect(inputToInt('24,5')).toBeUndefined()
    expect(inputToInt('-3')).toBeUndefined()
  })

  it('reads hundredths with a sign', () => {
    expect(inputToHundredths('1.250')).toBe(125000)
    expect(inputToHundredths('-2,5')).toBe(-250)
    expect(inputToHundredths('12,345')).toBeUndefined()
    expect(inputToHundredths(' ')).toBeNull()
  })

  it('reads a percentage with or without the sign', () => {
    expect(inputToBp('12,5%')).toBe(1250)
    expect(inputToBp('12.5 %')).toBe(1250)
    expect(inputToBp('-1')).toBeUndefined()
    expect(inputToBp('')).toBeNull()
  })

  it('reads centimetres and kilograms', () => {
    expect(inputToScaled('1.250', 1000)).toBe(1250000)
    expect(inputToScaled('12,5', 10)).toBe(125)
    expect(inputToScaled('0', 10)).toBeUndefined()
    expect(inputToScaled('', 10)).toBeNull()
  })
})
