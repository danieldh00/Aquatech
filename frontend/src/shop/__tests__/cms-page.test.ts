// Proves that the Vue CMS pages draw exactly the same document as the old renderers in the Node storefront (ADR 0154,
// Melding: TAK-0161): fixed pages, Over ons, the knowledge base, advice and landing pages are rendered from the same
// inputs and compared as normalized DOM; the view model carries every decision the old page makes.
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { describe, expect, it } from 'vitest'
import { golden } from './golden'
import CmsPage from '../pages/CmsPage.vue'
import { cmsPageHead } from '../pages/cms-head'
import { shopDocument, stripVueMarkers } from '../render'
import type { CmsPageModel } from '../model'
import { normalizeDocument } from './dom-normalize'
import { cmsScenarios, type CmsScenario } from './cms-fixtures'

const normalizePage = golden<[string, Record<string, unknown>], { page: Record<string, unknown> }>('cms-page', 'normalizePage')
const DEFAULT_SITE = golden<[], Record<string, unknown>>('cms-page', 'DEFAULT_SITE')()

/**
 * The new page rendered by Vue.
 * @param scenario The inputs.
 * @returns The HTML.
 */
async function newPage(scenario: CmsScenario): Promise<string> {
  const model = modelOf(scenario)
  const body = stripVueMarkers(await renderToString(createSSRApp(CmsPage, { model })))
  const { head, bodyOpen } = cmsPageHead(model)
  return shopDocument(head, bodyOpen, body)
}

const scenarios = cmsScenarios({ normalizePage, site: DEFAULT_SITE })

const oldPage = golden<[CmsScenario], string>('cms-page', 'oldPage')
const modelOf = golden<[CmsScenario], CmsPageModel>('cms-page', 'modelOf')

describe('CMS pages in Vue equal the old pages', () => {
  it.each(Object.entries(scenarios))('%s', async (_name, scenario) => {
    expect(normalizeDocument(await newPage(scenario))).toBe(normalizeDocument(oldPage(scenario)))
  })
})

describe('CMS page behaviour', () => {
  it('leaves out a product block without products and keeps the rest', () => {
    const model = modelOf(scenarios['fixed page with every block kind'] as CmsScenario)
    if (model.page.kind !== 'content') throw new Error('wrong kind')
    const kinds = model.page.blocks.map((block) => block.type)
    expect(kinds.filter((kind) => kind === 'products')).toHaveLength(2)
    expect(model.scripts.productCards).toBe(true)
  })

  it('shows the knowledge search without canonical (noindex) and a clean overview with canonical', () => {
    expect(modelOf(scenarios['knowledge search (noindex, no canonical)'] as CmsScenario).head.noindex).toBe(true)
    expect(modelOf(scenarios['knowledge search (noindex, no canonical)'] as CmsScenario).canonical).toBe(false)
    const clean = modelOf(scenarios['knowledge overview with indexing'] as CmsScenario)
    expect(clean.canonical).toBe(true)
    expect(clean.head.seo?.url).toBe('https://shop.example/kennisbank/')
  })

  it('does not list an article with a publication date in the future', () => {
    const model = modelOf(scenarios['knowledge overview'] as CmsScenario)
    if (model.page.kind !== 'knowledge-index') throw new Error('wrong kind')
    expect(model.page.cards.map((card) => card.title)).not.toContain('Nog niet')
  })

  it('puts a table of contents in the article only with more than one heading', () => {
    const withToc = modelOf(scenarios['article with toc, products and cover'] as CmsScenario)
    if (withToc.page.kind !== 'article') throw new Error('wrong kind')
    expect(withToc.page.headings).toHaveLength(2)
    expect(withToc.head.seo?.jsonLd).toContain('"@type":"Article"')
  })

  it('adds FAQPage data to a fixed page with questions', () => {
    const model = modelOf(scenarios['fixed page with analytics and indexing (canonical, JSON-LD)'] as CmsScenario)
    expect(model.head.seo?.jsonLd).toContain('FAQPage')
  })
})
