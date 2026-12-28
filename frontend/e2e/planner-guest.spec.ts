import AxeBuilder from '@axe-core/playwright'
import { expect, test, type Page } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { findCrowding, findLayoutProblems } from './support/layout'

/** The planner on a phone (Melding: TAK-0550): the steps for a visitor without an account, and the drawing screen behind them. */

const PRICES: Record<string, number> = {
  'TURB-10': 17.5, 'CON-FLEX-TURB': 4.6, 'PE-25': 0.85, 'FIT-T-25': 2.4, 'FIT-L-25': 2, 'FIT-ADAPT': 1.9, 'VAL-24V': 24.5, 'VAL-MANIFOLD': 4.5, 'BOX-STD': 22,
  'CTRL-WIFI': 179, 'SEN-RAIN': 29, 'CAB-7': 0.95, 'CAB-CON': 0.9, 'MAIN-VALVE': 14.5, BACKFLOW: 39, FILTER: 19.5, TAPE: 1.2,
}

const button = (page: Page, name: string) => page.getByRole('button', { name, exact: true })

async function openAsGuest(page: Page): Promise<void> {
  await mockApi(page, 'guest')
  await page.route('**/api/public/drawing?*', (route) => route.fulfill({ json: { enabled: true, company: 'Voorbeeld BV', captcha: null } }))
  await page.route('**/api/public/planner-catalog?*', (route) => route.fulfill({ json: {
    enabled: true, configured: false, syncedAt: null, ordering: true, assortment: Object.keys(PRICES),
    articles: Object.fromEntries(Object.entries(PRICES).map(([code, price]) => [code, { code, name: `Artikel ${code}`, price, vatRate: 21, inStock: true }])),
  } }))
  await page.goto('./beregening/?tekenen')
}

/** No sideways scrolling, nothing overlapping, and no axe violation in the steps. */
async function expectTidy(page: Page): Promise<void> {
  expect([...await findCrowding(page), ...await findLayoutProblems(page)]).toEqual([])
  const axe = await new AxeBuilder({ page }).include('.guest-planner').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze()
  expect(axe.violations.map((violation) => `${violation.id}: ${violation.help}`)).toEqual([])
}

/** Taps the corners of an area, as fractions of the drawing below the bar with the drawing buttons. */
async function tapCorners(page: Page): Promise<void> {
  // Choosing a tool folds the panel away; the drawing grows a frame later. Measured before that, the corners land on the legend.
  await expect(page.locator('#drawbar')).toBeVisible()
  await expect.poll(() => page.locator('#canvas').evaluate((canvas) => Math.abs(canvas.clientHeight - (canvas.parentElement?.clientHeight ?? 0)) <= 1)).toBe(true)
  const box = await page.locator('#canvas').boundingBox()
  if (!box) throw new Error('No drawing.')
  for (const [x, y] of [[0.2, 0.3], [0.8, 0.3], [0.8, 0.7], [0.2, 0.7]] as const) await page.touchscreen.tap(box.x + box.width * x, box.y + box.height * y)
}

