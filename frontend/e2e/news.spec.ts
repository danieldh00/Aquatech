import { expect, test } from '@playwright/test'

import { mockApi, owner } from './support/api-mock'
import { findLayoutProblems } from './support/layout'
import { openMenu } from './support/menu'

test('opens Nieuws from the menu and places a message with mail', async ({ page }) => {
  await mockApi(page)
  await page.goto('./')
  await openMenu(page)
  await page.getByRole('link', { name: 'Nieuws' }).click()

  await expect(page.getByRole('heading', { level: 1, name: 'Nieuws' })).toBeVisible()
  await expect(page.getByRole('heading', { level: 2, name: 'Kerstsluiting' })).toBeVisible()
  await page.getByRole('button', { name: 'Nieuw bericht' }).click()

  const dialog = page.getByRole('dialog', { name: 'Nieuw bericht' })
  await dialog.getByLabel('Titel').fill('Opruimdag')
  await dialog.getByLabel('Bericht').fill('Vrijdag ruimen we de loods op.')
  await dialog.getByLabel("Ook mailen naar de collega's").check()
  await dialog.getByRole('button', { name: 'Plaatsen' }).click()

  await expect(page.getByText("Het bericht is geplaatst. Het is naar 3 collega's gemaild.")).toBeVisible()
  await expect(dialog).toBeHidden()
  await expect(page.getByRole('heading', { level: 2, name: 'Opruimdag' })).toBeVisible()
})

test('a user without the right reads but cannot post', async ({ page }) => {
  await mockApi(page)
  await page.route('**/api/me', (route) => route.fulfill({ json: { ...owner, rights: ['plannen.inzien'] } }))
  await page.route(
    (url) => url.pathname.endsWith('/api/news'),
    (route) => route.fulfill({ json: { data: [], releases: [], seen_release: null, unread: 0, seen_at: '2026-12-10T08:00:00Z', can_post: false } }),
  )
  await page.goto('./nieuws')
  await expect(page.getByText('Er zijn nog geen berichten.')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Nieuw bericht' })).toHaveCount(0)
})

test('shows the version log next to the messages', async ({ page }) => {
  await mockApi(page)
  await page.goto('./nieuws')
  await expect(page.getByRole('heading', { level: 2, name: 'Wat is nieuw in de app' })).toBeVisible()
  await expect(page.getByText('versie 1.77.8')).toBeVisible()
  expect(await findLayoutProblems(page)).toEqual([])
})

test('lays out the message dialog without problems', async ({ page }) => {
  await mockApi(page)
  await page.goto('./nieuws')
  await page.getByRole('button', { name: 'Bericht Nieuwe bus bewerken' }).click()
  await expect(page.getByRole('dialog', { name: 'Bericht bewerken' })).toBeVisible()
  expect(await findLayoutProblems(page)).toEqual([])
})
