import { expect, test, type Page } from '@playwright/test'

import { mockApi } from './support/api-mock'

/**
 * The Beregeningsplanner page (ADR 0077): the old planner code on the new API. Checks that the page starts without
 * script errors, loads the example garden, calculates a bill of materials and saves the plan with the CSRF token.
 */

const planId = '0193a1c2-7d4e-7f00-8a00-000000120001'

/** Collects uncaught errors of the page. */
function collectErrors(page: Page): string[] {
  const errors: string[] = []
  page.on('pageerror', (error) => errors.push(error.message))
  return errors
}

test('starts, loads the example and saves the plan through the new API', async ({ page }) => {
  await mockApi(page)
  const saves: { method: string; xsrf: string | null }[] = []
  await page.route('**/api/catalog', (route) => route.fulfill({ json: { configured: false, syncedAt: null, articles: {}, assortment: [], unknownCodes: 0 } }))
  await page.route('**/api/plans', (route) => {
    if (route.request().method() === 'POST') {
      saves.push({ method: 'POST', xsrf: route.request().headers()['x-xsrf-token'] ?? null })
      return route.fulfill({ status: 201, json: { id: planId, title: 'Voorbeeld', customer: '', address: '', createdAt: null, updatedAt: null, reviewStatus: 'concept' } })
    }
    return route.fulfill({ json: { items: [], truncated: false } })
  })
  await page.route(`**/api/plans/${planId}`, (route) => route.fulfill({ json: { id: planId, title: 'Voorbeeld', reviewStatus: 'concept' } }))
  await page.route('**/api/plan/**', (route) => route.fulfill({ status: 404, json: { message: 'Niet gevonden.' } }))
  const errors = collectErrors(page)

  await page.goto('./beregening/')
  await expect(page.locator('#steps')).not.toBeEmpty()
  await page.evaluate(() => { (window as unknown as { App: { loadDemo: () => void } }).App.loadDemo() })
  await expect.poll(() => saves.length, { timeout: 10_000 }).toBeGreaterThan(0)
  expect(saves[0]?.xsrf).toBe('e2e')
  // Colour blocks come through the CSSOM (data-bg), because the planner CSP blocks style attributes.
  await expect.poll(() => page.locator('[data-bg]').count()).toBeGreaterThan(0)
  const unpainted = await page.evaluate(() => [...document.querySelectorAll<HTMLElement>('[data-bg]')].filter((element) => element.style.background === '').length)
  expect(unpainted).toBe(0)
  expect(errors).toEqual([])
})

test('without a session the planner sends to sign in, with ?tekenen it opens without an account', async ({ page }) => {
  await mockApi(page, 'guest')
  await page.route('**/api/public/**', (route) => route.fulfill({ json: { enabled: false } }))
  await page.goto('./beregening/')
  await expect(page).toHaveURL(/\/app\/inloggen\?terug=%2Fberegening%2F/)

  const errors = collectErrors(page)
  await page.goto('./beregening/?tekenen=1')
  await expect(page.locator('#steps')).not.toBeEmpty()
  await expect(page.locator('body')).toHaveClass(/anon/)
  expect(errors).toEqual([])
})
