// Inputs for the category page comparison: the same shape the old storefront hands to groupPage() and categoryPage()
// (group tree with images and intro, products of a category, filters, packagings per product) plus content and shop flags.
import { CONSUMER, item } from './product-fixtures'

/** One comparison: what groupPage()/categoryPage() get, plus the content and shop flags of renderWith(). */
export interface BrowseScenario {
  group: Record<string, unknown>
  category: Record<string, unknown> | null
  products: Record<string, unknown>[]
  groups: Record<string, unknown>[]
  options: Record<string, unknown>
  content: { site: Record<string, unknown>; pages: unknown[] }
  shop: Record<string, unknown>
  plannerOn: boolean
}

const OLD = { slug: 'oud', name: 'Oud', hidden: true, count: 1, image: '', children: [], groupSlug: 'beregening', intro: '' }
const COUPLINGS = { slug: 'koppelingen', name: 'Koppelingen', hidden: false, count: 3, image: 'media:abc-1', children: [], groupSlug: 'beregening', intro: '', seoTitle: '', seoDescription: '' }
const HOSES = {
  slug: 'druppelslangen', name: 'Druppelslangen', hidden: false, count: 40, image: 'asset:cat-druppelslang.webp', children: [COUPLINGS, OLD], groupSlug: 'beregening',
  intro: 'Alles voor <druppelirrigatie> & meer.\n\n## Kiezen\nKies de diameter.\n\n\n\nLaatste alinea', seoTitle: 'Druppelslangen kopen', seoDescription: 'De beste "druppelslangen"',
}
const SPRAYERS = { slug: 'sproeiers', name: 'Sproeiers & toebehoren', hidden: false, count: 1, image: '', children: [], groupSlug: 'beregening', intro: '' }
const BEREGENING = { slug: 'beregening', name: 'Beregening', count: 44, intro: 'Beregening voor je tuin.', seoTitle: '', seoDescription: '', categories: [HOSES, SPRAYERS] }
const PUMPS = { slug: 'bronpompen', name: 'Bronpompen', hidden: false, count: 0, image: '', children: [], groupSlug: 'pomp-techniek', intro: '' }
const POMP = { slug: 'pomp-techniek', name: 'Pomp techniek', count: 0, intro: '', categories: [PUMPS] }
const GROUPS = [BEREGENING, POMP]
/** A category whose main category does not exist (the old page makes one from the category itself). */
const LOST = { ...SPRAYERS, groupSlug: 'weg' }

const PACKAGINGS = [
  { packCode: 'DOOS12', cartCode: 'DS.0@DOOS12', name: 'Doos', factor: 12, price: 540, priceIncl: 540, unitPrice: 45, inStock: true, staffOnly: false },
  { packCode: 'PAL', cartCode: 'DS.0@PAL', name: 'Pallet', factor: 120, price: 5000, priceIncl: 5000, unitPrice: 41.67, inStock: false, staffOnly: true },
]

/**
 * Hoses with different prices and stock, an artikelgroep with subartikelen and an own image.
 * @param count How many plain products.
 * @returns The products of the category Druppelslangen.
 */
function hoses(count: number): Record<string, unknown>[] {
  const plain = Array.from({ length: count }, (_, index) => item(`DS.${String(index)}`, `Druppelslang ${String(index)} mm`, 10 + ((index * 7) % 23) + 0.45, {
    slug: `druppelslang-${String(index)}`, inStock: index % 4 !== 3, stockQty: index % 4 === 3 ? 0 : 20, stockDisplay: index === 2 ? 'nalevering' : 'auto', stockDisplayDays: index === 2 ? 10 : null, image: index % 5 === 0 ? 'own:1b2c' : '', itemId: `id-${String(index)}`,
    promo: index === 1 ? { percent: 10, regularIncl: 25, regularExcl: 20.66, saveIncl: 2.5, saveExcl: 2.07 } : undefined,
  }))
  const group = item('PE', 'PE-buis "<groot>"', 0, {
    attributeName: 'Diameter', slug: 'pe-buis', inStock: true,
    subItems: [item('PE.20', 'PE-buis 20 mm', 1.1, { label: '20 mm', meta: 'rol 50 m' }), item('PE.25', 'PE-buis 25 mm', 1.6, { label: '25 mm', inStock: false })],
  })
  return [...plain, group]
}

