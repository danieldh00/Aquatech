// Inputs for the search page comparison: what the old storefront hands to searchPage() plus content and shop flags.
import { CONSUMER, item } from './product-fixtures'

/** One comparison: what searchPage() gets, plus the content and shop flags of renderWith(). */
export interface SearchScenario {
  query: string
  products: Record<string, unknown>[]
  groups: Record<string, unknown>[]
  onlyInStock: boolean
  preview: boolean
  widened: boolean
  packagingsForMany: ((codes: string[]) => Map<string, unknown[]>) | null
  content: { site: Record<string, unknown>; pages: unknown[] }
  shop: Record<string, unknown>
  plannerOn: boolean
}

const GROUPS = [
  { slug: 'beregening', name: 'Beregening', count: 44, intro: '', seoTitle: '', seoDescription: '', categories: [] },
  { slug: 'pomp-techniek', name: 'Pomp & techniek', count: 0, intro: '', categories: [] },
]
const PACKAGINGS = [
  { packCode: 'DOOS12', cartCode: 'DS.0@DOOS12', name: 'Doos', factor: 12, price: 540, priceIncl: 540, unitPrice: 45, inStock: true, staffOnly: false },
  { packCode: 'PAL', cartCode: 'DS.0@PAL', name: 'Pallet', factor: 120, price: 5000, priceIncl: 5000, unitPrice: 41.67, inStock: false, staffOnly: true },
]

/**
 * Products with different prices and stock, and an artikelgroep with subartikelen.
 * @param count How many plain products.
 * @returns The products.
 */
function found(count: number): Record<string, unknown>[] {
  const plain = Array.from({ length: count }, (_, index) => item(`DS.${String(index)}`, `Druppelslang ${String(index)} mm`, 10 + ((index * 7) % 23) + 0.45, {
    slug: `druppelslang-${String(index)}`, inStock: index % 4 !== 3, stockQty: index % 4 === 3 ? 0 : 20, image: index % 5 === 0 ? 'own:1b2c' : '', itemId: `id-${String(index)}`,
  }))
  const group = item('PE', 'PE-buis "<groot>"', 0, {
    attributeName: 'Diameter', slug: 'pe-buis', inStock: true,
    subItems: [item('PE.20', 'PE-buis 20 mm', 1.1, { label: '20 mm' }), item('PE.25', 'PE-buis 25 mm', 1.6, { label: '25 mm', inStock: false })],
  })
  return [...plain, group]
}

/**
 * All comparisons.
 * @param helpers The old storefront's page normalizer and default site content.
 * @returns The scenarios by name.
 */
export function searchScenarios(helpers: { normalizePage: (slug: string, fields: Record<string, unknown>) => { page: unknown }; site: Record<string, unknown> }): Record<string, SearchScenario> {
  const page = (slug: string, fields: Record<string, unknown>): unknown => helpers.normalizePage(slug, { title: slug, blocks: [{ type: 'text', html: '<p>tekst</p>' }], ...fields }).page
  const site = { ...helpers.site, contact: { phone: '0341 25 22 11', kvk: '12345678', address: 'Straat 1, 8070 AA Nunspeet', email: 'info@example.nl' }, footer: { about: 'Vakmensen.' } }
  const content = { site, pages: [page('verzenden', { title: 'Verzenden', column: 'klantenservice', order: 5, menu: true })] }
  const packagingsForMany = (codes: string[]): Map<string, unknown[]> => new Map(codes.filter((code) => ['DS.0', 'DS.2'].includes(code)).map((code) => [code, PACKAGINGS]))
  const base = { query: 'druppel', products: found(10), groups: GROUPS, onlyInStock: false, preview: false, widened: false, packagingsForMany: null, content, plannerOn: true }
  const full = { ...CONSUMER, indexing: true, baseUrl: 'https://shop.example/', analytics: 'G-ABCDEF12', clarity: 'abc123def', captcha: 'site-key', footerMethods: ['ideal'] }
  return {
    'no query': { ...base, query: '', products: [], shop: CONSUMER },
    'results with analytics, clarity and packagings': { ...base, packagingsForMany, shop: full },
    'more than 60 results shows the first 60': { ...base, products: found(75), shop: CONSUMER },
    'widened search note': { ...base, widened: true, shop: CONSUMER },
    'widened without results shows no note': { ...base, widened: true, products: [], shop: CONSUMER },
    'no results with phone and categories': { ...base, products: [], shop: CONSUMER },
    'no results without phone': { ...base, products: [], content: { site: { ...site, contact: { ...(site.contact as object), phone: '' } }, pages: [] }, shop: CONSUMER },
    'only in stock': { ...base, onlyInStock: true, shop: CONSUMER },
    'preview keeps the preview marker': { ...base, preview: true, onlyInStock: true, shop: { ...CONSUMER, indexing: false } },
    'query with special characters': { ...base, query: 'pe & "buis" <x> ü', shop: CONSUMER },
    'business excl. btw and staff': { ...base, packagingsForMany, shop: { ...CONSUMER, business: true, exclVat: true, staff: true, canStock: true, wholesale: true } },
    'ordering off, planner off': { ...base, plannerOn: false, shop: { ...CONSUMER, ordering: false, cartCount: 0 } },
    'single result': { ...base, products: found(0).slice(0, 1), shop: CONSUMER },
  }
}
