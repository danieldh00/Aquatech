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

/** The parts that need air around them: fields, notices, cards, tables, inputs and buttons. */
const SPACED = '.ui-field, .ui-alert, .ui-card, .ui-table-wrap, .ui-button, .btn, .ui-input, .ui-select, .input, textarea, input:not([type="checkbox"], [type="radio"], [type="hidden"]), select'

/** Less than this between two parts reads as touching. The smallest gap on purpose (label, field, button) is 6 px. */
const MIN_GAP = 4

/** A button right below a field needs more, else it reads as a part of that field. */
const BUTTON_GAP = 8

/**
 * Reports fields, notices, cards, tables, inputs and buttons that (almost) touch each other, wherever they stand in the
 * DOM: two parts of which neither contains the other, next to or below each other with less than 4 px between them
 * (Melding: TAK-0430). A group that is joined on purpose (a segmented switch) gets `data-layout-joined`.
 */
export async function findCrowding(page: Page): Promise<string[]> {
  return page.evaluate(({ selector, minGap, buttonGap }) => {
    const describe = (el: Element): string => {
      const label = el.getAttribute('aria-label') ?? el.getAttribute('placeholder') ?? el.textContent.trim().replace(/\s+/g, ' ')
      return `<${el.tagName.toLowerCase()}.${el.className.trim().split(/\s+/).join('.')}> "${label.slice(0, 30)}"`
    }
    // With a dialog open only that dialog counts: the page behind it is another layer.
    const root = document.querySelector('dialog[open]') ?? document.body
    const parts = Array.from(root.querySelectorAll(selector)).filter((el) => {
      const rect = el.getBoundingClientRect()
      return rect.width > 1 && rect.height > 1 && el.checkVisibility({ visibilityProperty: true, opacityProperty: true }) && el.closest('[data-layout-ignore], [data-layout-joined]') === null
    }).map((el) => ({ el, rect: el.getBoundingClientRect() }))
    const problems: string[] = []
    for (const [index, a] of parts.entries()) {
      for (const b of parts.slice(index + 1)) {
        if (a.el.contains(b.el) || b.el.contains(a.el)) continue
        const vertical = Math.max(a.rect.top, b.rect.top) - Math.min(a.rect.bottom, b.rect.bottom)
        const horizontal = Math.max(a.rect.left, b.rect.left) - Math.min(a.rect.right, b.rect.right)
        // Real overlap is the job of the overlap rule; here one axis overlaps and the other has hardly any room.
        const gap = horizontal < -1 ? vertical : vertical < -1 ? horizontal : Infinity
        const button = [a.el, b.el].filter((el) => el.matches('.ui-button, .btn')).length === 1
        const least = button && horizontal < -1 && [a.el, b.el].some((el) => el.matches('input, select, textarea')) ? buttonGap : minGap
        if (gap > -1 && gap < least) problems.push(`too close (${String(Math.round(gap * 10) / 10)}px): ${describe(a.el)} and ${describe(b.el)}`)
      }
    }
    return problems
  }, { selector: SPACED, minGap: MIN_GAP, buttonGap: BUTTON_GAP })
}

/**
 * The same check inside every dialog of the page. A dialog is in the DOM while it is closed, so it is opened here directly,
 * without the clicks a user needs; a dialog that is only drawn after a choice needs a test of its own.
 */
export async function findDialogCrowding(page: Page): Promise<string[]> {
  const problems: string[] = []
  const dialogs = page.locator('dialog.ui-dialog')
  for (let index = 0; index < await dialogs.count(); index++) {
    const dialog = dialogs.nth(index)
    const title = await dialog.getAttribute('aria-label')
    await dialog.evaluate((el: HTMLDialogElement) => { el.showModal() })
    problems.push(...(await findCrowding(page)).map((problem) => `dialog "${title ?? ''}": ${problem}`))
    await dialog.evaluate((el: HTMLDialogElement) => { el.close() })
  }
  return problems
}

/**
 * Scrolls the page top to bottom in steps and reports every sticky element that ends up under the header bar
 * (TAK-0319: content must never sit behind the bar). A frozen table column (`th`/`td`, sticky on the left) is skipped, and
 * so is the header bar itself. Also reports a page whose `scroll-padding-top` is smaller than the bar, because then a
 * focused field or an anchor link scrolls under it.
 */
export async function findHeaderOverlap(page: Page): Promise<string[]> {
  const problems: string[] = []
  const probe = (): Promise<string[]> =>
    page.evaluate(() => {
      const bar = document.querySelector('.topbar')
      if (bar === null) return []
      const barBottom = bar.getBoundingClientRect().bottom
      const found: string[] = []
      for (const el of Array.from(document.body.querySelectorAll('*'))) {
        if (el === bar || bar.contains(el) || el.matches('th, td')) continue
        const style = getComputedStyle(el)
        if (style.position !== 'sticky' || style.visibility === 'hidden' || style.display === 'none') continue
        const rect = el.getBoundingClientRect()
        if (rect.width === 0 || rect.height === 0) continue
        const top = Number.parseFloat(style.top)
        // Only sticky elements that stick to the top edge can be stuck under the bar.
        if (Number.isNaN(top)) continue
        // Inside a box with its own overflow (hidden, auto, scroll) it sticks within that box, not to the page.
        let boxed = false
        for (let parent = el.parentElement; parent !== null && parent !== document.body; parent = parent.parentElement) {
          if (getComputedStyle(parent).overflowY !== 'visible') boxed = true
        }
        if (boxed) continue
        // It sticks at `top` once the page scrolls (also when this test page is too short to scroll that far), so
        // either the place it is stuck at or its place right now must be below the bar.
        if (top < barBottom - 0.5 && !el.closest('[data-layout-ignore]')) {
          found.push(`${el.tagName.toLowerCase()}.${el.className.trim().split(/\s+/).join('.')} sticks at ${String(Math.round(top))}px, bar ends at ${String(Math.round(barBottom))}px`)
        }
      }
      const padding = Number.parseFloat(getComputedStyle(document.documentElement).scrollPaddingTop)
      if (!(padding >= barBottom - bar.getBoundingClientRect().top)) found.push(`scroll-padding-top (${String(padding)}px) is smaller than the header bar`)
      return found
    })
  const height = await page.evaluate(() => document.documentElement.scrollHeight - window.innerHeight)
  for (let y = 0; y <= Math.max(height, 0); y += 300) {
    await page.evaluate((to) => { window.scrollTo(0, to) }, y)
    problems.push(...(await probe()))
  }
  await page.evaluate(() => { window.scrollTo(0, 0) })
  return Array.from(new Set(problems))
}
