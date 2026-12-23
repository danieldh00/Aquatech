/** The sort a table reports: the column key and the direction. */
export interface SortState {
  key: string
  direction: 'asc' | 'desc'
}

const collator = new Intl.Collator('nl', { numeric: true, sensitivity: 'base' })

const months = ['jan', 'feb', 'mrt', 'apr', 'mei', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec']

/** A comparable key: `undefined` = empty (always last), a number, or text. */
type SortKey = number | string | undefined

/**
 * Turns a cell value into a sort key. Numbers, booleans and dates stay numeric; strings that look like an ISO date,
 * an nl-NL date (14-12-2026 or 14 dec 2026, optional time), or an nl-NL number/money/percentage (€ 1.234,56) become numbers;
 * the rest is text.
 */
export function sortKeyOf(value: unknown): SortKey {
  if (value === null || value === undefined) return undefined
  if (typeof value === 'number') return Number.isNaN(value) ? undefined : value
  if (typeof value === 'boolean') return value ? 1 : 0
  if (value instanceof Date) return value.getTime()
  if (typeof value !== 'string') return undefined
  const text = value.trim()
  if (text === '') return undefined
  if (/^\d{4}-\d{2}-\d{2}/.test(text)) {
    const time = Date.parse(text)
    if (!Number.isNaN(time)) return time
  }
  const date = /^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})(?:[ T]+(\d{1,2}):(\d{2}))?$/.exec(text)
  if (date) return Date.UTC(Number(date[3]), Number(date[2]) - 1, Number(date[1]), Number(date[4] ?? 0), Number(date[5] ?? 0))
  const named = /^(\d{1,2}) ([a-z]{3})\.? (\d{4})(?:,? (\d{1,2}):(\d{2}))?$/.exec(text)
  const month = months.indexOf(named?.[2] ?? '')
  if (named && month >= 0) return Date.UTC(Number(named[3]), month, Number(named[1]), Number(named[4] ?? 0), Number(named[5] ?? 0))
  const money = /^([-−])?\s*(?:€\s*)?([-−])?\s*(\d{1,3}(?:\.\d{3})+(?:,\d+)?|\d+(?:[.,]\d+)?)\s*[%€]?$/.exec(text)
  if (money) {
    const digits = money[3] ?? ''
    const thousands = /^\d{1,3}(?:\.\d{3})+/.test(digits)
    const plain = thousands ? digits.replace(/\./g, '').replace(',', '.') : digits.replace(',', '.')
    const negative = money[1] !== undefined || money[2] !== undefined
    return negative ? -Number(plain) : Number(plain)
  }
  return text
}

/** Compares two sort keys ascending: numbers before text, text by locale nl (numeric); empty is handled by the caller. */
function compareKeys(left: Exclude<SortKey, undefined>, right: Exclude<SortKey, undefined>): number {
  if (typeof left === 'number' && typeof right === 'number') return left - right
  if (typeof left === 'number') return -1
  if (typeof right === 'number') return 1
  return collator.compare(left, right)
}

/**
 * Returns a sorted copy of the rows on one column; empty cells stay at the bottom in both directions.
 * `valueOf` reads the value to sort on; default is `row[sort.key]`.
 */
export function sortRows<Row>(rows: readonly Row[], sort: SortState, valueOf?: (row: Row) => unknown): Row[] {
  const factor = sort.direction === 'asc' ? 1 : -1
  const read = valueOf ?? ((row: Row) => (row as Record<string, unknown>)[sort.key])
  const keyed = rows.map((row) => ({ row, key: sortKeyOf(read(row)) }))
  keyed.sort((left, right) => {
    if (left.key === undefined || right.key === undefined) return left.key === right.key ? 0 : left.key === undefined ? 1 : -1
    return factor * compareKeys(left.key, right.key)
  })
  return keyed.map((entry) => entry.row)
}
