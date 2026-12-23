import type { PlanDraft, PlanEvent, PlanRow } from '@/api/payment-plans'
import { inputToBp, inputToInt } from '@/utils/number-input'

/** An instalment as typed on the screen. */
export interface RowForm {
  /** For v-for; the id on the server is separate, a new row has none. */
  key: number
  id: string | null
  percentage: string
  moment: string
  due_on: string
  description: string
  /** `auto`: added by the choice of the moment, so another moment takes it away again. */
  events: { type: PlanEvent['type']; days: string; auto?: boolean }[]
}

export interface PlanForm {
  schedule: string | null
  method: PlanDraft['method']
  rows: RowForm[]
}

export const ON_DATE = 'datum'
const DELIVERY = 'oplevering'
export const ACCEPTED = 'akkoord'
const WHOLE = 10000
export const MAX_ROWS = 12
const MAX_DAYS = 90

let nextKey = 1

/** Basis points as short text: 40, or 33,33. */
function formatNumber(bp: number): string {
  return (bp / 100).toLocaleString('nl-NL', { maximumFractionDigits: 2 })
}

export function rowForm(row: PlanRow & { id?: string }): RowForm {
  return {
    key: nextKey++, id: row.id ?? null, percentage: formatNumber(row.pct_bp), moment: row.moment, due_on: row.due_on ?? '', description: row.description ?? '',
    events: row.events.map((event) => ({ type: event.type, days: String(event.days) })),
  }
}

export function planForm(plan: PlanDraft | null | undefined): PlanForm | null {
  return plan ? { schedule: plan.schedule, method: plan.method, rows: plan.rows.map(rowForm) } : null
}

/** The events a moment can still get; the server keeps the same rule (PaymentSchedules::allows). */
export function freeEvents(row: RowForm, ownMoment: boolean): PlanEvent['type'][] {
  const taken = row.events.map((event) => event.type)
  return (['mail', 'notice', 'reminder'] as const).filter((type) => !taken.includes(type) && allowed(type, row.moment, ownMoment))
}

function allowed(type: PlanEvent['type'], moment: string, ownMoment: boolean): boolean {
  if (type === 'mail') return moment !== DELIVERY
  return type !== 'notice' || (moment !== ACCEPTED && !ownMoment)
}

/** Drops the events the newly chosen moment does not have. */
export function trimEvents(row: RowForm, ownMoment: boolean): void {
  row.events = row.events.filter((event) => allowed(event.type, row.moment, ownMoment))
}

export function newRow(rows: readonly RowForm[]): RowForm {
  return rowForm({ pct_bp: Math.max(0, WHOLE - total(rows)), moment: DELIVERY, due_on: null, description: null, events: [] })
}

/** The percentages together, in basis points; an unreadable one counts as 0. */
export function total(rows: readonly RowForm[]): number {
  return rows.reduce((sum, row) => sum + (inputToBp(row.percentage) ?? 0), 0)
}

/** Why these instalments cannot be saved, or null. A schedule has no dates; those follow on the quote. */
export function planProblem(rows: readonly RowForm[], dates = true): string | null {
  if (rows.some((row) => !inputToBp(row.percentage))) return 'Vul bij elke termijn een percentage boven 0 in.'
  if (rows.some((row) => row.events.some((event) => event.type !== 'mail' && !validDays(event.days)))) return `Vul bij elke herinnering 1 tot en met ${String(MAX_DAYS)} dagen in.`
  if (dates && rows.some((row) => row.moment === ON_DATE && row.due_on === '')) return 'Kies bij elke termijn "Op datum" een datum.'
  const sum = total(rows)
  return sum === WHOLE ? null : `De termijnen zijn samen ${formatNumber(sum)}%. Dat moet precies 100% zijn.`
}

export function validDays(text: string): boolean {
  const days = inputToInt(text)
  return typeof days === 'number' && days >= 1 && days <= MAX_DAYS
}

/** Whether more than half is asked at the acceptance: allowed, but worth a second look. */
export function asksMuchUpFront(rows: readonly RowForm[]): boolean {
  return total(rows.filter((row) => row.moment === ACCEPTED)) > WHOLE / 2
}

/** The rows for the API; only a change of an accepted quote names the instalments it keeps. */
export function rowsToSend(rows: readonly RowForm[], withIds = false): PlanDraft['rows'] {
  return rows.map((row) => ({
    ...(withIds && row.id !== null ? { id: row.id } : {}),
    pct_bp: inputToBp(row.percentage) ?? 0, moment: row.moment, due_on: row.moment === ON_DATE && row.due_on !== '' ? row.due_on : null, description: row.description.trim() || null,
    events: row.events.map((event) => ({ type: event.type, days: event.type === 'mail' ? 0 : (inputToInt(event.days) ?? 0) })),
  }))
}

export function planToSend(plan: PlanForm | null, withIds = false): PlanDraft | null {
  if (plan === null || plan.rows.length === 0) return null
  return { schedule: plan.schedule, method: plan.method, rows: rowsToSend(plan.rows, withIds) }
}
