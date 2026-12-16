/**
 * Proposals for putting loose articles under one main product (Melding: TAK-0081). Nothing is saved from here: the
 * dialog shows the proposals and the user changes them.
 */

/** Cuts separators and spaces from both ends of a name part. */
function trimmed(text: string): string {
  return text.replace(/^[\s\-–,;:/|]+|[\s\-–,;:/|]+$/g, '')
}

/**
 * The part of each name that differs: the words every name starts with are cut off ("Franklin 4" bronpompmotor 230V
 * 0,75 kW - 1 pk" becomes "0,75 kW - 1 pk"). A name that would end up empty keeps its last word, so every article
 * has something to show.
 */
export function proposeVariantNames(names: readonly string[]): string[] {
  if (names.length < 2) return names.map((name) => name.trim())
  const words = names.map((name) => name.trim().split(/\s+/))
  const shortest = Math.min(...words.map((list) => list.length))
  let common = 0
  while (common < shortest - 1 && words.every((list) => list[common]?.toLowerCase() === words[0]?.[common]?.toLowerCase())) common += 1
  return words.map((list) => trimmed(list.slice(common).join(' ')) || (list[list.length - 1] ?? ''))
}

/**
 * A code for the new main product from the codes of the articles: their common start without the last separator or
 * digits, upper case. Empty when they share nothing useful; the user then types one.
 */
export function proposeGroupCode(codes: readonly string[]): string {
  const first = codes[0]
  if (first === undefined) return ''
  let length = first.length
  for (const code of codes) {
    let same = 0
    while (same < length && same < code.length && code[same]?.toLowerCase() === first[same]?.toLowerCase()) same += 1
    length = same
  }
  const start = first.slice(0, length).replace(/[\s\-._/+]*\d*$/, '')
  return start.length >= 2 ? start.toUpperCase() : ''
}

/** An existing sub-article of the main product: its full name and its value of the option. */
export interface VariantSibling {
  name: string
  value: string
}

/**
 * Proposals in the style of the existing sub-articles (TAK-0142). The words a name shares with the first sibling's
 * name (start and end) are cut off; what is left replaces the sibling's own differing part inside the sibling's value
 * ("4 × 1,5 × 40 meter" with "40" → "10" gives "4 × 1,5 × 10 meter"). Without a usable sibling this is the same as
 * `proposeVariantNames`.
 */
export function proposeVariantNamesLike(names: readonly string[], siblings: readonly VariantSibling[]): string[] {
  const sibling = siblings.find((candidate) => candidate.name.trim() !== '' && candidate.value.trim() !== '')
  if (sibling === undefined) return proposeVariantNames(names)
  const siblingWords = sibling.name.trim().split(/\s+/)
  return names.map((name) => {
    const words = name.trim().split(/\s+/)
    const shortest = Math.min(words.length, siblingWords.length)
    let start = 0
    while (start < shortest - 1 && words[start]?.toLowerCase() === siblingWords[start]?.toLowerCase()) start += 1
    let end = 0
    while (end < shortest - start - 1 && words[words.length - 1 - end]?.toLowerCase() === siblingWords[siblingWords.length - 1 - end]?.toLowerCase()) end += 1
    const own = trimmed(words.slice(start, words.length - end).join(' '))
    const theirs = trimmed(siblingWords.slice(start, siblingWords.length - end).join(' '))
    if (own === '' || theirs === '') return name.trim()
    const at = sibling.value.lastIndexOf(theirs)
    return at < 0 ? own : `${sibling.value.slice(0, at)}${own}${sibling.value.slice(at + theirs.length)}`
  })
}
