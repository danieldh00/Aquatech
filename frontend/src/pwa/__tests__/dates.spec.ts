import { describe, expect, it } from 'vitest'

import { addDays, dayLabel, shortDayLabel, todayIso, weekStart } from '../dates'

describe('dates of the mobile app', () => {
  it('takes today in the Netherlands, also just after midnight there', () => {
    expect(todayIso(new Date('2026-12-16T23:30:00Z'))).toBe('2026-12-17')
    expect(todayIso(new Date('2026-07-01T21:59:00Z'))).toBe('2026-07-01')
  })

  it('adds days across months and the change of summer time', () => {
    expect(addDays('2026-12-31', 1)).toBe('2027-01-01')
    expect(addDays('2026-03-29', -1)).toBe('2026-03-28')
    expect(addDays('2026-10-24', 2)).toBe('2026-10-26')
  })

  it('finds the Monday of the week', () => {
    expect(weekStart('2026-12-16')).toBe('2026-12-14')
    expect(weekStart('2026-12-20')).toBe('2026-12-14')
    expect(weekStart('2026-12-14')).toBe('2026-12-14')
  })

  it('writes Dutch labels', () => {
    expect(dayLabel('2026-12-16')).toBe('woensdag 16 december')
    expect(shortDayLabel('2026-12-16')).toContain('16 dec')
  })
})
