/**
 * The document of the live page (ADR 0177): an iframe without an address of its own (`srcdoc`), with the stylesheets of the
 * shop. So the page gets the real screen width of a pc or phone, and the app's styles stay outside. The iframe has the
 * same origin and the same content security policy as the app; the public shop pages stay closed for iframes.
 */

/** The stylesheets: those of the shop, and the marks of the editor (served next to them, no visitor loads that one). */
const STYLES = ['brand.css', 'winkel.css', 'pagina-bewerken.css']

/** The empty document; the shop's page is drawn into its body (Teleport). */
export function frameDocument(version: string): string {
  const links = STYLES.map((name) => `<link rel="stylesheet" href="/assets/${name}?v=${encodeURIComponent(version)}">`).join('')
  return `<!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Voorbeeld van de pagina</title>${links}</head><body></body></html>`
}

/** The screens the page can be shown on: name and width in pixels. */
export const DEVICES = { pc: ['Pc', 1280], tablet: ['Tablet', 820], phone: ['Telefoon', 390] } as const
export type Device = keyof typeof DEVICES

/** The text of an editable element: its own text, with a line break for every <br>. */
export function textOf(element: Element): string {
  const parts: string[] = []
  const walk = (node: Node): void => {
    if (node.nodeType === Node.TEXT_NODE) parts.push(node.nodeValue ?? '')
    else if (node.nodeName === 'BR') parts.push('\n')
    else node.childNodes.forEach(walk)
  }
  element.childNodes.forEach(walk)
  return parts.join('').replace(/\u00a0/g, ' ').replace(/\n$/, '')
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
