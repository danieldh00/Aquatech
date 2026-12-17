// Proves that the Vue checkout and order pages draw exactly the same document as checkoutPage(), checkoutLoginPage(),
// orderPage(), guestNoAccessPage() and guestLinkInvalidPage() in the Node storefront (ADR 0154, Melding: TAK-0179): the
// same inputs go through the old renderer and through the view model, and both documents are compared as normalized DOM.
import { createRequire } from 'node:module'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { afterAll, beforeAll, describe, expect, it, vi } from 'vitest'
import OrderPage from '../pages/OrderPage.vue'
import { orderPageHead } from '../pages/order-head'
import { shopDocument, stripVueMarkers } from '../render'
import type { OrderPageModel } from '../model'
import { normalizeDocument } from './dom-normalize'
import { checkoutScenarios, orderScenarios, GROUPS, CHECKOUT_FORM_ID, type CheckoutScenario, type OrderScenario } from './order-fixtures'

const require = createRequire(import.meta.url)
// The old storefront loads the mailer through contact.js; the frontend has no nodemailer and the page never mails.
const Module = require('node:module') as { _load: (request: string, ...rest: unknown[]) => unknown }
const originalLoad = Module._load
Module._load = (request: string, ...rest: unknown[]) => (request === 'nodemailer' ? {} : originalLoad(request, ...rest))
const WEBSHOP = '../../../../hub/backend/src/webshop/'
const Pages = require(`${WEBSHOP}storefront-pages.js`) as { renderWith: (content: unknown, render: () => string, shop: unknown) => string }
type Render = (...input: unknown[]) => string
const Orders = require(`${WEBSHOP}storefront-order-pages.js`) as Record<string, Render>
const { returnsBlock } = require(`${WEBSHOP}storefront-return-pages.js`) as { returnsBlock: (view: unknown) => string }
const Models = require(`${WEBSHOP}storefront-vue-order-model.js`) as Record<string, (input: unknown) => OrderPageModel>
const { DEFAULT_SITE } = require(`${WEBSHOP}shop-content.js`) as { DEFAULT_SITE: Record<string, unknown> }

const SITE = { ...DEFAULT_SITE, contact: { phone: '0341 25 22 11', kvk: '12345678', address: 'Straat 1, 8070 AA Nunspeet', email: 'info@example.nl' } }
const CONTENT = { site: SITE, pages: [] }

/**
 * The old page as sendPage() sends it: planner link filled in.
 * @param render Builds the body page.
 * @param shop The visitor's flags.
 * @returns The HTML.
 */
function oldDocument(render: () => string, shop: unknown): string {
  return Pages.renderWith(CONTENT, render, shop).replace(/<!--planner:([^>]*)-->/g, (_, root: string) => `<li class="nav-planner"><a href="${root}planner/">Planner</a></li>`)
}

/**
 * The model through JSON, as Laravel passes it.
 * @param model The model.
 * @returns The same model after a JSON round trip.
 */
function viaJson(model: OrderPageModel): OrderPageModel {
  return JSON.parse(JSON.stringify(model)) as OrderPageModel
}

/**
 * The new document rendered by Vue.
 * @param model The view model.
 * @param rootPrefix Extra relative path (the /test/ address).
 * @returns The HTML.
 */
async function newDocument(model: OrderPageModel, rootPrefix = ''): Promise<string> {
  const body = stripVueMarkers(await renderToString(createSSRApp(OrderPage, { model, rootPrefix: rootPrefix || undefined })))
  const { head, bodyOpen } = orderPageHead(model, rootPrefix)
  return shopDocument(head, bodyOpen, body)
}

/**
 * The checkout model of a scenario.
 * @param scenario The inputs.
 * @returns The model.
 */
function checkoutModelOf(scenario: CheckoutScenario): OrderPageModel {
  const state = { content: CONTENT, shop: scenario.shop, groups: GROUPS, plannerOn: true }
  return viaJson(scenario.kind === 'login' ? (Models.checkoutLoginModel as (input: unknown) => OrderPageModel)({ ...scenario.input, ...state }) : (Models.checkoutModel as (input: unknown) => OrderPageModel)({ ...scenario.input, ...state }))
}

/**
 * The old checkout page of a scenario.
 * @param scenario The inputs.
 * @returns The HTML.
 */
function oldCheckout(scenario: CheckoutScenario): string {
  const input = scenario.input as { cart: unknown; guestAllowed?: boolean }
  return oldDocument(() => (scenario.kind === 'login' ? (Orders.checkoutLoginPage as Render)(GROUPS, input.cart, { guestAllowed: input.guestAllowed }) : (Orders.checkoutPage as Render)(scenario.input, GROUPS)), scenario.shop)
}

/**
 * The order model of a scenario.
 * @param scenario The inputs.
 * @returns The model.
 */
function orderModelOf(scenario: OrderScenario): OrderPageModel {
  const state = { content: CONTENT, shop: scenario.shop, groups: GROUPS, plannerOn: true }
  if (scenario.kind === 'no-access') return viaJson((Models.guestNoAccessModel as (input: unknown) => OrderPageModel)(state))
  if (scenario.kind === 'invalid') return viaJson((Models.guestLinkInvalidModel as (input: unknown) => OrderPageModel)(state))
  return viaJson((Models.orderModel as (input: unknown) => OrderPageModel)({ ...state, order: scenario.order, ...scenario.options, returns: scenario.returns }))
}

