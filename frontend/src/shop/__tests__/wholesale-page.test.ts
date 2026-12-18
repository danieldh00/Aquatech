// Proves that the Vue wholesale window draws exactly the same document as wholesalePage() in the Node storefront (ADR 0154,
// Melding: TAK-0171): the same inputs go through the old renderer and through the view model, and both documents are
// compared as normalized DOM; the view model carries every decision the old page makes (prices per tier, terms, stock).
import { createRequire } from 'node:module'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { describe, expect, it } from 'vitest'
import WholesalePage from '../pages/WholesalePage.vue'
import { wholesalePageHead } from '../pages/wholesale-head'
import { shopDocument, stripVueMarkers } from '../render'
import type { WholesalePageModel } from '../model'
import { normalizeDocument } from './dom-normalize'
import { CONSUMER } from './product-fixtures'

const require = createRequire(import.meta.url)
// The old storefront loads the mailer through contact.js; the frontend has no nodemailer and the page never mails.
const Module = require('node:module') as { _load: (request: string, ...rest: unknown[]) => unknown }
const originalLoad = Module._load
Module._load = (request: string, ...rest: unknown[]) => (request === 'nodemailer' ? {} : originalLoad(request, ...rest))
const WEBSHOP = '../../../../hub/backend/src/webshop/'
const Pages = require(`${WEBSHOP}storefront-pages.js`) as { renderWith: (content: unknown, render: () => string, shop: unknown) => string }
const Old = require(`${WEBSHOP}storefront-wholesale-pages.js`) as { wholesalePage: (input: unknown, groups: unknown) => string }
const { wholesalePageModel } = require(`${WEBSHOP}storefront-vue-wholesale-model.js`) as { wholesalePageModel: (input: unknown) => WholesalePageModel }
const { DEFAULT_SITE } = require(`${WEBSHOP}shop-content.js`) as { DEFAULT_SITE: Record<string, unknown> }

const GROUPS = [
  { slug: 'beregening', name: 'Beregening', count: 44, intro: '', categories: [{ slug: 'druppelslangen', name: 'Druppelslangen', hidden: false, children: [] }] },
  { slug: 'pomp-techniek', name: 'Pomp techniek', count: 3, intro: '', categories: [] },
]

/**
 * An article of the catalog as the wholesale list reads it.
 * @param code The article code.
 * @param name The name.
 * @param extra Other fields.
 * @returns The article.
 */
function product(code: string, name: string, extra: Record<string, unknown> = {}): Record<string, unknown> {
  return { code, name, unit: 'stuk', categorySlug: 'druppelslangen', categoryName: 'Druppelslangen', packSize: 1, minimum: 1, tiers: [], inStock: true, priceBusinessList: 10, categoryDiscountPct: 0, promoCapExcl: null, ...extra }
}

const CATALOG = {
  categories: [{ slug: 'druppelslangen', name: 'Druppelslangen' }, { slug: 'pompen', name: 'Pompen & <toebehoor>' }],
  products: [
    product('SP-100', 'Sproeier 100', { priceBusinessList: 4.5 }),
    product('DR-16', 'Druppelslang "16" mm', { unit: 'meter', packSize: 25, minimum: 50, tiers: [{ minQty: 50, discountPct: 5 }, { minQty: 200, discountPct: 10 }, { minQty: 1000, discountPct: 15 }], priceBusinessList: 0.85, inStock: false }),
    product('PO-1', 'Pomp <1>', { categorySlug: 'pompen', categoryName: 'Pompen', priceBusinessList: 120, categoryDiscountPct: 8, promoCapExcl: 100.555 }),
    product('GR-1', 'Artikelgroep', { subItems: [{ code: 'GR-1.A' }] }),
  ],
  subItemProducts: [
    product('GR-1.B', 'Artikelgroep B', { values: { Diameter: '20 mm', Draad: '1/2"' }, priceBusinessList: 2.125 }),
    product('GR-1.A', 'Artikelgroep A', { values: { Diameter: '16 mm' }, priceBusinessList: 1.999 }),
  ],
}
const ORDERS = [
  { id: 'aaaaaaaa-1111-2222-3333-444444444444', number: 'W-2026-0007', createdAt: '2026-12-01T10:00:00.000Z', total: 1234.5, status: 'verzonden' },
  { id: 'bbbbbbbb-1111-2222-3333-444444444444', number: 'W-2026-0008', createdAt: '2026-12-10T09:30:00.000Z', total: 56.1, status: 'nieuw' },
]

