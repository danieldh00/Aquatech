import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { findLayoutProblems } from './support/layout'

test('shows the open tasks on the dashboard and in the bell', async ({ page }) => {
  await mockApi(page)
  await page.goto('./')
  await expect(page.getByRole('heading', { level: 2, name: /Openstaande taken/ })).toBeVisible()
  await expect(page.getByRole('link', { name: /WEB-2026-0001/ })).toBeVisible()
  await page.getByRole('button', { name: /openstaande taken?/i }).click()
  await expect(page.locator('.bell-pop').getByRole('link', { name: /Webshopbestellingen verwerken/ })).toBeVisible()
  expect(await findLayoutProblems(page)).toEqual([])
})
