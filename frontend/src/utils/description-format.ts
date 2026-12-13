/**
 * Format of the article description (the webshop text): plain text with a few marks. "## title" is a sub-heading,
 * "**bold**" is bold, a line that starts with "* ", "- " or "• " is a list item, an empty line starts a new
 * paragraph. The shop shows it the same way; this parser only feeds the preview under the field (no HTML is built,
 * so nothing can be injected).
 */

/** A piece of text: plain or bold. */
export interface Span {
  text: string
  bold: boolean
}

export type Block =
  | { kind: 'heading'; spans: Span[] }
  | { kind: 'paragraph'; lines: Span[][] }
  | { kind: 'list'; items: Span[][] }

const BULLET = /^[*•-]\s+(.*)$/
const HEADING = /^#{2,3}\s+(.*)$/

/** Splits one line into plain and bold spans. */
export function spansOf(line: string): Span[] {
  const spans: Span[] = []
  let last = 0
  for (const match of line.matchAll(/\*\*(?=\S)(.+?)\*\*/g)) {
    if (match.index > last) spans.push({ text: line.slice(last, match.index), bold: false })
    spans.push({ text: match[1] ?? '', bold: true })
    last = match.index + match[0].length
  }
  if (last < line.length) spans.push({ text: line.slice(last), bold: false })
  return spans
}

/** The blocks of a description: headings, paragraphs and lists. */
export function parseDescription(text: string): Block[] {
  const blocks: Block[] = []
  let paragraph: Span[][] = []
  let list: Span[][] = []
  const flush = (): void => {
    if (paragraph.length > 0) blocks.push({ kind: 'paragraph', lines: paragraph })
    if (list.length > 0) blocks.push({ kind: 'list', items: list })
    paragraph = []
    list = []
  }
  for (const raw of text.replace(/\r\n?/g, '\n').split('\n')) {
    const line = raw.trim()
    const heading = HEADING.exec(line)
    const bullet = BULLET.exec(line)
    if (line === '') {
      flush()
    } else if (heading !== null) {
      flush()
      blocks.push({ kind: 'heading', spans: spansOf(heading[1] ?? '') })
    } else if (bullet !== null) {
      if (paragraph.length > 0) flush()
      list.push(spansOf(bullet[1] ?? ''))
    } else {
      if (list.length > 0) flush()
      paragraph.push(spansOf(line))
    }
  }
  flush()
  return blocks
}
