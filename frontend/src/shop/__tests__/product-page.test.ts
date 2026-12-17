// Proves that the Vue product page draws exactly the same document as the old productPage() in the Node storefront
// (ADR 0154, Melding: TAK-0151): both are rendered from the same inputs and compared as normalized DOM.
import { createRequire } from 'node:module'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { describe, expect, it } from 'vitest'
import ProductPage from '../pages/ProductPage.vue'
import { productPageHead } from '../pages/product-head'
import { shopDocument, stripVueMarkers } from '../render'
import type { ProductPageModel } from '../model'
import { normalizeDocument } from './dom-normalize'
import * as fixtures from './product-fixtures'

const require = createRequire(import.meta.url)
// The old storefront loads the mailer through contact.js; the frontend has no nodemailer and the page never mails.
const Module = require('node:module') as { _load: (request: string, ...rest: unknown[]) => unknown }
const originalLoad = Module._load
Module._load = (request: string, ...rest: unknown[]) => (request === 'nodemailer' ? {} : originalLoad(request, ...rest))
const WEBSHOP = '../../../../hub/backend/src/webshop/'
const Pages = require(`${WEBSHOP}storefront-pages.js`) as {
  renderWith: (content: unknown, render: () => string, shop: unknown) => string
  productPage: (...args: unknown[]) => string
}
const { productPageModel } = require(`${WEBSHOP}storefront-vue-model.js`) as {
  productPageModel: (input: unknown) => ProductPageModel
}
const { normalizePage, DEFAULT_SITE } = require(`${WEBSHOP}shop-content.js`) as {
  normalizePage: (slug: string, fields: Record<string, unknown>) => { page: unknown; error?: string }
  DEFAULT_SITE: Record<string, unknown>
}

/**
 * The old page as sendPage() sends it (with the planner link filled in).
 * @param scenario The inputs.
 * @returns The HTML.
 */
function oldPage(scenario: fixtures.Scenario): string {
  const html = Pages.renderWith(scenario.content, () => Pages.productPage(scenario.product, scenario.groups, scenario.chosenCode, scenario.details, scenario.options), scenario.shop)
  return html.replace(/<!--planner:([^>]*)-->/g, (_, root: string) => (scenario.plannerOn ? `<li class="nav-planner"><a href="${root}planner/">Planner</a></li>` : ''))
}

/**
 * The new page: the view model through JSON (as Laravel passes it), rendered by Vue.
 * @param scenario The inputs.
 * @returns The HTML.
 */
async function newPage(scenario: fixtures.Scenario): Promise<string> {
  const model = JSON.parse(JSON.stringify(productPageModel(scenario))) as ProductPageModel
  const body = stripVueMarkers(await renderToString(createSSRApp(ProductPage, { model })))
  const { head, bodyOpen } = productPageHead(model)
  return shopDocument(head, bodyOpen, body)
}

const scenarios = fixtures.scenarios({ normalizePage, site: DEFAULT_SITE })

describe('product page in Vue equals the old page', () => {
  it.each(Object.entries(scenarios))('%s', async (_name, scenario) => {
    expect(normalizeDocument(await newPage(scenario))).toBe(normalizeDocument(oldPage(scenario)))
  })
})
