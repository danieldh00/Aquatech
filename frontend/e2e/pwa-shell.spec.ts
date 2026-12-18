import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'

/** Shell of the mobile app on a phone (Melding: TAK-0149): the Start screen fits the screen and does not scroll. */
test.describe('mobile app shell', () => {
  test.skip(({ viewport }) => (viewport?.width ?? 1440) > 500, 'phone only')

  test('Start does not scroll when its content fits', async ({ page }) => {
    await mockApi(page, 'app-user')
    // Nothing to read and the notification card put off: the case of the screenshot (everything fits).
    await page.addInitScript(() => {
      window.localStorage.setItem('aquatech_pwa_push_card_later', String(Date.now()))
      window.localStorage.setItem('aquatech_pwa_install_tip_seen', new Date().toISOString())
    })
    // Tall enough for every tile: any overflow left is the shell's own arithmetic, not content.
    await page.setViewportSize({ width: 430, height: 1400 })
    await page.goto('/pwa/')
    await expect(page.getByRole('navigation', { name: 'Snelknoppen' })).toBeVisible()
    const overflow = await page.evaluate(() => {
      const main = document.querySelector('.app-main')
      return (main?.scrollHeight ?? 0) - (main?.clientHeight ?? 0)
    })
    expect(overflow).toBeLessThanOrEqual(0)
  })

  test('the page behind a short screen never moves (no scroll, no sideways drift)', async ({ page }) => {
    await mockApi(page, 'app-user')
    await page.goto('/pwa/inkooporders')
    await expect(page.getByRole('heading', { name: 'Inkooporders' })).toBeVisible()
    const state = await page.evaluate(() => {
      window.scrollTo(0, 500)
      window.scrollTo(500, 0)
      return {
        bodyOverflow: getComputedStyle(document.body).overflow,
        scrollX: window.scrollX,
        scrollY: window.scrollY,
        wide: document.documentElement.scrollWidth - document.documentElement.clientWidth,
      }
    })
    expect(state.bodyOverflow).toBe('hidden')
    expect(state.scrollX).toBe(0)
    expect(state.scrollY).toBe(0)
    expect(state.wide).toBeLessThanOrEqual(0)
  })

  test('a screen without actions has only a small round back button', async ({ page }) => {
    await mockApi(page, 'app-user')
    await page.goto('/pwa/klanten')
    const bar = page.getByRole('toolbar', { name: 'Acties' })
    await expect(bar).toBeVisible()
    const box = await bar.boundingBox()
    expect(box?.width ?? 999).toBeLessThanOrEqual(48)
  })

  test('the account popup opens under the avatar, on the same side', async ({ page }) => {
    await mockApi(page, 'app-user')
    await page.goto('/pwa/')
    const avatar = page.locator('.pwa-avatar')
    await avatar.click()
    const avatarBox = await avatar.boundingBox()
    const cardBox = await page.locator('.pwa-account-card').boundingBox()
    expect(cardBox?.x ?? 999).toBeLessThan((avatarBox?.x ?? 0) + 30)
  })
})
