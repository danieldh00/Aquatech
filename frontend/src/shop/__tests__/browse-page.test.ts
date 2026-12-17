// Proves that the Vue category page draws exactly the same document as the old browsePage() in the Node storefront
// (ADR 0154, Melding: TAK-0155): both are rendered from the same inputs and compared as normalized DOM, and the
// view model carries every decision the old page makes (filter, sort, paging, links, analytics events, head).
import { createRequire } from 'node:module'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { describe, expect, it } from 'vitest'
import BrowsePage from '../pages/BrowsePage.vue'
import { browsePageHead } from '../pages/browse-head'
import { shopDocument, stripVueMarkers } from '../render'
import type { BrowsePageModel } from '../model'
import { normalizeDocument } from './dom-normalize'
import { browseScenarios, type BrowseScenario } from './browse-fixtures'

const require = createRequire(import.meta.url)
// The old storefront loads the mailer through contact.js; the frontend has no nodemailer and the page never mails.
const Module = require('node:module') as { _load: (request: string, ...rest: unknown[]) => unknown }
const originalLoad = Module._load
Module._load = (request: string, ...rest: unknown[]) => (request === 'nodemailer' ? {} : originalLoad(request, ...rest))
const WEBSHOP = '../../../../hub/backend/src/webshop/'
const Pages = require(`${WEBSHOP}storefront-pages.js`) as {
  renderWith: (content: unknown, render: () => string, shop: unknown) => string
  groupPage: (...args: unknown[]) => string
  categoryPage: (...args: unknown[]) => string
}
const { browsePageModel } = require(`${WEBSHOP}storefront-vue-model.js`) as { browsePageModel: (input: unknown) => BrowsePageModel }
const { normalizePage, DEFAULT_SITE } = require(`${WEBSHOP}shop-content.js`) as {
  normalizePage: (slug: string, fields: Record<string, unknown>) => { page: unknown }
  DEFAULT_SITE: Record<string, unknown>
}

/**
 * The old page as sendPage() sends it: planner link and planner promotion filled in.
 * @param scenario The inputs.
 * @returns The HTML.
 */
function oldPage(scenario: BrowseScenario): string {
  const render = scenario.category
    ? () => Pages.categoryPage(scenario.category, scenario.products, scenario.groups, scenario.options)
    : () => Pages.groupPage(scenario.group, scenario.groups)
  const html = Pages.renderWith(scenario.content, render, scenario.shop)
  const planner = html.replace(/<!--planner:([^>]*)-->/g, (_, root: string) => (scenario.plannerOn ? `<li class="nav-planner"><a href="${root}planner/">Planner</a></li>` : ''))
  return planner.replace(/<!--planner-promo:([^>]*)-->/g, (_, root: string) => (scenario.plannerOn ? promoHtml(root) : ''))
}

/**
 * The planner promotion exactly as sendPage() writes it (copied from storefront.js so the test fails when they drift).
 * @param root The relative root.
 * @returns The HTML.
 */
function promoHtml(root: string): string {
  const source = require('node:fs').readFileSync(require.resolve(`${WEBSHOP}storefront.js`), 'utf8') as string
  const match = /plannerOn\(\) \? `(<section class="planner-promo">[\s\S]*?<\/section>)`/.exec(source)
  if (!match?.[1]) throw new Error('planner promotion not found in storefront.js')
  return match[1].replace('${root}', root)
}

/**
 * The view model through JSON, as Laravel passes it.
 * @param scenario The inputs.
 * @returns The model.
 */
function modelOf(scenario: BrowseScenario): BrowsePageModel {
  return JSON.parse(JSON.stringify(browsePageModel({ group: scenario.group, category: scenario.category, products: scenario.products, groups: scenario.groups, options: scenario.options, content: scenario.content, shop: scenario.shop, plannerOn: scenario.plannerOn }))) as BrowsePageModel
}

/**
 * The new page rendered by Vue.
 * @param scenario The inputs.
 * @returns The HTML.
 */
async function newPage(scenario: BrowseScenario): Promise<string> {
  const model = modelOf(scenario)
  const body = stripVueMarkers(await renderToString(createSSRApp(BrowsePage, { model })))
  const { head, bodyOpen } = browsePageHead(model)
  return shopDocument(head, bodyOpen, body)
}

const scenarios = browseScenarios({ normalizePage, site: DEFAULT_SITE })

describe('category page in Vue equals the old page', () => {
  it.each(Object.entries(scenarios))('%s', async (_name, scenario) => {
    expect(normalizeDocument(await newPage(scenario))).toBe(normalizeDocument(oldPage(scenario)))
  })
})

