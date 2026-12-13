/** Text helpers of Mijn portaal, formatted like the old portal (long day names, medium date with time). */

/** "vrijdag 25 december 2026" for a `YYYY-MM-DD` date; empty without a date. */
export function longDay(date: string | null | undefined): string {
  if (!date) return ''
  const parsed = new Date(`${date.slice(0, 10)}T12:00:00`)
  return Number.isNaN(parsed.getTime()) ? '' : parsed.toLocaleDateString('nl-NL', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })
}

/** "12 dec 2026, 10:13" for a moment in ISO form; empty without a moment. */
export function mediumMoment(iso: string | null | undefined): string {
  if (!iso) return ''
  const parsed = new Date(iso)
  return Number.isNaN(parsed.getTime()) ? '' : parsed.toLocaleString('nl-NL', { dateStyle: 'medium', timeStyle: 'short' })
}

/** The moment of a work order in plain words: "vrijdag 25 december 2026, 13:00–15:00 (2 werkdagen)"; empty when not planned. */
export function plannedMoment(item: { planned_date: string | null; start_time: string | null; end_time: string | null; days: number }): string {
  if (!item.planned_date) return ''
  const time = item.start_time ? `, ${item.start_time}${item.end_time ? `–${item.end_time}` : ''}` : ''
  const days = item.days > 1 ? ` (${String(item.days)} werkdagen)` : ''
  return `${longDay(item.planned_date)}${time}${days}`
}

/** The status of a melding in the words of the customer. */
export const REQUEST_STATUS: Record<string, string> = {
  nieuw: 'Ontvangen', in_behandeling: 'In behandeling', ingepland: 'Ingepland', afgehandeld: 'Afgehandeld',
  afgewezen: 'Niet in behandeling genomen', ingetrokken: 'Ingetrokken',
}

/** The tone of the status pill of a melding. */
export function requestTone(status: string): 'neutral' | 'success' | 'info' | 'warning' | 'danger' {
  if (status === 'nieuw') return 'warning'
  if (status === 'in_behandeling') return 'info'
  if (status === 'ingepland') return 'info'
  if (status === 'afgehandeld') return 'success'
  if (status === 'afgewezen') return 'danger'
  return 'neutral'
}

/** The kind of a melding in words. */
export const REQUEST_KIND: Record<string, string> = { storing: 'Storing', onderhoud: 'Onderhoud', overig: 'Vraag of verzoek' }

/** The appointment states with the words of the old portal. */
export const APPOINTMENT_STATE: Record<string, string> = { wacht: 'Wacht op uw bevestiging', bevestigd: 'Door u bevestigd', ander_moment: 'Ander moment gevraagd' }

/** The tone of a work order status pill. */
export function workTone(status: string): 'neutral' | 'success' | 'info' | 'warning' | 'danger' {
  if (status === 'gereed') return 'success'
  if (status === 'geannuleerd') return 'danger'
  if (status === 'bezig') return 'info'
  if (status === 'open') return 'warning'
  return 'info'
}

/** The tone of an appointment state pill. */
export function stateTone(state: string): 'neutral' | 'success' | 'info' | 'warning' | 'danger' {
  if (state === 'wacht') return 'warning'
  if (state === 'bevestigd') return 'success'
  if (state === 'ander_moment') return 'danger'
  return 'neutral'
}
