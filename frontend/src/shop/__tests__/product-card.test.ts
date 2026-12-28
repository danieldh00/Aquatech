// The offer on a product card (Melding: TAK-0546): old price, badge and last day, for private customers only, and following
// the choice of a subartikel or a packaging (subartikelen.js, run for real).
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { createSSRApp, h } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { describe, expect, it } from 'vitest'
import ProductCard from '../components/ProductCard.vue'
import { provideShop } from '../context'
import { renderHead } from '../head'
import type { CardItem, LayoutModel, Promo } from '../model'
import { CONSUMER } from './product-fixtures'

const promo: Promo = { percent: 10, regularIncl: 20, regularExcl: 16.53, saveIncl: 2, saveExcl: 1.65, until: '2027-01-31' }
const item = (code: string, extra: Partial<CardItem> = {}): CardItem => ({ analyticsItem: '', code, name: `Pomp ${code}`, slug: 'pomp', unit: 'stuk', inStock: true, priceIncl: 18, priceExcl: 14.88, priceBusiness: 14, priceBusinessIncl: 16.94, vatRate: 21, ...extra })

/**
 * Puts one card on the page, with the script of the choice lists.
 * @param product The product.
 * @param shop Flags of the visitor that differ from a private customer.
 */
async function show(product: CardItem, shop: object = {}): Promise<void> {
  const layout = { shop: { ...CONSUMER, ...shop } } as unknown as LayoutModel
  document.body.innerHTML = await renderToString(createSSRApp({
    setup() {
      provideShop({ layout, root: '' })
      return () => h(ProductCard, { product })
    },
  }))
  window.eval(`(() => {${readFileSync(resolve(__dirname, '../../../shop-assets/subartikelen.js'), 'utf8')}})()`)
}
const line = (): HTMLElement | null => document.querySelector('.product-promo')
const choose = (name: string, value: string): void => {
  const select = document.querySelector(`select[name="${name}"]`) as HTMLSelectElement
  select.value = value
  select.dispatchEvent(new Event('change'))
}

describe('the offer on a product card', () => {
  it('shows the old price, the discount and the last day', async () => {
    await show(item('A', { promo }))
    expect(line()?.textContent).toBe('€ 20,00 Aanbieding -10% t/m 31 jan')
    await show(item('A', { promo: { ...promo, until: undefined } }), { exclVat: true })
    expect(line()?.textContent).toBe('€ 16,53 Aanbieding -10%')
  })

  it('shows nothing to a business customer or without an offer', async () => {
    await show(item('A', { promo }), { business: true })
    expect(line()).toBeNull()
    await show(item('A'))
    expect(line()).toBeNull()
  })

  it('follows the chosen subartikel', async () => {
    await show(item('G', { attributeName: 'Maat', subItems: [item('G1', { label: '1' }), item('G2', { label: '2', promo })] }))
    expect(line()?.hidden).toBe(true)
    choose('v', 'G2')
    expect(line()?.hidden).toBe(false)
    expect(line()?.textContent).toBe('€ 20,00 Aanbieding -10% t/m 31 jan')
    choose('v', 'G1')
    expect(line()?.hidden).toBe(true)
  })

  it('goes away with a packaging, which has its own price', async () => {
    await show(item('A', { promo, packagings: [{ packCode: 'D', cartCode: 'A#D', name: 'Doos', factor: 10, price: 150, inStock: true, staffOnly: false, note: { per: '€ 15,00 per stuk', benefit: '' } }] }))
    choose('p', 'D')
    expect(line()?.hidden).toBe(true)
    choose('p', '')
    expect(line()?.hidden).toBe(false)
  })
})

describe('in-winkelwagen.js in the head', () => {
  const head = (ordering: boolean, options: object): string => renderHead({ title: '', description: '', noindex: true, seo: null, events: '' }, { groups: [], version: '1', shop: { ...CONSUMER, ordering } } as unknown as LayoutModel, '', { subItemScript: false, productCards: false, canonical: true, ...options }).head
  it('is loaded on a page with a cart form', () => {
    expect(head(true, { productCards: true })).toContain('in-winkelwagen.js')
    expect(head(true, { cartForm: true })).toContain('in-winkelwagen.js')
    expect(head(true, {})).not.toContain('in-winkelwagen.js')
    expect(head(false, { productCards: true })).not.toContain('in-winkelwagen.js')
  })
})
