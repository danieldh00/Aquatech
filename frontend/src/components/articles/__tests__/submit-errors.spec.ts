import { describe, expect, it } from 'vitest'

import { allMessages, inputToInt } from '../submit-errors'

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
