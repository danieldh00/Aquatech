import { expect, test, type Page } from '@playwright/test'

import { drawShopPage, PAGE_KINDS, serveShop, shopPages } from './support/shop-pages'

/**
 * No page of the webshop scrolls sideways on a phone, whatever people fill in (Melding: TAK-0657). Every page type is drawn in
 * every recorded state, once as it is and once with a word of 150 characters in every name, title, description, file name and note.
 * The SSR server and the styles are the real ones, so a new block or page is covered as soon as it has a recorded model.
 */
const WIDTHS = [360, 390]

/** What makes the page wider than the screen: the outermost elements that stick out, without those in a box that scrolls or clips. */
function tooWide(page: Page): Promise<string[]> {
  return page.evaluate(() => {
    const width = document.documentElement.clientWidth
    if (document.documentElement.scrollWidth <= width) return []
    const boxed = (el: Element): boolean => {
      for (let node = el.parentElement; node && node !== document.body; node = node.parentElement) if (getComputedStyle(node).overflowX !== 'visible') return true
      return false
    }
    const out = Array.from(document.body.querySelectorAll('*')).filter((el) => el.getBoundingClientRect().right > width + 1 && !boxed(el))
    const named = (el: Element | null): string => (el ? `${el.tagName.toLowerCase()}${Array.from(el.classList, (part) => `.${part}`).join('')}` : '')
    const lines = out.filter((el) => !out.some((inner) => inner !== el && el.contains(inner))).map((el) => [el.parentElement?.parentElement ?? null, el.parentElement, el].map(named).join(' > '))
    return lines.length > 0 ? [...new Set(lines)].slice(0, 8) : [`page of ${String(document.documentElement.scrollWidth)} px on ${String(width)} px`]
  })
}

const pages = shopPages()

test('webshop: every kind of page is drawn in these tests', () => {
  const drawn = pages.map((entry) => (entry.model.page as { kind?: string } | undefined)?.kind)
  expect(PAGE_KINDS.filter((kind) => !drawn.includes(kind))).toEqual([])
})

for (const name of new Set(pages.map((entry) => entry.name))) {
  for (const long of [false, true]) {
    test(`webshop ${name}: not wider than a phone${long ? ' with very long words' : ''}`, async ({ page }, info) => {
      test.skip(info.project.name !== 'mobile-375', 'The widths are set here, so one project is enough.')
      test.setTimeout(120_000)
      const show = await serveShop(page)
      const problems = new Set<string>()
      for (const entry of pages.filter((candidate) => candidate.name === name)) {
        await show(await drawShopPage(entry, long))
        await expect(page.locator('main')).toBeVisible()
        for (const width of WIDTHS) {
          await page.setViewportSize({ width, height: 800 })
          for (const problem of await tooWide(page)) problems.add(problem)
        }
        // The menu, the filters and the questions, all open.
        await page.evaluate(() => { for (const fold of document.querySelectorAll('details')) fold.open = true })
        for (const problem of await tooWide(page)) problems.add(problem)
      }
      expect([...problems]).toEqual([])
    })
  }
}
