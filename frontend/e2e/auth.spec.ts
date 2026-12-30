import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { openMenu } from './support/menu'

test('sends a guest to the login screen and back to the requested page afterwards', async ({ page }) => {
  const state = await mockApi(page, 'guest')
  await page.route('**/api/auth/login', (route) => route.fulfill({ json: { two_factor: true } }))
  await page.route('**/api/auth/two-factor-challenge', (route) => {
    state.visitor = 'owner'
    return route.fulfill({ status: 204 })
  })

  await page.goto('./beveiliging')
  await expect(page).toHaveURL(/\/inloggen\?terug=(%2F|\/)beveiliging$/)

  await page.getByLabel('E-mailadres').fill('eigenaar@example.com')
  await page.getByLabel('Wachtwoord').fill('een lang wachtwoord')
  await page.getByRole('button', { name: 'Inloggen', exact: true }).click()

  const code = page.getByLabel('Code uit je authenticator-app')
  await expect(code).toBeFocused()
  await code.fill('123456')
  await page.getByRole('button', { name: 'Bevestigen' }).click()

  await expect(page).toHaveURL(/\/beveiliging$/)
  await expect(page.getByRole('heading', { level: 1, name: 'Mijn profiel' })).toBeVisible()
})

test('shows the server message for a wrong 2FA code', async ({ page }) => {
  await mockApi(page, 'guest')
  await page.route('**/api/auth/login', (route) => route.fulfill({ json: { two_factor: true } }))
  await page.route('**/api/auth/two-factor-challenge', (route) =>
    route.fulfill({ status: 422, json: { message: 'De code is ongeldig.', errors: { code: ['De code is ongeldig.'] } } }),
  )

  await page.goto('./inloggen')
  await page.getByLabel('E-mailadres').fill('eigenaar@example.com')
  await page.getByLabel('Wachtwoord').fill('een lang wachtwoord')
  await page.getByRole('button', { name: 'Inloggen', exact: true }).click()
  await page.getByLabel('Code uit je authenticator-app').fill('000000')
  await page.getByRole('button', { name: 'Bevestigen' }).click()

  await expect(page.getByText('De code is ongeldig.')).toBeVisible()
  await expect(page).toHaveURL(/\/inloggen/)
})

test('forces an owner without 2FA to the security screen', async ({ page }) => {
  await mockApi(page, 'owner-without-2fa')
  await page.goto('./')
  await expect(page).toHaveURL(/\/beveiliging$/)
  await expect(page.getByRole('button', { name: 'Tweestapsverificatie instellen' })).toBeVisible()
})

test('signs out and returns to the login screen', async ({ page }) => {
  await mockApi(page)
  await page.goto('./')
  await page.locator('.user-btn').click()
  await page.getByRole('menuitem', { name: 'Uitloggen' }).click()
  await expect(page).toHaveURL(/\/inloggen$/)
  await expect(page.getByRole('navigation')).toHaveCount(0)
})

test('sets up 2FA and shows the recovery codes once', async ({ page }) => {
  const state = await mockApi(page, 'owner-without-2fa')
  const svg = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10"/></svg>'
  await page.route('**/api/auth/user/two-factor-authentication', (route) => route.fulfill({ status: 200, json: {} }))
  await page.route('**/api/auth/user/two-factor-qr-code', (route) =>
    route.fulfill({ json: { svg, url: 'otpauth://totp/Dashboard:eigenaar?secret=JBSWY3DPEHPK3PXP&issuer=Dashboard' } }),
  )
  await page.route('**/api/auth/user/confirmed-two-factor-authentication', (route) => {
    state.visitor = 'owner'
    return route.fulfill({ status: 200, json: {} })
  })
  const codes = Array.from({ length: 8 }, (_, i) => `code-${String(i + 1)}-abcdef`)
  await page.route('**/api/auth/user/two-factor-recovery-codes', (route) => route.fulfill({ json: codes }))

  await page.goto('./beveiliging')
  await page.getByRole('button', { name: 'Tweestapsverificatie instellen' }).click()
  await expect(page.getByAltText('QR-code voor je authenticator-app')).toBeVisible()
  await expect(page.getByText('JBSWY3DPEHPK3PXP')).toBeVisible()
  await page.getByLabel('Code uit de app').fill('123456')
  await page.getByRole('button', { name: 'Bevestigen' }).click()

  await expect(page.getByText('code-8-abcdef')).toBeVisible()
  await page.getByRole('button', { name: 'Ik heb ze bewaard' }).click()
  await expect(page.getByRole('button', { name: 'Uitzetten' })).toBeVisible()
  await openMenu(page)
  await expect(page.getByRole('navigation', { name: 'Hoofdmenu' })).toBeVisible()
})

test('sends the owner to the login screen when the session expired elsewhere', async ({ page }) => {
  const state = await mockApi(page)
  await page.goto('./beveiliging')
  await expect(page.getByRole('heading', { level: 1, name: 'Mijn profiel' })).toBeVisible()

  // The session ends server-side; the next API call answers 401.
  state.visitor = 'guest'
  await page.route('**/api/status', (route) => route.fulfill({ status: 401, json: { message: 'Unauthenticated.' } }))
  await openMenu(page)
  await page.getByRole('link', { name: 'Overzicht' }).click()

  await expect(page).toHaveURL(/\/inloggen\?terug=(%2F|\/)$/)
  await expect(page.getByRole('navigation')).toHaveCount(0)
})
