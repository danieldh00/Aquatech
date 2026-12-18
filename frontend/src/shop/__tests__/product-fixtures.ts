// Inputs for the product page comparison: the same shape the old storefront hands to productPage() (catalog product,
// menu tree, details, packagings, related items, Beheer content and the shop flags of the visitor).

/** One comparison: the inputs of productPage() plus the content and shop flags of renderWith(). */
export interface Scenario {
  product: Record<string, unknown>
  groups: Record<string, unknown>[]
  chosenCode: string
  details: Map<string, Record<string, unknown>>
  options: Record<string, unknown>
  content: { site: Record<string, unknown>; pages: unknown[] }
  shop: Record<string, unknown>
  plannerOn: boolean
}

/** Shop flags of an ordinary consumer with ordering on and nothing else. */
export const CONSUMER = { indexing: false, ordering: true, cartCount: 2, business: false, exclVat: false, staff: false, canStock: false, wholesale: false, baseUrl: '', analytics: '', clarity: '', captcha: '', footerMethods: null }

/**
 * A catalog item with prices derived from the price incl. VAT.
 * @param code The article code.
 * @param name The name.
 * @param priceIncl The consumer price incl. VAT.
 * @param extra Other fields.
 * @returns The item.
 */
export function item(code: string, name: string, priceIncl: number, extra: Record<string, unknown> = {}): Record<string, unknown> {
  const priceExcl = Math.round((priceIncl / 1.21) * 100) / 100
  return {
    code, name, slug: code.toLowerCase().replace(/[^a-z0-9]+/g, '-'), unit: 'st', image: '', inStock: true, stockQty: 40,
    priceIncl, priceExcl, priceBusiness: Math.round(priceExcl * 90) / 100, priceBusinessIncl: Math.round(priceIncl * 90) / 100,
    vatRate: 21, categoryName: 'Druppelslangen', categorySlug: 'druppelslangen', groupSlug: 'beregening', ...extra,
  }
}

const GROUPS = [
  {
    slug: 'beregening', name: 'Beregening',
    categories: [
      { slug: 'druppelslangen', name: 'Druppelslangen', hidden: false, children: [{ slug: 'koppelingen', name: 'Koppelingen', hidden: false, children: [] }, { slug: 'oud', name: 'Oud', hidden: true, children: [] }] },
      { slug: 'sproeiers', name: 'Sproeiers & toebehoren', hidden: false, children: [] },
    ],
  },
  { slug: 'pomp-techniek', name: 'Pomp techniek', categories: [{ slug: 'bronpompen', name: 'Bronpompen', hidden: false, children: [] }] },
]

/**
 * All comparisons.
 * @param helpers The old storefront's page normalizer and default site content.
 * @returns The scenarios by name.
 */
