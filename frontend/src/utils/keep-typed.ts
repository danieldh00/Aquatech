/**
 * Merging what the server has now with what somebody typed (Melding: TAK-0391, TAK-0525): a value the user changed stays,
 * every other value follows the server. Without this the next save writes an old value back over a newer one.
 */

/** Whether two field values are the same; a missing value equals an empty one. */
function same(left: unknown, right: unknown): boolean {
  return JSON.stringify(left ?? '') === JSON.stringify(right ?? '')
}

/**
 * The fresh values with the typed ones on top.
 *
 * @param typed what is on the screen
 * @param before what the server sent when the screen was filled
 * @param fresh what the server has now (never changed by later typing: values are copied)
 */
export function keepTyped<T extends object>(typed: T, before: T, fresh: T): T {
  const merged = { ...fresh }
  for (const key of Object.keys({ ...fresh, ...typed }) as (keyof T)[]) {
    if (!same(typed[key], before[key])) merged[key] = typed[key]
    else if (key in fresh) merged[key] = structuredClone(fresh[key])
  }
  return merged
}

/**
 * The same for a list of rows with an id: rows somebody added or removed on the screen stay that way, rows that came or
 * went on the server follow it.
 *
 * @param idOf the id of a row
 * @param merge how one row is merged; default field by field
 */
export function keepTypedRows<T extends object>(typed: readonly T[], before: readonly T[], fresh: readonly T[], idOf: (row: T) => string, merge: (typed: T, before: T, fresh: T) => T = keepTyped): T[] {
  const old = new Map(before.map((row) => [idOf(row), row]))
  const now = new Map(fresh.map((row) => [idOf(row), row]))
  const shown = new Set(typed.map(idOf))
  const kept = typed.flatMap((row) => {
    const was = old.get(idOf(row))
    const next = now.get(idOf(row))
    if (was === undefined) return [row]
    if (next === undefined) return same(row, was) ? [] : [row]
    return [merge(row, was, next)]
  })
  return [...kept, ...fresh.filter((row) => !old.has(idOf(row)) && !shown.has(idOf(row)))]
}
