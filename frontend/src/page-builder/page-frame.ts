/**
 * The document of the page in the page builder (ADR 0177): an iframe without an address of its own (`srcdoc`), with the stylesheets of
 * the shop or the website. So the page gets the real screen width of a pc or phone, and the app's styles stay outside. The iframe has
 * the same origin and the same content security policy as the app; the public pages stay closed for iframes.
 */
export interface PageFrame {
  /** The document (frameDocument); empty until it is known. */
  source: string
  /** What a screen reader calls the frame. */
  title: string
  /** Selector of the part of the page below which the first block comes. */
  above: string
  /** Nothing on the page reacts to a click by itself. */
  still?: boolean
}

/** The empty document; the page is drawn into its body (Teleport). */
export function frameDocument(styles: readonly string[]): string {
  const links = styles.map((url) => `<link rel="stylesheet" href="${url.replace(/&/g, '&amp;').replace(/"/g, '&quot;')}">`).join('')
  return `<!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Voorbeeld van de pagina</title>${links}</head><body></body></html>`
}

/** The screens the page can be shown on: name and width in pixels. */
export const DEVICES = { pc: ['Pc', 1280], tablet: ['Tablet', 820], phone: ['Telefoon', 390] } as const
export type Device = keyof typeof DEVICES

/** The text of an editable element; only a `long` text keeps its line breaks. */
export function textOf(element: Element, long: boolean): string {
  const parts: string[] = []
  const walk = (node: Node): void => {
    if (node.nodeType === Node.TEXT_NODE) parts.push(node.nodeValue ?? '')
    else if (node.nodeName === 'BR') parts.push('\n')
    else node.childNodes.forEach(walk)
  }
  element.childNodes.forEach(walk)
  const text = parts.join('').replace(/\u00a0/g, ' ')
  // A template may have line breaks around a text, which a browser does not show.
  return long ? text.replace(/\n$/, '') : text.replace(/\s+/g, ' ').trim()
}

export interface Box { left: number, top: number, width: number, height: number }

/** Where an element stands in its document. */
export function boxOf(element: Element): Box {
  const rect = element.getBoundingClientRect()
  const view = element.ownerDocument.defaultView
  return { left: rect.left + (view?.scrollX ?? 0), top: rect.top + (view?.scrollY ?? 0), width: rect.width, height: rect.height }
}

/** The place between the blocks for a height on the page: above the first block whose middle is lower. */
export function placeAt(boxes: readonly Box[], y: number): number {
  const place = boxes.findIndex((box) => y < box.top + box.height / 2)
  return place < 0 ? boxes.length : place
}
