// Proves that the Vue checkout and order pages draw exactly the same document as checkoutPage(), checkoutLoginPage(),
// orderPage(), guestNoAccessPage() and guestLinkInvalidPage() in the Node storefront (ADR 0154, Melding: TAK-0179): the
// same inputs go through the old renderer and through the view model, and both documents are compared as normalized DOM.
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { afterAll, beforeAll, describe, expect, it, vi } from 'vitest'
import { golden } from './golden'
import OrderPage from '../pages/OrderPage.vue'
import { orderPageHead } from '../pages/order-head'
import { shopDocument, stripVueMarkers } from '../render'
import type { OrderPageModel } from '../model'
import { normalizeDocument } from './dom-normalize'
import { checkoutScenarios, orderScenarios, CHECKOUT_FORM_ID, type CheckoutScenario, type OrderScenario } from './order-fixtures'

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

// The old form stamps the moment it was made (field `opened`): one fixed clock for both pages.
beforeAll(() => { vi.spyOn(Date, 'now').mockReturnValue(1_766_000_000_000) })
afterAll(() => { vi.restoreAllMocks() })

const checkouts = checkoutScenarios()
const orderPages = orderScenarios()

const checkoutModelOf = golden<[CheckoutScenario], OrderPageModel>('order-page', 'checkoutModelOf')
const oldCheckout = golden<[CheckoutScenario], string>('order-page', 'oldCheckout')
const orderModelOf = golden<[OrderScenario], OrderPageModel>('order-page', 'orderModelOf')
const oldOrder = golden<[OrderScenario], string>('order-page', 'oldOrder')

describe('Checkout page in Vue equals the old page', () => {
  it.each(Object.entries(checkouts))('%s', async (_name, scenario) => {
    // An invalid order key is replaced by a fresh random one on both pages: compare without its value.
    const withoutKey = (html: string): string => html.replace(/name="orderKey" value="[^"]*"/, 'name="orderKey" value=""')
    // A guest may also pay by bank transfer (Melding: TAK-0660), so the text of the old page no longer holds.
    const upFront = (html: string): string => html.replace('betaalt direct online', 'betaalt vooraf').replace('betaal je direct online', 'betaal je vooraf')
    expect(normalizeDocument(withoutKey(await newDocument(checkoutModelOf(scenario))))).toBe(normalizeDocument(upFront(withoutKey(oldCheckout(scenario)))))
  })
})

describe('Order page in Vue equals the old page', () => {
  it.each(Object.entries(orderPages))('%s', async (_name, scenario) => {
    expect(normalizeDocument(await newDocument(orderModelOf(scenario)))).toBe(normalizeDocument(oldOrder(scenario)))
  })
})

