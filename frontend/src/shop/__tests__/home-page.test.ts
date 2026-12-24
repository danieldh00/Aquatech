// Proves that the Vue home page draws exactly the same document as homePage() in the Node storefront (ADR 0154,
// Melding: TAK-0163): the same inputs go through the old renderer and through the view model, and both documents are
// compared as normalized DOM; the view model carries every decision the old page makes.
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { describe, expect, it, vi } from 'vitest'
import { golden } from './golden'
import HomePage from '../pages/HomePage.vue'
import { homePageHead } from '../pages/home-head'
import { shopDocument, stripVueMarkers } from '../render'
import type { CmsBlock, HomePageModel } from '../model'
import { normalizeDocument } from './dom-normalize'
import { homeScenarios, type HomeScenario } from './home-fixtures'

type Fields<Type extends CmsBlock['type']> = Omit<Extract<CmsBlock, { type: Type }>, 'type' | 'look' | 'editKey'>

/** The view model as it was recorded: a page with fixed sections. */
type OldHomeModel = Omit<HomePageModel, 'page'> & {
  page: {
    empty: boolean
    hero: Fields<'hero'>
    tiles?: Fields<'assortment'>['tiles']
    popular?: { mode: 'tabs' | 'single' | 'none'; best: Fields<'popular'>['best']; featured: Fields<'popular'>['featured'] }
    banners?: Fields<'banners'>['items'] | null
    columns?: Fields<'product-columns'>['items'] | null
    benefits?: Fields<'benefits'>['items'] | null
    brands?: Fields<'brands'> | null
    quote?: Fields<'quote'> | null
    business?: Fields<'business'> | null
  }
}

const DEFAULT_SITE = golden<[], Record<string, unknown>>('home-page', 'DEFAULT_SITE')()

/**
 * The new page rendered by Vue.
 * @param scenario The inputs.
 * @returns The HTML.
 */
async function newPage(scenario: HomeScenario): Promise<string> {
  const model = modelOf(scenario)
  const body = stripVueMarkers(await renderToString(createSSRApp(HomePage, { model })))
  const { head, bodyOpen } = homePageHead(model)
  return shopDocument(head, bodyOpen, body)
}

const scenarios = homeScenarios({ site: DEFAULT_SITE })

const oldPage = golden<[HomeScenario], string>('home-page', 'oldPage')
const oldModelOf = golden<[HomeScenario], OldHomeModel>('home-page', 'modelOf')

/**
 * The recorded view model with its fixed sections turned into the blocks of today, in the fixed order of then.
 * @param scenario The inputs.
 * @returns The view model as the shop gets it now.
 */
function modelOf(scenario: HomeScenario): HomePageModel {
  const { page, ...rest } = oldModelOf(scenario)
  const blocks: CmsBlock[] = [{ type: 'hero', ...page.hero, ...(page.hero.title ? { main: true } : {}) }]
  if (!page.empty) {
    blocks.push({ type: 'assortment', title: 'Assortiment', text: 'Alles voor jouw project', tiles: page.tiles ?? [] })
    if (scenario.plannerOn) blocks.push({ type: 'planner' })
    if (page.popular && page.popular.mode !== 'none') blocks.push({ type: 'popular', ...page.popular, mode: page.popular.mode })
    if (page.banners?.length) blocks.push({ type: 'banners', items: page.banners })
    if (page.columns?.length) blocks.push({ type: 'product-columns', items: page.columns })
    if (page.benefits?.length) blocks.push({ type: 'benefits', items: page.benefits })
    if (page.brands) blocks.push({ type: 'brands', ...page.brands })
    if (page.quote) blocks.push({ type: 'quote', ...page.quote })
    if (page.business) blocks.push({ type: 'business', ...page.business })
  }
  return { ...rest, page: { kind: 'home', empty: page.empty, blocks } }
}

/**
 * The business block of a page.
 * @param model The page.
 * @returns The block, or undefined.
 */
