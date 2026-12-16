import { describe, expect, it } from 'vitest'

import type { GoUnit } from '@/api/orderpick'

import { complete, draftOf, unitOf } from '../go-units-core'

const base: GoUnit = { kind: 'colli', quantity: 2, length_mm: 305, width_mm: 200, height_mm: 100, weight_grams: 2500, contents: 'Slang', parts: [] }

describe('go-units-core', () => {
  it('shows centimetres and kilograms with a comma', () => {
    expect(draftOf(base)).toEqual({ quantity: '2', length: '30,5', width: '20', height: '10', weight: '2,5' })
  })

  it('turns edited text back into millimetres and grams and keeps the rest of the unit', () => {
    const unit = unitOf({ quantity: '3', length: '40,5', width: '20', height: '10', weight: '3' }, base)
    expect(unit).toMatchObject({ kind: 'colli', contents: 'Slang', quantity: 3, length_mm: 405, width_mm: 200, height_mm: 100, weight_grams: 3000 })
  })

  it('leaves an empty or invalid field empty and a bad quantity at 1', () => {
    const unit = unitOf({ quantity: '0', length: '', width: 'x', height: '-1', weight: '2' }, base)
    expect(unit).toMatchObject({ quantity: 1, length_mm: null, width_mm: null, height_mm: null, weight_grams: 2000 })
  })

  it('is complete only when every unit has all measures and a weight', () => {
    expect(complete([base])).toBe(true)
    expect(complete([base, { ...base, weight_grams: null }])).toBe(false)
    expect(complete([])).toBe(false)
  })
})
