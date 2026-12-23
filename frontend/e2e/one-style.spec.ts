import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { screens } from './support/screens'

/** One style on every screen (Melding: TAK-0442): dates, the page title and the main button, on screens that differed. */
const NAMES = ['home', 'backups', 'stock-movements', 'stock-count', 'orderpick', 'workorders', 'archive', 'logboek', 'visma', 'modules', 'webshop-content', 'webshop-funnel', 'planning']

for (const screen of screens.filter(({ name }) => NAMES.includes(name))) {
  test(`${screen.name} follows the common style`, async ({ page }) => {
    await mockApi(page, screen.visitor)
    await page.goto(screen.path)
    const heading = page.locator('h1').first()
    await expect(heading).toHaveCSS('font-size', '26px')
    await expect(heading).toHaveCSS('color', 'rgb(23, 47, 94)')
    await page.waitForLoadState('networkidle')
    expect(await page.locator('main').innerText()).not.toMatch(/\b\d{4}-\d{2}-\d{2}\b|\b\d{1,2}-\d{1,2}-\d{4}\b/)
    for (const button of await page.locator('main .ui-button--primary:visible:enabled, main .btn-primary:visible:enabled').all()) {
      await expect(button).toHaveCSS('background-color', 'rgb(19, 122, 65)')
    }
  })
}
