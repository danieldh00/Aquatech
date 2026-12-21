import { describe, expect, it } from 'vitest'

import { fakeApi } from '@/__tests__/fake-api'

import {
  archiveArticle,
  articlesPath,
  categoryLabels,
  categoryTreeOrder,
  createArticle,
  createBrand,
  createCategory,
  createKind,
  createSubItem,
  createUnit,
  deleteArticle,
  deleteBrand,
  deleteCategory,
  deleteKind,
  deleteUnit,
  fetchArticle,
  fetchArticles,
  fetchCatalogue,
  fetchPriceSettings,
  proposeCode,
  renameArticle,
  restoreArticle,
  updateAliases,
  updateArticle,
  updateArticleSuppliers,
  updateBrand,
  updateCategory,
  updateKind,
  updatePackagings,
  updatePriceSettings,
  type ArticleInput,
  type Category,
  type NewArticleInput,
} from '../articles'

const id = '0193a1c2-7d4e-7f00-8a00-0000000000a1'
const other = '0193a1c2-7d4e-7f00-8a00-0000000000c1'

const summary = {
  id,
  code: 'UD.KBI.20.12',
  name: 'Koppeling',
  unit: 'stuk',
  ean: null,
  category_id: null,
  sub_group_id: null,
  is_group: false,
  group_id: null,
  sub_items_count: 0,
  cost_price_cents: 100,
  sale_price_cents: 250,
  price_mode: 'vast',
  archived: false,
}

const article = {
  ...summary,
  description: null,
  notes: null,
  main_group_id: null,
  options: null,
  sub_values: {},
  vat_rate: 21,
  revenue_group: null,
  business_price_cents: null,
  price_factor: null,
  weight_grams: null,
  unit_content: null,
  stock_managed: true, stock_display: 'auto', stock_display_days: null,
  specifications: null,
  price: { factor: null, source: null, factor_price_cents: null, margin_pct: null },
  group: null,
  aliases: [],
  suppliers: [],
  packagings: [],
  stock_split: [],
  stock_loose: null,
  sub_items: [],
}

const settings = {
  default_factor: '1.8000',
  rounding_mode: 'cent',
  rounding_direction: 'dichtstbij',
  rounding_modes: [{ value: 'cent', label: 'Cent' }],
  rounding_directions: [{ value: 'dichtstbij', label: 'Dichtstbij' }],
  categories: [],
  suppliers: [],
  factor_articles: 0,
  repriced: null,
}

const catalogue = {
  categories: [],
  brands: [],
  kinds: [],
  units: [],
  suppliers: [],
  vat_rates: [21],
  kpis: { articles: 1, article_groups: 0, without_category: 0, following_factor: 0, archived: 0 },
  price_settings: { default_factor: null, rounding_mode: 'cent', rounding_direction: 'dichtstbij' },
}

const articleInput = {} as ArticleInput
const newArticle = {} as NewArticleInput
const categoryInput = { name: 'A', parent_id: null, sort: null, archived: false }

describe('articlesPath', () => {
  it('has defaults', () => {
    expect(articlesPath()).toBe('/api/articles?page=1&per_page=50')
  })

  it.each([
    ['actief', ''],
    ['alle', 'status=alle&'],
    ['archief', 'status=archief&'],
    ['zonder-categorie', 'without_category=1&'],
    ['met-voorraad', 'stock=met-voorraad&'],
    ['onder-minimum', 'stock=onder-minimum&'],
  ] as const)('maps show=%s', (show, expected) => {
    expect(articlesPath({ show })).toBe(`/api/articles?${expected}page=1&per_page=50`)
  })

  it('combines the checkboxes of the list; "alleen onder minimum" wins over "alleen met voorraad"', () => {
    expect(articlesPath({ archived: true, inStock: true, withoutCategory: true })).toBe('/api/articles?status=alle&without_category=1&stock=met-voorraad&page=1&per_page=50')
    expect(articlesPath({ concept: true })).toBe('/api/articles?concept=1&page=1&per_page=50')
    expect(articlesPath({ low: true, inStock: true })).toBe('/api/articles?stock=onder-minimum&page=1&per_page=50')
  })

  it('adds trimmed search, category, supplier and paging; skips empty filters', () => {
    expect(articlesPath({ search: ' kop ', category: other, supplier: id, page: 3, perPage: 10 }))
      .toBe(`/api/articles?q=kop&category=${other}&supplier=${id}&page=3&per_page=10`)
    expect(articlesPath({ search: ' ', category: '', supplier: '' })).toBe('/api/articles?page=1&per_page=50')
  })
})

describe('categoryLabels', () => {
  const category = (categoryId: string, name: string, parentId: string | null): Category => ({ id: categoryId, parent_id: parentId, level: 1, name, sort: 0, price_factor: null, archived: false, article_count: 0 })

  it('builds tree paths and survives a missing parent', () => {
    const labels = categoryLabels([
      category(id, 'Beregening', null),
      category(other, 'Sproeiers', id),
      category('0193a1c2-7d4e-7f00-8a00-0000000000c2', 'Rotors', other),
      category('0193a1c2-7d4e-7f00-8a00-0000000000c3', 'Wees', '0193a1c2-7d4e-7f00-8a00-0000000000ff'),
    ])
    expect(labels.get(id)).toBe('Beregening')
    expect(labels.get(other)).toBe('Beregening › Sproeiers')
    expect(labels.get('0193a1c2-7d4e-7f00-8a00-0000000000c2')).toBe('Beregening › Sproeiers › Rotors')
    expect(labels.get('0193a1c2-7d4e-7f00-8a00-0000000000c3')).toBe('Wees')
  })

  it('orders the tree depth first by sort, five levels deep, orphans last (TAK-0140)', () => {
    const uuid = (suffix: string): string => `0193a1c2-7d4e-7f00-8a00-0000000000${suffix}`
    const sorted = (categoryId: string, name: string, parentId: string | null, sort: number): Category => ({ ...category(categoryId, name, parentId), sort })
    const ordered = categoryTreeOrder([
      sorted(uuid('d6'), 'Wees', '0193a1c2-7d4e-7f00-8a00-0000000000ff', 0),
      sorted(uuid('d5'), 'Ebara 4″', uuid('d4'), 10),
      sorted(uuid('d2'), 'Pomp en techniek', null, 20),
      sorted(uuid('d1'), 'Beregening', null, 10),
      sorted(uuid('d4'), '4″ Bronpompen compleet', uuid('d3'), 10),
      sorted(uuid('d3'), 'Bronpompen', uuid('d2'), 10),
    ])
    expect(ordered.map((item) => item.name)).toEqual(['Beregening', 'Pomp en techniek', 'Bronpompen', '4″ Bronpompen compleet', 'Ebara 4″', 'Wees'])
  })
})

