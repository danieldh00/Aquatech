// The formatted description of an article as blocks: a typed copy of hub/frontend/shared/description-format.js (toHtml),
// so the Vue shop page shows exactly what the old page showed, rendered as Vue nodes (no v-html). "## heading" = h3, "**bold**" = strong, a line with
// "* ", "- " or "• " = list item, an empty line = new paragraph.

/** A line that starts with a bullet. */
const BULLET = /^(?:[*•-])\s+(.*)$/
/** A line that is a heading. */
const HEADING = /^#{2,3}\s+(.*)$/
/** A piece of text in a description line: plain or bold. */
export interface DescriptionPart {
  text: string
  bold: boolean
}

/** One block of a description: a heading, a paragraph (lines joined by line breaks) or a list. */
export type DescriptionBlock =
  | { kind: 'heading'; parts: DescriptionPart[] }
  | { kind: 'paragraph'; lines: DescriptionPart[][] }
  | { kind: 'list'; items: DescriptionPart[][] }

/**
 * Splits a line into plain and **bold** parts.
 * @param line The line.
 * @returns The parts in order.
 */
function partsOf(line: string): DescriptionPart[] {
  const parts: DescriptionPart[] = []
  const pattern = /\*\*(?=\S)(.+?)\*\*/g
  let last = 0
  for (const match of line.matchAll(pattern)) {
    if (match.index > last) parts.push({ text: line.slice(last, match.index), bold: false })
    parts.push({ text: match[1] ?? '', bold: true })
    last = match.index + match[0].length
  }
  if (last < line.length) parts.push({ text: line.slice(last), bold: false })
  return parts
}

/**
 * Turns the formatted description into blocks: headings (h3), paragraphs (p) and lists (ul).
 * @param text The description.
 * @returns The blocks, empty without text.
 */
export function descriptionBlocks(text: string): DescriptionBlock[] {
  const lines = text.replace(/\r\n?/g, '\n').split('\n')
  const blocks: DescriptionBlock[] = []
  let paragraph: string[] = []
  let list: string[] = []
  const flushParagraph = (): void => {
    if (paragraph.length) blocks.push({ kind: 'paragraph', lines: paragraph.map(partsOf) })
    paragraph = []
  }
  const flushList = (): void => {
    if (list.length) blocks.push({ kind: 'list', items: list.map(partsOf) })
    list = []
  }
  for (const rawLine of lines) {
    const line = rawLine.trim()
    const bullet = BULLET.exec(line)
    const heading = HEADING.exec(line)
    if (!line) {
      flushParagraph()
      flushList()
    } else if (heading) {
      flushParagraph()
      flushList()
      blocks.push({ kind: 'heading', parts: partsOf(heading[1] ?? '') })
    } else if (bullet) {
      flushParagraph()
      list.push(bullet[1] ?? '')
    } else {
      flushList()
      paragraph.push(line)
    }
  }
  flushParagraph()
  flushList()
  return blocks
}
