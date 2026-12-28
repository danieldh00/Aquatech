import { describe, expect, it } from 'vitest'

import { keepTyped, keepTypedRows } from '../keep-typed'

describe('keepTyped (Melding: TAK-0525)', () => {
  it('keeps what was typed and takes every other field from the server', () => {
    expect(keepTyped({ price: '10', note: 'eigen' }, { price: '10', note: '' }, { price: '14', note: '' })).toEqual({ price: '14', note: 'eigen' })
  })

  it('sees an emptied field as typed, and an untouched missing one as not typed', () => {
    const typed: Record<string, string> = { a: '', b: '' }
    expect(keepTyped(typed, { a: '15' }, { a: '20', b: '5', c: '7' })).toEqual({ a: '', b: '5', c: '7' })
  })

  it('merges rows: own additions and removals stay, those of the server come through', () => {
    const row = (id: string, cost: string) => ({ id, cost })
    const before = [row('kept', '1'), row('removed-here', '1'), row('removed-there', '1'), row('typed', '1')]
    const typed = [row('kept', '1'), row('removed-there', '1'), row('typed', '9'), row('added-here', '3')]
    const fresh = [row('kept', '2'), row('removed-here', '2'), row('typed', '2'), row('added-there', '4')]
    expect(keepTypedRows(typed, before, fresh, (entry) => entry.id)).toEqual([row('kept', '2'), row('typed', '9'), row('added-here', '3'), row('added-there', '4')])
  })
})