/**
 * All comparisons.
 * @param helpers The old storefront's page normalizer and default site content.
 * @returns The scenarios by name.
 */
export function browseScenarios(helpers: { normalizePage: (slug: string, fields: Record<string, unknown>) => { page: unknown }; site: Record<string, unknown> }): Record<string, BrowseScenario> {
  const page = (slug: string, fields: Record<string, unknown>): unknown => helpers.normalizePage(slug, { title: slug, blocks: [{ type: 'text', html: '<p>tekst</p>' }], ...fields }).page
  const site = { ...helpers.site, contact: { phone: '0341 25 22 11', kvk: '12345678', address: 'Straat 1, 8070 AA Nunspeet', email: 'info@example.nl' }, footer: { about: 'Vakmensen.' } }
  const content = { site, pages: [page('verzenden', { title: 'Verzenden', column: 'klantenservice', order: 5, menu: true })] }
  const all = hoses(30)
  const packagingsForMany = (codes: string[]): Map<string, unknown[]> => new Map(codes.filter((code) => ['DS.0', 'DS.2'].includes(code)).map((code) => [code, PACKAGINGS]))
  const base = { group: BEREGENING, category: HOSES, products: all, groups: GROUPS, content, plannerOn: true }
  const full = { ...CONSUMER, indexing: true, baseUrl: 'https://shop.example/', analytics: 'G-ABCDEF12', clarity: 'abc123def', captcha: 'site-key', footerMethods: ['ideal'] }
  return {
    'main category with subcategory blocks, planner promo, no product list': { ...base, category: null, products: [], options: {}, shop: full },
    'main category without planner (planner off), blocks without image': { ...base, group: POMP, category: null, products: [], plannerOn: false, options: {}, shop: CONSUMER },
    'category with products, page 1, analytics, packagings': { ...base, options: { packagingsForMany }, shop: full },
    'category page 2 of 2 (canonical, next links)': { ...base, options: { page: 2 }, shop: full },
    'category page beyond the last is clamped': { ...base, options: { page: 99 }, shop: CONSUMER },
    'sort price low-high with price range and in stock only': { ...base, options: { sort: 'prijs-laag', min: 12.5, max: 25, onlyInStock: true }, shop: CONSUMER },
    'sort price high-low, business excl. btw, staff': { ...base, options: { sort: 'prijs-hoog', packagingsForMany }, shop: { ...CONSUMER, business: true, exclVat: true, staff: true, canStock: true, wholesale: true } },
    'consumer excl. btw': { ...base, options: { min: 20 }, shop: { ...CONSUMER, exclVat: true } },
    'no results with filters (only stock, impossible range)': { ...base, options: { onlyInStock: true, min: 500, max: 600 }, shop: CONSUMER },
    'preview keeps the preview marker in all links': { ...base, options: { preview: true, sort: 'prijs-laag', onlyInStock: true, max: 30, page: 2 }, shop: { ...CONSUMER, indexing: false } },
    'ordering off': { ...base, products: all.slice(0, 3), options: {}, shop: { ...CONSUMER, ordering: false, cartCount: 0 } },
    'subcategory (koppelingen) of a category with parents': { ...base, category: COUPLINGS, products: [], options: {}, shop: CONSUMER },
    'category without products shows no list or price filter': { ...base, category: SPRAYERS, products: [], options: {}, shop: CONSUMER },
    'single result': { ...base, category: SPRAYERS, products: [item('SP.1', 'Sproeier', 9.95, { slug: 'sproeier' })], options: {}, shop: CONSUMER },
    'category whose main category is missing falls back to itself': { ...base, group: { slug: 'weg', name: 'Sproeiers & toebehoren', categories: [LOST], count: 1 }, category: LOST, products: [], groups: GROUPS, options: {}, shop: CONSUMER },
    'notice off and captcha on': { ...base, options: {}, products: all.slice(0, 2), content: { site: { ...site, notice: { enabled: false, text: 'x', color: 'green' } }, pages: [] }, shop: { ...CONSUMER, captcha: 'site-key' } },
  }
}