/**
 * The old order page of a scenario.
 * @param scenario The inputs.
 * @returns The HTML.
 */
function oldOrder(scenario: OrderScenario): string {
  if (scenario.kind === 'no-access') return oldDocument(() => (Orders.guestNoAccessPage as Render)(GROUPS), scenario.shop)
  if (scenario.kind === 'invalid') return oldDocument(() => (Orders.guestLinkInvalidPage as Render)(GROUPS), scenario.shop)
  return oldDocument(() => (Orders.orderPage as Render)(scenario.order, GROUPS, { ...scenario.options, returnsHtml: scenario.returns ? returnsBlock(scenario.returns) : '' }), scenario.shop)
}

// The old form stamps the moment it was made (field `opened`): one fixed clock for both pages.
beforeAll(() => { vi.spyOn(Date, 'now').mockReturnValue(1_766_000_000_000) })
afterAll(() => { vi.restoreAllMocks() })

const checkouts = checkoutScenarios()
const orderPages = orderScenarios()

describe('Checkout page in Vue equals the old page', () => {
  it.each(Object.entries(checkouts))('%s', async (_name, scenario) => {
    // An invalid order key is replaced by a fresh random one on both pages: compare without its value.
    const withoutKey = (html: string): string => html.replace(/name="orderKey" value="[^"]*"/, 'name="orderKey" value=""')
    expect(normalizeDocument(withoutKey(await newDocument(checkoutModelOf(scenario))))).toBe(normalizeDocument(withoutKey(oldCheckout(scenario))))
  })
})

describe('Order page in Vue equals the old page', () => {
  it.each(Object.entries(orderPages))('%s', async (_name, scenario) => {
    expect(normalizeDocument(await newDocument(orderModelOf(scenario)))).toBe(normalizeDocument(oldOrder(scenario)))
  })
})

describe('Checkout and order page behaviour', () => {
  it('is never indexed and loads the address and checkout scripts on the form', async () => {
    const model = checkoutModelOf(checkouts['analytics, clarity and captcha'] as CheckoutScenario)
    expect(model.head.noindex).toBe(true)
    expect(model.canonical).toBe(false)
    expect(model.scripts).toEqual(['adres.js', 'afrekenen.js'])
    const html = await newDocument(model)
    expect(html.indexOf('adres.js')).toBeLessThan(html.indexOf('afrekenen.js'))
    expect(html).toContain('data-captcha-action="checkout"')
  })

  it('keeps the order key of a re-render and makes a fresh one for an invalid key', () => {
    const kept = checkoutModelOf(checkouts['logged-in consumer'] as CheckoutScenario).page
    const fresh = checkoutModelOf(checkouts['error, invalid order key'] as CheckoutScenario).page
    expect(kept.kind === 'checkout' && kept.orderKey).toBe(CHECKOUT_FORM_ID)
    expect(fresh.kind === 'checkout' && fresh.orderKey).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/)
    expect(fresh.kind === 'checkout' && fresh.orderKey).not.toBe('not-a-uuid')
  })

  it('reports the purchase once, only when the order is done (not while the payment waits)', () => {
    expect(orderModelOf(orderPages['thanks, on account'] as OrderScenario).head.events).toContain('"purchase"')
    expect(orderModelOf(orderPages['thanks, online waiting with auto pay'] as OrderScenario).head.events).toBe('')
    expect(orderModelOf(orderPages['detail shipped with tracking and invoice'] as OrderScenario).head.events).toBe('')
  })

  it('sends a waiting order straight to the payment page, also from the /test/ preview', async () => {
    const model = orderModelOf(orderPages['thanks, online waiting with auto pay'] as OrderScenario)
    expect(model.refresh).toBe('betalen/')
    expect(await newDocument(model)).toContain('content="0;url=betalen/"')
    expect(await newDocument(model, '../')).toContain('content="0;url=../../../bestelling/6a3e9d1c-1f2b-4c3d-8e4f-5a6b7c8d9e0f/betalen/"')
    expect(orderModelOf(orderPages['online failed with pay error'] as OrderScenario).refresh).toBe('')
  })

  it('points the forms of the /test/ preview at the real addresses', async () => {
    const checkout = await newDocument(checkoutModelOf(checkouts['logged-in consumer'] as CheckoutScenario), '../')
    expect(checkout).toContain('action="../../afrekenen/"')
    const order = await newDocument(orderModelOf(orderPages['returns with history and form'] as OrderScenario), '../')
    expect(order).toContain('action="../../../bestelling/6a3e9d1c-1f2b-4c3d-8e4f-5a6b7c8d9e0f/retour"')
    expect(order).toContain('action="../../../bestelling/6a3e9d1c-1f2b-4c3d-8e4f-5a6b7c8d9e0f/opnieuw/"')
  })

  it('never shows order data on the guest pages', () => {
    const json = JSON.stringify(orderModelOf(orderPages['guest without access'] as OrderScenario))
    expect(json).not.toContain('WEB2026-0042')
    expect(json).not.toContain('jan@example.nl')
  })
})
