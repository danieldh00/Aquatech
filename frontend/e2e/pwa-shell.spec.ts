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
    const overflow = await page.evaluate(() => document.documentElement.scrollHeight - document.documentElement.clientHeight)
    expect(overflow).toBeLessThanOrEqual(0)
  })

  test('a screen without actions has only a small round back button', async ({ page }) => {
    await mockApi(page, 'app-user')
    await page.goto('/pwa/klanten')
    const bar = page.getByRole('toolbar', { name: 'Acties' })
    await expect(bar).toBeVisible()
    const box = await bar.boundingBox()
    expect(box?.width ?? 999).toBeLessThanOrEqual(48)
  })
})