function businessOf(model: HomePageModel): Extract<CmsBlock, { type: 'business' }> | undefined {
  return model.page.blocks.find((block) => block.type === 'business')
}

describe('Home page in Vue equals the old page', () => {
  it.each(Object.entries(scenarios))('%s', async (_name, scenario) => {
    expect(normalizeDocument(await newPage(scenario))).toBe(normalizeDocument(oldPage(scenario)))
  })
})

describe('Home page behaviour', () => {
  it('shows the empty-shop message and no assortment without products', () => {
    const model = modelOf(scenarios['empty catalog'] as HomeScenario)
    expect(model.page.empty).toBe(true)
    expect(model.scripts).toEqual({ subItems: false, productCards: false })
  })

  it('loads the card script only when popular products are shown and the sub-item script for an artikelgroep', () => {
    expect(modelOf(scenarios['default site, consumer, tabs'] as HomeScenario).scripts).toEqual({ subItems: true, productCards: true })
    expect(modelOf(scenarios['no popular products'] as HomeScenario).scripts.productCards).toBe(false)
    expect(modelOf(scenarios['only bestsellers (no popular): no product block'] as HomeScenario).page.blocks.some((block) => block.type === 'popular')).toBe(false)
  })

  it('has a canonical start page and the company data only with a web address', () => {
    const open = modelOf(scenarios['default site with indexing, analytics and captcha'] as HomeScenario)
    expect(open.canonical).toBe(true)
    expect(open.head.seo?.url).toBe('https://shop.example/')
    expect(open.head.seo?.jsonLd).toContain('"@type":"Store"')
    expect(modelOf(scenarios['default site, consumer, tabs'] as HomeScenario).head.seo).toBeNull()
  })

  it('shows the business form only when the mail is ready and keeps the outcome of a request', () => {
    expect(businessOf(modelOf(scenarios['business form offered'] as HomeScenario))?.form).toEqual({ sent: '' })
    expect(businessOf(modelOf(scenarios['business form sent'] as HomeScenario))?.form).toEqual({ sent: 'ja' })
    expect(businessOf(modelOf(scenarios['business form on but mail not ready'] as HomeScenario))?.form).toBeNull()
  })

  it('draws no planner promotion while the planner is off', async () => {
    expect(await newPage(scenarios['default site, consumer, tabs'] as HomeScenario)).toContain('planner-promo')
    expect(await newPage(scenarios['planner off'] as HomeScenario)).not.toContain('planner-promo')
  })
})

describe('Price switch without reload on a whole page (Melding: TAK-0173)', () => {
  it('morphs the incl. btw home page into exactly the excl. btw home page', async () => {
    const base = scenarios['default site, consumer, tabs'] as HomeScenario
    const incl = await newPage(base)
    const excl = await newPage({ ...base, shop: { ...(base.shop as object), exclVat: true } })
    expect(incl).not.toBe(excl)
    document.body.replaceWith(document.adoptNode(new DOMParser().parseFromString(incl, 'text/html').body))
    const here = window.location.href.split('#')[0] ?? ''
    const answers = [{ ok: true, url: here, text: '' }, { ok: true, url: here, text: excl }]
    vi.stubGlobal('fetch', vi.fn(() => {
      const answer = answers.shift() ?? { ok: false, url: '', text: '' }
      return Promise.resolve({ ok: answer.ok, url: answer.url, text: () => Promise.resolve(answer.text) })
    }))
    window.eval(readFileSync(resolve(__dirname, '../../../shop-assets/btw-wissel.js'), 'utf8'))
    const menu = document.querySelector('nav')
    ;(document.querySelectorAll('.vat-switch a')[1] as HTMLElement).dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 }))
    for (let round = 0; round < 10; round += 1) await new Promise((done) => setTimeout(done, 0))
    vi.unstubAllGlobals()
    expect(document.querySelector('nav')).toBe(menu)
    const expected = new DOMParser().parseFromString(excl, 'text/html').body.outerHTML
    expect(normalizeDocument(document.body.outerHTML)).toBe(normalizeDocument(expected))
  })
})
