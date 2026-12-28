import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { openPart } from './support/work-order'

/**
 * Meerwerk and the nacalculatie on a work order (ADR 0170) as the administrator sees them: what waits for a decision, planned
 * against used with only the differences marked, the result, and why it cannot be made final yet.
 */
test('the nacalculatie shows planned, used and margin, and Meerwerk waits for a decision', async ({ page }) => {
  await mockApi(page)
  await page.goto('./werkorders/0193a1c2-7d4e-7f00-8a00-0000000b0001')

  await openPart(page, 'Nacalculatie')
  const card = page.locator('section').filter({ has: page.getByRole('heading', { name: 'Nacalculatie' }) }).last()
  await expect(card.getByText('Concept', { exact: true })).toBeVisible()
  await expect(card.getByText('Marge € 108,75 (36,7%)')).toBeVisible()
  await expect(card.locator('.wo-costing__more')).toHaveText(['+1', '+1'])
  await expect(card.locator('.wo-costing__less')).toHaveText(['-0,5'])
  await expect(card.getByText('Geen kostprijs voor Losse koppeling')).toBeVisible()
  await expect(card.getByText('Zet de werkorder eerst op Gereed.')).toBeVisible()
  await expect(card.getByRole('button', { name: 'Definitief maken' })).toBeDisabled()

  await openPart(page, 'Meerwerk')
  const extras = page.locator('section').filter({ has: page.getByRole('heading', { name: 'Meerwerk' }) }).last()
  await expect(extras.getByRole('button', { name: 'Goedkeuren, op de factuur' })).toBeEnabled()
  await expect(extras.getByText('Op de factuur', { exact: true })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Afboeken' })).toHaveCount(0)
})
