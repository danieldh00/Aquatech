import AxeBuilder from '@axe-core/playwright'
import { expect, test, type Page } from '@playwright/test'

import { article, mockApi, pickOrder } from './support/api-mock'
import { findHeaderOverlap, findLayoutProblems } from './support/layout'

/** A composed product (TAK-0373) on the article screen and on the pick screen: no layout problems at 1440 and 375 px, no axe violations. */
const part = (n: number, code: string, name: string, unit: string, quantity: string) => ({
  article_id: `0193a1c2-7d4e-7f00-8a00-0000000f000${String(n)}`, code, name, unit, quantity, stock_managed: true, archived: false,
  cost_price_cents: 410, sale_price_cents: 820, sale_total_cents: 4100,
})
const composition = {
  lines: [part(1, 'KRAAN-34', 'Kogelkraan 3/4 inch met een lange omschrijving van het onderdeel', 'st', '5'), part(2, 'PE-25', 'PE-buis 25 mm', 'm', '0.6')],
  parts_cost_price_cents: 6100, parts_sale_price_cents: 12200, fixed_sale_price_cents: 2500, total_sale_price_cents: 14700,
}

async function check(page: Page): Promise<void> {
  await page.waitForLoadState('networkidle')
  await page.evaluate(() => {
    window.scrollTo(0, 0)
  })
  expect(await findLayoutProblems(page)).toEqual([])
  expect(await findHeaderOverlap(page)).toEqual([])
  const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze()
  expect(results.violations.map((v) => `${v.id}: ${v.help} (${String(v.nodes.length)}x)`)).toEqual([])
}

test('the article screen shows the parts and the added-up price', async ({ page }) => {
  await mockApi(page)
  await page.route('**/api/articles/composition/preview', (route) => route.fulfill({ json: composition }))
  await page.route((url) => url.pathname.endsWith(`/api/articles/${article.id}`), (route) => route.fulfill({ json: { ...article, price_mode: 'onderdelen', composition } }))
  await page.goto(`./artikelen/artikel/${article.id}`)
  await expect(page.getByLabel('Samengesteld product')).toBeChecked()
  await expect(page.getByLabel('Aantal PE-25')).toHaveValue('0,6')
  // The price card starts closed, like every card but Basis and Samenstelling.
  await page.getByText('Prijzen en prijsbepaling').click()
  await expect(page.getByLabel('Verkoopprijs excl. btw')).toHaveValue(/147,00/)
  await check(page)
})

test('the pick screen lists the parts to fetch', async ({ page }) => {
  await mockApi(page)
  const line = {
    ...pickOrder.lines[0], to_make: 2,
    parts: [
      { code: 'KRAAN-34', name: 'Kogelkraan 3/4 inch met een lange omschrijving van het onderdeel', unit: 'st', quantity: '10', location: 'A-01', enough: true },
      { code: 'PE-25', name: 'PE-buis 25 mm', unit: 'm', quantity: '1.2', location: '', enough: false },
    ],
  }
  await page.route((url) => url.pathname.endsWith(`/api/orderpick/orders/${pickOrder.id}`), (route) => route.fulfill({ json: { order: { ...pickOrder, lines: [line] } } }))
  await page.goto(`./orderpick/${pickOrder.id}`)
  await expect(page.getByText('Pak hiervoor')).toBeVisible()
  await check(page)
})
