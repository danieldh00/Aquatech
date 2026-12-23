/**
 * The key of one attempt to save something (Melding: TAK-0389). Sending the same input again after a lost answer gives
 * the same key, so the server does it once; other input is another attempt with a key of its own.
 */
export interface Attempt {
  /** The key that goes with this input. */
  keyFor(input: unknown): string
  /** The attempt succeeded: the same input after this is new. */
  done(): void
}

export function createAttempt(): Attempt {
  let current: { input: string; key: string } | null = null
  return {
    keyFor(input) {
      const text = JSON.stringify(input)
      if (current?.input !== text) current = { input: text, key: crypto.randomUUID() }
      return current.key
    },
    done() {
      current = null
    },
  }
}
