import type { QueryRow } from '@/api/website-figures'
import { inPwa } from '@/pwa/in-pwa'
import { can } from '@/session'

/** Whether the figures may link to the screens of Website; the mobile app does not have those (Melding: TAK-0665). */
export const opensWebsite = (): boolean => !inPwa() && can('website.inzien')

/** How the figures of the website are written. Null is "not counted". */
export const number = (value: number | null | undefined): string => (value === null || value === undefined ? '–' : value.toLocaleString('nl-NL'))
export const decimal = (value: number): string => value.toLocaleString('nl-NL', { minimumFractionDigits: 1, maximumFractionDigits: 1 })
export const percent = (part: number, whole: number): string => (whole === 0 ? '–' : `${decimal((part / whole) * 100)}%`)
/** Position 0 is what Google gives when nobody saw the site. */
export const position = (value: number): string => (value > 0 ? decimal(value) : '–')
export const compared = (label: string, before: string): string => (before === '–' ? label : `${label} · ${before} in de periode ervoor`)
/** 1:05 */
export const minutes = (seconds: number | null): string => (seconds === null ? '–' : `${String(Math.floor(seconds / 60))}:${String(seconds % 60).padStart(2, '0')}`)
export const barName = (bar: { from: string, until: string }): string => (bar.from === bar.until ? bar.from : `${bar.from} t/m ${bar.until}`)
/** '' stands for every address outside the sitemap. */
export const pageName = (path: string): string => (path === '' ? 'Overige adressen' : path === '/' ? 'Startpagina' : path)

interface Answers { shown: number, agreed: number, refused: number }

/**
 * Which part of the visits with the cookie notice accepted, refused or left it. An answer can come on a day after the notice was shown,
 * so there can be more answers than notices: then nobody left it.
 */
export function cookieShares({ shown, agreed, refused }: Answers): { agreed: string, refused: string, ignored: string } {
  const all = Math.max(shown, agreed + refused)
  return { agreed: percent(agreed, all), refused: percent(refused, all), ignored: percent(all - agreed - refused, all) }
}

/** Limits of our own: Google names none. */
const CHANCE = { from: 4, to: 20, impressions: 10, rows: 10 }

/** Searches where the site is shown often but stands just too low to be clicked. */
export function chances(queries: readonly QueryRow[]): QueryRow[] {
  return queries
    .filter((row) => row.position >= CHANCE.from && row.position <= CHANCE.to && row.impressions >= CHANCE.impressions)
    .sort((a, b) => b.impressions - a.impressions)
    .slice(0, CHANCE.rows)
}
