import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'

/** Core flow for now: the app loads and reports whether the API is reachable. */
test('shows the API version when the API is reachable', async ({ page }) => {
  await mockApi(page)
  await page.goto('./')
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
  await expect(page.getByText('API bereikbaar, versie 0.0.0-e2e.')).toBeVisible()
})

test('shows a Dutch error when the API fails', async ({ page }) => {
  await mockApi(page)
  // Registered after mockApi, so this route wins.
  await page.route('**/api/status', (route) => route.fulfill({ status: 500, json: {} }))
  await page.goto('./')
  await expect(page.getByRole('alert')).toContainText('Er ging iets mis')
})
