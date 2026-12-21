import AxeBuilder from '@axe-core/playwright'
import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { findHeaderOverlap, findLayoutProblems } from './support/layout'

/** Voorraad boeken (TAK-0322) with articles listed and a check shown: no layout problems at 1440 and 375 px, no axe violations. */
const articleId = '0193a1c2-7d4e-7f00-8a00-0000000e0006'
const line = {
  article_id: articleId,
  code: '14-1',
  name: '16 x 1/2 — met een lange omschrijving van een koppeling',
  unit: 'st',
  group_code: '14',
  group_name: 'Unidelta PE knie x knie + binnendraad',
  on_hand: '0',
  cost_price_cents: 112,
  transport_cost_cents: 3,
  landed_cents: 115,
}

test.describe('screen: stock-booking filled', () => {
  test.beforeEach(async ({ page }) => {
    await mockApi(page)
    await page.addInitScript((id) => {
      sessionStorage.setItem('stock-book-selection', JSON.stringify([id]))
    }, articleId)
    await page.route('**/api/stock/book-lines**', (route) => route.fulfill({ json: { data: [line, { ...line, article_id: '0193a1c2-7d4e-7f00-8a00-0000000e0007', code: '14-2', on_hand: '12.5' }] } }))
    await page.route('**/api/stock/bulk-book', (route) =>
      route.fulfill({
        json: {
          counts: { wijzigt: 1, ongewijzigd: 0, overgeslagen: 1, fout: 0 },
          totals: { value_difference_cents: 5600, without_price: 0 },
          rows: [{ line: 2, code: '14-1', name: line.name, status: 'wijzigt', problems: [], warnings: [], changes: [{ label: 'Voorraad', from: '0', to: '50 (+50)' }], value_difference_cents: 5600 }],
        },
      }),
    )
    await page.goto('./artikelen/voorraad-boeken')
    await page.getByLabel('Aantal voor 14-1').fill('50')
    await page.locator('[data-test="book-check"]').click()
    await expect(page.locator('[data-test="book-value"]')).toBeVisible()
    await page.waitForLoadState('networkidle')
    await page.evaluate(() => {
      window.scrollTo(0, 0)
    })
  })

  test('has no layout problems', async ({ page }) => {
    expect(await findLayoutProblems(page)).toEqual([])
  })

  test('has no content under the header bar while scrolling', async ({ page }) => {
    expect(await findHeaderOverlap(page)).toEqual([])
  })

  test('has no axe violations (WCAG 2.2 AA)', async ({ page }) => {
    const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze()
    expect(results.violations.map((v) => `${v.id}: ${v.help} (${String(v.nodes.length)}x)`)).toEqual([])
  })
})
