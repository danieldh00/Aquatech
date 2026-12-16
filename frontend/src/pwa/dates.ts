/**
 * Dates for the screens of the mobile app (Melding: TAK-0036): today in Europe/Amsterdam, a day further or back, the
 * Monday of a week and short Dutch labels. Dates travel as `YYYY-MM-DD` text, so no time zone can shift a day.
 */
const isoFormat = new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Amsterdam', year: 'numeric', month: '2-digit', day: '2-digit' })
const dayFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'UTC', weekday: 'long', day: 'numeric', month: 'long' })
const shortFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'UTC', weekday: 'short', day: 'numeric', month: 'short' })

/** Today in the Netherlands as `YYYY-MM-DD`. */
export function todayIso(now: Date = new Date()): string {
  return isoFormat.format(now)
}

/** Noon UTC of the date, so adding days never crosses a daylight-saving boundary. */
function toDate(iso: string): Date {
  return new Date(`${iso}T12:00:00Z`)
}

/** The date `days` further (negative = back). */
export function addDays(iso: string, days: number): string {
  const date = toDate(iso)
  date.setUTCDate(date.getUTCDate() + days)
  return date.toISOString().slice(0, 10)
}

/** The Monday of the week of the date. */
export function weekStart(iso: string): string {
  const weekday = (toDate(iso).getUTCDay() + 6) % 7
  return addDays(iso, -weekday)
}

/** "dinsdag 16 december". */
export function dayLabel(iso: string): string {
  return dayFormat.format(toDate(iso))
}

/** "di 16 dec". */
export function shortDayLabel(iso: string): string {
  return shortFormat.format(toDate(iso))
}
