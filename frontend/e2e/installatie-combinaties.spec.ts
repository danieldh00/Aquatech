import AxeBuilder from '@axe-core/playwright'
import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { findLayoutProblems } from './support/layout'

/** The parts behind a click: combinations in a post, and choice fields in a template (Melding: TAK-0367), and what the customer sees of it (Melding: TAK-0410). */
test('a post with combinations and a template with choices fit the screen', async ({ page }) => {
  await mockApi(page)
  await page.goto('./offertes/0193a1c2-7d4e-7f00-8a00-0000000b0003')
  await page.getByRole('button', { name: 'Pop-up sproeiers leveren en aanbrengen uitklappen' }).click()
  await expect(page.getByRole('group', { name: 'Combinatie 2' }).getByLabel('Sproeikop')).toBeVisible()
  await page.getByText('Alle artikelen, uren en kosten').click()
  await page.getByRole('switch', { name: 'Inhoud tonen aan klant' }).check()
  await expect(page.getByRole('checkbox', { name: /tonen aan de klant$/ }).first()).toBeChecked()
  await page.evaluate(() => { window.scrollTo(0, 0) })
  expect(await findLayoutProblems(page)).toEqual([])
  expect((await new AxeBuilder({ page }).include('.qt-post__body').analyze()).violations.map((violation) => violation.id)).toEqual([])

  await page.goto('./beheer/installatiesjablonen')
  await page.getByRole('button', { name: 'Zone gazonberegening bewerken' }).click()
  await expect(page.getByLabel('Montagetijd van UD.KBI.20.12 in minuten').first()).toBeVisible()
  await page.getByRole('switch', { name: 'Inhoud tonen aan klant' }).check()
  expect(await findLayoutProblems(page)).toEqual([])
  expect((await new AxeBuilder({ page }).include('dialog[open]').analyze()).violations.map((violation) => violation.id)).toEqual([])
})
