import { fileURLToPath } from 'node:url'

import { expect, test, type Page } from '@playwright/test'

import { mockApi } from './support/api-mock'

/** The live page editor (Melding: TAK-0457, ADR 0177), on the mocked start page: a big heading, a text and a quote. */

/** Opens the editor and gives what the tests look at; `saves` fills with the bodies of the saved drafts. */
async function openEditor(page: Page, name = '', count = 3) {
  const saves: { blocks: Record<string, unknown>[] }[] = []
  await mockApi(page)
  page.on('request', (request) => {
    if (request.method() === 'PUT') saves.push(request.postDataJSON() as { blocks: Record<string, unknown>[] })
  })
  await page.goto(`./beheer/webshop/inhoud/bewerken${name}`)
  const shop = page.frameLocator('iframe')
  await expect(shop.locator('[data-block]')).toHaveCount(count)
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

  // Every kind of block, on the start page and in the white card of a page, with the real styles of the shop.
  for (const [where, name, count] of [['start page', '', 3], ['page with a card', '/klantenservice', 1]] as const) {
    test(`the look of every block does something on the ${where}`, async ({ page }) => {
      test.setTimeout(90_000)
      await page.route(/\/assets\/[a-z-]+\.css/, (route) => route.fulfill({ path: fileURLToPath(new URL(`../shop-assets${new URL(route.request().url()).pathname.replace('/assets', '')}`, import.meta.url)) }))
      const { shop, panel, tree } = await openEditor(page, name, count)
      const tab = (label: string) => panel.getByRole('button', { name: label, exact: true })
      const kinds = ['Tekst', 'Afbeelding', 'Artikelen', 'Veelgestelde vragen', 'Knop met tekst', 'Grote kop met foto', 'Assortiment', 'Beregeningsplanner', 'Populaire artikelen', 'Banners',
        'Kolommen met artikelen', 'Voordelen', 'Merken', 'Citaat', 'Zakelijk account', 'Tekst naast afbeelding', 'Kolommen']
      for (const kind of kinds) {
        await tab('Blokken').click()
        await tab(kind).first().click()
      }
      await expect(shop.locator('[data-block]')).toHaveCount(count + kinds.length)
      await expect(shop.locator('.edit-empty')).toHaveCount(0)
      const height = () => shop.locator('main').evaluate((main) => main.getBoundingClientRect().height)
      for (let row = 0; row < count + kinds.length; row++) {
        await tab('Blokken').click()
        const label = await tree.nth(row).innerText()
        await tree.nth(row).click()
        await tab('Instellingen').click()
        const space = panel.getByRole('group', { name: 'Ruimte boven en onder' })
        const heights: number[] = []
        for (const choice of ['Klein', 'Normaal', 'Ruim']) {
          await space.getByRole('button', { name: choice }).click()
          heights.push(await height())
        }
        const [small = 0, normal = 0, wide = 0] = heights
        expect(normal, `${label}: Normaal is more than Klein`).toBeGreaterThan(small)
        expect(wide, `${label}: Ruim is more than Normaal`).toBeGreaterThan(normal)
        await space.getByRole('button', { name: 'Normaal' }).click()
        const box = shop.locator('[data-block]').nth(row)
        await panel.getByLabel('Tonen op pc').click()
        await expect(box, `${label}: hidden on a pc`).toHaveCSS('opacity', '0.4')
        await panel.getByLabel('Tonen op pc').click()
      }
    })
  }

  test('empty space goes under the last section, above the footer', async ({ page }) => {
    await page.route(/\/assets\/[a-z-]+\.css/, (route) => route.fulfill({ path: fileURLToPath(new URL(`../shop-assets${new URL(route.request().url()).pathname.replace('/assets', '')}`, import.meta.url)) }))
    const { saves, shop, panel } = await openEditor(page)
    const add = async (kind: string) => {
      await panel.getByRole('button', { name: 'Blokken', exact: true }).click()
      await panel.getByRole('button', { name: kind, exact: true }).click()
    }
    const gap = () => shop.locator('body').evaluate((body) => (body.querySelector('.shop-foot')?.getBoundingClientRect().top ?? 0) - (body.querySelector('.benefits')?.getBoundingClientRect().bottom ?? 0))
    await shop.locator('[data-block]').last().click()
    await add('Voordelen')
    await expect.poll(gap).toBe(48)
    await add('Witruimte')
    await expect.poll(gap).toBe(96)
    await expect(panel.getByRole('group', { name: 'Ruimte boven en onder' })).toHaveCount(0)
    await panel.getByRole('button', { name: 'Ruim', exact: true }).click()
    await expect.poll(gap).toBe(144)
    await expect.poll(() => saves.at(-1)?.blocks.at(-1)).toMatchObject({ type: 'space', size: 'ruim' })
    // In the example hidden space takes no room, and the section above it still keeps its distance.
    await panel.getByLabel('Tonen op pc').click()
    await page.getByRole('button', { name: 'Voorbeeld' }).click()
    await expect.poll(gap).toBe(48)
  })

  test('the example shows the page without the editor', async ({ page }) => {
    const { shop, panel } = await openEditor(page)
    await page.getByRole('button', { name: 'Voorbeeld' }).click()
    await expect(panel).toHaveCount(0)
    await expect(shop.locator('main')).toBeVisible()
    await expect(shop.locator('[data-block], [contenteditable], .edit-bar')).toHaveCount(0)
  })

  // The dialog swallows one Escape; at a second one in a row the browser closes it by itself (Melding: TAK-0460).
  test('the question about a change by someone else comes back after Escape twice', async ({ page }) => {
    const { saves, shop, panel } = await openEditor(page)
    await page.route((url) => url.pathname.endsWith('/api/webshop/content/home'), (route) => route.fulfill({ status: 409, json: { code: 'changed_elsewhere', message: 'Intussen aangepast.' } }))
    const question = page.getByRole('dialog', { name: 'Iemand anders heeft deze pagina aangepast' })
    const closeByBrowser = async () => {
      await expect(question).toBeVisible()
      await page.keyboard.press('Escape')
      await page.keyboard.press('Escape')
      await expect(question).toBeHidden()
    }
    await shop.locator('[data-text="title"]').first().click()
    await panel.getByLabel('Kop').fill('Water in de tuin')
    await closeByBrowser()
    await panel.getByLabel('Kop').fill('Water in elke tuin')
    await closeByBrowser()
    await page.getByRole('button', { name: 'Publiceren' }).click()
    await expect(question).toBeVisible()
    // Every save names the version this screen knows, so none of them goes over the other version.
    expect(saves).toHaveLength(3)
    for (const save of saves) expect(save).toHaveProperty('seen', null)
  })

  test('a new page can be made after Escape twice', async ({ page }) => {
    await mockApi(page)
    await page.goto('./beheer/webshop/inhoud')
    await page.getByRole('tab', { name: 'Pagina\'s' }).click()
    const button = page.getByRole('button', { name: '+ Nieuw artikel' })
    const dialog = page.getByRole('dialog', { name: 'Nieuwe pagina: artikel' })
    await button.click()
    await expect(dialog).toBeVisible()
    await page.keyboard.press('Escape')
    await page.keyboard.press('Escape')
    await expect(dialog).toBeHidden()
    await button.click()
    await expect(dialog).toBeVisible()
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
