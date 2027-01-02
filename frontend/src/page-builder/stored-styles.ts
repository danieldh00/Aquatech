/**
 * The content security policy of the app lets no style attribute in HTML do anything. A text of a page can have them (a centred line,
 * the width of a picture), so they are set again by script, which is allowed. Only for texts the server has cleaned.
 */
export function applyStyles(root: Element): void {
  for (const element of [root, ...root.querySelectorAll('[style]')]) {
    const style = element.getAttribute('style')
    if (style !== null && 'style' in element) (element as HTMLElement).style.cssText = style
  }
}

/** The same for everything that is drawn later. */
export function keepStyles(root: Element): MutationObserver {
  applyStyles(root)
  const observer = new MutationObserver((changes) => {
    for (const { addedNodes } of changes) addedNodes.forEach((node) => { if (node.nodeType === Node.ELEMENT_NODE) applyStyles(node as Element) })
  })
  observer.observe(root, { childList: true, subtree: true })
  return observer
}
