import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'

/** The home screen shows the dashboard intro and the KPI block. */
test('shows the dashboard with its KPI block', async ({ page }) => {
  await mockApi(page)
  await page.goto('./')
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
  await expect(page.getByRole('heading', { level: 2, name: "KPI's" })).toBeVisible()
})
