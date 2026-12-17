// Proves that the Vue search page draws exactly the same document as the old searchPage() in the Node storefront
// (ADR 0154, Melding: TAK-0158): both are rendered from the same inputs and compared as normalized DOM, and the
// view model carries every decision the old page makes (summary, truncation, filter links, events, noindex).
import { createRequire } from 'node:module'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { describe, expect, it } from 'vitest'
import SearchPage from '../pages/SearchPage.vue'
import { searchPageHead } from '../pages/search-head'
import { shopDocument, stripVueMarkers } from '../render'
import type { SearchPageModel } from '../model'
import { normalizeDocument } from './dom-normalize'
import { searchScenarios, type SearchScenario } from './search-fixtures'

const require = createRequire(import.meta.url)
// The old storefront loads the mailer through contact.js; the frontend has no nodemailer and the page never mails.
const Module = require('node:module') as { _load: (request: string, ...rest: unknown[]) => unknown }
const originalLoad = Module._load
Module._load = (request: string, ...rest: unknown[]) => (request === 'nodemailer' ? {} : originalLoad(request, ...rest))
const WEBSHOP = '../../../../hub/backend/src/webshop/'
const Pages = require(`${WEBSHOP}storefront-pages.js`) as {
  renderWith: (content: unknown, render: () => string, shop: unknown) => string
  searchPage: (...args: unknown[]) => string
}
const { searchPageModel } = require(`${WEBSHOP}storefront-vue-model.js`) as { searchPageModel: (input: unknown) => SearchPageModel }
const { normalizePage, DEFAULT_SITE } = require(`${WEBSHOP}shop-content.js`) as {
  normalizePage: (slug: string, fields: Record<string, unknown>) => { page: unknown }
  DEFAULT_SITE: Record<string, unknown>
}

/**
 * The old page as sendPage() sends it: planner link filled in.
 * @param scenario The inputs.
 * @returns The HTML.
 */
function oldPage(scenario: SearchScenario): string {
  const html = Pages.renderWith(scenario.content, () => Pages.searchPage(scenario.query, scenario.products, scenario.groups, scenario.onlyInStock, scenario.preview, scenario.widened, scenario.packagingsForMany), scenario.shop)
  return html.replace(/<!--planner:([^>]*)-->/g, (_, root: string) => (scenario.plannerOn ? `<li class="nav-planner"><a href="${root}planner/">Planner</a></li>` : ''))
}

/**
 * The view model through JSON, as Laravel passes it.
 * @param scenario The inputs.
 * @returns The model.
 */
function modelOf(scenario: SearchScenario): SearchPageModel {
  return JSON.parse(JSON.stringify(searchPageModel({ ...scenario }))) as SearchPageModel
}

/**
 * The new page rendered by Vue.
 * @param scenario The inputs.
 * @returns The HTML.
 */
async function newPage(scenario: SearchScenario): Promise<string> {
  const model = modelOf(scenario)
  const body = stripVueMarkers(await renderToString(createSSRApp(SearchPage, { model })))
  const { head, bodyOpen } = searchPageHead(model)
  return shopDocument(head, bodyOpen, body)
}

const scenarios = searchScenarios({ normalizePage, site: DEFAULT_SITE })

describe('search page in Vue equals the old page', () => {
  it.each(Object.entries(scenarios))('%s', async (_name, scenario) => {
    expect(normalizeDocument(await newPage(scenario))).toBe(normalizeDocument(oldPage(scenario)))
  })
})

describe('search page behaviour', () => {
  it('asks for a term without a query and shows no filter or results block', () => {
    const model = modelOf(scenarios['no query'] as SearchScenario)
    expect(model).toMatchObject({ summary: null, stockFilter: null, noResults: null, cards: [] })
  })

  it('shows at most 60 cards and says how many it cut', () => {
    const model = modelOf(scenarios['more than 60 results shows the first 60'] as SearchScenario)
    expect(model.cards).toHaveLength(60)
    expect(model.summary?.truncated).toBe(60)
  })

  it('keeps the query and the preview marker in the filter links, encoded', () => {
    const model = modelOf(scenarios['query with special characters'] as SearchScenario)
    expect(model.stockFilter?.allHref).toBe(`./?q=${encodeURIComponent('pe & "buis" <x> ü')}`)
    const preview = modelOf(scenarios['preview keeps the preview marker'] as SearchScenario)
    expect(preview.stockFilter?.stockHref).toBe('./?q=druppel&voorraad=1&voorbeeld=1')
    expect(preview.head.noindex).toBe(true)
  })

  it('is never indexed, and sends list events with the search term only with analytics on', () => {
    const model = modelOf(scenarios['results with analytics, clarity and packagings'] as SearchScenario)
    expect(model.head.noindex).toBe(true)
    expect(model.head.seo).toBeFalsy()
    expect(JSON.parse(model.head.events)).toEqual(expect.arrayContaining([expect.objectContaining({ name: 'view_item_list' })]))
    expect(modelOf(scenarios['no results with phone and categories'] as SearchScenario).head.events).toBe('')
  })

  it('shows the widened note only with results', () => {
    expect(modelOf(scenarios['widened search note'] as SearchScenario).widened).toBe(true)
    expect(modelOf(scenarios['widened without results shows no note'] as SearchScenario).widened).toBe(false)
  })
})
