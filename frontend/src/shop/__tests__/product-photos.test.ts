// Several pictures on the product page (Melding: TAK-0634): the main one large, all of them small below it, and
// productfotos.js run for real. With one picture the page stays as it was (product-page.test.ts).
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { describe, expect, it } from 'vitest'
import { golden } from './golden'
import type { ProductPageModel } from '../model'
import { productPageHead } from '../pages/product-head'
import ProductPage from '../pages/ProductPage.vue'
import * as fixtures from './product-fixtures'

const productModel = golden<[fixtures.Scenario], ProductPageModel>('product-page', 'modelOf')
const scenarios = fixtures.scenarios({
  normalizePage: golden<[string, Record<string, unknown>], { page: unknown }>('product-page', 'normalizePage'),
  site: golden<[], Record<string, unknown>>('product-page', 'DEFAULT_SITE')(),
})

describe('several pictures', () => {
  it('shows the main one large and the clicked one after that', async () => {
    const model = structuredClone(productModel(Object.values(scenarios)[0] as fixtures.Scenario))
    expect(productPageHead(model).head).not.toContain('productfotos.js')
    model.images = ['own:a.1', 'own:a.2', 'own:a.3']
    model.image = 'own:a.1'
    expect(productPageHead(model).head).toContain('productfotos.js')
    document.body.innerHTML = await renderToString(createSSRApp(ProductPage, { model }))
    const main = document.querySelector<HTMLImageElement>('.product-image.large img')
    const links = [...document.querySelectorAll<HTMLAnchorElement>('.product-photos li a')]
    const current = (): number[] => links.flatMap((link, index) => (link.hasAttribute('aria-current') ? [index] : []))
    expect(document.querySelectorAll('.product-image.large')).toHaveLength(1)
    expect(main?.getAttribute('src')).toMatch(/artikelfoto\/a\.1\/middel$/)
    expect(links.map((link) => link.querySelector('img')?.getAttribute('src')?.split('artikelfoto/')[1])).toEqual(['a.1/miniatuur', 'a.2/miniatuur', 'a.3/miniatuur'])
    expect(current()).toEqual([0])

    // eslint-disable-next-line @typescript-eslint/no-implied-eval -- the script of the page itself
    new Function(readFileSync(resolve('shop-assets/productfotos.js'), 'utf8'))()
    const click = new MouseEvent('click', { bubbles: true, cancelable: true })
    links[2]?.querySelector('img')?.dispatchEvent(click)
    expect(click.defaultPrevented).toBe(true)
    expect(main?.src).toMatch(/artikelfoto\/a\.3\/middel$/)
    expect(current()).toEqual([2])
    // Ctrl and click opens the photo in a new tab, as with every link.
    const newTab = new MouseEvent('click', { bubbles: true, cancelable: true, ctrlKey: true })
    links[1]?.dispatchEvent(newTab)
    expect(newTab.defaultPrevented).toBe(false)
    expect(current()).toEqual([2])
  })
})
