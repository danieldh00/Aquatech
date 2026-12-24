import { expect, test, type Page } from '@playwright/test'

import { mockApi } from './support/api-mock'

/** The live page editor (Melding: TAK-0457, ADR 0177), on the mocked start page: a big heading, a text and a quote. */

/** Opens the editor and gives what the tests look at; `saves` fills with the bodies of the saved drafts. */
async function openEditor(page: Page) {
  const saves: { blocks: Record<string, unknown>[] }[] = []
  await mockApi(page)
  page.on('request', (request) => {
    if (request.method() === 'PUT') saves.push(request.postDataJSON() as { blocks: Record<string, unknown>[] })
  })
  await page.goto('./beheer/webshop/inhoud/bewerken')
  const shop = page.frameLocator('iframe')
  await expect(shop.locator('[data-block]')).toHaveCount(3)
  return { saves, shop, panel: page.locator('.live-panel'), tree: page.locator('.live-tree .live-pick') }
}

test.describe('on a wide screen', () => {
  test.use({ viewport: { width: 1440, height: 900 }, isMobile: false, hasTouch: false })

  test('typing on the page and in the panel is one text, saved as a draft and undone', async ({ page }) => {
    const { saves, shop, panel } = await openEditor(page)
    const heading = shop.locator('[data-text="title"]').first()
    await heading.click()
    await page.keyboard.press('Control+A')
    await page.keyboard.type('Water in de tuin')
    await expect(panel.getByLabel('Kop')).toHaveValue('Water in de tuin')
    await panel.getByLabel('Tekst', { exact: true }).fill('Van de vakman')
    await expect(shop.locator('[data-text="text"]').first()).toHaveText('Van de vakman')
    await expect.poll(() => saves.at(-1)?.blocks[0]).toMatchObject({ title: 'Water in de tuin', text: 'Van de vakman' })
    await page.getByRole('button', { name: 'Ongedaan maken' }).click()
    await page.getByRole('button', { name: 'Ongedaan maken' }).click()
    await expect(heading).toHaveText('Alles voor je tuin')
  })

  test('a block dragged from the list lands on the line', async ({ page }) => {
    const { shop, panel, tree } = await openEditor(page)
    const target = await shop.locator('[data-rich]').boundingBox()
    const source = panel.getByRole('button', { name: 'Knop met tekst' })
    await source.hover()
    await page.mouse.down()
    await page.mouse.move(600, 300, { steps: 4 })
    await page.mouse.move((target?.x ?? 0) + 200, (target?.y ?? 0) + 4, { steps: 6 })
    await expect(shop.getByText('Hier neerzetten')).toBeVisible()
    await page.mouse.up()
    await expect(shop.locator('[data-block]')).toHaveCount(4)
    await panel.getByRole('button', { name: 'Blokken' }).click()
    await expect(tree.nth(1)).toContainText('Hulp nodig bij je project?')
    await shop.getByRole('button', { name: 'Omhoog' }).click()
    await expect(tree.nth(0)).toContainText('Hulp nodig bij je project?')
    await shop.getByRole('button', { name: 'Verwijderen' }).click()
    await expect(tree).toHaveCount(3)
  })

  // The address of a link is asked in the app's own dialog, and lands on the text that was selected (Melding: TAK-0453).
  test('a link goes on the selected text', async ({ page }) => {
    const { shop } = await openEditor(page)
    const text = shop.locator('[data-rich]')
    await text.locator('p').click()
    await page.keyboard.press('End')
    await page.keyboard.press('Control+Shift+ArrowLeft')
    const link = page.getByRole('toolbar', { name: 'Opmaak van de tekst' }).getByRole('button', { name: 'Link', exact: true })
    const dialog = page.locator('dialog[open]')

    await link.click()
    await dialog.getByRole('button', { name: 'Annuleren' }).click()
    await expect(text.locator('a')).toHaveCount(0)

    await link.click()
    await dialog.getByLabel('Adres van de link').fill('https://example.test/handleiding')
    await page.keyboard.press('Enter')
    await expect(text.locator('a')).toHaveText('handleiding')
    await expect(text.locator('a')).toHaveAttribute('href', 'https://example.test/handleiding')
  })

  test('the example shows the page without the editor', async ({ page }) => {
    const { shop, panel } = await openEditor(page)
    await page.getByRole('button', { name: 'Voorbeeld' }).click()
    await expect(panel).toHaveCount(0)
    await expect(shop.locator('main')).toBeVisible()
    await expect(shop.locator('[data-block], [contenteditable], .edit-bar')).toHaveCount(0)
  })
})

test.describe('on a phone', () => {
  test.use({ viewport: { width: 375, height: 740 } })

  test('the panel is a sheet: add a block with a tap and change the order', async ({ page }) => {
    const { shop, panel, tree } = await openEditor(page)
    const tab = (name: string) => panel.getByRole('button', { name, exact: true })
    await tab('Blokken').click()
    await panel.getByRole('button', { name: 'Kolommen', exact: true }).click()
    await expect(shop.locator('[data-block]')).toHaveCount(4)
    await expect(panel.locator('.live-scroll')).toBeHidden()
    await tab('Opbouw').click()
    await expect(tree.last()).toContainText('Kolommen')
    await panel.getByRole('button', { name: 'Kolommen omhoog' }).click()
    await expect(tree.nth(2)).toContainText('Kolommen')
  })
})