describe('articles client', () => {
  const base = `/api/articles/${id}`
  const api = fakeApi({
    'GET /api/articles?page=1&per_page=50': [200, { data: [summary], total: 1, page: 1, per_page: 50 }],
    'GET /api/articles/catalogue': [200, catalogue],
    [`GET ${base}`]: [200, article],
    'POST /api/articles': [201, article],
    [`PUT ${base}`]: [200, article],
    [`POST ${base}/archive`]: [200, article],
    [`POST ${base}/restore`]: [200, article],
    [`DELETE ${base}`]: [204],
    [`PUT ${base}/name`]: [200, article],
    [`POST ${base}/sub-items`]: [201, { ...article, created_id: 'sub-1' }],
    [`PUT ${base}/aliases`]: [200, article],
    [`PUT ${base}/suppliers`]: [200, article],
    [`PUT ${base}/packagings`]: [200, article],
    'GET /api/articles/code-proposal?sub_group_id=k&diameter=20&thread=12&is_group=1': [200, { code: 'A.20.12', taken: false, error: null }],
    'POST /api/articles/categories': [201, { id }],
    [`PUT /api/articles/categories/${id}`]: [200, { id }],
    [`DELETE /api/articles/categories/${id}`]: [204],
    'POST /api/articles/brands': [201, { id }],
    [`PUT /api/articles/brands/${id}`]: [200, { id }],
    [`DELETE /api/articles/brands/${id}`]: [204],
    'POST /api/articles/kinds': [201, { id }],
    [`PUT /api/articles/kinds/${id}`]: [200, { id }],
    [`DELETE /api/articles/kinds/${id}`]: [204],
    'POST /api/articles/units': [201, { id, name: 'stuk' }],
    [`DELETE /api/articles/units/${id}`]: [204],
    'GET /api/articles/price-settings': [200, settings],
    'PUT /api/articles/price-settings': [200, { ...settings, repriced: 3 }],
  })

  it('reads lists and details', async () => {
    expect((await fetchArticles({}, api)).total).toBe(1)
    expect((await fetchCatalogue(api)).kpis.articles).toBe(1)
    expect((await fetchArticle(id, api)).code).toBe('UD.KBI.20.12')
    expect((await fetchPriceSettings(api)).default_factor).toBe('1.8000')
    expect(await proposeCode({ kindId: 'k', diameter: '20', thread: '12', isGroup: true }, api)).toEqual({ code: 'A.20.12', taken: false, error: null })
  })

  it('writes articles', async () => {
    expect((await createArticle(newArticle, api)).id).toBe(id)
    expect((await updateArticle(id, articleInput, api)).id).toBe(id)
    expect((await archiveArticle(id, api)).id).toBe(id)
    expect((await restoreArticle(id, api)).id).toBe(id)
    await expect(deleteArticle(id, api)).resolves.toBeUndefined()
    expect((await createSubItem(id, { values: {}, name: null, code: null, diameter: null, thread: null, cost_price_cents: null, sale_price_cents: null }, api)).createdId).toBe('sub-1')
    expect((await renameArticle(id, 'Nieuwe naam', api)).id).toBe(id)
    expect((await updateAliases(id, ['A'], api)).id).toBe(id)
    expect((await updateArticleSuppliers(id, [], api)).id).toBe(id)
    expect((await updatePackagings(id, [], api)).id).toBe(id)
  })

  it('writes the classification', async () => {
    expect(await createCategory(categoryInput, api)).toEqual({ id })
    expect(await updateCategory(id, categoryInput, api)).toEqual({ id })
    await expect(deleteCategory(id, api)).resolves.toBeUndefined()
    expect(await createBrand({ code: 'UD', name: 'Brand', sort: null, archived: false }, api)).toEqual({ id })
    expect(await updateBrand(id, { name: 'Brand', sort: null, archived: false }, api)).toEqual({ id })
    await expect(deleteBrand(id, api)).resolves.toBeUndefined()
    expect(await createKind({ name: 'Kind', sort: null, archived: false }, api)).toEqual({ id })
    expect(await updateKind(id, { name: 'Kind', sort: null, archived: false }, api)).toEqual({ id })
    await expect(deleteKind(id, api)).resolves.toBeUndefined()
    expect(await createUnit('stuk', api)).toEqual({ id, name: 'stuk' })
    await expect(deleteUnit(id, api)).resolves.toBeUndefined()
  })

  it('saves price settings', async () => {
    const saved = await updatePriceSettings({ default_factor: '1.8', rounding_mode: 'cent', rounding_direction: 'dichtstbij', categories: [], suppliers: [] }, api)
    expect(saved.repriced).toBe(3)
  })
})
