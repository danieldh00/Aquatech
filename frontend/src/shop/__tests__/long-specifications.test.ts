// The product page shows 8 specifications with a button for the rest (Melding: TAK-0638): the markup, the script only where
// it is needed, winkel.css with the same number, and specificaties.js run for real.
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { describe, expect, it, vi } from 'vitest'
import { golden } from './golden'
import type { ProductPageModel } from '../model'
import { productPageHead } from '../pages/product-head'
import ProductPage from '../pages/ProductPage.vue'
import { SHOWN_SPECIFICATIONS } from '../specifications'
import * as fixtures from './product-fixtures'

const productModel = golden<[fixtures.Scenario], ProductPageModel>('product-page', 'modelOf')
const scenarios = fixtures.scenarios({
  normalizePage: golden<[string, Record<string, unknown>], { page: unknown }>('product-page', 'normalizePage'),
  site: golden<[], Record<string, unknown>>('product-page', 'DEFAULT_SITE')(),
})

/** Draws the product page with this many specifications. */
async function draw(count: number): Promise<{ button: HTMLButtonElement | null; table: Element | null; head: string }> {
  const model = structuredClone(productModel(Object.values(scenarios)[0] as fixtures.Scenario))
  model.details.specifications = Array.from({ length: count }, (_, index) => ({ name: `Kenmerk ${String(index + 1)}`, value: String(index + 1) }))
  document.body.innerHTML = await renderToString(createSSRApp(ProductPage, { model }))
  return { button: document.querySelector<HTMLButtonElement>('.product-specs-more'), table: document.querySelector('.product-specs'), head: productPageHead(model).head }
}

describe('a long table with specifications', () => {
  it('has no button with 8 rows or fewer', async () => {
    const { button, table, head } = await draw(SHOWN_SPECIFICATIONS)
    expect(button).toBeNull()
    expect(table?.className).toBe('product-specs')
    expect(head).not.toContain('specificaties.js')
  })

  it('opens and closes with the button, with every row in the page', async () => {
    const { button, table, head } = await draw(SHOWN_SPECIFICATIONS + 1)
    expect(head).toContain('specificaties.js')
    expect(table?.querySelectorAll('tr')).toHaveLength(9)
    expect(button?.textContent).toBe('Toon alle specificaties')
    expect(button?.getAttribute('aria-controls')).toBe(table?.id)
    expect(table?.classList.contains('product-specs-short')).toBe(true)

    const scroll = vi.spyOn(window, 'scrollBy').mockImplementation(() => undefined)
    // eslint-disable-next-line @typescript-eslint/no-implied-eval -- the script of the page itself
    new Function(readFileSync(resolve('shop-assets/specificaties.js'), 'utf8'))()
    button?.click()
    expect(table?.classList.contains('product-specs-short')).toBe(false)
    expect(button?.textContent).toBe('Toon minder')
    expect(button?.getAttribute('aria-expanded')).toBe('true')
    expect(scroll).not.toHaveBeenCalled()
    // The switch incl./excl. VAT puts the state of the fresh page back: an opened table stays open.
    table?.classList.add('product-specs-short')
    document.dispatchEvent(new Event('shop:updated'))
    expect(table?.classList.contains('product-specs-short')).toBe(false)
    expect(button?.textContent).toBe('Toon minder')
    button?.click()
    expect(table?.classList.contains('product-specs-short')).toBe(true)
    expect(button?.getAttribute('aria-expanded')).toBe('false')
    expect(scroll).toHaveBeenCalledOnce()
    scroll.mockRestore()
  })

  it('hides the rows after the same number in the stylesheet', () => {
    const css = readFileSync(resolve('shop-assets/winkel.css'), 'utf8')
    expect(css).toContain(`.product-specs-short tr:nth-child(n + ${String(SHOWN_SPECIFICATIONS + 1)})`)
  })
})
