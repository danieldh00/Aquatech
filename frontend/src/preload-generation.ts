/*
 * Which session the data that was loaded ahead belongs to (TAK-0392). A file of its own, because the session and the API
 * client in the main bundle need only this and not `preloaded` (ADR 0014).
 */
let generation = 0

/** Changes when the session ends: what was loaded ahead for one user is never shown to the next one. */
export function preloadGeneration(): number {
  return generation
}

/** The session ended: everything that was loaded ahead is void. */
export function dropPreloads(): void {
  generation++
}
