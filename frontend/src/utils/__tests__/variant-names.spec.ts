import { describe, expect, it } from 'vitest'

import { nameForValue, proposeGroupCode, proposeVariantNames, proposeVariantNamesLike } from '../variant-names'

describe('proposeVariantNames', () => {
  it('keeps the part that differs', () => {
    expect(proposeVariantNames(['Franklin 4" bronpompmotor 230V 0,75 kW - 1 pk', 'Franklin 4" bronpompmotor 230V 1,1 kW - 1,5 pk'])).toEqual(['0,75 kW - 1 pk', '1,1 kW - 1,5 pk'])
  })

  it('never leaves a name empty when one name is the start of another', () => {
    expect(proposeVariantNames(['Motor', 'Motor 2 kW'])).toEqual(['Motor', 'Motor 2 kW'])
  })

  it('gives empty names an empty result instead of failing', () => {
    expect(proposeVariantNames(['', ''])).toEqual(['', ''])
  })

  it('returns a single name as it is', () => {
    expect(proposeVariantNames([' Motor 1 kW '])).toEqual(['Motor 1 kW'])
  })
})

describe('proposeGroupCode', () => {
  it('uses the common start of the codes', () => {
    expect(proposeGroupCode(['FR.E4.230.075', 'FR.E4.230.11'])).toBe('FR.E4.230')
  })

  it('gives nothing when there is no useful common start', () => {
    expect(proposeGroupCode(['A-1', 'B-2'])).toBe('')
    expect(proposeGroupCode([])).toBe('')
  })
})

describe('proposeVariantNamesLike', () => {
  const siblings = [
    { name: 'Stroomkabel 4 x 1,5 – 40 meter t.b.v. Franklin motor met connector', value: '4 × 1,5 × 40 meter' },
    { name: 'Stroomkabel 4 x 1,5 – 50 meter t.b.v. Franklin motor met connector', value: '4 × 1,5 × 50 meter' },
  ]

  it('follows the style of the existing sub-articles', () => {
    expect(proposeVariantNamesLike(['Stroomkabel 4 x 1,5 – 10 meter t.b.v. Franklin motor met connector'], siblings)).toEqual(['4 × 1,5 × 10 meter'])
  })

  it('falls back to the plain proposal without siblings', () => {
    expect(proposeVariantNamesLike(['Motor 1 kW', 'Motor 2 kW'], [])).toEqual(['1 kW', '2 kW'])
  })
})

describe('nameForValue', () => {
  it('replaces the old value in the name, with x and × as the same sign', () => {
    expect(nameForValue('Unidelta PE verloop t-stuk 63 x 32 x 63 mm tyleen koppeling', '63 × 32 × 63 mm', '75 × 50 × 75 mm')).toBe('Unidelta PE verloop t-stuk 75 x 50 x 75 mm tyleen koppeling')
    expect(nameForValue('Koppeling 20 mm', '20', '25')).toBe('Koppeling 25 mm')
  })

  it('leaves a name without the old value alone', () => {
    expect(nameForValue('Koppeling groot', '63 mm', '75 mm')).toBe('Koppeling groot')
    expect(nameForValue('Koppeling', '', '75')).toBe('Koppeling')
  })
})
