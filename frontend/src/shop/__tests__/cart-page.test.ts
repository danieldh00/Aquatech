// Proves that the Vue cart page draws exactly the same document as cartPage() in the Node storefront (ADR 0154,
// Melding: TAK-0164): the same inputs go through the old renderer and through the view model, and both documents are
// compared as normalized DOM; the view model carries every decision the old page makes.
import { createRequire } from 'node:module'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { describe, expect, it } from 'vitest'
import CartPage from '../pages/CartPage.vue'
import { cartPageHead } from '../pages/cart-head'
import { shopDocument, stripVueMarkers } from '../render'
import type { CartPageModel } from '../model'
import { normalizeDocument } from './dom-normalize'
import { cartScenarios, GROUPS, type CartScenario } from './cart-fixtures'

const require = createRequire(import.meta.url)
// The old storefront loads the mailer through contact.js; the frontend has no nodemailer and the page never mails.
const Module = require('node:module') as { _load: (request: string, ...rest: unknown[]) => unknown }
const originalLoad = Module._load
Module._load = (request: string, ...rest: unknown[]) => (request === 'nodemailer' ? {} : originalLoad(request, ...rest))
const WEBSHOP = '../../../../hub/backend/src/webshop/'
const Pages = require(`${WEBSHOP}storefront-pages.js`) as { renderWith: (content: unknown, render: () => string, shop: unknown) => string }
const Orders = require(`${WEBSHOP}storefront-order-pages.js`) as { cartPage: (cart: unknown, groups: unknown, notice: string, fromPlan: unknown, extras: unknown) => string }
const { cartPageModel } = require(`${WEBSHOP}storefront-vue-cart-model.js`) as { cartPageModel: (input: unknown) => CartPageModel }
const { DEFAULT_SITE } = require(`${WEBSHOP}shop-content.js`) as { DEFAULT_SITE: Record<string, unknown> }

/**
 * The old page as sendPage() sends it: planner link filled in.
 * @param scenario The inputs.
 * @returns The HTML.
 */
function oldPage(scenario: CartScenario): string {
  const extras = { ...scenario.extras, continueHref: scenario.continuePath ? `../${scenario.continuePath}` : '../' }
  const html = Pages.renderWith(scenario.content, () => Orders.cartPage(scenario.cart, GROUPS, scenario.notice, scenario.fromPlan, extras), scenario.shop)
  return html.replace(/<!--planner:([^>]*)-->/g, (_, root: string) => (scenario.plannerOn ? `<li class="nav-planner"><a href="${root}planner/">Planner</a></li>` : ''))
}

/**
 * The view model through JSON, as Laravel passes it.
 * @param scenario The inputs.
 * @returns The model.
 */
function modelOf(scenario: CartScenario): CartPageModel {
  const extras = { ...scenario.extras, continueHref: scenario.continuePath ? `../${scenario.continuePath}` : '../' }
  const model = cartPageModel({ cart: scenario.cart, groups: GROUPS, notice: scenario.notice, fromPlan: scenario.fromPlan, extras, continuePath: scenario.continuePath, content: scenario.content, shop: scenario.shop, plannerOn: scenario.plannerOn })
  return JSON.parse(JSON.stringify(model)) as CartPageModel
}

/**
 * The new page rendered by Vue.
 * @param scenario The inputs.
 * @param rootPrefix Extra relative path (the /test/ address).
 * @returns The HTML.
 */
async function newPage(scenario: CartScenario, rootPrefix = ''): Promise<string> {
  const model = modelOf(scenario)
  const body = stripVueMarkers(await renderToString(createSSRApp(CartPage, { model, rootPrefix: rootPrefix || undefined })))
  const { head, bodyOpen } = cartPageHead(model, rootPrefix)
  return shopDocument(head, bodyOpen, body)
}

const scenarios = cartScenarios({ site: DEFAULT_SITE })

describe('Cart page in Vue equals the old page', () => {
  it.each(Object.entries(scenarios))('%s', async (_name, scenario) => {
    expect(normalizeDocument(await newPage(scenario))).toBe(normalizeDocument(oldPage(scenario)))
  })
})

describe('Cart page behaviour', () => {
  it('is never indexed and loads the cart script only with lines', () => {
    const open = modelOf(scenarios['indexing, analytics and captcha (cart stays noindex)'] as CartScenario)
    expect(open.head.noindex).toBe(true)
    expect(open.head.seo).toBeNull()
    expect(open.scripts.extra).toBe('winkelwagen.js')
    expect(modelOf(scenarios['empty cart'] as CartScenario).scripts.extra).toBe('')
  })

  it('keeps the total to pay the same when the visitor chooses excl. btw', () => {
    const incl = modelOf(scenarios['one consumer cart'] as CartScenario)
    const excl = modelOf(scenarios['consumer chose excl. btw'] as CartScenario)
    expect(incl.page.totals?.total).toBe(excl.page.totals?.total)
    expect(excl.page.suffix).toBe(' excl. btw')
    expect(incl.page.suffix).toBe('')
  })

  it('sends the forms of the /test/ preview to the real cart', async () => {
    const preview = await newPage(scenarios['everything at once'] as CartScenario, '../')
    expect(preview).toContain('action="../../winkelwagen/"')
    expect(preview).toContain('action="../../winkelwagen/projectlijst/"')
    expect(preview).toContain('href="../../winkelwagen/offerte/"')
    expect(preview).toContain('href="../../afrekenen/"')
    const real = await newPage(scenarios['everything at once'] as CartScenario)
    expect(real).toContain('action="./"')
    expect(real).toContain('action="projectlijst/"')
    expect(real).toContain('href="offerte/"')
  })

  it('blocks checkout while a line has a problem', () => {
    expect(modelOf(scenarios['lines with problems'] as CartScenario).page.canCheckout).toBe(false)
    expect(modelOf(scenarios['one consumer cart'] as CartScenario).page.canCheckout).toBe(true)
  })
})
