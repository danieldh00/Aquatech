// Filters on specifications in the new shop (Melding: TAK-0162): the shared Node filter (storefront-spec-filters.js),
// its place in the category and search view models, and the Vue markup. The old pages never get filters, so the
// DOM-parity tests (browse-page, search-page) keep comparing pages without them; here the new markup is checked on its own.
import { createRequire } from 'node:module'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { describe, expect, it } from 'vitest'
import BrowsePage from '../pages/BrowsePage.vue'
import SearchPage from '../pages/SearchPage.vue'
import { stripVueMarkers } from '../render'
import type { BrowsePageModel, SearchPageModel } from '../model'
import { browseScenarios, type BrowseScenario } from './browse-fixtures'

const require = createRequire(import.meta.url)
const Module = require('node:module') as { _load: (request: string, ...rest: unknown[]) => unknown }
const originalLoad = Module._load
Module._load = (request: string, ...rest: unknown[]) => (request === 'nodemailer' ? {} : originalLoad(request, ...rest))
const WEBSHOP = '../../../../hub/backend/src/webshop/'
type Applied = { products: Record<string, unknown>[]; params: [string, string][]; model: Record<string, unknown> | null }
const { applySpecFilters } = require(`${WEBSHOP}storefront-spec-filters.js`) as { applySpecFilters: (input: unknown) => Applied }
const { browsePageModel, searchPageModel } = require(`${WEBSHOP}storefront-vue-model.js`) as {
  browsePageModel: (input: unknown) => BrowsePageModel
  searchPageModel: (input: unknown) => SearchPageModel
}
const { normalizePage, DEFAULT_SITE } = require(`${WEBSHOP}shop-content.js`) as {
  normalizePage: (slug: string, fields: Record<string, unknown>) => { page: unknown }
  DEFAULT_SITE: Record<string, unknown>
}

const CATEGORY = '0193a1c2-7d4e-7f00-8a00-0000000c0001'
const SPECS = {
  attributes: [
    { key: 'diameter', name: 'Diameter', type: 'getal', unit: 'mm', choices: [] },
    { key: 'kleur', name: 'Kleur', type: 'keuzelijst', unit: '', choices: ['Zwart', 'Bruin'] },
    { key: 'lengte', name: 'Lengte', type: 'getal', unit: 'm', choices: [] },
  ],
  filters: { [CATEGORY]: [{ key: 'kleur', position: 1, mode: 'list', step: null }, { key: 'diameter', position: 2, mode: 'range', step: null }, { key: 'lengte', position: 3, mode: 'steps', step: 25 }] },
}

/** Feed articles: the hoses alternate black/brown, 16 mm, lengths 10..; the PE subartikelen 20 and 25 mm. */
function articleOf(code: string): Record<string, unknown> | null {
  if (code === 'PE.20') return { spec_category_id: CATEGORY, spec_values: { diameter: ['20'], kleur: ['Zwart'], lengte: ['50'] } }
  if (code === 'PE.25') return { spec_category_id: CATEGORY, spec_values: { diameter: ['25'], kleur: ['Zwart'], lengte: ['50'] } }
  const index = Number(code.split('.')[1])
  if (!code.startsWith('DS.') || !Number.isFinite(index)) return null
  return { spec_category_id: CATEGORY, spec_values: { diameter: ['16'], kleur: [index % 2 ? 'Bruin' : 'Zwart'], lengte: [String(10 + index)] } }
}

const scenarios = browseScenarios({ normalizePage, site: DEFAULT_SITE })
const base = scenarios['category with products, page 1, analytics, packagings'] as BrowseScenario

/** The filter function storefront.js passes, for one query. */
function filterFor(query: Record<string, unknown>) {
  return (products: Record<string, unknown>[]): Applied => applySpecFilters({ products, specs: SPECS, articleOf, query })
}

/** The category view model with specification filters. */
function browseModel(query: Record<string, unknown>): BrowsePageModel {
  const input = { group: base.group, category: base.category, products: base.products, groups: base.groups, options: { ...base.options, specFilter: filterFor(query) }, content: base.content, shop: base.shop, plannerOn: base.plannerOn }
  return JSON.parse(JSON.stringify(browsePageModel(input))) as BrowsePageModel
}

