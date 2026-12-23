import { readFileSync } from 'node:fs'

import { expect, test } from '@playwright/test'

/**
 * The VAT check of the checkout (Melding: TAK-0437), with the real stylesheet and script of the shop on the part of the
 * form around the VAT number: the result line may not push the tick below it away between pressing and releasing the mouse.
 */

const asset = (name: string): string => readFileSync(new URL(`../shop-assets/${name}`, import.meta.url), 'utf8')

const form = `<!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="/checkout-test/brand.css"><link rel="stylesheet" href="/checkout-test/winkel.css"></head><body><main>
<section class="cart checkout"><div class="checkout-grid"><form method="post" action="./" class="account-form" data-shop-checkout data-vat-endpoint="/checkout-test/btw/">
<label class="form-field"><span>Bedrijfsnaam (optioneel)</span><input name="company"></label>
<label class="form-field"><span>Btw-nummer (optioneel, voor zakelijke klanten)</span><input name="vatNumber"></label>
<p class="note" data-vat-check-status hidden></p>
<label class="terms-check" data-business-order><input type="checkbox" name="businessOrder" value="ja"><span>Ik bestel zakelijk, zonder bedenktijd</span></label>
<button type="submit" class="update-totals">Totaal bijwerken</button>
</form><aside class="checkout-summary"></aside></div></section></main><script type="module" src="/checkout-test/afrekenen.js"></script></body></html>`

const answers = {
  geldig: 'Btw-nummer geldig.',
  ongeldig: 'Dit btw-nummer is niet geldig.',
  onbereikbaar: 'We konden het btw-nummer nu niet controleren.',
}

for (const [status, text] of Object.entries(answers)) {
  test(`the first click on the business tick works right after typing a VAT number (${status})`, async ({ page }) => {
    await page.route('**/checkout-test/**', async (route) => {
      const name = new URL(route.request().url()).pathname.replace('/checkout-test/', '')
      if (name === '') return route.fulfill({ contentType: 'text/html', body: form })
      if (name === 'btw/') return route.fulfill({ json: { status, name: 'TEST BV', address: null } })
      return route.fulfill({ contentType: name.endsWith('.js') ? 'text/javascript' : 'text/css', body: asset(name) })
    })
    await page.goto('/checkout-test/')

    const tick = page.locator('input[name="businessOrder"]')
    const result = page.locator('[data-vat-check-status]')
    await expect(tick).toBeHidden()
    await page.locator('input[name="vatNumber"]').pressSequentially('NL123456789B01')
    const before = await tick.boundingBox()
    if (before === null) throw new Error('the tick is not visible')

    await page.mouse.move(before.x + before.width / 2, before.y + before.height / 2)
    await page.mouse.down()
    await expect(result).toBeVisible()
    await page.mouse.up()
    await expect(tick).toBeChecked()

    await expect(result).toContainText(text)
    expect((await tick.boundingBox())?.y).toBe(before.y)
  })
}
