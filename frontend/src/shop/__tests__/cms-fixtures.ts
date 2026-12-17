// Inputs for the CMS page comparison: pages from Beheer (fixed pages, Over ons, knowledge base, advice), a small catalog
// for the product blocks, and the shop flags of the visitor. The old storefront renders them to HTML, the Vue page
// renders the same inputs through the view model; the test compares both.
import { CONSUMER, item } from './product-fixtures'

/** One comparison: what the old renderers get, plus content and shop flags. */
export interface CmsScenario {
  kind: 'content' | 'about' | 'knowledge' | 'article' | 'advice' | 'landing'
  page?: Record<string, unknown>
  rubriek?: string
  query?: string
  content: { site: Record<string, unknown>; pages: Record<string, unknown>[] }
  shop: Record<string, unknown>
  plannerOn: boolean
}

export const TODAY = '2026-12-17'
export const GROUPS = [
  { slug: 'beregening', name: 'Beregening', count: 44, intro: '', categories: [{ slug: 'druppelslangen', name: 'Druppelslangen', hidden: false, children: [] }] },
  { slug: 'pomp-techniek', name: 'Pomp techniek', count: 0, intro: '', categories: [] },
]

/** The catalog the product blocks look into: plain products and one artikelgroep with subartikelen. */
export const CATALOG = {
  products: [
    item('DS.16', 'Druppelslang 16 mm', 12.5, { slug: 'ds-16', image: 'own:1b2c' }),
    item('DS.20', 'Druppelslang 20 mm', 15.95, { slug: 'ds-20', inStock: false }),
    item('PE', 'PE-buis "<groot>"', 0, { slug: 'pe-buis', attributeName: 'Diameter', subItems: [item('PE.20', 'PE-buis 20 mm', 1.1, { label: '20 mm' }), item('PE.25', 'PE-buis 25 mm', 1.6, { label: '25 mm', inStock: false })] }),
    item('KP.1', 'Koppeling', 3.2, { slug: 'koppeling', categorySlug: 'koppelingen' }),
  ],
  categories: [{ slug: 'druppelslangen', parentSlug: '' }, { slug: 'koppelingen', parentSlug: 'druppelslangen' }],
  subItemProducts: [],
}

/**
 * All comparisons.
 * @param helpers The old storefront's page normalizer and default site content.
 * @returns The scenarios by name.
 */
