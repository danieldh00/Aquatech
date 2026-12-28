// Proves that the Vue cart page draws exactly the same document as cartPage() in the Node storefront (ADR 0154,
// Melding: TAK-0164): the same inputs go through the old renderer and through the view model, and both documents are
// compared as normalized DOM; the view model carries every decision the old page makes.
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { describe, expect, it } from 'vitest'
import { golden } from './golden'
import CartPage from '../pages/CartPage.vue'
import { cartPageHead } from '../pages/cart-head'
import { shopDocument, stripVueMarkers } from '../render'
import type { CartPageModel } from '../model'
import { normalizeDocument } from './dom-normalize'
import { cartScenarios, type CartScenario } from './cart-fixtures'

const DEFAULT_SITE = golden<[], Record<string, unknown>>('cart-page', 'DEFAULT_SITE')()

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

const oldPage = golden<[CartScenario], string>('cart-page', 'oldPage')
const modelOf = golden<[CartScenario], CartPageModel>('cart-page', 'modelOf')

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

  it('names what a refused order was short of (TAK-0420)', async () => {
    const scenario = scenarios['one consumer cart'] as CartScenario
    expect(await newPage(scenario)).not.toContain('Je bestelling is niet geplaatst')
    const model = modelOf(scenario)
    if (model.page.notices) model.page.notices.short = ['Druppelaar']
    const html = await renderToString(createSSRApp(CartPage, { model }))
    expect(html).toContain('Hiervan is niet genoeg op voorraad: Druppelaar.')
  })

  it('blocks checkout while a line has a problem', () => {
    expect(modelOf(scenarios['lines with problems'] as CartScenario).page.canCheckout).toBe(false)
    expect(modelOf(scenarios['one consumer cart'] as CartScenario).page.canCheckout).toBe(true)
  })

  it('names what an earlier order or project list could not add (TAK-0533)', async () => {
    const model = modelOf(scenarios['one consumer cart'] as CartScenario)
    if (model.page.notices) model.page.notices.leftOut = ['SPR-1', 'SPR-2']
    expect(await renderToString(createSSRApp(CartPage, { model }))).toContain('Niet toegevoegd, want nu niet te bestellen: SPR-1, SPR-2.')
  })

  it('also names it in an empty cart (TAK-0533)', async () => {
    const model = modelOf(scenarios['one consumer cart'] as CartScenario)
    const notices = { ...(model.page.notices as NonNullable<typeof model.page.notices>), reordered: { added: 0, notOrderable: ['SPR-1'] }, leftOut: ['SPR-2'] }
    const html = await renderToString(createSSRApp(CartPage, { model: { ...model, page: { kind: 'cart', empty: true, plan: null, continuePath: '', notices } } }))
    expect(html).toContain('Er kon niets uit je eerdere bestelling in de winkelwagen. Niet meer te bestellen: SPR-1.')
    expect(html).toContain('Niet toegevoegd, want nu niet te bestellen: SPR-2.')
    expect(html).toContain('Je winkelwagen is leeg.')
  })

  it('loads the menu script for every menu with groups, for the keyboard (TAK-0533)', () => {
    const model = modelOf(scenarios['one consumer cart'] as CartScenario)
    const headWith = (groups: CartPageModel['layout']['groups']): string => cartPageHead({ ...model, layout: { ...model.layout, groups } }).head
    expect(headWith([{ slug: 'pompen', name: 'Pompen', categories: [{ slug: 'tuin', name: 'Tuin', hidden: false, children: [] }] }])).toContain('assets/menu.js')
    expect(headWith([])).not.toContain('assets/menu.js')
  })
})
