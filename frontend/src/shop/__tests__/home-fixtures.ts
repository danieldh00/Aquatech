// Inputs for the home page comparison (Melding: TAK-0163): the same shape the old storefront hands to homePage()
// (catalog with products, groups, bestsellers and featured, plus the site content from Beheer and the visitor's flags).
import { CONSUMER, item } from './product-fixtures'

/** One comparison: the catalog, the content from Beheer and the shop flags of renderWith(). */
export interface HomeScenario {
  catalog: Record<string, unknown>
  content: { site: Record<string, unknown>; pages: Record<string, unknown>[] }
  shop: Record<string, unknown>
  plannerOn: boolean
}

const GROUPS = [
  { slug: 'beregening', name: 'Beregening', count: 44, intro: '', categories: [{ slug: 'druppelslangen', name: 'Druppelslangen', hidden: false, children: [] }] },
  { slug: 'pomp-techniek', name: 'Pomp techniek', count: 3, intro: '', categories: [] },
  { slug: 'zonder-foto', name: 'Zonder foto', count: 0, intro: '', categories: [] },
]

const PRODUCTS = [
  item('DS.16', 'Druppelslang 16 mm', 12.5, { slug: 'ds-16', image: 'own:1b2c' }),
  item('DS.20', 'Druppelslang 20 mm "groot"', 15.95, { slug: 'ds-20', image: 'https://example.nl/foto.jpg', inStock: false, promo: { percent: 10, regularIncl: 17.72, regularExcl: 14.65, saveIncl: 1.77, saveExcl: 1.46 } }),
  item('PE', 'PE-buis <b>', 0, { slug: 'pe-buis', image: 'own:9f9f', attributeName: 'Diameter', subItems: [item('PE.20', 'PE-buis 20 mm', 1.1, { label: '20 mm', meta: 'PN10' }), item('PE.25', 'PE-buis 25 mm', 1.6, { label: '25 mm', inStock: false })] }),
  item('BP.1', 'Bronpomp', 249, { slug: 'bronpomp', image: 'own:aaaa', groupSlug: 'pomp-techniek', categorySlug: 'bronpompen' }),
  item('KP.1', 'Koppeling zonder foto', 3.2, { slug: 'koppeling', image: '' }),
]
const SUB_PRODUCTS = [{ code: 'PE.20', articleGroupSlug: 'pe-buis' }, { code: 'PE.25', articleGroupSlug: 'pe-buis' }]

/**
 * A catalog for the home page.
 * @param extra Fields that differ from the full catalog.
 * @returns The catalog.
 */
function catalogOf(extra: Record<string, unknown> = {}): Record<string, unknown> {
  return { products: PRODUCTS, groups: GROUPS, bestsellers: [PRODUCTS[0], PRODUCTS[3]], featured: [PRODUCTS[0], PRODUCTS[1], PRODUCTS[2], PRODUCTS[4]], categories: [], subItemProducts: SUB_PRODUCTS, ...extra }
}

/**
 * All comparisons.
 * @param helpers The default site content of the old storefront.
 * @returns The scenarios by name.
 */
