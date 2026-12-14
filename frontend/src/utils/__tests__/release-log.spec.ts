import { describe, expect, it } from 'vitest'

import { boldParts, compareVersions, isNewRelease } from '../release-log'

describe('release log helpers', () => {
  it('splits bold text without rendering HTML', () => {
    expect(boldParts('Nieuwe module **Planning**: slepen <b>x</b>')).toEqual([
      { text: 'Nieuwe module ', bold: false },
      { text: 'Planning', bold: true },
      { text: ': slepen <b>x</b>', bold: false },
    ])
    expect(boldParts('Gewone tekst')).toEqual([{ text: 'Gewone tekst', bold: false }])
  })

  it('compares version numbers by number, not by text', () => {
    expect(compareVersions('1.10.0', '1.9.0')).toBeGreaterThan(0)
    expect(compareVersions('1.9.0', '1.9.0')).toBe(0)
    expect(compareVersions('0.9.1', '0.10.0')).toBeLessThan(0)
  })

  it('marks versions after the seen one, or only the newest one without a seen version', () => {
    const release = { version: '1.10.0', date: '2026-12-10' }
    expect(isNewRelease(release, 3, '1.9.0', '2026-12-01T00:00:00Z')).toBe(true)
    expect(isNewRelease(release, 0, '1.10.0', '2026-12-01T00:00:00Z')).toBe(false)
    expect(isNewRelease(release, 0, null, '2026-12-01T00:00:00Z')).toBe(true)
    expect(isNewRelease(release, 1, null, '2026-12-01T00:00:00Z')).toBe(false)
    expect(isNewRelease(release, 0, null, '2026-12-11T00:00:00Z')).toBe(false)
  })
})
