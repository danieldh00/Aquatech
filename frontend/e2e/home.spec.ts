import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'

/** The home screen shows the dashboard intro and the KPI block. */
test('shows the dashboard with its KPI block', async ({ page }) => {
  await mockApi(page)
  await page.goto('./')
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
  await expect(page.getByRole('heading', { level: 2, name: "KPI's" })).toBeVisible()
})

/** The dashboard fills the whole content column (no centered max-width) and the top bar says "Overzicht". */
test('dashboard uses the full content width and shows the Overzicht crumb', async ({ page }) => {
  await mockApi(page)
  await page.goto('./')
  await expect(page.getByRole('heading', { level: 2, name: "KPI's" })).toBeVisible()
  const widths = await page.evaluate(() => {
    const dash = document.querySelector('.dash')?.getBoundingClientRect()
    const parent = document.querySelector('.dash')?.parentElement
    const style = parent === null || parent === undefined ? null : getComputedStyle(parent)
    const inner = parent === null || parent === undefined || style === null
      ? 0
      : parent.clientWidth - Number.parseFloat(style.paddingLeft) - Number.parseFloat(style.paddingRight)
    return { dash: dash?.width ?? 0, inner }
  })
  expect(Math.abs(widths.dash - widths.inner)).toBeLessThanOrEqual(1)
  await expect(page.getByRole('navigation', { name: 'Kruimelpad' })).toContainText('Overzicht')
})
