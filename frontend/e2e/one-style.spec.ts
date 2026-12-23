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

/** The address of a link is asked in the app's own dialog, and lands on the text that was selected (Melding: TAK-0453). */
test('a link in a page of the webshop goes on the selected text', async ({ page }) => {
  await mockApi(page)
  await page.goto('./beheer/webshop/inhoud')
  await page.locator('.sc-tabs').getByText("Pagina's").click()
  await page.getByRole('button', { name: '+ Nieuw artikel' }).click()
  const editor = page.locator('.pb-list .sc-editor').first()
  await page.getByRole('button', { name: '+ Tekst', exact: true }).first().click()
  await editor.click()
  await page.keyboard.type('Lees de handleiding')
  await page.keyboard.press('Control+Shift+ArrowLeft')
  const dialog = page.locator('dialog[open]')
  const link = page.getByRole('button', { name: 'Link', exact: true }).first()

  await link.click()
  await dialog.getByRole('button', { name: 'Annuleren' }).click()
  await expect(editor.locator('a')).toHaveCount(0)

  await link.click()
  await dialog.getByLabel('Adres van de link').fill('https://example.test/handleiding')
  await page.keyboard.press('Enter')
  await expect(editor.locator('a')).toHaveText('handleiding')
  await expect(editor.locator('a')).toHaveAttribute('href', 'https://example.test/handleiding')
})