describe('category page behaviour', () => {
  const base = scenarios['category with products, page 1, analytics, packagings'] as BrowseScenario

  it('filters on the shown price per customer type, sorts and pages 24 per page', () => {
    const model = modelOf(base)
    expect(model.list?.cards).toHaveLength(24)
    expect(model.list?.resultText).toBe('Resultaat 1–24 van de 31 resultaten')
    const second = modelOf(scenarios['category page 2 of 2 (canonical, next links)'] as BrowseScenario)
    expect(second.list?.cards).toHaveLength(7)
    expect(second.list?.pages?.nextHref).toBe('')
    expect(second.head.seo?.url).toBe('https://shop.example/categorie/druppelslangen/?pagina=2')
    const sorted = modelOf(scenarios['sort price low-high with price range and in stock only'] as BrowseScenario)
    const prices = (sorted.list?.cards ?? []).map((card) => card.priceIncl)
    expect(prices).toEqual([...prices].sort((left, right) => left - right))
    expect(prices.every((price) => price >= 12.5 && price <= 25)).toBe(true)
    expect(sorted.list?.cards.every((card) => card.inStock)).toBe(true)
    const business = modelOf(scenarios['sort price high-low, business excl. btw, staff'] as BrowseScenario)
    const businessPrices = (business.list?.cards ?? []).map((card) => card.priceBusiness)
    expect(businessPrices).toEqual([...businessPrices].sort((left, right) => right - left))
  })

  it('keeps every filter in the links and the form, and clamps the page', () => {
    const model = modelOf(scenarios['sort price low-high with price range and in stock only'] as BrowseScenario)
    expect(model.list?.allHref).toBe('./?min=12.5&max=25&sorteer=prijs-laag')
    expect(model.list?.stockHref).toBe('./?voorraad=1&min=12.5&max=25&sorteer=prijs-laag')
    expect(model.priceForm?.hidden).toEqual([{ name: 'voorraad', value: '1' }, { name: 'sorteer', value: 'prijs-laag' }])
    expect(model.priceForm?.clearHref).toBe('./?voorraad=1&sorteer=prijs-laag')
    const preview = modelOf({ ...(scenarios['preview keeps the preview marker in all links'] as BrowseScenario), options: { preview: true, sort: 'prijs-laag' } })
    expect(preview.list?.pages?.links.every((link) => link.href.includes('voorbeeld=1'))).toBe(true)
    expect(preview.head.noindex).toBe(true)
    expect(modelOf(scenarios['category page beyond the last is clamped'] as BrowseScenario).list?.resultText).toBe('Resultaat 25–31 van de 31 resultaten')
  })

  it('reports no results and hides the list and filter without products', () => {
    expect(modelOf(scenarios['no results with filters (only stock, impossible range)'] as BrowseScenario).list).toMatchObject({ resultText: 'Geen resultaten', empty: true, cards: [] })
    const empty = modelOf(scenarios['category without products shows no list or price filter'] as BrowseScenario)
    expect(empty.list).toBeNull()
    expect(empty.priceForm).toBeNull()
  })

  it('sends the list analytics events only with analytics on, and noindex without indexing', () => {
    const model = modelOf(base)
    expect(JSON.parse(model.head.events)).toEqual(expect.arrayContaining([expect.objectContaining({ name: 'view_item_list' })]))
    expect(model.head.noindex).toBe(false)
    expect(model.head.seo?.jsonLd).toContain('BreadcrumbList')
    const plain = modelOf(scenarios['consumer excl. btw'] as BrowseScenario)
    expect(plain.head.events).toBe('')
    expect(plain.head.noindex).toBe(true)
  })

  it('shows the planner promotion only for an irrigation group and while the planner is on', async () => {
    const group = scenarios['main category with subcategory blocks, planner promo, no product list'] as BrowseScenario
    expect(await newPage(group)).toContain('planner-promo')
    expect(await newPage({ ...group, plannerOn: false })).not.toContain('planner-promo')
    expect(await newPage(scenarios['main category without planner (planner off), blocks without image'] as BrowseScenario)).not.toContain('planner-promo')
  })

  it('hides hidden categories and opens the side tree only along the current path', () => {
    const model = modelOf(base)
    expect(model.sideTree.map((item) => item.slug)).toEqual(['druppelslangen', 'sproeiers'])
    expect(model.sideTree[0]?.current).toBe(true)
    expect(model.sideTree[0]?.children.map((item) => item.slug)).toEqual(['koppelingen'])
    expect(model.blocks.map((block) => block.slug)).toEqual(['koppelingen'])
    const top = modelOf(scenarios['main category with subcategory blocks, planner promo, no product list'] as BrowseScenario)
    expect(top.sideTree.every((item) => item.children.length === 0)).toBe(true)
  })

  it('gives the packaging choices of a card with the price per unit line, staff-only disabled', async () => {
    const html = await newPage(base)
    expect(html).toContain('data-pack-select')
    expect(html).toContain('data-benefit')
    expect(html).toMatch(/<option value="PAL"[^>]*disabled/)
  })
})

describe('stock line on the card (TAK-0156)', () => {
  it('automatic shows the quantity, an own display keeps its text, in the old and the Vue card alike', async () => {
    const scenario = scenarios['category with products, page 1, analytics, packagings'] as BrowseScenario
    const html = normalizeDocument(await newPage(scenario))
    expect(html).toContain('20 op voorraad')
    expect(html).toContain('In nalevering, levertijd ca. 10 dagen')
    expect(html).not.toContain('Nog ')
    expect(html).toBe(normalizeDocument(oldPage(scenario)))
  })
})
