const dayFormat = new Intl.DateTimeFormat('nl-NL', { timeZone: 'UTC', dateStyle: 'medium' })

/** A day from the API (yyyy-mm-dd) as shown everywhere in the app: "12 dec 2026"; other text stays as it is. */
export function shortDay(day: string): string {
  return /^\d{4}-\d{2}-\d{2}$/.test(day) ? dayFormat.format(new Date(`${day}T12:00:00Z`)) : day
}
