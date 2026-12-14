import { describe, expect, it } from 'vitest'
import * as z from 'zod/mini'

import { record } from '../record'

describe('record', () => {
  const counts = record(z.int())

  it('reads an empty list from PHP as an empty object', () => {
    expect(counts.parse([])).toEqual({})
  })

  it('keeps a filled object', () => {
    expect(counts.parse({ levels: 42 })).toEqual({ levels: 42 })
  })

  it('still refuses a list with items and wrong values', () => {
    expect(counts.safeParse([1]).success).toBe(false)
    expect(counts.safeParse({ levels: 'x' }).success).toBe(false)
  })
})

describe('api clients', () => {
  it('use record() for maps, never z.record (an empty map from PHP would fail)', () => {
    const sources = import.meta.glob<string>('../*.ts', { query: '?raw', import: 'default', eager: true })
    const offenders = Object.entries(sources)
      .filter(([path, source]) => !path.endsWith('/record.ts') && source.includes('z.record('))
      .map(([path]) => path)
    expect(offenders).toEqual([])
  })
})
