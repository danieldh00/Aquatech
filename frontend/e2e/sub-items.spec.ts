import { expect, test } from '@playwright/test'

import { articleId, mockApi } from './support/api-mock'
import { findLayoutProblems } from './support/layout'

/** The Subartikelen block of an article group (TAK-0323, TAK-0325): no layout problems at 1440 and 375 px, with long names. */
const sub = (n: number, name: string, value: string, archived = false) => ({
  id: `0193a1c2-7d4e-7f00-8a00-0000000e01${String(n).padStart(2, '0')}`,
  code: `WC-64${String(n).padStart(2, '0')}`,
  name,
  manufacturer_code: '',
  sub_values: { Variant: value },
  sort: n,
  sale_price_cents: 163 + n,
  archived,
})

test.describe('screen: article group with Subartikelen', () => {
  test.beforeEach(async ({ page }) => {
    await mockApi(page)
    await page.route((url) => url.pathname.endsWith(`/api/articles/${articleId}`), (route) =>
      route.fulfill({
        json: {
          id: articleId, code: 'WC-64', name: 'Unidelta PE knie buitendraad', unit: 'st', ean: null, category_id: null, sub_group_id: null, is_group: true, group_id: null, sub_items_count: 4,
          cost_price_cents: null, sale_price_cents: null, price_mode: 'vast', archived: false, description: null, notes: null, main_group_id: null,
          options: [{ name: 'Variant', values: ['16 mm x 1/2', '16 mm x 3/4', '20 mm x 1/2', '40 mm x 1 1/4"'] }], sub_values: {}, vat_rate: 21, revenue_group: 'producten',
          business_price_cents: null, price_factor: null, weight_grams: null, unit_content: null, stock_managed: false, stock_display: 'auto', stock_display_days: null, specifications: null,
          price: { factor: null, source: null, factor_price_cents: null, margin_pct: null }, group: null, aliases: [], suppliers: [], packagings: [], stock_split: [], stock_loose: null,
          sub_items: [
            sub(0, 'Unidelta PE knie buitendraad 1/2" x 16 mm tyleen koppeling', '16 mm x 1/2'),
            sub(1, 'Unidelta PE knie buitendraad 3/4" x 16 mm tyleen koppeling', '16 mm x 3/4'),
            sub(2, 'Unidelta PE knie buitendraad 1/2" x 20 mm tyleen koppeling', '20 mm x 1/2'),
            sub(3, 'Unidelta PE knie buitendraad 1 1/4" x 40 mm tyleen koppeling', '40 mm x 1 1/4"', true),
          ],
        },
      }),
    )
    await page.goto(`./artikelen/artikel/${articleId}`)
    await page.getByRole('button', { name: 'Subartikelen' }).click()
    await expect(page.getByRole('table', { name: 'Subartikelen van deze artikelgroep' })).toBeVisible()
    await page.waitForLoadState('networkidle')
  })

  test('has no layout problems', async ({ page }) => {
    await page.evaluate(() => {
      window.scrollTo(0, 0)
    })
    expect(await findLayoutProblems(page)).toEqual([])
  })

  test('opens the ⋯ menu of a row without layout problems', async ({ page }) => {
    // The menu closes on scroll: bring the row into view first, so the scroll of the click cannot close it again.
    const menu = page.getByLabel('Acties voor WC-6401')
    await menu.scrollIntoViewIfNeeded()
    await page.evaluate(() => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve))))
    await menu.click()
    await expect(page.getByRole('button', { name: 'Losmaken' }).first()).toBeVisible()
    await page.evaluate(() => {
      window.scrollTo(0, 0)
    })
    expect(await findLayoutProblems(page)).toEqual([])
  })

  test('edits a long name in place without layout problems', async ({ page }) => {
    await page.getByTitle('Naam van WC-6403 wijzigen').click()
    await expect(page.getByLabel('Naam van WC-6403')).toBeVisible()
    await page.evaluate(() => {
      window.scrollTo(0, 0)
    })
    expect(await findLayoutProblems(page)).toEqual([])
  })
})
