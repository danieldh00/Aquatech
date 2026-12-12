/**
 * Rights that need other rights (ADR 0020), the same rule as the backend's `Rights::withNeeds`: a chosen right brings
 * every right it needs, along the whole chain, so the role editor shows what the server will store.
 */

/** The part of a catalogue entry these helpers read. */
export interface RightNeeds {
  key: string
  needs: readonly string[]
}

/** The given rights plus everything they need, in catalogue order. Unknown keys are dropped. */
export function rightsWithNeeds(rights: readonly string[], catalogue: readonly RightNeeds[]): string[] {
  const byKey = new Map(catalogue.map((right) => [right.key, right]))
  const found = new Set<string>()
  const todo = [...rights]
  for (let right = todo.pop(); right !== undefined; right = todo.pop()) {
    const entry = byKey.get(right)
    if (entry === undefined || found.has(right)) continue
    found.add(right)
    todo.push(...entry.needs)
  }
  return catalogue.filter((right) => found.has(right.key)).map((right) => right.key)
}

/** Keys of the checked rights that need `key` (directly or through another right), in catalogue order. */
export function neededBy(key: string, checked: readonly string[], catalogue: readonly RightNeeds[]): string[] {
  return checked.filter((other) => other !== key && rightsWithNeeds([other], catalogue).includes(key))
}