export function scenarios(helpers: { normalizePage: (slug: string, fields: Record<string, unknown>) => { page: unknown }; site: Record<string, unknown> }): Record<string, Scenario> {
  const page = (slug: string, fields: Record<string, unknown>): unknown => helpers.normalizePage(slug, { title: slug, blocks: [{ type: 'text', html: '<p>tekst</p>' }], ...fields }).page
  const pages = [
    page('druppelslang', { type: 'artikel', rubriek: 'installatiegidsen', publishedOn: '2026-01-10', title: 'Druppelslang aanleggen', codes: ['DS.16'] }),
    page('verzenden', { title: 'Verzenden', column: 'klantenservice', order: 5, menu: true }),
    page('zakelijk', { title: 'Zakelijk bestellen', column: 'over-ons' }),
  ]
  const site = { ...helpers.site, contact: { phone: '0341 25 22 11', kvk: '12345678', address: 'Straat 1, 8070 AA Nunspeet', email: 'info@example.nl' }, footer: { about: 'Vakmensen in beregening & pompen.' } }
  const content = { site, pages }
  const plain = item('DS.16', 'Druppelslang 16 mm "Pro" <25 m>', 49.95, {
    image: 'own:1b2c', stockQty: 3, itemId: 'aaaa-1', promo: { percent: 10, regularIncl: 55.5, regularExcl: 45.87, saveIncl: 5.55, saveExcl: 4.59 },
  })
  const fit1 = item('KP.16', 'Koppeling 16 mm', 2.5)
  const fit2 = item('EK.16', 'Eindkap 16 mm', 1.25, { image: 'https://cdn.example/eindkap.jpg' })
  const groupWithSubs = item('PE', 'PE-buis', 0, {
    attributeName: 'Diameter', slug: 'pe-buis',
    subItems: [item('PE.20', 'PE-buis 20 mm', 1.1, { label: '20 mm', meta: 'rol 50 m' }), item('PE.25', 'PE-buis 25 mm', 1.6, { label: '25 mm', inStock: false })],
  })
  const outOfStock = item('ZZ.1', 'Zandfilter', 120, { inStock: false, stockQty: 0 })
  const fits = [fit1, fit2, groupWithSubs, item('A.1', 'Artikel 1', 3), item('A.2', 'Artikel 2', 4), item('A.3', 'Artikel 3', 5)]
  const catalog = { products: [plain, ...fits, outOfStock], subItemProducts: [], categories: [] }
  const details = new Map<string, Record<string, unknown>>([
    ['DS.16', { description: '## Kenmerken\nSterke **druppelslang** met <druppelaars>.\nTweede regel\n\n* UV-bestendig\n- 33 cm & 50 cm\n\nLaatste alinea', specifications: [{ name: 'Diameter', value: '16 mm' }, { name: 'Lengte', value: '25 m' }], documents: [{ id: 'doc 1', name: 'Handleiding & tips.pdf', size: 1_400_000 }], seoTitle: '', seoDescription: '', brand: 'Rain', ean: '8712345678901' }],
  ])
  const packagings = [
    { packCode: 'DOOS12', cartCode: 'DS.16@DOOS12', name: 'Doos', factor: 12, price: 540, priceIncl: 540, unitPrice: 45, inStock: true, staffOnly: false },
    { packCode: 'PAL', cartCode: 'DS.16@PAL', name: 'Pallet', factor: 120, price: 5000, priceIncl: 5000, unitPrice: 41.67, inStock: false, staffOnly: true },
  ]
  return {
    'consumer, everything on (analytics, indexing, related, details, captcha, staff)': {
      product: plain, groups: GROUPS, chosenCode: '', details, content, plannerOn: true,
      shop: { ...CONSUMER, indexing: true, baseUrl: 'https://shop.example/', analytics: 'G-ABCDEF12', clarity: 'abc123def', captcha: 'site-key', staff: true, canStock: true, footerMethods: ['ideal', 'bancontact'] },
      options: {
        leadTextFor: (_: string, inStock: boolean) => (inStock ? 'Morgen in huis' : 'Levertijd op aanvraag'), deliveryNoteFor: () => 'per pakket', trust: { freeFrom: 75, online: true },
        related: { catalog, fits: fits.map((entry) => entry.code), together: ['KP.16', 'EK.16', 'ZZ.1'], mainCode: 'DS.16' },
      },
    },
    'artikelgroep with chosen subartikel, business excl. btw, ordering off': {
      product: groupWithSubs, groups: GROUPS, chosenCode: 'PE.25', details: new Map(), content, plannerOn: false,
      shop: { ...CONSUMER, ordering: false, business: true, exclVat: true, wholesale: false },
      options: { stockAlert: { status: 'ja' } },
    },
    'packaging page with staff-only choice': {
      product: plain, groups: GROUPS, chosenCode: '', details, content, plannerOn: true,
      shop: { ...CONSUMER, indexing: true, baseUrl: 'https://shop.example/', exclVat: true },
      options: { packagingsFor: (code: string) => (code === 'DS.16' ? packagings : []), packCode: 'doos12', packPage: true, trust: { freeFrom: 0, online: false } },
    },
    'packagings listed, per unit chosen, own stock display': {
      product: { ...plain, stockDisplay: 'nalevering', stockDisplayDays: 1 }, groups: GROUPS, chosenCode: '', details: new Map(), content, plannerOn: false,
      shop: { ...CONSUMER, business: true, wholesale: true, footerMethods: [] },
      options: { packagingsFor: () => packagings, leadTextFor: () => 'Nooit getoond' },
    },
    'out of stock with stock alert error and captcha, notice off': {
      product: outOfStock, groups: GROUPS, chosenCode: '', details: new Map(), plannerOn: false,
      content: { site: { ...site, notice: { enabled: false, text: 'x', color: 'green' } }, pages: [] },
      shop: { ...CONSUMER, captcha: 'site-key', cartCount: 1 },
      options: { stockAlert: { status: 'fout' }, leadTextFor: (_: string, inStock: boolean) => (inStock ? '' : 'Levertijd op aanvraag') },
    },
    'subartikel page linking to its artikelgroep': {
      product: { ...item('PE.20', 'PE-buis 20 mm', 1.1, { meta: 'rol' }), articleGroupSlug: 'pe-buis', parentName: 'PE-buis' }, groups: GROUPS, chosenCode: '', details: new Map(), content, plannerOn: true,
      shop: { ...CONSUMER, indexing: true, baseUrl: 'https://shop.example/' },
      options: { packagingsFor: () => [packagings[0]] },
    },
  }
}
