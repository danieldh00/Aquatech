import { readFileSync } from 'node:fs'
import { readFile } from 'node:fs/promises'
import { dirname, extname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import type { Page } from '@playwright/test'

import type { AccountPageContent, CmsPageContent, OrderPageContent } from '../../src/shop/model'

/**
 * The webshop pages for a browser test: the view models the unit tests recorded (src/shop/__tests__/golden), drawn by the
 * real SSR server (playwright.config.ts starts it) with the real styles and scripts of the shop. No backend is needed.
 */
type Json = Record<string, unknown>
export interface ShopPage { name: string; component: string; model: Json }

const FRONTEND = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const ORIGIN = 'http://shop.test'
/** As deep as the deepest page, so the relative addresses (../../../assets/) end at the root. */
const ADDRESS = `${ORIGIN}/a/b/c/`

/** The port of the SSR server in the tests (playwright.config.ts). */
export const SHOP_SSR_PORT = 13715

const recorded = (file: string): Json => JSON.parse(readFileSync(resolve(FRONTEND, `src/shop/__tests__/golden/${file}.json`), 'utf8')) as Json

/** The recorded models of one test file. */
function models(file: string): Json[] {
  return Object.entries(recorded(file)).filter(([key]) => /^(?:\w*[mM]odel(?:Of)?|layout):/.test(key)).map(([, model]) => model as Json)
}

/** An unbroken word of 150 characters, much wider than a phone: nothing may depend on the length of what people fill in. */
export const LONG_WORD = 'amerira_s4_dab_tehnical_sheet_en_60191655'.padEnd(150, '_60191655')

/** The fields of a view model that hold text of a person: names, titles, descriptions, notes, addresses. Not the amounts, dates and keys. */
const CONTENT = new Set([
  'about', 'address', 'alt', 'billing', 'caption', 'code', 'company', 'companyName', 'contactName', 'deliveryAddress', 'description', 'details', 'displayName',
  'email', 'fromName', 'hint', 'intro', 'label', 'meta', 'name', 'note', 'number', 'paragraphs', 'parentName', 'quantity', 'query', 'question', 'reference', 'remark', 'rubriekTitle',
  'shipments', 'shownName', 'text', 'title', 'variantCode', 'viesName', 'categoryName', 'message', 'error', 'reason', 'missing', 'short', 'leftOut', 'notOrderable',
])
/** Fields with a name from the list above that hold a key of the page here, not a text. */
const KEYS = new Set(['hidden', 'scripts', 'head', 'captcha', 'shop', 'can', 'link', 'sub'])

/** A copy of the model in which every text of a person also holds the long word. */
function withLongWords(value: unknown, key = ''): unknown {
  if (typeof value === 'string') {
    if (key === 'html') return `${value}<h2>${LONG_WORD}</h2><p>https://example.nl/${LONG_WORD}</p><ul><li><a href="x">${LONG_WORD}</a></li></ul><blockquote>${LONG_WORD}</blockquote>`
    return value !== '' && CONTENT.has(key) ? `${value} ${LONG_WORD}` : value
  }
  if (Array.isArray(value)) return value.map((entry) => withLongWords(entry, key))
  if (typeof value !== 'object' || value === null) return value
  return Object.fromEntries(Object.entries(value).map(([name, entry]) => [name, KEYS.has(name) ? entry : withLongWords(entry, name)]))
}

/** The home page as it was recorded has fixed sections; the shop now gets them as blocks. */
function homeModel(model: Json): Json {
  const { empty, hero, tiles, popular, banners, columns, benefits, brands, quote, business } = model.page as Record<string, Json | Json[] | null | undefined>
  const list = (type: string, items: unknown): Json[] => (Array.isArray(items) && items.length > 0 ? [{ type, items }] : [])
  const one = (type: string, fields: unknown): Json[] => (fields ? [{ ...(fields as Json), type }] : [])
  const blocks = empty
    ? one('hero', hero)
    : [
        ...one('hero', hero), { type: 'assortment', title: 'Assortiment', text: 'Alles voor jouw project', tiles: tiles ?? [] }, { type: 'planner' },
        ...((popular as Json | undefined)?.mode === 'none' ? [] : one('popular', popular)), ...list('banners', banners), ...list('product-columns', columns),
        ...list('benefits', benefits), ...one('brands', brands), ...one('quote', quote), ...one('business', business),
      ]
  return { ...model, page: { kind: 'home', empty, blocks } }
}

/** The product page with everything below the product: specifications, downloads and a pump curve. */
function productModel(model: Json): Json {
  const specifications = ['Diameter', 'Materiaal', 'Maximale opvoerhoogte', 'Aansluiting perszijde'].map((name) => ({ name, value: '16 mm', help: 'Uitleg bij deze specificatie.' }))
  const points = [[0, 60], [1, 50], [2, 30]]
  return { ...model, details: {
    ...(model.details as Json), specifications,
    documents: [{ id: 'd1', name: 'Productblad.pdf', size: 971_000 }],
    pumpCurves: [{ label: 'WC-8', current: true, points }, { label: 'WC-12', current: false, points }],
  } }
}

/** A text page with every kind of block and a wide picture in its text. */
function contentModel(model: Json): Json {
  const image = { src: 'media/foto.webp', width: 2000, height: 900 }
  return { ...model, page: { kind: 'content', title: 'Alle blokken', facts: [], blocks: [
    { type: 'text', html: '<h2>Kop</h2><p>Tekst</p><p><img src="/media/foto.webp" alt=""></p>' },
    { type: 'image', src: 'media/foto.webp', alt: 'Foto', link: '', caption: 'Onderschrift' },
    { type: 'split', title: 'Tekst met foto', text: 'Uitleg', button: 'Lees verder', link: 'contact/', image, side: 'links' },
    { type: 'columns', items: [{ title: 'Kolom', text: 'Uitleg' }, { title: 'Kolom', text: 'Uitleg' }, { title: 'Kolom', text: 'Uitleg' }] },
    { type: 'faq', title: 'Vragen', items: [{ topic: 'Bezorgen', question: 'Hoe lang duurt het?', paragraphs: [['Twee dagen.']] }, { topic: 'Betalen', question: 'Hoe betaal ik?', paragraphs: [['Met iDEAL.']] }] },
    { type: 'cta', title: 'Vragen?', text: 'Bel ons', link: 'contact/', button: 'Contact' },
    { type: 'benefits', items: [{ image: 'media/foto.webp', title: 'Advies', text: 'Van vakmensen' }] },
    { type: 'quote', head: 'Duurzaamheid door', last: 'kwaliteit!' },
  ] } }
}

/** The pages with one template and several kinds of content. The type check asks for a new kind here, and the test then for a page that draws it. */
type PageKind = (AccountPageContent | CmsPageContent | OrderPageContent)['kind']
export const PAGE_KINDS = Object.keys({
  'content': true, 'about-own': true, 'about': true, 'knowledge-index': true, 'advice-index': true, 'article': true, 'landing': true, 'place': true, 'place-index': true,
  'login': true, 'register': true, 'forgot': true, 'planner': true, 'reset': true, 'verify': true, 'account': true, 'profile': true, 'email-change': true,
  'season-unsubscribe': true, 'orders': true, 'project-lists': true, 'project-list': true, 'quote-form': true, 'not-found': true, 'no-order-access': true,
  'check-mail': true, 'quotes': true, 'quote': true, 'checkout': true, 'checkout-login': true, 'order': true, 'guest-no-access': true, 'guest-link-invalid': true,
} satisfies Record<PageKind, true>)

/** The kinds without a recorded model. */
const ACCOUNT_KINDS: AccountPageContent[] = [
  { kind: 'profile', notice: 'Je gegevens zijn opgeslagen.', form: 'wachtwoord', error: 'Je wachtwoord klopt niet.', name: 'Jan Tuin', phone: '06 1234', email: 'jan@example.nl', newEmail: 'nieuw@example.nl', emailVerified: false },
  ...(['confirm', 'invalid', 'done', 'taken', 'limit'] as const).map((state) => ({ kind: 'email-change' as const, state, email: 'jan@example.nl', link: [] })),
  ...(['confirm', 'invalid', 'done', 'limit'] as const).map((state) => ({ kind: 'season-unsubscribe' as const, state, link: [] })),
  { kind: 'check-mail', email: 'jan@example.nl', home: '../' },
  { kind: 'not-found', home: '../' },
  { kind: 'no-order-access', home: '../' },
]
const PLACE_KINDS: CmsPageContent[] = [
  { kind: 'place-index', title: 'Beregening per plaats', places: [{ path: 'beregening/plaats/', title: 'Plaats' }, { path: 'beregening/dorp/', title: 'Dorp' }] },
  { kind: 'place', title: 'Beregening in Plaats', intro: 'Uitleg', place: 'Plaats', before: [], blocks: [{ type: 'text', html: '<p>Tekst</p>' }], after: [], products: [], reads: [{ path: 'kennisbank/gids/', title: 'Gids' }] },
]

/** The pages by type, each in every state the unit tests know. */
export function shopPages(): ShopPage[] {
  const list = (name: string, component: string, all: Json[]): ShopPage[] => all.map((model) => ({ name, component: `Shop/${component}`, model }))
  const kind = (model: Json): string => (model.page as { kind?: string } | undefined)?.kind ?? ''
  const account = [...models('account-page'), ...models('planner-page')]
  const cms = models('cms-page')
  const withPages = (all: Json[], contents: object[]): Json[] => contents.map((page) => ({ ...(all[0] as Json), page }))
  const filtered = models('spec-filters')
  return [
    ...list('home', 'HomePage', models('home-page').map(homeModel)),
    ...list('group and category', 'BrowsePage', [...models('browse-page'), ...filtered.filter((model) => 'list' in model)]),
    ...list('search', 'SearchPage', [...models('search-page'), ...filtered.filter((model) => 'cards' in model)]),
    ...list('product', 'ProductPage', [...models('product-page'), ...models('product-page').map(productModel)]),
    ...list('cart', 'CartPage', models('cart-page')),
    ...list('checkout', 'OrderPage', models('order-page').filter((model) => kind(model).startsWith('checkout'))),
    ...list('order', 'OrderPage', models('order-page').filter((model) => !kind(model).startsWith('checkout'))),
    ...list('account', 'AccountPage', [...account, ...withPages(models('profile-page'), ACCOUNT_KINDS)]),
    ...list('information', 'CmsPage', [...cms, ...cms.slice(0, 1).map(contentModel), ...withPages(cms, PLACE_KINDS)]),
    ...list('contact', 'ContactPage', models('contact-page')),
    ...list('wholesale', 'WholesalePage', models('wholesale-page')),
  ]
}

const TYPES: Record<string, string> = { '.css': 'text/css', '.js': 'text/javascript', '.woff2': 'font/woff2', '.webp': 'image/webp', '.png': 'image/png', '.jpg': 'image/jpeg', '.svg': 'image/svg+xml' }

/** Serves the address of the shop from the files of the repository; every other picture is one that is wider than a phone. */
export async function serveShop(page: Page): Promise<(html: string) => Promise<void>> {
  let document = ''
  await page.route('**/*', async (route) => {
    const url = new URL(route.request().url())
    if (url.href === ADDRESS) return route.fulfill({ contentType: 'text/html; charset=utf-8', body: document })
    const asset = /\/assets\/([\w./-]+)$/.exec(url.pathname)?.[1]
    if (url.origin === ORIGIN && asset && !asset.includes('..')) {
      const body = await readFile(resolve(FRONTEND, 'shop-assets', asset)).catch(() => null)
      if (body) return route.fulfill({ contentType: TYPES[extname(asset)] ?? 'application/octet-stream', body })
    }
    if (route.request().resourceType() === 'image') return route.fulfill({ contentType: 'image/svg+xml', body: '<svg xmlns="http://www.w3.org/2000/svg" width="2000" height="900"/>' })
    return route.abort()
  })
  return async (html) => {
    document = html
    await page.goto(ADDRESS)
  }
}

/**
 * The HTML of a shop page, drawn by the SSR server.
 * @param shopPage The page.
 * @param long Whether every text of a person holds the long word.
 */
export async function drawShopPage({ component, model }: ShopPage, long: boolean): Promise<string> {
  const props = { model: long ? withLongWords(model) : model, rootPrefix: '' }
  const response = await fetch(`http://127.0.0.1:${String(SHOP_SSR_PORT)}/render`, { method: 'POST', headers: { 'content-type': 'application/json' }, body: JSON.stringify({ component, props, url: '/', version: null }) })
  const answer = await response.json() as { head?: string[]; body?: string }
  if (!response.ok || answer.body === undefined) throw new Error(`The SSR server did not draw ${component}: ${JSON.stringify(answer).slice(0, 400)}`)
  // A page that goes on by itself (to the payment) stays here.
  return `<!doctype html><html lang="nl"><head>${(answer.head ?? []).join('').replace(/<meta http-equiv="refresh"[^>]*>/, '')}</head>${answer.body}</html>`
}
