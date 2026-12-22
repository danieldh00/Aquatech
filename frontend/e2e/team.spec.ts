import AxeBuilder from '@axe-core/playwright'
import { expect, test } from '@playwright/test'

import { mockApi, owner } from './support/api-mock'
import { findLayoutProblems } from './support/layout'
import { openMenu } from './support/menu'

test('opens Gebruikers from the menu and invites a new colleague', async ({ page }) => {
  await mockApi(page)
  await page.goto('./')
  await openMenu(page)
  await page.locator('.at-nav-single').getByRole('link', { name: 'Beheer' }).click()
  await page.getByRole('navigation', { name: 'Beheer' }).waitFor()
  const folded = page.locator('.beheer-toggle')
  if (await folded.isVisible()) await folded.click()
  await page.getByRole('navigation', { name: 'Beheer' }).getByRole('button', { name: 'Organisatie & gebruikers' }).click()
  await page.getByRole('navigation', { name: 'Beheer' }).getByRole('link', { name: 'Gebruikers' }).click()

  await expect(page.getByRole('heading', { level: 1, name: 'Gebruikers' })).toBeVisible()
  await expect(page.getByRole('cell', { name: 'Anna de Vries', exact: true })).toBeVisible()
  await page.getByRole('button', { name: 'Nieuwe medewerker' }).click()

  const dialog = page.getByRole('dialog', { name: 'Nieuwe medewerker' })
  await dialog.getByLabel('Naam').fill('Daan Visser')
  await dialog.getByLabel('E-mailadres').fill('daan@example.com')
  await dialog.getByLabel('Rol').selectOption('werkvoorbereider')
  await dialog.getByRole('button', { name: 'Uitnodigen' }).click()

  await expect(page.getByText('Uitnodiging verstuurd naar daan@example.com.')).toBeVisible()
  await expect(dialog).toBeHidden()
  await expect(page.getByRole('row', { name: /Daan Visser/ })).toContainText('Uitnodiging open')
})

test('hides Beheer and sends a user without the right home', async ({ page }) => {
  await mockApi(page)
  await page.route('**/api/me', (route) => route.fulfill({ json: { ...owner, rights: ['plannen.inzien'] } }))
  await page.goto('./beheer/gebruikers')
  await expect(page).toHaveURL(/\/app\/$/)
  await openMenu(page)
  await expect(page.getByRole('link', { name: 'Gebruikers' })).toHaveCount(0)
})

test('sets the first password from the invitation link and lands on the sign-in screen', async ({ page }) => {
  await mockApi(page, 'guest')
  let sent: unknown = null
  await page.route('**/api/team/set-password', async (route) => {
    sent = await route.request().postDataJSON()
    return route.fulfill({ json: { message: 'Je wachtwoord is ingesteld.' } })
  })

  await page.goto('./wachtwoord-instellen?token=e2e-token&email=nieuw%40example.com')
  await expect(page).toHaveURL(/\/wachtwoord-instellen$/)
  await expect(page.getByText('nieuw@example.com')).toBeVisible()
  await page.getByLabel('Nieuw wachtwoord').fill('een heel lang wachtwoord')
  await page.getByLabel('Herhaal het wachtwoord').fill('een heel lang wachtwoord')
  await page.getByRole('button', { name: 'Wachtwoord instellen' }).click()

  await expect(page).toHaveURL(/\/inloggen\?wachtwoord=ingesteld$/)
  await expect(page.getByText('Je wachtwoord is ingesteld.')).toBeVisible()
  expect(sent).toEqual({ token: 'e2e-token', email: 'nieuw@example.com', password: 'een heel lang wachtwoord', password_confirmation: 'een heel lang wachtwoord' })
})

test('lays out the rights of a person and the role editor without problems', async ({ page }) => {
  await mockApi(page)
  await page.goto('./beheer/gebruikers')
  await page.getByRole('button', { name: 'Anna de Vries bewerken' }).click()
  await expect(page.getByRole('heading', { level: 1, name: 'Rechten van Anna de Vries — rol: Installateur' })).toBeVisible()
  await expect(page.getByText('+ extra').first()).toBeVisible()
  await expect(page.getByText('− beperkt').first()).toBeVisible()
  expect((await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze()).violations.map((violation) => violation.id)).toEqual([])
  expect(await findLayoutProblems(page)).toEqual([])

  await page.goto('./beheer/rollen')
  await page.getByRole('button', { name: 'Rol Installateur bewerken' }).click()
  await expect(page.getByRole('heading', { name: 'Rol: Installateur' })).toBeVisible()
  await expect(page.getByRole('radiogroup', { name: 'Niveau Beregeningsplanner' }).getByRole('radio', { name: 'Bewerken' })).toBeChecked()
  expect(await findLayoutProblems(page)).toEqual([])
})
