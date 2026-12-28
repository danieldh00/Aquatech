// Proves that the Vue product page draws exactly the same document as the old productPage() in the Node storefront
// (ADR 0154, Melding: TAK-0151): both are rendered from the same inputs and compared as normalized DOM.
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { describe, expect, it } from 'vitest'
import { golden } from './golden'
import ProductPage from '../pages/ProductPage.vue'
import { productPageHead } from '../pages/product-head'
import { shopDocument, stripVueMarkers } from '../render'
import type { ProductPageModel } from '../model'
import { normalizeDocument } from './dom-normalize'
import * as fixtures from './product-fixtures'

const normalizePage = golden<[string, Record<string, unknown>], { page: unknown; error?: string }>('product-page', 'normalizePage')
const DEFAULT_SITE = golden<[], Record<string, unknown>>('product-page', 'DEFAULT_SITE')()

/**
 * The new page: the view model through JSON (as Laravel passes it), rendered by Vue.
 * @param scenario The inputs.
 * @returns The HTML.
 */
async function newPage(scenario: fixtures.Scenario): Promise<string> {
  const model = modelOf(scenario)
  const body = stripVueMarkers(await renderToString(createSSRApp(ProductPage, { model })))
  const { head, bodyOpen } = productPageHead(model)
  return shopDocument(head, bodyOpen, body)
}

const scenarios = fixtures.scenarios({ normalizePage, site: DEFAULT_SITE })

const oldPage = golden<[fixtures.Scenario], string>('product-page', 'oldPage')
const modelOf = golden<[fixtures.Scenario], ProductPageModel>('product-page', 'modelOf')

describe('product page in Vue equals the old page', () => {
  it.each(Object.entries(scenarios))('%s', async (_name, scenario) => {
    expect(normalizeDocument(await newPage(scenario))).toBe(normalizeDocument(oldPage(scenario)))
  })
})

describe('product page for staff', () => {
  it('opens the article in the app (TAK-0546)', async () => {
    const html = await newPage(scenarios['consumer, everything on (analytics, indexing, related, details, captcha, staff)'] as fixtures.Scenario)
    expect(html).toMatch(/href="\.\.\/\.\.\/app\/artikelen\/artikel\/[^"/?]+"[^>]*>Bewerken in beheer</)
  })
})
