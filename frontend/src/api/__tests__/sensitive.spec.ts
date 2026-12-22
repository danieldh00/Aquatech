import { expect, it } from 'vitest'
import * as z from 'zod/mini'
import { sensitiveNullable, sensitiveNumber, sensitiveText } from '@/api/sensitive'
it('fills in what the server left out', () => {
  const s = z.object({ a: sensitiveNumber(), b: sensitiveNullable(z.int()), c: sensitiveText() })
  expect(s.parse({})).toEqual({ a: NaN, b: null, c: '' })
  expect(s.parse({ a: 3, b: 4, c: 'x' })).toEqual({ a: 3, b: 4, c: 'x' })
})
