// Proves that the Vue CMS pages draw exactly the same document as the old renderers in the Node storefront (ADR 0154,
// Melding: TAK-0161): fixed pages, Over ons, the knowledge base, advice and landing pages are rendered from the same
// inputs and compared as normalized DOM; the view model carries every decision the old page makes.
import { createRequire } from 'node:module'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { describe, expect, it } from 'vitest'
import CmsPage from '../pages/CmsPage.vue'
import { cmsPageHead } from '../pages/cms-head'
import { shopDocument, stripVueMarkers } from '../render'
import type { CmsPageModel } from '../model'
import { normalizeDocument } from './dom-normalize'
import { CATALOG, GROUPS, TODAY, cmsScenarios, type CmsScenario } from './cms-fixtures'

const require = createRequire(import.meta.url)
// The old storefront loads the mailer through contact.js; the frontend has no nodemailer and the page never mails.
const Module = require('node:module') as { _load: (request: string, ...rest: unknown[]) => unknown }
const originalLoad = Module._load
Module._load = (request: string, ...rest: unknown[]) => (request === 'nodemailer' ? {} : originalLoad(request, ...rest))
const WEBSHOP = '../../../../hub/backend/src/webshop/'
const Pages = require(`${WEBSHOP}storefront-pages.js`) as {
  renderWith: (content: unknown, render: () => string, shop: unknown) => string
  contentPage: (...args: unknown[]) => string
  aboutPage: (groups: unknown) => string
}
const KnowledgePages = require(`${WEBSHOP}storefront-knowledge.js`) as Record<'knowledgeIndexPage' | 'articlePage' | 'adviceIndexPage' | 'landingPage', (input: unknown) => string>
const Models = require(`${WEBSHOP}storefront-vue-cms-model.js`) as Record<'contentPageModel' | 'aboutPageModel' | 'knowledgeIndexModel' | 'articleModel' | 'adviceIndexModel' | 'landingModel', (input: unknown) => CmsPageModel>
const { normalizePage, DEFAULT_SITE } = require(`${WEBSHOP}shop-content.js`) as {
  normalizePage: (slug: string, fields: Record<string, unknown>) => { page: Record<string, unknown> }
  DEFAULT_SITE: Record<string, unknown>
}

/**
 * The old page as sendPage() sends it: planner link filled in.
 * @param scenario The inputs.
 * @returns The HTML.
 */
function oldPage(scenario: CmsScenario): string {
  const { page, content } = scenario
  const common = { groups: GROUPS, catalog: CATALOG, today: TODAY, pages: content.pages }
  const render = (): string => {
    switch (scenario.kind) {
      case 'content': return Pages.contentPage(page, GROUPS, page?.slug === 'over-ons' ? '../' : '../../', CATALOG)
      case 'about': return Pages.aboutPage(GROUPS)
      case 'knowledge': return KnowledgePages.knowledgeIndexPage({ ...common, rubriek: scenario.rubriek ?? '', query: scenario.query ?? '' })
      case 'article': return KnowledgePages.articlePage({ ...common, page })
      case 'advice': return KnowledgePages.adviceIndexPage(common)
      default: return KnowledgePages.landingPage({ ...common, page })
    }
  }
  const html = Pages.renderWith(content, render, scenario.shop)
  return html.replace(/<!--planner:([^>]*)-->/g, (_, root: string) => (scenario.plannerOn ? `<li class="nav-planner"><a href="${root}planner/">Planner</a></li>` : ''))
}

/**
 * The view model through JSON, as Laravel passes it.
 * @param scenario The inputs.
 * @returns The model.
 */
function modelOf(scenario: CmsScenario): CmsPageModel {
  const { page, content } = scenario
  const common = { groups: GROUPS, catalog: CATALOG, today: TODAY, pages: content.pages, content, shop: scenario.shop, plannerOn: scenario.plannerOn }
  let model: CmsPageModel
  switch (scenario.kind) {
    case 'content': model = Models.contentPageModel({ ...common, page }); break
    case 'about': model = Models.aboutPageModel(common); break
    case 'knowledge': model = Models.knowledgeIndexModel({ ...common, rubriek: scenario.rubriek ?? '', query: scenario.query ?? '' }); break
    case 'article': model = Models.articleModel({ ...common, page }); break
    case 'advice': model = Models.adviceIndexModel(common); break
    default: model = Models.landingModel({ ...common, page })
  }
  return JSON.parse(JSON.stringify(model)) as CmsPageModel
}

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
