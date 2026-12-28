// Proves that the Vue search page draws exactly the same document as the old searchPage() in the Node storefront
// (ADR 0154, Melding: TAK-0158): both are rendered from the same inputs and compared as normalized DOM, and the
// view model carries every decision the old page makes (summary, truncation, filter links, events, noindex).
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { describe, expect, it } from 'vitest'
import { golden } from './golden'
import SearchPage from '../pages/SearchPage.vue'
import { searchPageHead } from '../pages/search-head'
import { shopDocument, stripVueMarkers } from '../render'
import type { SearchPageModel } from '../model'
import { normalizeDocument } from './dom-normalize'
import { searchScenarios, type SearchScenario } from './search-fixtures'

const normalizePage = golden<[string, Record<string, unknown>], { page: unknown }>('search-page', 'normalizePage')
const DEFAULT_SITE = golden<[], Record<string, unknown>>('search-page', 'DEFAULT_SITE')()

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

const oldPage = golden<[SearchScenario], string>('search-page', 'oldPage')
const modelOf = golden<[SearchScenario], SearchPageModel>('search-page', 'modelOf')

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

  it('links to the next pages (TAK-0533)', async () => {
    const model = modelOf(scenarios['more than 60 results shows the first 60'] as SearchScenario)
    const pages = { links: [{ number: 1, href: './?q=buis', current: true }, { number: 2, href: './?q=buis&pagina=2', current: false }], nextHref: './?q=buis&pagina=2' }
    const html = stripVueMarkers(await renderToString(createSSRApp(SearchPage, { model: { ...model, pages } })))
    expect(html).toContain('<a href="./?q=buis" aria-current="page">1</a>')
    expect(html).toContain('<a href="./?q=buis&amp;pagina=2">Volgende</a>')
  })
})
