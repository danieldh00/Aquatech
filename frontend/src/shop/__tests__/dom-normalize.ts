// Turns an HTML document into a canonical text form for comparing the old and the new shop page: elements with
// sorted attributes, text with collapsed whitespace, no comments and no whitespace that only formats the source (it holds a line break).

/**
 * The canonical form of one node and its children.
 * @param node The node.
 * @param depth The indentation level.
 * @returns The lines of the node.
 */
function linesOf(node: Node, depth: number): string[] {
  const indent = '  '.repeat(depth)
  if (node.nodeType === Node.TEXT_NODE) {
    const raw = node.textContent ?? ''
    // Whitespace with a line break only formats the source; a space on one line separates inline content and counts.
    if (!raw.trim() && /\n/.test(raw)) return []
    return [`${indent}"${raw.replace(/\s+/g, ' ')}"`]
  }
  if (node.nodeType !== Node.ELEMENT_NODE) return []
  const element = node as Element
  const attributes = [...element.attributes]
    .map((attribute) => `${attribute.name}="${attribute.value}"`)
    .sort()
    .join(' ')
  const children = [...element.childNodes].flatMap((child) => linesOf(child, depth + 1))
  // The JSON-LD script holds JSON text: compare it as is.
  return [`${indent}<${element.tagName.toLowerCase()}${attributes ? ` ${attributes}` : ''}>`, ...children]
}

/**
 * The canonical text of a whole HTML document.
 * @param html The document.
 * @returns One line per element or text.
 */
export function normalizeDocument(html: string): string {
  const parsed = new DOMParser().parseFromString(html, 'text/html')
  // btw-wissel.js exists only in the new shop (price switch without reload); the old page has no such script.
  // menu.js was only there for a menu with a third level; now it also serves the keyboard (Melding: TAK-0533).
  parsed.querySelectorAll('script[src*="btw-wissel.js"], script[src*="menu.js"]').forEach((script) => {
    script.remove()
  })
  // Also new here: the skip link to the content and the column names in the cells of a table on a phone (Melding: TAK-0533).
  parsed.querySelectorAll('.skip-link').forEach((link) => {
    link.remove()
  })
  parsed.querySelectorAll('main#inhoud').forEach((main) => {
    main.removeAttribute('id')
    main.removeAttribute('tabindex')
  })
  parsed.querySelectorAll('.cart-table td[data-label]').forEach((cell) => {
    cell.removeAttribute('data-label')
  })
  // The address of the small picture of an article was /klein (Melding: TAK-0533).
  parsed.querySelectorAll('img[src$="/miniatuur"]').forEach((image) => {
    image.setAttribute('src', (image.getAttribute('src') ?? '').replace(/miniatuur$/, 'klein'))
  })
  return linesOf(parsed.documentElement, 0).join('\n')
}
