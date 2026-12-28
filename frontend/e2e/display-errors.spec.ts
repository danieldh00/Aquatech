import { readFileSync } from 'node:fs'

import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'

/** Display errors the general layout checks do not see (Melding: TAK-0441). */

test('Modules: a switch that is off has a visible track, and the cards have lines and round corners', async ({ page }) => {
  await mockApi(page)
  await page.goto('./beheer/modules')
  const card = page.locator('.md-card').first()
  await expect(card).toBeVisible()
  await expect(card).toHaveCSS('border-top-left-radius', '10px')
  await expect(page.locator('.md-parts').first()).toHaveCSS('border-top-width', '1px')
  const toggle = page.getByRole('switch', { name: 'Facturen', exact: true })
  await expect(toggle).not.toBeChecked()
  // Contrast of the track with a white card: at least 3:1 (WCAG 1.4.11). Without a colour the pixel stays transparent.
  const contrast = await toggle.locator('xpath=following-sibling::span').evaluate((el) => {
    const context = document.createElement('canvas').getContext('2d')
    if (context === null) return 0
    context.fillStyle = getComputedStyle(el).backgroundColor
    context.fillRect(0, 0, 1, 1)
    const [red = 0, green = 0, blue = 0, alpha = 0] = context.getImageData(0, 0, 1, 1).data
    if (alpha < 255) return 1
    const [r = 0, g = 0, b = 0] = [red, green, blue].map((value) => value / 255).map((value) => (value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4))
    return 1.05 / (0.2126 * r + 0.7152 * g + 0.0722 * b + 0.05)
  })
  expect(contrast).toBeGreaterThan(3)
})

test('Werkorders: the filters are as wide as their text and stand next to each other', async ({ page, viewport }) => {
  await mockApi(page)
  await page.goto('./werkorders')
  await expect(page.locator('#wo-archive')).toBeVisible()
  const boxes = await Promise.all(['#wo-status', '#wo-kind', '#wo-archive'].map((id) => page.locator(id).boundingBox()))
  for (const box of boxes) expect(box?.width).toBeLessThan(230)
  if ((viewport?.width ?? 0) > 1000) expect(new Set(boxes.map((box) => box?.y)).size).toBe(1)
})

for (const [name, path] of [['Planning', '/pwa/planning'], ['Klant', '/pwa/klanten/0193a1c2-7d4e-7f00-8a00-0000000d0002']] as const) {
  test(`Mobile app, ${name}: every button in the bar at the bottom can be read`, async ({ page, viewport }) => {
    test.skip((viewport?.width ?? 1440) > 500, 'phone only')
    await mockApi(page, 'app-user')
    await page.route('**/api/customers/*/notes', (route) => route.fulfill({ json: { notes: [] } }))
    await page.setViewportSize({ width: 360, height: 780 })
    await page.goto(path)
    const buttons = page.locator('.pwa-action')
    await expect(buttons.first()).toBeVisible()
    const clipped = () => buttons.evaluateAll((all) => all.filter((el) => el.scrollWidth > el.clientWidth).map((el) => el.textContent.trim()))
    await page.evaluate(() => document.fonts.load('600 14px Montserrat'))
    expect(await clipped()).toEqual([])
    // Also in a wider font, as shows while the house font loads.
    await page.addStyleTag({ content: '.pwa-action { font-family: "DejaVu Sans", sans-serif !important }' })
    expect(await clipped()).toEqual([])
  })
}

test('Kennisbank in the webshop: the search field looks like the other fields', async ({ page }) => {
  await page.setContent('<form class="kb-search"><input type="search"></form><label class="form-field"><input type="search"></label>')
  await page.addStyleTag({ content: readFileSync('shop-assets/brand.css', 'utf8') + readFileSync('shop-assets/winkel.css', 'utf8') })
  const look = (selector: string) => page.locator(selector).evaluate((el) => {
    const style = getComputedStyle(el)
    return [style.border, style.borderRadius, style.padding, style.fontFamily]
  })
  expect(await look('.kb-search input')).toEqual(await look('.form-field input'))
  await expect(page.locator('.kb-search input')).toHaveCSS('border-top-width', '1px')
})

test('Category filter in the webshop: the price fields stay inside their form (Melding: TAK-0461)', async ({ page }) => {
  await page.setContent(`<div class="container browse"><aside class="browse-side"><h2>Prijs</h2><form class="price-filter">
    <label>Van <input type="number" placeholder="Min. prijs"></label><label>Tot <input type="number" placeholder="Max. prijs"></label>
    <button class="button">Filter</button></form></aside><div></div></div>`)
  await page.addStyleTag({ content: readFileSync('shop-assets/brand.css', 'utf8') + readFileSync('shop-assets/winkel.css', 'utf8') })
  for (const width of [1100, 1440, 1920, 375]) {
    await page.setViewportSize({ width, height: 900 })
    const [form, ...inputs] = await page.locator('.price-filter, .price-filter input').evaluateAll((all) => all.map((el) => el.getBoundingClientRect().right))
    for (const right of inputs) expect(right, `at ${String(width)} px`).toBeLessThanOrEqual((form ?? 0) + 0.5)
  }
})
