/** The period presets of the old Rapportage tab, as Y-m-d dates in the local (Amsterdam) calendar. */

export const PERIOD_PRESETS = [
  { value: 'month', label: 'Deze maand' },
  { value: 'last-month', label: 'Vorige maand' },
  { value: '30', label: 'Laatste 30 dagen' },
  { value: 'quarter', label: 'Dit kwartaal' },
  { value: 'year', label: 'Dit jaar' },
  { value: 'last-year', label: 'Vorig jaar' },
  { value: '12', label: 'Laatste 12 maanden' },
  { value: 'custom', label: 'Eigen periode' },
] as const

export type PeriodPreset = (typeof PERIOD_PRESETS)[number]['value']

function ymd(date: Date): string {
  return `${String(date.getFullYear())}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
}

/** The from/to dates of a preset, relative to `today`; null for the custom period. */
export function presetRange(preset: PeriodPreset, today: Date = new Date()): { from: string; to: string } | null {
  const year = today.getFullYear()
  const month = today.getMonth()
  switch (preset) {
    case 'month':
      return { from: ymd(new Date(year, month, 1)), to: ymd(today) }
    case 'last-month':
      return { from: ymd(new Date(year, month - 1, 1)), to: ymd(new Date(year, month, 0)) }
    case '30':
      return { from: ymd(new Date(year, month, today.getDate() - 29)), to: ymd(today) }
    case 'quarter':
      return { from: ymd(new Date(year, Math.floor(month / 3) * 3, 1)), to: ymd(today) }
    case 'year':
      return { from: ymd(new Date(year, 0, 1)), to: ymd(today) }
    case 'last-year':
      return { from: ymd(new Date(year - 1, 0, 1)), to: ymd(new Date(year - 1, 11, 31)) }
    case '12':
      return { from: ymd(new Date(year, month - 11, 1)), to: ymd(today) }
    case 'custom':
      return null
  }
}