test.describe('on a phone', () => {
  test.beforeEach(({ isMobile }) => { test.skip(!isMobile, 'only on a phone') })

  test('a visitor gets from two sizes to a price, on a small screen, and can order', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 553 })
    await openAsGuest(page)
    await expect(page.getByRole('heading', { name: 'Hoe wil je je tuin invoeren?' })).toBeFocused()
    await expect(page.locator('.tour')).toHaveCount(0)
    await expectTidy(page)
    await expect(button(page, 'Verder')).toBeInViewport({ ratio: 1 })
    await button(page, 'Verder').tap()

    await page.getByLabel('Breedte (m)').fill('')
    await expect(button(page, 'Verder')).toBeDisabled()
    await page.getByLabel('Breedte (m)').fill('10')
    await expect(page.getByRole('img', { name: 'Voorbeeld: gazon van 10 bij 8 meter' })).toBeVisible()
    await expectTidy(page)
    await button(page, 'Verder').tap()

    await expect(button(page, 'Bekijk mijn plan')).toBeDisabled()
    await page.getByLabel('Seconden').fill('18')
    await expect(page.getByText('2,0 m³ per uur.')).toBeVisible()
    await expectTidy(page)
    await button(page, 'Bekijk mijn plan').tap()

    await expect(page.locator('.guest-price')).toHaveText(/^€\s\d{3},\d{2}$/)
    await expect(page.getByText('aangenomen waterdruk van 3,5 bar')).toBeVisible()
    await expect(button(page, 'Materiaal bestellen')).toBeInViewport({ ratio: 1 })
    await expectTidy(page)
    const fields = await page.locator('.guest-foot form').evaluate((form) => [...new FormData(form as HTMLFormElement)])
    expect(fields).toContainEqual(['q:TURB-10', '4'])
    expect(fields).toContainEqual(['u:TURB-10', 'st'])
    expect(await page.locator('.guest-foot form').getAttribute('action')).toBe('../../winkelwagen/planner/')

    await button(page, 'Offerte voor aanleg aanvragen').tap()
    await expect(page.getByRole('heading', { name: 'Tekening indienen' })).toBeVisible()
  })

  test('the back button of the phone goes one step back and the plan is still there after opening the page again', async ({ page }) => {
    await openAsGuest(page)
    await button(page, 'Verder').tap()
    await button(page, 'Verder').tap()
    await page.getByText('Weet ik niet').tap()
    await button(page, 'Bekijk mijn plan').tap()
    const price = await page.locator('.guest-price').innerText()
    await expect(page.getByText('(gemiddelde kraan)')).toBeVisible()
    await page.goBack()
    await expect(page.getByRole('heading', { name: 'Hoeveel water geeft je buitenkraan?' })).toBeVisible()
    await page.goForward()
    await page.reload()
    await expect(page.locator('.guest-price')).toHaveText(price)
  })

  test('drawing it yourself: the panel comes back after each area and the planner finishes the plan', async ({ page }) => {
    await openAsGuest(page)
    await page.getByText('Zelf tekenen').tap()
    await button(page, 'Verder').tap()
    await expect(page.getByText('Stap 2 van 6')).toBeVisible()
    await expect(page.locator('#review-bar')).toBeHidden()
    await button(page, 'Hoeken aantikken').tap()
    await tapCorners(page)
    await button(page, '✓ Vorm sluiten').tap()
    await button(page, 'Klaar met tekenen, maak mijn plan').tap()
    await page.getByLabel('Seconden').fill('18')
    await button(page, 'Bekijk mijn plan').tap()
    await expect(page.locator('.guest-price')).toHaveText(/^€/)

    // The full parts list has no text for staff, and the menu leads back to the webshop.
    await button(page, 'Zelf aanpassen').tap()
    for (let step = 2; step < 6; step += 1) await page.locator('#btn-next').tap()
    await expect(page.getByText('Prijsindicatie voor jouw tuin')).toBeVisible()
    await expect(page.locator('#step-panel')).not.toContainText('assortiment')
    await page.locator('#btn-menu').tap()
    await expect(page.locator('#menu').getByRole('link', { name: 'Naar de webshop' })).toBeVisible()
    await page.locator('#menu-close').tap()
    await page.locator('#btn-guest-back').tap()
    await expect(page.locator('.guest-price')).toBeVisible()
  })

  test('own changes in the drawing survive every next calculation, and are never replaced without a question', async ({ page }) => {
    await openAsGuest(page)
    await button(page, 'Verder').tap()
    await button(page, 'Verder').tap()
    await page.getByLabel('Seconden').fill('18')
    await button(page, 'Bekijk mijn plan').tap()
    const heads = page.locator('.guest-rows > div').filter({ hasText: 'Sproeiers' }).locator('dd')
    await expect(heads).toHaveText('4')
    await button(page, 'Zelf aanpassen').tap()
    await page.evaluate(() => {
      const { App } = window as unknown as { App: { checkpoint: () => void; commit: () => void; state: { sprinklers: object[] } } }
      App.checkpoint()
      App.state.sprinklers.pop()
      App.commit()
    })
    await page.locator('#btn-guest-back').tap()
    await expect(heads).toHaveText('3')
    for (let round = 0; round < 2; round += 1) {
      await page.getByRole('button', { name: 'Terug', exact: true }).tap()
      await button(page, 'Bekijk mijn plan').tap()
      await expect(heads).toHaveText('3')
    }
    await page.getByRole('button', { name: 'Terug', exact: true }).tap()
    await page.getByRole('button', { name: 'Terug', exact: true }).tap()
    await button(page, 'Verder').tap()
    await expect(page.getByRole('heading', { name: 'Opnieuw beginnen?' })).toBeVisible()
  })

  test('a drawing that is not finished has the buttons for a visitor after opening the page again', async ({ page }) => {
    await openAsGuest(page)
    await page.getByText('Zelf tekenen').tap()
    await button(page, 'Verder').tap()
    await button(page, 'Hoeken aantikken').tap()
    await tapCorners(page)
    await button(page, '✓ Vorm sluiten').tap()
    await expect(button(page, 'Klaar met tekenen, maak mijn plan')).toBeVisible()
    await page.reload()
    await expect(button(page, 'Klaar met tekenen, maak mijn plan')).toBeVisible()
  })

  test('a colleague draws on a phone: every button in view, and the panel is back after a shape', async ({ page }) => {
    await mockApi(page)
    await page.route('**/api/plans', (route) => route.fulfill({ json: { items: [], truncated: false } }))
    await page.route('**/api/catalog', (route) => route.fulfill({ json: { configured: false, syncedAt: null, articles: {}, assortment: [], unknownCodes: 0 } }))
    await page.setViewportSize({ width: 375, height: 667 })
    await page.goto('./beregening/')
    // An open legend of another visit does not come back over the drawing.
    await page.evaluate(() => { localStorage.setItem('aquatech-legenda-open', '1') })
    await page.reload()
    await expect(page.locator('.guest-planner')).toHaveCount(0)
    // With the webshop on, the menu button is still in view.
    await page.evaluate(() => { for (const link of document.querySelectorAll<HTMLElement>('[data-shop-link]')) link.hidden = false })
    const menu = await page.locator('#btn-menu').boundingBox()
    expect((menu?.x ?? 0) + (menu?.width ?? 0)).toBeLessThanOrEqual(375)
    await page.locator('#steps .step').nth(1).tap()
    await page.locator('[data-tool="polygon"][data-type="lawn"]').tap()
    await expect(page.locator('#plan-legend')).not.toHaveAttribute('open')
    expect(await page.locator('#hint').evaluate((hint) => hint.scrollWidth <= hint.clientWidth)).toBe(true)
    await tapCorners(page)
    for (const bar of await page.locator('#drawbar .btn').all()) await expect(bar).toBeInViewport({ ratio: 1 })
    await page.locator('[data-db="finish"]').tap()

    await expect(page.locator('#drawbar')).toBeHidden()
    await expect(page.locator('#step-panel')).toBeVisible()
    const toast = await page.locator('#toast').boundingBox()
    const steps = await page.locator('#steps').boundingBox()
    expect((toast?.y ?? 0) + (toast?.height ?? 0)).toBeLessThanOrEqual(steps?.y ?? 0)
    // The card of a selected area leaves Vorige and Volgende free.
    await page.locator('#step-panel tr[data-id]').tap()
    const card = await page.locator('.inspector').boundingBox()
    const next = await page.locator('#btn-next').boundingBox()
    expect((card?.y ?? 0) + (card?.height ?? 0)).toBeLessThanOrEqual(next?.y ?? 0)
  })
})

test('the number of zones is written in the singular for one zone', async ({ page }) => {
  await openAsGuest(page)
  const text = await page.evaluate(() => {
    const { App } = window as unknown as { App: { designGarden: (areas: object[], flow: number) => void; autoZones: () => void } }
    App.designGarden([{ type: 'lawn', name: 'Gazon', pts: [{ x: 0, y: 0 }, { x: 10, y: 0 }, { x: 10, y: 8 }, { x: 0, y: 8 }] }], 2)
    App.autoZones()
    return document.querySelector('#toast')?.textContent
  })
  expect(text).toBe('1 zone ingedeeld')
})

test('on a pc a visitor keeps the drawing screen, with a way back to the webshop', async ({ page, isMobile }) => {
  test.skip(isMobile, 'only on a pc')
  await openAsGuest(page)
  await expect(page.locator('#rv-submit')).toBeVisible()
  await expect(page.locator('.guest-planner')).toHaveCount(0)
  await expect(page.locator('#btn-submit-drawing')).toBeHidden()
  await expect(page.locator('.topbar .shop-link')).toBeVisible()
})