export function homeScenarios(helpers: { site: Record<string, unknown> }): Record<string, HomeScenario> {
  const site = { ...helpers.site, contact: { phone: '0341 25 22 11', kvk: '12345678', address: 'Straat 1, 8070 AA Nunspeet', email: 'info@example.nl' } }
  const withSite = (changes: Record<string, unknown>): Record<string, unknown> => ({ ...site, ...changes })
  const base: HomeScenario = { catalog: catalogOf(), content: { site, pages: [] }, shop: CONSUMER, plannerOn: true }
  const full = { ...CONSUMER, indexing: true, baseUrl: 'https://shop.example/', analytics: 'G-ABCDEF12', clarity: 'abc123def', captcha: 'site-key', footerMethods: ['ideal'], businessForm: true }
  const colored = withSite({
    hero: { image: 'media:33333333-3333-3333-3333-333333333333', title: 'Alles voor "beregening"', text: 'Van <b>tuin</b> tot akker', button: 'Bekijk alles', link: 'https://example.nl/aanbod' },
    banners: { enabled: true, items: [{ image: 'asset:banner-druppelslang.jpg', title: 'Met link', button: 'Bekijk', link: 'groep/beregening/' }, { image: 'media:44444444-4444-4444-4444-444444444444', title: 'Zonder link', button: '', link: '' }, { image: '', title: 'Zonder foto', button: 'Knop', link: 'contact/' }] },
    columns: { enabled: true, items: [{ title: 'Kolom met codes', group: 'beregening', codes: ['DS.16', 'PE.25', 'DS.20', 'KP.1', 'ONBEKEND'] }, { title: 'Zonder groep', group: '', codes: [] }, { title: 'Groep zonder foto', group: 'zonder-foto', codes: [] }, { title: 'Pompen', group: 'pomp-techniek', codes: [] }] },
    benefits: { enabled: true, items: [{ image: '', title: 'Zonder foto', text: 'tekst' }, { image: 'asset:usp-prijzen.png', title: 'Met foto', text: 'tekst <i>2</i>' }] },
    brands: { enabled: true, title: '', items: [{ image: 'asset:merk-dab.webp', name: 'DAB "x"' }] },
    quote: { enabled: true, text: 'Eén' },
    business: { enabled: true, image: '', title: 'Zakelijk?', text: '', button: 'Aanmaken', link: 'https://example.nl/zakelijk', form: false },
  })
  const off = withSite({ banners: { enabled: false, items: [] }, columns: { enabled: false, items: [] }, benefits: { enabled: false, items: [] }, brands: { enabled: false, title: '', items: [] }, quote: { enabled: false, text: '' }, business: { enabled: false, image: '', title: '', text: '', button: '', link: '', form: false } })
  return {
    'default site, consumer, tabs': base,
    'default site with indexing, analytics and captcha': { ...base, shop: full },
    'planner off': { ...base, plannerOn: false },
    'only popular products (no bestsellers)': { ...base, catalog: catalogOf({ bestsellers: [] }) },
    'no popular products': { ...base, catalog: catalogOf({ bestsellers: [], featured: [] }) },
    'only bestsellers (no popular): no product block': { ...base, catalog: catalogOf({ featured: [] }) },
    'empty catalog': { ...base, catalog: catalogOf({ products: [], bestsellers: [], featured: [] }) },
    'empty catalog with own hero and indexing': { ...base, shop: full, content: { site: colored, pages: [] }, catalog: catalogOf({ products: [], bestsellers: [], featured: [] }) },
    'every block from Beheer customised': { ...base, content: { site: colored, pages: [] } },
    'every block customised, business excl. btw and staff': { ...base, shop: { ...CONSUMER, business: true, exclVat: true, staff: true, canStock: true, wholesale: true }, content: { site: colored, pages: [] } },
    'consumer excl. btw': { ...base, shop: { ...CONSUMER, exclVat: true }, content: { site: colored, pages: [] } },
    'all optional blocks off': { ...base, content: { site: off, pages: [] } },
    'business form offered': { ...base, shop: { ...CONSUMER, businessForm: true, captcha: 'site-key' } },
    'business form sent': { ...base, shop: { ...CONSUMER, businessForm: true, businessSent: 'ja' } },
    'business form failed': { ...base, shop: { ...CONSUMER, businessForm: true, businessSent: 'fout', captcha: 'site-key' } },
    'business form on but mail not ready': { ...base, shop: { ...CONSUMER, businessForm: false } },
    'ordering off': { ...base, shop: { ...CONSUMER, ordering: false, cartCount: 0 } },
    'no groups': { ...base, catalog: catalogOf({ groups: [] }) },
    'hero button without group': { ...base, catalog: catalogOf({ groups: [] }), content: { site: withSite({ hero: { image: 'asset:hero-tuin.jpg', title: 'Titel', text: '', button: '', link: '' } }), pages: [] } },
    'hero title only, default image': { ...base, content: { site: withSite({ hero: { image: 'asset:hero-tuin.jpg', title: 'Titel', text: 'Tekst', button: '', link: '' } }), pages: [] } },
    'hero without image': { ...base, content: { site: withSite({ hero: { image: '', title: 'Alleen tekst', text: '', button: 'Ga', link: 'planner/' } }), pages: [] } },
    'fixed page in menu and footer': { ...base, content: { site, pages: [{ slug: 'verzenden', title: 'Verzenden', type: 'informatie', column: 'klantenservice', menu: true, order: 5, blocks: [] }] } },
  }
}
