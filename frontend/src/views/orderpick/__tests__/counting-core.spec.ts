import { describe, expect, it } from 'vitest'

import type { CountLine } from '@/api/blind-counts'

import { findLine, newClientId, nextOpenLine, parseQuantity, summarize, totalOf } from '../counting-core'

const base = { unit: 'st', location: 'A-01', counted_qty: null }
const lines: CountLine[] = [
  { ...base, id: '00000000-0000-4000-8000-000000000001', code: 'A-1', name: 'Eén', ean: '8712345678906', status: 'geteld', counted_qty: '3' },
  { ...base, id: '00000000-0000-4000-8000-000000000002', code: 'A-2', name: 'Twee', ean: '', status: 'open' },
  { ...base, id: '00000000-0000-4000-8000-000000000003', code: 'A-3', name: 'Drie', ean: '', status: 'hertellen' },
]

describe('counting core', () => {
  it('parses a quantity and never treats empty as 0', () => {
    expect(parseQuantity('')).toBeNull()
    expect(parseQuantity('0')).toBe(0)
    expect(parseQuantity('2,5')).toBe(2.5)
    expect(parseQuantity('-1')).toBeNull()
    expect(parseQuantity('abc')).toBeNull()
    expect(parseQuantity('2000000')).toBeNull()
  })

  it('adds loose pieces and packagings', () => {
    expect(totalOf('', [])).toBeNull()
    expect(totalOf('3', [{ factor: 10, count: '2' }])).toBe(23)
    expect(totalOf('', [{ factor: 10, count: '1.5' }])).toBeNull()
    expect(totalOf('x', [])).toBeNull()
  })

  it('finds a line by EAN or code and prefers one still to count', () => {
    expect(findLine(lines, '8712345678906')?.id).toBe(lines[0]?.id)
    expect(findLine(lines, ' a-2 ')?.name).toBe('Twee')
    expect(findLine(lines, 'nope')).toBeNull()
  })

  it('walks to the next line to count and summarizes', () => {
    expect(nextOpenLine(lines)?.id).toBe(lines[1]?.id)
    expect(nextOpenLine(lines, lines[2]?.id ?? null)?.id).toBe(lines[1]?.id)
    expect(summarize(lines)).toEqual({ total: 3, counted: 1, open: 1, recount: 1 })
    expect(newClientId().length).toBeGreaterThanOrEqual(8)
  })
})
