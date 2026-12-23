/**
 * Keys that make a booking safe to repeat (Melding: TAK-0393). On a weak connection the server can have the booking while
 * its answer is lost; the second tap then sends the same key, and the server gives the first booking back. The key
 * belongs to what is booked: other content gets another key, and after a success the same content is a new booking.
 */
export function attemptKeys(): { of: (content: unknown) => string; done: (content: unknown) => void } {
  const keys = new Map<string, string>()
  return {
    of(content) {
      const text = JSON.stringify(content)
      const key = keys.get(text) ?? crypto.randomUUID()
      keys.set(text, key)
      return key
    },
    done(content) {
      keys.delete(JSON.stringify(content))
    },
  }
}