describe('specification filter', () => {
  it('builds the blocks in filter order with counts, and leaves filters off without specifications', () => {
    const products = base.products
    expect(applySpecFilters({ products, specs: { attributes: [], filters: {} }, articleOf, query: {} }).model).toBeNull()
    const model = filterFor({})(products).model as { groups: { key: string; kind: string; options?: { label: string; count: number }[]; min?: string; max?: string }[] }
    expect(model.groups.map((group) => group.key)).toEqual(['kleur', 'diameter', 'lengte'])
    expect(model.groups[0]?.options).toEqual([expect.objectContaining({ label: 'Zwart', count: 16 }), expect.objectContaining({ label: 'Bruin', count: 15 })])
    expect(model.groups[1]).toMatchObject({ kind: 'range', min: '16', max: '25' })
    expect(model.groups[2]?.options?.map((option) => option.label)).toEqual(['0–25 m', '25–50 m', '50–75 m'])
  })

  it('filters per variant: the artikelgroep keeps only the fitting subartikelen', () => {
    const applied = filterFor({ 'f-diameter-van': '21' })(base.products)
    expect(applied.products).toHaveLength(1)
    const group = applied.products[0] as { subItems: { code: string }[]; subItemsTotal: number }
    expect(group.subItems.map((subItem) => subItem.code)).toEqual(['PE.25'])
    expect(group.subItemsTotal).toBe(2)
    expect(applied.params).toEqual([['f-diameter-van', '21']])
  })

  it('counts every option against the other choices and hides options without results', () => {
    const applied = filterFor({ 'f-kleur': 'Bruin' })(base.products)
    expect(applied.products).toHaveLength(15)
    const model = applied.model as { groups: { key: string; options?: { value: string; count: number; checked: boolean }[] }[] }
    expect(model.groups[0]?.options).toEqual([expect.objectContaining({ value: 'Zwart', count: 16, checked: false }), expect.objectContaining({ value: 'Bruin', count: 15, checked: true })])
    // Only brown hoses (lengths 11..39) remain for the length classes.
    expect(model.groups[2]?.options?.map((option) => option.count)).toEqual([7, 8])
  })
})

describe('category page with specification filters', () => {
  it('keeps the filters in every link and form, and gives chips and Wis filters', () => {
    const model = browseModel({ 'f-kleur': 'Bruin', 'f-diameter-tot': '20' })
    expect(model.list?.resultText).toBe('Resultaat 1–15 van de 15 resultaten')
    expect(model.list?.stockHref).toBe('./?voorraad=1&f-kleur=Bruin&f-diameter-tot=20')
    expect(model.priceForm?.hidden).toEqual([{ name: 'f-kleur', value: 'Bruin' }, { name: 'f-diameter-tot', value: '20' }])
    expect(model.specFilters?.chips).toEqual([{ label: 'Bruin', href: './?f-diameter-tot=20' }, { label: 'Diameter tot 20 mm', href: './?f-kleur=Bruin' }])
    expect(model.specFilters?.clearHref).toBe('./')
  })

  it('draws the blocks in the side bar with the price-filter style and "N van M passen" on a card', async () => {
    const model = browseModel({ 'f-diameter-van': '21' })
    const html = stripVueMarkers(await renderToString(createSSRApp(BrowsePage, { model })))
    expect(html).toContain('<h2>Diameter (mm)</h2><form class="price-filter spec-filter" action="./" method="get">')
    expect(html).toContain('name="f-diameter-van" inputmode="decimal" value="21"')
    expect(html).toContain('<span class="sub-item-count">1 van 2 passen</span>')
    expect(html).toContain('Diameter vanaf 21 mm ✕')
    expect(html).toContain('<span id="filters"></span>')
  })

  it('adds nothing to the page without specification filters', async () => {
    const plain = JSON.parse(JSON.stringify(browsePageModel({ ...base, options: base.options }))) as BrowsePageModel
    expect(plain.specFilters).toBeNull()
    const html = stripVueMarkers(await renderToString(createSSRApp(BrowsePage, { model: plain })))
    expect(html).not.toContain('spec-filter')
    expect(html).not.toContain('id="filters"')
  })
})

describe('search page with specification filters', () => {
  it('filters the matches and keeps the search term in the forms and links', async () => {
    const input = { query: 'slang', products: base.products, groups: base.groups, onlyInStock: false, preview: false, widened: false, specFilter: filterFor({ 'f-kleur': 'Zwart' }), content: base.content, shop: base.shop, plannerOn: base.plannerOn }
    const model = JSON.parse(JSON.stringify(searchPageModel(input))) as SearchPageModel
    expect(model.cards).toHaveLength(16)
    expect(model.stockFilter?.stockHref).toBe('./?q=slang&voorraad=1&f-kleur=Zwart')
    expect(model.specFilters?.hidden).toEqual([{ name: 'q', value: 'slang' }])
    expect(model.specFilters?.chips[0]).toEqual({ label: 'Zwart', href: './?q=slang' })
    const html = stripVueMarkers(await renderToString(createSSRApp(SearchPage, { model })))
    expect(html).toContain('<div class="browse search-browse"><aside class="browse-side">')
    expect(html).toContain('<input type="hidden" name="q" value="slang">')
  })
})
