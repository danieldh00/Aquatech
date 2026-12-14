import type { Page } from '@playwright/test'

/**
 * DOM/CSS layout checks (no screenshots). Returns a list of human-readable problems:
 * - horizontal overflow of the page,
 * - visible elements that stick out of the viewport horizontally. Exempt: elements inside an intended
 *   horizontal scroller (`data-layout-scroll-x`, e.g. the board on 375 px) or inside a clipping box
 *   (overflow-x hidden/clip, whose clipping is reported by the rule below); the container itself is checked,
 * - unintended horizontal scrolling: a box that scrolls sideways (scrollWidth > clientWidth with overflow-x
 *   auto/scroll) without `data-layout-scroll-x`. Note that `overflow-y: auto` alone computes overflow-x to
 *   auto as well, so a vertical scroll area with a too-wide child is caught here,
 * - text clipped inside its own box (overflow hidden with scrollWidth > clientWidth),
 * - overlapping siblings (two visible, non-positioned children of one parent that intersect; inline
 *   elements are compared per line box via getClientRects, so wrapped text does not count). A sticky
 *   table cell (a frozen first column) is skipped: it covers the cells that scroll under it by design,
 * - interactive elements smaller than 24×24 px (WCAG 2.2 target size, minimum; links in running text exempt).
 *
 * Elements can opt out with `data-layout-ignore` (e.g. intentional overlays); an intended sideways
 * scroller gets `data-layout-scroll-x`.
 */
export async function findLayoutProblems(page: Page): Promise<string[]> {
  return page.evaluate(() => {
    const problems: string[] = []
    const tolerance = 1
    const doc = document.documentElement
    const viewportWidth = doc.clientWidth

    const describe = (el: Element): string => {
      const id = el.id ? `#${el.id}` : ''
      const cls = typeof el.className === 'string' && el.className ? `.${el.className.trim().split(/\s+/).join('.')}` : ''
      const text = el.textContent.trim().slice(0, 30)
      return `<${el.tagName.toLowerCase()}${id}${cls}> "${text}"`
    }
    const isVisible = (el: Element): boolean => {
      const style = getComputedStyle(el)
      const rect = el.getBoundingClientRect()
      return style.display !== 'none' && style.visibility !== 'hidden' && rect.width > 0 && rect.height > 0
    }
    const ignored = (el: Element): boolean => el.closest('[data-layout-ignore]') !== null
    /**
     * Whether an ancestor (below body) legitimately takes over the horizontal check: an opted-in scroller, or a
     * clipping box. Computed style cannot tell an intended sideways scroller from a vertical scroll area
     * (overflow-y: auto turns overflow-x into auto too), hence the explicit `data-layout-scroll-x`.
     */
    const inHorizontalContainer = (el: Element): boolean => {
      for (let node = el.parentElement; node && node !== document.body; node = node.parentElement) {
        if (node.hasAttribute('data-layout-scroll-x') || ['hidden', 'clip'].includes(getComputedStyle(node).overflowX)) return true
      }
      return false
    }
    const intersects = (a: DOMRect, b: DOMRect): boolean =>
      Math.min(a.right, b.right) - Math.max(a.left, b.left) > tolerance && Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top) > tolerance
    /** Line boxes for inline elements (a wrapped span has one rect per line), else the border box. */
    const boxes = (el: Element): DOMRect[] => {
      const rects = getComputedStyle(el).display === 'inline' ? Array.from(el.getClientRects()) : []
      return rects.length > 0 ? rects : [el.getBoundingClientRect()]
    }

    if (doc.scrollWidth > viewportWidth + tolerance) {
      problems.push(`page overflows horizontally: ${String(doc.scrollWidth)}px > ${String(viewportWidth)}px`)
    }

    const elements = Array.from(document.body.querySelectorAll('*')).filter((el) => isVisible(el) && !ignored(el))

    for (const el of elements) {
      const rect = el.getBoundingClientRect()
      const style = getComputedStyle(el)
      if ((rect.left < -tolerance || rect.right > viewportWidth + tolerance) && !inHorizontalContainer(el)) {
        problems.push(`outside viewport: ${describe(el)} (${String(Math.round(rect.left))}..${String(Math.round(rect.right))})`)
      }
      const scrollsX = ['auto', 'scroll'].includes(style.overflowX) && el.scrollWidth > el.clientWidth + tolerance
      if (scrollsX && !el.hasAttribute('data-layout-scroll-x')) {
        problems.push(`unintended horizontal scroll: ${describe(el)} (${String(el.scrollWidth)}px in ${String(el.clientWidth)}px)`)
      }
      const clips = ['hidden', 'clip'].includes(style.overflowX)
      // A form field scrolls its own value by design: a long value in an input is not clipped layout.
      const isField = el.matches('input, textarea')
      if (clips && !isField && el.scrollWidth > el.clientWidth + tolerance && style.textOverflow !== 'ellipsis') {
        problems.push(`clipped content: ${describe(el)}`)
      }
      // WCAG 2.5.8 exempts links inside running text (inline exception).
      const inlineTextLink = el.matches('a[href]') && style.display === 'inline' && el.closest('p, li, td, dd') !== null
      if (!inlineTextLink && el.matches('a[href], button, input, select, textarea') && (rect.width < 24 || rect.height < 24)) {
        problems.push(`target smaller than 24px: ${describe(el)} (${String(Math.round(rect.width))}×${String(Math.round(rect.height))})`)
      }
    }

    const inFlow = (el: Element): boolean => {
      const position = getComputedStyle(el).position
      // A frozen table column scrolls other cells under itself on purpose.
      if (position === 'sticky' && el.matches('th, td')) return false
      return ['static', 'relative', 'sticky'].includes(position)
    }
    for (const parent of elements.concat(document.body)) {
      const children = Array.from(parent.children).filter((c) => isVisible(c) && !ignored(c) && inFlow(c))
      for (let i = 0; i < children.length; i++) {
        for (let j = i + 1; j < children.length; j++) {
          const a = children[i]
          const b = children[j]
          if (!a || !b) continue
          const boxesB = boxes(b)
          if (boxes(a).some((ra) => boxesB.some((rb) => intersects(ra, rb)))) {
            problems.push(`overlap: ${describe(children[i] as Element)} and ${describe(children[j] as Element)}`)
          }
        }
      }
    }
    return problems
  })
}
