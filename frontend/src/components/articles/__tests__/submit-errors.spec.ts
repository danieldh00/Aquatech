import { describe, expect, it } from 'vitest'

import { inputToInt } from '@/utils/number-input'

import { allMessages, inputToLeadRange, inputToWorkingDays, leadRangeToInput } from '../submit-errors'

describe('allMessages', () => {
  it('lists unique field messages first', () => {
    expect(allMessages('Algemeen', { 'a.0': ['Fout 1', 'Fout 2'], 'b.0': ['Fout 1'] })).toEqual(['Fout 1', 'Fout 2'])
  })

  it('falls back to the general error', () => {
    expect(allMessages('Algemeen', {})).toEqual(['Algemeen'])
  })

  it('gives nothing without errors', () => {
    expect(allMessages(null, {})).toEqual([])
  })
})

describe('inputToInt', () => {
  it('reads digits, empty and rejects the rest', () => {
    expect(inputToInt(' 12 ')).toBe(12)
    expect(inputToInt('')).toBeNull()
    expect(inputToInt('  ')).toBeNull()
    expect(inputToInt('1,5')).toBeUndefined()
    expect(inputToInt('-3')).toBeUndefined()
  })
})

describe('lead time range', () => {
  it('reads a number or a range and refuses the rest', () => {
    expect(inputToLeadRange('50-60')).toEqual({ min: 50, max: 60 })
    expect(inputToLeadRange(' 50 – 60 ')).toEqual({ min: 50, max: 60 })
    expect(inputToLeadRange('50 tot 60')).toEqual({ min: 50, max: 60 })
    expect(inputToWorkingDays('5–10')).toEqual({ min: 5, max: 10 })
    expect(inputToWorkingDays('')).toBeNull()
    for (const bad of ['0', '0-5', '10-5', 'abc']) expect(inputToWorkingDays(bad)).toBeUndefined()
    expect(inputToLeadRange('21')).toEqual({ min: 21, max: 21 })
    expect(inputToLeadRange('')).toBeNull()
    for (const bad of ['60-50', 'abc', '5-', '1-2-3', '400', '10-366']) expect(inputToLeadRange(bad)).toBeUndefined()
  })

  it('writes a range only when the bounds differ', () => {
    expect(leadRangeToInput(50, 60)).toBe('50-60')
    expect(leadRangeToInput(21, 21)).toBe('21')
    expect(leadRangeToInput(null, null)).toBe('')
  })
})