describe('Block Levering (Melding: TAK-0649)', () => {
  it('shows the heading, the steps, the lines and the address, and no promise to write', async () => {
    const model = structuredClone(orderModelOf(Object.values(orderPages).find((scenario) => {
      const page = orderModelOf(scenario).page
      return page.kind === 'order' && !page.delivery.pickup
    }) as OrderScenario))
    if (model.page.kind !== 'order' || model.page.delivery.pickup) throw new Error('not an order')
    model.page.delivery.address = ['Jan Tuin', 'Dorpsstraat 1']
    model.page.deliveries = [{ heading: 'Verwachte levering: do 7 januari', steps: [{ label: 'Besteld', done: true }, { label: 'Onderweg', done: true }, { label: 'Bezorgd', done: false }], reached: 2, pickup: false, credit: 'Delivered by X', lines: [{ name: 'Pomp', qty: '2 st' }] }]
    const html = await newDocument(model)
    expect(html).toContain('<h3>Verwachte levering: do 7 januari</h3>')
    expect(html).toMatch(/<li class="done" aria-current="step">Onderweg<\/li><li[^>]*>Bezorgd<\/li>/)
    expect(html).toContain('2 st Pomp')
    expect(html).toContain('Delivered by X</p>')
    expect(html).toContain('Bezorgadres: Jan Tuin, Dorpsstraat 1')
    expect(html).not.toContain('laten je weten wanneer')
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

  it('has a link to the contact form with the order number (TAK-0546)', async () => {
    const html = await newDocument(orderModelOf(orderPages['returns with history and form'] as OrderScenario))
    expect(html).toContain('href="../../contact/?bestelnummer=WEB2026-0042#bericht">Vraag over deze bestelling</a>')
  })

  it('never shows order data on the guest pages', () => {
    const json = JSON.stringify(orderModelOf(orderPages['guest without access'] as OrderScenario))
    expect(json).not.toContain('WEB2026-0042')
    expect(json).not.toContain('jan@example.nl')
  })

  it('points to the page about shipping and returns with the configured period once that page is there', async () => {
    const model = structuredClone(checkoutModelOf(checkouts['logged-in consumer'] as CheckoutScenario))
    const page = 'pagina/verzenden-en-retouren/'
    const before = await newDocument(model)
    expect(before).not.toContain('>Verzending</a>')
    expect(before).toContain('pagina/herroepingsrecht/">Retourbeleid</a>')

    model.layout.policy = { shipping: `${page}#verzending`, returns: `${page}#retourneren`, withdrawal: `${page}#herroepingsrecht`, days: 30 }
    model.layout.legalLinks = model.layout.legalLinks.filter((link) => link.slug !== 'herroepingsrecht')
    const html = await newDocument(model)
    expect(html).toContain(`${page}#verzending">Verzending</a>`)
    expect(html).toContain(`${page}#retourneren">Retourbeleid</a>`)
    expect(html).toContain(`${page}#herroepingsrecht">30 dagen bedenktijd</a>`)
    expect(html).toContain(`${page}" target="_blank" rel="noopener">informatie over verzending en retourneren</a>`)
    expect(html).not.toContain('pagina/herroepingsrecht/')
  })

  it('cannot be ordered without a way to pay, and says why', async () => {
    const model = structuredClone(checkoutModelOf(checkouts['logged-in consumer'] as CheckoutScenario))
    if (model.page.kind !== 'checkout') throw new Error('no checkout form')
    model.page.payment = { options: [], selected: '', note: 'Online betalen is nu niet mogelijk.' }
    const html = await newDocument(model)
    expect(html).toContain('Online betalen is nu niet mogelijk.')
    expect(html).toMatch(/value="place" disabled/)
  })

  it('tells how to pay a prepaid order by bank and only offers paying online when that is possible', async () => {
    const model = structuredClone(orderModelOf(orderPages['thanks, online waiting with auto pay'] as OrderScenario))
    if (model.page.kind !== 'order') throw new Error('no order')
    model.page.payment = { state: 'open', error: '', prepay: { transfer: 'Maak het bedrag over.', online: false } }
    const html = await newDocument(model)
    expect(html).toContain('Maak het bedrag over.')
    expect(html).not.toContain('Nu betalen')
    expect(html).not.toContain('<svg viewBox="-4')
    model.page.payment = { state: 'open', error: '', prepay: { transfer: 'Maak het bedrag over.', online: false, qr: { size: 2, path: 'M0 0h1v1h-1z' } } }
    expect(await newDocument(model)).toContain('<svg viewBox="-4 -4 10 10" role="img" aria-label="QR-code met de betaalgegevens"')
    model.page.payment = { state: 'open', error: '', prepay: { transfer: '', online: true } }
    expect(await newDocument(model)).toContain('Nu betalen')
  })

  it('offers a bank transfer, alone or next to online payment', async () => {
    const model = structuredClone(checkoutModelOf(checkouts['guest checkout'] as CheckoutScenario))
    if (model.page.kind !== 'checkout') throw new Error('no checkout')
    model.page.payment = { options: ['overboeking'], selected: 'overboeking' }
    const alone = await newDocument(model)
    expect(alone).toContain('<input type="hidden" name="paymentMethod" value="overboeking">')
    expect(alone).toContain('Vooraf overmaken per bank')
    model.page.payment = { options: ['online', 'overboeking'], selected: 'online' }
    expect(await newDocument(model)).toContain('<input type="radio" name="paymentMethod" value="overboeking"')
  })
})