export function cmsScenarios(helpers: { normalizePage: (slug: string, fields: Record<string, unknown>) => { page: Record<string, unknown> }; site: Record<string, unknown> }): Record<string, CmsScenario> {
  const page = (slug: string, fields: Record<string, unknown>): Record<string, unknown> => helpers.normalizePage(slug, { title: slug, blocks: [{ type: 'text', html: '<p>tekst</p>' }], ...fields }).page
  const site = { ...helpers.site, contact: { phone: '0341 25 22 11', kvk: '12345678', address: 'Straat 1, 8070 AA Nunspeet', email: 'info@example.nl' }, footer: { about: 'Vakmensen.' } }
  const mixed = [
    { type: 'text', html: '<h2>Kop</h2><p>Tekst met <a href="https://example.nl/x">link</a> en <img src="media:11111111-1111-1111-1111-111111111111" alt="foto"></p>' },
    { type: 'image', image: 'asset:over-ons-verhaal.png', alt: 'Een "plaatje"', caption: 'Onderschrift <b>', link: 'contact/' },
    { type: 'image', image: 'media:22222222-2222-2222-2222-222222222222', alt: 'Zonder link', link: 'https://example.nl/' },
    { type: 'products', title: 'Populair', mode: 'codes', codes: ['DS.16', 'PE', 'ONBEKEND'], category: '', limit: 6 },
    { type: 'products', title: '', mode: 'category', codes: [], category: 'druppelslangen', limit: 3 },
    { type: 'products', title: 'Leeg', mode: 'codes', codes: ['ONBEKEND'], category: '', limit: 6 },
    { type: 'faq', title: 'Vragen', items: [{ question: 'Hoe & waarom?', answer: 'Eerste regel\nTweede regel\n\nNieuwe alinea <b>' }, { question: 'Nog een', answer: 'Kort.' }] },
    { type: 'cta', title: 'Bel ons', text: 'Wij helpen graag.', button: 'Contact', link: 'contact/' },
    { type: 'cta', title: '', text: 'Zonder knop.', button: '', link: '' },
  ]
  const articles = [
    page('druppelslang-aanleggen', { type: 'artikel', rubriek: 'installatiegidsen', publishedOn: '2026-01-10', title: 'Druppelslang aanleggen', intro: 'Zo doe je dat.', cover: 'asset:over-ons-verhaal.png', codes: ['DS.16'], categories: ['druppelslangen'], blocks: [{ type: 'text', html: '<h2>Voorbereiding</h2><p>a</p><h2>Aanleg <i>stap</i></h2><p>b</p>' }, ...mixed.slice(3, 4)] }),
    page('tuin-tip', { type: 'artikel', rubriek: 'tips', title: 'Tuintip', intro: '' }),
    page('nieuws', { type: 'artikel', rubriek: 'blog', publishedOn: '2026-12-01', title: 'Nieuws', intro: 'Blog "intro"', cover: 'media:22222222-2222-2222-2222-222222222222' }),
    page('toekomst', { type: 'artikel', rubriek: 'blog', publishedOn: '2027-06-01', title: 'Nog niet' }),
    page('beregening-advies', { type: 'landing', title: 'Beregening advies', intro: 'Alles over beregening.', codes: ['DS.16'], cover: 'asset:over-ons-verhaal.png', blocks: mixed }),
    page('pompen', { type: 'landing', title: 'Pompen', blocks: [{ type: 'text', html: '<p>pomp</p>' }] }),
  ]
  const own = page('over-ons', { title: 'Over ons', blocks: mixed.slice(0, 2) })
  const base = { content: { site, pages: articles }, shop: CONSUMER, plannerOn: true }
  const full = { ...CONSUMER, indexing: true, baseUrl: 'https://shop.example/', analytics: 'G-ABCDEF12', clarity: 'abc123def', captcha: 'site-key', footerMethods: ['ideal'] }
  const noContact = { ...site, contact: { phone: '', kvk: '', address: '', email: '' } }
  return {
    'fixed page with every block kind': { ...base, kind: 'content', page: page('verzenden', { title: 'Verzenden & retour', description: 'Beschrijving', seoTitle: 'Eigen titel', blocks: mixed }) },
    'fixed page with analytics and indexing (canonical, JSON-LD)': { ...base, shop: full, kind: 'content', page: page('veelgestelde-vragen', { title: 'Veelgestelde vragen', blocks: [mixed[6] as never] }) },
    'faq page without faq block gets entries from headings': { ...base, shop: full, kind: 'content', page: page('veelgestelde-vragen', { title: 'FAQ', blocks: [{ type: 'text', html: '<h2>Vraag een?</h2><p>Antwoord.</p><h2>Vraag twee?</h2><p>Nog een.</p>' }] }) },
    'fixed page, business excl. btw and staff': { ...base, shop: { ...CONSUMER, business: true, exclVat: true, staff: true, canStock: true, wholesale: true }, kind: 'content', page: page('zakelijk', { blocks: mixed }) },
    'ordering off, planner off': { ...base, plannerOn: false, shop: { ...CONSUMER, ordering: false, cartCount: 0 }, kind: 'content', page: page('info', { blocks: mixed.slice(0, 2) }) },
    'default Over ons': { ...base, kind: 'about' },
    'default Over ons without company data': { ...base, content: { site: noContact, pages: [] }, kind: 'about' },
    'own Over ons from Beheer': { ...base, kind: 'content', page: own },
    'own Over ons with company data and indexing': { ...base, shop: full, kind: 'content', page: own },
    'knowledge overview': { ...base, kind: 'knowledge' },
    'knowledge overview with indexing': { ...base, shop: full, kind: 'knowledge' },
    'knowledge rubriek': { ...base, shop: full, kind: 'knowledge', rubriek: 'installatiegidsen' },
    'knowledge search (noindex, no canonical)': { ...base, shop: full, kind: 'knowledge', query: 'druppel "x" <b>' },
    'knowledge search without result': { ...base, kind: 'knowledge', query: 'bestaatniet' },
    'knowledge overview without articles': { ...base, content: { site, pages: [] }, kind: 'knowledge' },
    'article with toc, products and cover': { ...base, shop: full, kind: 'article', page: articles[0] },
    'article without side bar': { ...base, kind: 'article', page: articles[1] },
    'blog article with date': { ...base, kind: 'article', page: articles[2] },
    'advice overview': { ...base, shop: full, kind: 'advice' },
    'advice overview without landing pages': { ...base, content: { site, pages: [] }, kind: 'advice' },
    'landing page with products and read more': { ...base, shop: full, kind: 'landing', page: articles[4] },
    'landing page minimal': { ...base, kind: 'landing', page: articles[5] },
  }
}
