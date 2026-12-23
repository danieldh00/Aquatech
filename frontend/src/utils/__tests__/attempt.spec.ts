import { describe, expect, it } from 'vitest'

import { createAttempt } from '../attempt'

describe('createAttempt', () => {
  it('keeps the key for the same input and gives a new one for other input or after success', () => {
    const attempt = createAttempt()
    const first = attempt.keyFor({ quantity: '10' })
    expect(attempt.keyFor({ quantity: '10' })).toBe(first)
    const second = attempt.keyFor({ quantity: '11' })
    expect(second).not.toBe(first)
    attempt.done()
    expect(attempt.keyFor({ quantity: '11' })).not.toBe(second)
  })
})
