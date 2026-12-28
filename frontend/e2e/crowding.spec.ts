import { expect, test, type Page } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { findCrowding, findLayoutProblems } from './support/layout'
import { openPart } from './support/work-order'

/**
 * Room between the parts of a screen in a state that only shows after a choice or with special data (Melding: TAK-0430,
 * TAK-0426, TAK-0429). The normal state of every screen, with its dialogs, is checked in screens.spec.ts.
 */
async function expectRoom(page: Page): Promise<void> {
  await page.evaluate(() => { window.scrollTo(0, 0) })
  expect([...await findCrowding(page), ...await findLayoutProblems(page)]).toEqual([])
}

test('Mijn profiel: the notice about a first own password stays clear of the cards', async ({ page }) => {
  await mockApi(page)
  await page.route('**/api/account/profile', (route) => route.fulfill({ status: 403, json: { message: 'Kies eerst een nieuw wachtwoord.', code: 'password_change_required' } }))
  await page.goto('./profiel')
  await expect(page.getByText('Kies eerst een eigen wachtwoord')).toBeVisible()
  await expectRoom(page)
})

test('Klant: the form that erases the personal data has room between its parts', async ({ page }) => {
  await mockApi(page)
  await page.route((url) => url.pathname.endsWith('/anonymize-preview'), (route) => route.fulfill({ json: { anonymized: false, blockers: [], warnings: ['Factuur 2026-0001: nog € 121,00 open.', 'Factuur 2026-0002: nog € 60,50 open.'] } }))
  await page.goto('./klanten')
  await page.locator('.ui-table a').first().click()
  await page.getByRole('button', { name: 'Persoonsgegevens wissen' }).click()
  await expect(page.getByRole('button', { name: 'Definitief wissen' })).toBeVisible()
  await expectRoom(page)
})

test('Werkorder: every part open, with both cards being edited and something not saved, has room', async ({ page }) => {
  await mockApi(page)
  await page.goto('./werkorders/0193a1c2-7d4e-7f00-8a00-0000000b0001')
  await expect(page.locator('.ui-fold__toggle').first()).toBeVisible()
  // Closed: every line is at least 44 px high and the page does not scroll sideways.
  for (const box of await page.locator('.ui-fold__toggle').evaluateAll((lines) => lines.map((line) => line.getBoundingClientRect().height))) expect(box).toBeGreaterThanOrEqual(44)
  await expectRoom(page)

  for (const line of await page.locator('.ui-fold__toggle').all()) await line.click()
  await page.getByRole('button', { name: 'Klant en adres bewerken' }).click()
  await page.getByRole('button', { name: 'Planning bewerken' }).click()
  await page.getByLabel('Titel').fill('Aanleg voortuin')
  await expect(page.getByText('Wijzigingen nog niet opgeslagen')).toBeInViewport()
  expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(0)
  await expectRoom(page)
})

test('Nacalculatie: a long description wraps and leaves the numbers in view', async ({ page }) => {
  await mockApi(page)
  const description = 'Beregeningspomp met drukschakelaar en droogloopbeveiliging voor de achtertuin. '.repeat(6)
  await page.route((url) => url.pathname.endsWith('/costing'), async (route) => {
    const line = { kind: 'materiaal', origin: 'registratie', article_id: null, code: '', unit: 'st', planned_hundredths: 0, actual_hundredths: 100, unit_cost_cents: 100, edited: false, cost_cents: 100 }
    const total = { materials_cents: 100, labour_cents: 0, other_cents: 0, total_cents: 100 }
    await route.fulfill({ json: {
      work_order: { id: '0193a1c2-7d4e-7f00-8a00-0000000b0001', number: 'WO-2026-0001', title: 'Aanleg achtertuin' },
      status: 'concept', revision: 0, basis: 'e2e', finalized_at: null, finalized_by: '', blockers: [], lines: [{ ...line, key: 't:lang', description }],
      planned: total, cost: { ...total, complete: true }, invoiced: { amount_cents: 0, count: 0, concepts: 0, numbers: [] },
      revenue_cents: 200, revenue_source: 'offerte', margin_cents: 100, margin_bp: 5000, warnings: [], returns: [],
    } })
  })
  await page.goto('./werkorders/0193a1c2-7d4e-7f00-8a00-0000000b0001')
  await openPart(page, 'Nacalculatie')
  const text = page.locator('.wo-costing__description').first()
  await expect(text).toContainText('Beregeningspomp')
  // On one line these 480 characters are about 3000 px wide.
  const box = await text.boundingBox()
  expect(box?.height).toBeGreaterThan(60)
  expect(box?.width).toBeLessThan(700)
})

test('Ontvangen zonder inkooporder: the name of a scanned article can be read', async ({ page }) => {
  await mockApi(page)
  await page.route((url) => url.pathname.endsWith('/direct/suppliers'), (route) => route.fulfill({ json: { data: [{ id: '11111111-1111-4111-8111-111111111111', name: 'Leverancier A' }] } }))
  await page.route((url) => url.pathname.endsWith('/direct/article'), (route) => route.fulfill({ json: { article: { id: '22222222-2222-4222-8222-222222222222', code: 'UD.KBI.20', name: 'Koppeling binnendraad 20 mm x 1/2 inch', unit: 'stuk' } } }))
  await page.goto('./orderpick/ontvangen?zonder=1')
  await page.getByLabel('Scan artikel').fill('UD.KBI.20')
  await page.getByLabel('Scan artikel').press('Enter')
  const name = page.getByText('Koppeling binnendraad 20 mm x 1/2 inch').last()
  await expect(name).toBeVisible()
  expect((await name.boundingBox())?.width).toBeGreaterThan(200)
  await expectRoom(page)
})
