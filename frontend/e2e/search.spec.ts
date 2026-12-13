import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { findLayoutProblems } from './support/layout'
import { openMenu } from './support/menu'

test('finds a customer from the sidebar and opens it', async ({ page }) => {
  await mockApi(page)
  await page.goto('./')
  await openMenu(page)
  await page.getByRole('searchbox').fill('jansen')
  await page.locator('#at-search-results').getByRole('link', { name: /Jan Jansen/ }).click()
  await expect(page).toHaveURL(/\/klanten\/c1$/)
})

test('lays out the search results without problems', async ({ page }) => {
  await mockApi(page)
  await page.goto('./')
  await openMenu(page)
  await page.getByRole('searchbox').fill('jansen')
  await expect(page.locator('#at-search-results').getByRole('link', { name: /Jan Jansen/ })).toBeVisible()
  expect(await findLayoutProblems(page)).toEqual([])
})
