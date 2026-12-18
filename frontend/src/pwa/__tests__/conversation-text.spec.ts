import { describe, expect, it } from 'vitest'

import { findDates, guessTopic, sentAt, today } from '../conversation-text'

const NOW = '2026-12-16' // a Wednesday

function dates(text: string): string[] {
  return findDates(text, NOW).map((found) => found.date)
}

describe('findDates', () => {
  it('reads day and month written with slash, dash or dot, with or without a year', () => {
    expect(dates('komt 18/12')).toEqual(['2026-12-18'])
    expect(dates('komt 18-12')).toEqual(['2026-12-18'])
    expect(dates('komt 18.12.2026')).toEqual(['2026-12-18'])
    expect(dates('komt 18-12-26')).toEqual(['2026-12-18'])
  })

  it('reads a written month in Dutch or English', () => {
    expect(dates('levering 18 Dec')).toEqual(['2026-12-18'])
    expect(dates('levering 18 december')).toEqual(['2026-12-18'])
    expect(dates('rond 3 maart 2027')).toEqual(['2027-03-03'])
  })

  it('puts a date without a year that is long past in the next year', () => {
    expect(dates('na de feestdagen, 5 jan')).toEqual(['2027-01-05'])
    expect(dates('was 10/12')).toEqual(['2026-12-10'])
  })

  it('reads morgen and weekdays as the coming day', () => {
    expect(dates('morgen')).toEqual(['2026-12-17'])
    expect(dates('vrijdag')).toEqual(['2026-12-18'])
    expect(dates('woensdag')).toEqual(['2026-12-23'])
  })

  it('skips times, prices, phone numbers and days that do not exist', () => {
    expect(dates('om 10:15, € 12.50, bel 06-12345678, 31/02')).toEqual([])
  })

  it('proposes the date of the order from the words before it', () => {
    const found = findDates('Order is klaar op 18/12, wordt verzonden 20/12 en is 23/12 bij jullie', NOW)
    expect(found.map((date) => date.field)).toEqual(['ready_on', 'shipped_on', 'expected_on'])
  })

  it('leaves out the header of a copied WhatsApp message and reads when it was sent', () => {
    const text = '[16-12-2026 10:15] Kees: pompen komen 18/12'
    expect(dates(text)).toEqual(['2026-12-18'])
    expect(sentAt(text)).toBe('2026-12-16T10:15')
    expect(sentAt('[16/12/26, 9:05:12] Kees: ok')).toBe('2026-12-16T09:05')
    expect(sentAt('geen kop')).toBeNull()
  })
})

describe('guessTopic', () => {
  it('is a new date with a date, a price with money, else a remark', () => {
    expect(guessTopic('komt 18/12', findDates('komt 18/12', NOW))).toBe('nieuwe_datum')
    expect(guessTopic('prijs wordt € 12,50', [])).toBe('prijs')
    expect(guessTopic('afgesproken dat hij belt', [])).toBe('afspraak')
    expect(guessTopic('ok', [])).toBe('opmerking')
  })
})

describe('today', () => {
  it('is the day in Amsterdam, also just after midnight there', () => {
    expect(today(new Date('2026-12-15T23:30:00Z'))).toBe('2026-12-16')
  })
})
