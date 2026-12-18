/**
 * Turns the field errors of an HTTP 422 into one readable line ("Maat: vul een waarde in. Code: …"), so a form that
 * shows only a general message still names every refused field. Returns null when there are no field errors.
 */
export function fieldErrorText(errors: Record<string, string[]>, labels: Record<string, string> = {}): string | null {
  const parts: string[] = []
  for (const [field, messages] of Object.entries(errors)) {
    const label = labels[field] ?? (field.startsWith('values.') ? field.slice('values.'.length) : field)
    for (const message of messages) parts.push(message.startsWith(`${label}:`) ? message : `${label}: ${message}`)
  }
  return parts.length === 0 ? null : parts.join(' ')
}
