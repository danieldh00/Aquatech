import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'

/**
 * Nacalculatie on a work order (ADR 0084): with the right `nacalculatie` the card shows budget against actual, cost,
 * revenue and margin, the material and the warnings.
 */
test('the costing card shows budget, actual and margin', async ({ page }) => {
  await mockApi(page)
  await page.goto('./werkorders/0193a1c2-7d4e-7f00-8a00-0000000b0001')

  const card = page.locator('section, div').filter({ has: page.getByRole('heading', { name: 'Nacalculatie' }) }).last()
  await expect(card.getByText('Begroting uit offerte OF-2026-0001')).toBeVisible()
  await expect(card.getByRole('cell', { name: 'Korting (Voorjaarsactie)' })).toBeVisible()
  await expect(card.getByText('€ 33,75 (34,9%)').first()).toBeVisible()
  await card.getByText('Materiaal per artikel').click()
  await expect(card.getByText('Losse koppeling (extra)')).toBeVisible()
  await expect(card.getByText('Geen inkoopprijs voor Losse koppeling')).toBeVisible()
  await expect(card.getByRole('button', { name: 'Excel' })).toBeEnabled()
})
