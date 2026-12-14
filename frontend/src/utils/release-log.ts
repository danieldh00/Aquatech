/**
 * Helpers for the version log on the page Nieuws ("Wat is nieuw in de app"): the same rules as the old page.
 */

/** A piece of a line: `bold` for the text between ** marks. */
export interface TextPart {
  text: string
  bold: boolean
}

/** Splits `Nieuwe **Planning**` into parts; no HTML is ever rendered. */
export function boldParts(text: string): TextPart[] {
  const parts: TextPart[] = []
  let last = 0
  for (const match of text.matchAll(/\*\*(.+?)\*\*/g)) {
    if (match.index > last) parts.push({ text: text.slice(last, match.index), bold: false })
    parts.push({ text: match[1] ?? '', bold: true })
    last = match.index + match[0].length
  }
  if (last < text.length) parts.push({ text: text.slice(last), bold: false })
  return parts
}

/** Compares two version numbers ('0.9.0' < '0.10.0'): negative, 0 or positive, like a sort function. */
export function compareVersions(left: string, right: string): number {
  const leftParts = left.split('.').map(Number)
  const rightParts = right.split('.').map(Number)
  for (let index = 0; index < 3; index++) {
    const difference = (leftParts[index] ?? 0) - (rightParts[index] ?? 0)
    if (difference !== 0) return difference
  }
  return 0
}

/**
 * Is this version new for the reader? After a seen version: every later one. Without one: only the newest version,
 * when it came out on or after the day of the last visit.
 */
export function isNewRelease(release: { version: string; date: string }, index: number, seenRelease: string | null, seenAt: string): boolean {
  if (seenRelease !== null && seenRelease !== '') return compareVersions(release.version, seenRelease) > 0
  return index === 0 && release.date >= seenAt.slice(0, 10)
}