interface Scenario {
  catalog: Record<string, unknown>
  viewer: { wholesaleDiscount: number }
  recent: Record<string, unknown>[]
  shop: Record<string, unknown>
  plannerOn: boolean
  /** The outcome of a POST and the pasted list (Melding: TAK-0184): Laravel puts them on the GET model. */
  notice?: WholesalePageModel['page']['notice']
  pasted?: string
}
const WHOLESALE = { ...CONSUMER, business: true, exclVat: true, wholesale: true }
const base: Scenario = { catalog: CATALOG, viewer: { wholesaleDiscount: 0 }, recent: ORDERS, shop: WHOLESALE, plannerOn: true }
const scenarios: Record<string, Scenario> = {
  'list with tiers, terms, groups and last orders': base,
  'fixed customer discount (highest of tier and customer)': { ...base, viewer: { wholesaleDiscount: 12 } },
  'high discount over the tiers': { ...base, viewer: { wholesaleDiscount: 50 } },
  'no earlier orders': { ...base, recent: [] },
  'no articles': { ...base, catalog: { categories: [], products: [], subItemProducts: [] } },
  'indexing, analytics and captcha (page stays noindex)': { ...base, shop: { ...WHOLESALE, indexing: true, baseUrl: 'https://shop.example/', analytics: 'G-ABCDEF12', clarity: 'abc123def', captcha: 'site-key', footerMethods: ['ideal'] } },
  'planner off': { ...base, plannerOn: false },
  'ordering counter in the header': { ...base, shop: { ...WHOLESALE, cartCount: 5 } },
  'after an action: all added': { ...base, notice: { added: 1, adjusted: [], problems: [], skipped: [] } },
  'after an action: adjusted, problems, full cart and the pasted list kept': { ...base, pasted: 'SP-100\t50\n<ONBEKEND> 3', notice: { added: 3, adjusted: [{ code: 'DR-16', from: 10, to: 50, reason: 'Minimaal 50 stuks, en alleen per 25' }], problems: [{ text: 'Regel 2 (<ONBEKEND> 3)', message: 'Onbekende artikelcode, of niet meer te koop.' }], skipped: ['PO-1', 'SP-100'] } },
  'after an action: nothing added': { ...base, notice: { added: 0, adjusted: [], problems: [{ text: 'Snelbestellijst', message: 'Vul bij minstens één artikel een aantal in.' }], skipped: [] } },
}

/**
 * The old page as sendPage() sends it: planner link filled in.
 * @param scenario The inputs.
 * @returns The HTML.
 */
function oldPage(scenario: Scenario): string {
  const content = { site: DEFAULT_SITE, pages: [] }
  const html = Pages.renderWith(content, () => Old.wholesalePage({ catalog: scenario.catalog, viewer: scenario.viewer, recent: scenario.recent, notice: scenario.notice ?? null, pasted: scenario.pasted ?? '' }, GROUPS), scenario.shop)
  return html.replace(/<!--planner:([^>]*)-->/g, (_, root: string) => (scenario.plannerOn ? `<li class="nav-planner"><a href="${root}planner/">Planner</a></li>` : ''))
}

/**
 * The view model through JSON, as Laravel passes it.
 * @param scenario The inputs.
 * @returns The model.
 */
function modelOf(scenario: Scenario): WholesalePageModel {
  const model = wholesalePageModel({ catalog: scenario.catalog, viewer: scenario.viewer, recent: scenario.recent, groups: GROUPS, content: { site: DEFAULT_SITE, pages: [] }, shop: scenario.shop, plannerOn: scenario.plannerOn })
  const parsed = JSON.parse(JSON.stringify(model)) as WholesalePageModel
  if (scenario.notice !== undefined) parsed.page.notice = scenario.notice
  if (scenario.pasted !== undefined) parsed.page.pasted = scenario.pasted
  return parsed
}

/**
 * The new page rendered by Vue.
 * @param scenario The inputs.
 * @param rootPrefix Extra relative path (the /test/ address).
 * @returns The HTML.
 */
async function newPage(scenario: Scenario, rootPrefix = ''): Promise<string> {
  const model = modelOf(scenario)
  const body = stripVueMarkers(await renderToString(createSSRApp(WholesalePage, { model, rootPrefix: rootPrefix || undefined })))
  const { head, bodyOpen } = wholesalePageHead(model, rootPrefix)
  return shopDocument(head, bodyOpen, body)
}

describe('Wholesale window in Vue equals the old page', () => {
  it.each(Object.entries(scenarios))('%s', async (_name, scenario) => {
    expect(normalizeDocument(await newPage(scenario))).toBe(normalizeDocument(oldPage(scenario)))
  })
})

describe('Wholesale window behaviour', () => {
  it('is never indexed and loads the wholesale script', () => {
    const open = modelOf(scenarios['indexing, analytics and captcha (page stays noindex)'] as Scenario)
    expect(open.head.noindex).toBe(true)
    expect(open.head.seo).toBeNull()
    expect(open.scripts.extra).toBe('groothandel.js')
  })

  it('lists loose articles and every subartikel, but not the artikelgroep itself, sorted by name', () => {
    expect(modelOf(base).page.rows.map((row) => row.code)).toEqual(['GR-1.A', 'GR-1.B', 'DR-16', 'PO-1', 'SP-100'])
  })

  it('prices at the minimum quantity with the highest of tier, customer and category discount, capped at the promo price', () => {
    const rows = Object.fromEntries(modelOf({ ...base, viewer: { wholesaleDiscount: 7 } }).page.rows.map((row) => [row.code, row]))
    expect(rows['DR-16']?.price).toBe(0.79)
    expect(rows['DR-16']?.tiers).toEqual([{ minQty: 200, price: 0.77 }, { minQty: 1000, price: 0.72 }])
    expect(rows['PO-1']?.price).toBe(100.56)
  })

  it('sends the forms of the /test/ preview to the real wholesale window', async () => {
    expect(await newPage(base, '../')).toContain('action="../../groothandel/"')
    expect(await newPage(base)).toContain('action="./"')
  })
})
