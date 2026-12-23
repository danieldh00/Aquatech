import AxeBuilder from '@axe-core/playwright'
import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { findLayoutProblems } from './support/layout'

const QUOTE = './offertes/0193a1c2-7d4e-7f00-8a00-0000000b000'

/** Payment moments on a quote (Melding: TAK-0402). */
test('the payment moments of a quote change and fit the screen', async ({ page }) => {
  await mockApi(page)
  await page.goto(`${QUOTE}3`)
  const first = page.getByRole('listitem', { name: 'Termijn 1' })
  await first.getByLabel('Percentage').fill('60')
  await expect(page.getByText('De termijnen zijn samen 120%.')).toBeVisible()
  await expect(page.getByText('Je vraagt meer dan de helft bij akkoord.')).toBeVisible()
  await page.getByRole('button', { name: 'Termijn 2 verwijderen' }).click()
  await page.getByRole('listitem', { name: 'Termijn 2' }).getByLabel('Percentage').fill('40')
  await expect(page.getByText('De termijnen zijn samen')).toHaveCount(0)
  await page.getByLabel('Gebeurtenis toevoegen bij termijn 2').selectOption('reminder')
  await page.evaluate(() => { window.scrollTo(0, 0) })
  expect(await findLayoutProblems(page)).toEqual([])
  expect((await new AxeBuilder({ page }).include('.plan-rows').analyze()).violations.map((violation) => violation.id)).toEqual([])
})

/** The browser puts the old dot back after a prevented click; it must not win from the new kind. */
test('the dot of the kind of quote follows the kind', async ({ page }) => {
  await mockApi(page)
  await page.goto(`${QUOTE}2`)
  for (const kind of ['Installatie', 'Handel', 'Installatie']) {
    await page.getByRole('radio', { name: kind }).click()
    const remove = page.getByRole('button', { name: 'Verwijderen', exact: true }).and(page.locator('dialog[open] button'))
    if (kind === 'Handel') await remove.click()
    await expect(page.locator('.qt-kind__choice--on')).toHaveText(kind)
    await expect(page.getByRole('radio', { name: kind })).toBeChecked()
  }
})
