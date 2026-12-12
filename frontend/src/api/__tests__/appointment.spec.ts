import { describe, expect, it } from 'vitest'

import { tokenFromHash } from '../appointment'
import { workDays } from '../workorders'

describe('tokenFromHash', () => {
  it('reads the token from the fragment and refuses what does not look like one', () => {
    expect(tokenFromHash('#t=abcdefghijklmnopqrstuvwxyz_-0123')).toBe('abcdefghijklmnopqrstuvwxyz_-0123')
    expect(tokenFromHash('#t=kort')).toBeNull()
    expect(tokenFromHash('#t=<script>alert(1)</script>aaaaaaaaaaaa')).toBeNull()
    expect(tokenFromHash('')).toBeNull()
  })
})

describe('workDays', () => {
  it('counts weekdays after the start day, like the server', () => {
    expect(workDays('2026-12-11', 3)).toEqual(['2026-12-11', '2026-12-14', '2026-12-15'])
    expect(workDays('2026-12-12', 1)).toEqual(['2026-12-12'])
    expect(workDays('geen datum', 2)).toEqual([])
  })
})
