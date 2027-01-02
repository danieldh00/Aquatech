import * as z from 'zod/mini'

import { preloaded } from '@/preload'
import type { ShopImages } from '@/utils/resize-image'

import { api, type ApiClient } from './http'
import { record } from './record'
import { sensitiveNullable } from './sensitive'

/**
 * Client for articles, article groups with sub-articles, the classification (categories, brands, kinds, units) and the
 * price factor (domain Articles), under /api/articles. Every route needs the right `voorraad`; saving the price
 * settings needs `beheer`.
 */

/** The factor gives away the cost price, so it is left out without the right on purchase prices. */
const factorSchema = sensitiveNullable(z.string())

export const articleSummarySchema = z.object({
  id: z.guid(),
  code: z.string(),
  name: z.string(),
  unit: z.string(),
  ean: z.nullable(z.string()),
  category_id: z.nullable(z.guid()),
  sub_group_id: z.nullable(z.guid()),
  is_group: z.boolean(),
  group_id: z.nullable(z.guid()),
  sub_items_count: z.int().check(z.nonnegative()),
  cost_price_cents: sensitiveNullable(z.int()),
  sale_price_cents: sensitiveNullable(z.int()),
  price_mode: z.string(),
  archived: z.boolean(),
  /** AI specifications that wait for a check (Melding: TAK-0311, S-04). */
  spec_draft_count: z.optional(z.int().check(z.nonnegative())),
  stock: z.optional(z.nullable(
    z.object({
      on_hand: z.string(),
      reserved: z.string(),
      available: z.string(),
      min_qty: z.string(),
      location: z.string(),
      below_minimum: z.boolean(),
      /** Value of the stock at purchase price (cents) and the number of work orders that reserve it. */
      value_cents: z.optional(z.int()),
      orders: z.optional(z.int().check(z.nonnegative())),
    }),
  )),
  /** Published in the webshop ("Gekoppeld"). */
  shop_published: z.optional(z.boolean()),
  /** "Uitlopend": sold until it is gone, never bought again (Melding: TAK-0589). */
  phase_out: z.optional(z.boolean()),
  /** The temporary price change for private customers (Melding: TAK-0013); absent or null without one. */
  promo: z.optional(z.nullable(z.object({ lowered: z.boolean(), status: z.enum(['gepland', 'actief', 'verlopen']) }))),
})
export type ArticleSummary = z.infer<typeof articleSummarySchema>

const optionSchema = z.object({ name: z.string(), values: z.array(z.string()) })
export type ArticleOption = z.infer<typeof optionSchema>

const specificationSchema = z.object({ name: z.string(), value: z.string() })

/** A specification the AI found: it waits with its source and quote until an admin accepts it (Melding: TAK-0311, S-04). */
export const specDraftSchema = z.object({ name: z.string(), value: z.string(), source: z.string(), quote: z.string() })
export type SpecDraft = z.infer<typeof specDraftSchema>

/** What somebody has to know before articles are phased out: without stock, still on order, and used in composed products (Melding: TAK-0589). */
const phaseOutFactsSchema = z.object({ no_stock: z.boolean(), purchase_orders: z.array(z.string()), used_in: z.array(z.string()) })

/** What a composed product is made of, with the amounts of its parts (Melding: TAK-0373). Internal: never shown to a customer. */
export const compositionSchema = z.object({
  lines: z.array(z.object({
    article_id: z.guid(),
    code: z.string(),
    name: z.string(),
    unit: z.string(),
    quantity: z.string(),
    stock_managed: z.boolean(),
    archived: z.boolean(),
    cost_price_cents: sensitiveNullable(z.int()),
    sale_price_cents: sensitiveNullable(z.int()),
    sale_total_cents: sensitiveNullable(z.int()),
  })),
  parts_cost_price_cents: sensitiveNullable(z.int()),
  parts_sale_price_cents: sensitiveNullable(z.int()),
  fixed_sale_price_cents: sensitiveNullable(z.int()),
  total_sale_price_cents: sensitiveNullable(z.int()),
})
export type Composition = z.infer<typeof compositionSchema>

export const articleSchema = z.extend(articleSummarySchema, {
  description: z.nullable(z.string()),
  notes: z.nullable(z.string()),
  main_group_id: z.nullable(z.guid()),
  options: z.nullable(z.array(optionSchema)),
  sub_values: record(z.string()),
  vat_rate: z.int(),
  revenue_group: z.nullable(z.string()),
  business_price_cents: sensitiveNullable(z.int()),
  transport_cost_cents: z.optional(z.nullable(z.int())),
  price_factor: sensitiveNullable(z.string()),
  weight_grams: z.nullable(z.int()),
  unit_content: z.nullable(z.string()),
  stock_managed: z.boolean(),
  /** Delivered by the supplier straight to the customer (Melding: TAK-0022). */
  supplier_delivers: z.optional(z.boolean()),
  /** Archived by the app because it was phased out and sold out; such an article comes back by itself when there is stock again. */
  phase_out_archived: z.optional(z.boolean()),
  phase_out_facts: z.optional(z.nullable(phaseOutFactsSchema)),
  no_customer_discount: z.optional(z.boolean()),
  /** Installation time per unit in hundredths of a minute, and what the article group or category gives without one (Melding: TAK-0362). */
  install_minutes_hundredths: z.optional(z.nullable(z.int())),
  install_minutes_inherited: z.optional(z.nullable(z.int())),
  stock_display: z.string(),
  /** Working days; the upper bound of a range (Melding: TAK-0633). */
  stock_display_days: z.nullable(z.int()),
  /** The lower bound; the same number without a range. */
  stock_display_days_min: z.nullish(z.int()),
  specifications: z.nullable(z.array(specificationSchema)),
  specification_drafts: z.optional(z.array(specDraftSchema)),
  price: z.object({
    factor: factorSchema,
    /** Where the factor comes from: artikel, leverancier, categorie or standaard. */
    source: z.nullable(z.string()),
    factor_price_cents: sensitiveNullable(z.int()),
    margin_pct: sensitiveNullable(z.number()),
    /** Kostprijs = purchase price + inbound transport per unit; the margin is on it (Melding: TAK-0165). */
    margin_cents: z.optional(z.nullable(z.int())),
    cost_cents: z.optional(z.nullable(z.int())),
    /** Freight source of the last delivery: geschat, handmatig, factuur or beginstand, and when it came in. */
    transport_source: z.optional(z.nullable(z.string())),
    transport_at: z.optional(z.nullable(z.string())),
    /** Open price proposal: Kostprijs × factor differs from the sale price and waits for Overnemen or Negeren. */
    proposal: z.optional(z.nullable(z.object({ proposed_cents: z.int(), current_cents: z.nullable(z.int()) }))),
  }),
  group: z.nullable(z.object({ id: z.guid(), code: z.string(), name: z.string() })),
  aliases: z.array(z.object({ alias: z.string(), kind: z.string(), created_at: z.optional(z.nullable(z.string())), by: z.optional(z.nullable(z.string())) })),
  suppliers: z.array(z.object({
    supplier_id: z.guid(),
    supplier_name: z.string(),
    supplier_sku: z.nullable(z.string()),
    cost_price_cents: sensitiveNullable(z.int()),
    order_qty: z.nullable(z.int()),
    lead_days: z.nullable(z.int()),
    /** Lower bound of the lead time; equal to lead_days for a single number (Melding: TAK-0038). */
    lead_days_min: z.nullable(z.int()),
    preferred: z.boolean(),
    supplier_product_name: z.string(),
    supplier_note: z.string(),
    packs: z.array(z.object({ name: z.string(), qty: z.int(), supplier_sku: z.string(), cost_price_cents: sensitiveNullable(z.int()) })),
  })),
  /** Null for a normal article. */
  composition: z.optional(z.nullable(compositionSchema)),
  packagings: z.array(z.object({
    id: z.guid(),
    code: z.string(),
    name: z.string(),
    parent_code: z.nullable(z.string()),
    parent_qty: z.nullable(z.int()),
    factor: z.int(),
    sale_price_cents: sensitiveNullable(z.int()),
    business_price_cents: sensitiveNullable(z.int()),
    ean: z.nullable(z.string()),
    audience: z.string(),
    active: z.boolean(),
    location: z.string(),
    stock: z.nullable(z.int()),
    cost_price_cents: sensitiveNullable(z.int()),
  })),
  stock_split: z.array(z.object({ code: z.string(), name: z.string(), qty: z.int() })),
  stock_loose: z.nullable(z.int()),
  sub_items: z.array(z.object({
    id: z.guid(),
    code: z.string(),
    name: z.string(),
    /** "Fabrikantcode" (Melding: TAK-0643). */
    manufacturer_code: z.string(),
    sub_values: record(z.string()),
    sale_price_cents: sensitiveNullable(z.int()),
    archived: z.boolean(),
  })),
})
export type Article = z.infer<typeof articleSchema>

const articlePageSchema = z.object({
  data: z.array(articleSummarySchema),
  total: z.int().check(z.nonnegative()),
  page: z.int().check(z.positive()),
  per_page: z.int().check(z.positive()),
})
export type ArticlePage = z.infer<typeof articlePageSchema>

const categorySchema = z.object({
  id: z.guid(),
  parent_id: z.nullable(z.guid()),
  level: z.int(),
  name: z.string(),
  sort: z.int(),
  price_factor: sensitiveNullable(z.string()),
  archived: z.boolean(),
  article_count: z.int().check(z.nonnegative()),
  install_minutes_hundredths: z.optional(z.nullable(z.int())),
})
export type Category = z.infer<typeof categorySchema>

const brandSchema = z.object({ id: z.guid(), code: z.string(), name: z.string(), sort: z.int(), archived: z.boolean(), in_use: z.boolean() })
export type Brand = z.infer<typeof brandSchema>

const kindSchema = z.object({ id: z.guid(), brand_id: z.nullable(z.guid()), code: z.string(), name: z.string(), sort: z.int(), archived: z.boolean(), in_use: z.boolean() })
export type Kind = z.infer<typeof kindSchema>

export const catalogueSchema = z.object({
  categories: z.array(categorySchema),
  brands: z.array(brandSchema),
  kinds: z.array(kindSchema),
  units: z.array(z.object({ id: z.guid(), name: z.string() })),
  suppliers: z.array(z.object({ id: z.guid(), name: z.string(), archived: z.boolean() })),
  vat_rates: z.array(z.int()),
  /** The shipping classes for the bulk edit; absent on an older server. */
  shipping_classes: z.optional(z.array(z.object({ id: z.guid(), name: z.string() }))),
  kpis: z.object({
    articles: z.int(),
    article_groups: z.int(),
    without_category: z.int(),
    following_factor: z.int(),
    archived: z.int(),
    /** Articles and specifications that wait for a check of the AI specifications (S-04). */
    spec_draft_articles: z.optional(z.int()),
    spec_draft_specs: z.optional(z.int()),
  }),
  price_settings: z.object({ default_factor: sensitiveNullable(z.string()), rounding_mode: z.string(), rounding_direction: z.string() }),
})
export type Catalogue = z.infer<typeof catalogueSchema>

const choiceSchema = z.object({ value: z.string(), label: z.string() })

export const priceSettingsSchema = z.object({
  default_factor: sensitiveNullable(z.string()),
  rounding_mode: z.string(),
  rounding_direction: z.string(),
  rounding_modes: z.array(choiceSchema),
  rounding_directions: z.array(choiceSchema),
  categories: z.array(z.object({ id: z.guid(), factor: z.string() })),
  suppliers: z.array(z.object({ id: z.guid(), factor: z.string() })),
  factor_articles: z.int().check(z.nonnegative()),
  /** After saving: how many sale prices changed. */
  repriced: z.nullable(z.int()),
  /** Mark of the settings as loaded; goes back with a save, so nobody overwrites what somebody else changed meanwhile. */
  version: z.optional(z.string()),
})
export type PriceSettings = z.infer<typeof priceSettingsSchema>

const idSchema = z.object({ id: z.guid() })
const codeProposalSchema = z.object({ code: z.nullable(z.string()), taken: z.boolean(), error: z.nullable(z.string()) })
export type CodeProposal = z.infer<typeof codeProposalSchema>

/**
 * The "Toon" choice of the list: which articles show. `alle` includes the archive; `zonder-categorie` only the active
 * articles and groups without a category; `met-voorraad` and `onder-minimum` filter on stock (domain Stock, ADR 0030).
 */
export type ArticleShow = 'actief' | 'alle' | 'archief' | 'zonder-categorie' | 'met-voorraad' | 'onder-minimum'

export interface ArticleQuery {
  search?: string
  category?: string
  supplier?: string
  show?: ArticleShow
  /** The checkboxes of the list (old app): they combine, unlike the single `show` choice. */
  archived?: boolean
  low?: boolean
  inStock?: boolean
  withoutCategory?: boolean
  /** Only articles that are not published in the webshop (the old "Alleen concepten"). */
  concept?: boolean
  /** Only articles with AI specifications that wait for a check (Melding: TAK-0311, S-04). */
  specDrafts?: boolean
  /** "Laten leveren": only articles the supplier delivers (aan) or not (uit); empty = all (TAK-0145). */
  supplierDelivers?: string
  /** Only articles that are phased out, sub-articles as loose rows (Melding: TAK-0589). */
  phaseOut?: boolean
  /** List the sub-articles of this article group. */
  group?: string
  /** The article list: a search shows the group of a matching sub-article, never the sub-article as a loose row. */
  grouped?: boolean
  /** Pickers: only article groups, only loose articles, or everything that is not a group. */
  pick?: 'groep' | 'los' | 'artikel'
  page?: number
  perPage?: number
}

export const ARTICLES_PER_PAGE = 50

/** Page size of the Artikelen list, like the old app (25; the pager also offers 50 and 100). */
export const ARTICLE_LIST_PAGE_SIZE = 25

export function articlesPath(query: ArticleQuery = {}): string {
  const params = new URLSearchParams()
  const search = query.search?.trim() ?? ''
  if (search !== '') params.set('q', search)
  if (query.category !== undefined && query.category !== '') params.set('category', query.category)
  if (query.supplier !== undefined && query.supplier !== '') params.set('supplier', query.supplier)
  if (query.show === 'alle' || query.show === 'archief') params.set('status', query.show)
  if (query.show === 'zonder-categorie') params.set('without_category', '1')
  if (query.show === 'met-voorraad' || query.show === 'onder-minimum') params.set('stock', query.show)
  if (query.archived === true && query.show === undefined) params.set('status', 'alle')
  if (query.withoutCategory === true) params.set('without_category', '1')
  if (query.concept === true) params.set('concept', '1')
  if (query.specDrafts === true) params.set('spec_drafts', '1')
  if (query.supplierDelivers === 'aan' || query.supplierDelivers === 'uit') params.set('supplier_delivers', query.supplierDelivers)
  if (query.phaseOut === true) params.set('phase_out', '1')
  if (query.group !== undefined && query.group !== '') params.set('group', query.group)
  if (query.grouped === true && search !== '') params.set('grouped', '1')
  if (query.pick !== undefined) params.set('pick', query.pick)
  if (query.low === true) params.set('stock', 'onder-minimum')
  else if (query.inStock === true) params.set('stock', 'met-voorraad')
  params.set('page', String(query.page ?? 1))
  params.set('per_page', String(query.perPage ?? ARTICLES_PER_PAGE))
  return `/api/articles?${params.toString()}`
}

/** The editable fields of an article (also of a group); code and kind are fixed after creating. */
export interface ArticleInput {
  name: string
  unit: string
  ean: string | null
  description: string | null
  notes: string | null
  category_id: string | null
  /** Left out = unchanged. */
  options?: ArticleOption[] | null
  vat_rate: number
  revenue_group: string | null
  cost_price_cents: number | null
  /** Internal transport cost per unit (Melding: TAK-0007); left out = unchanged. */
  transport_cost_cents?: number | null
  sale_price_cents: number | null
  business_price_cents: number | null
  price_mode: string
  price_factor: string | null
  weight_grams: number | null
  unit_content: string | null
  stock_managed: boolean
  /** Delivered by the supplier straight to the customer (Melding: TAK-0022); left out = unchanged. */
  supplier_delivers?: boolean
  /** Left out = unchanged. */
  phase_out?: boolean
  no_customer_discount?: boolean
  install_minutes_hundredths?: number | null
  /** How the shop shows the stock (Melding: TAK-0011); left out = unchanged. */
  stock_display?: string
  stock_display_days?: number | null
  stock_display_days_min?: number | null
  /** Left out = unchanged. */
  specifications?: { name: string; value: string }[] | null
  /** The parts of a composed product; an empty list makes it a normal article, left out = unchanged (Melding: TAK-0373). */
  components?: CompositionPart[]
  composition_fixed_cents?: number
}

/** One part of a composed product with the quantity per piece ("0.6"). */
export interface CompositionPart {
  article_id: string
  quantity: string
}

/** A new article: with a kind the server builds the code from brand, kind, diameter and thread; otherwise a free code. */
export interface NewArticleInput extends ArticleInput {
  is_group: boolean
  sub_group_id: string | null
  diameter: string | null
  thread: string | null
  code: string | null
}

export interface SupplierLinkInput {
  supplier_id: string
  supplier_sku: string | null
  cost_price_cents: number | null
  order_qty: number | null
  lead_days: number | null
  lead_days_min: number | null
  preferred: boolean
  supplier_product_name: string
  supplier_note: string
  packs: { name: string; qty: number; supplier_sku: string; cost_price_cents: number | null }[]
}

export interface PackagingInput {
  /** Id of a stored packaging, so it keeps its prices under a new code; null for a new one. */
  id: string | null
  code: string
  name: string
  parent_code: string | null
  parent_qty: number | null
  factor: number | null
  sale_price_cents: number | null
  business_price_cents: number | null
  ean: string | null
  audience: string
  active: boolean
  location: string
}

export interface SubItemInput {
  values: Record<string, string>
  name: string | null
  code: string | null
  diameter: string | null
  thread: string | null
  cost_price_cents: number | null
  sale_price_cents: number | null
}

export interface PriceSettingsInput {
  default_factor: string | null
  rounding_mode: string
  rounding_direction: string
  categories: { id: string; factor: string }[]
  suppliers: { id: string; factor: string }[]
  version?: string
}

const articlePath = (id: string): string => `/api/articles/${encodeURIComponent(id)}`

export function fetchArticles(query: ArticleQuery = {}, client: ApiClient = api, signal?: AbortSignal): Promise<ArticlePage> {
  return client.request(articlesPath(query), { schema: articlePageSchema, signal })
}

const articleIdsSchema = z.object({
  data: z.array(z.object({ id: z.string(), code: z.string(), name: z.string(), sale_price_cents: sensitiveNullable(z.number()), is_group: z.boolean(), group_id: z.nullable(z.string()) })),
  total: z.int().check(z.nonnegative()),
  max: z.int(),
})
export type ArticleIds = z.infer<typeof articleIdsSchema>

/** The articles within the current filter (id and group flag only, at most `max`), for "select all within the filter". */
export function fetchArticleIds(query: ArticleQuery = {}, client: ApiClient = api): Promise<ArticleIds> {
  const params = new URLSearchParams(articlesPath(query).split('?')[1] ?? '')
  params.delete('page')
  params.delete('per_page')
  const text = params.toString()
  const path = text === '' ? '/api/articles/ids' : `/api/articles/ids?${text}`
  return client.request(path, { schema: articleIdsSchema })
}

/**
 * The catalogue, with the categories in tree order (as in Indeling). Every category dropdown and list takes this order
 * over by only filtering it; none of them sorts again (Melding: TAK-0368).
 */
export async function fetchCatalogue(client: ApiClient = api, signal?: AbortSignal): Promise<Catalogue> {
  const catalogue = await client.request('/api/articles/catalogue', { schema: catalogueSchema, signal })
  return { ...catalogue, categories: categoryTreeOrder(catalogue.categories) }
}

export function fetchArticle(id: string, client: ApiClient = api, signal?: AbortSignal): Promise<Article> {
  return client.request(articlePath(id), { schema: articleSchema, signal })
}

export function createArticle(input: NewArticleInput, client: ApiClient = api): Promise<Article> {
  return client.request('/api/articles', { method: 'POST', body: input, schema: articleSchema })
}

/** What the page loaded: the server refuses the save with code `changed` when one of these is another one now (Melding: TAK-0525). */
export type LoadedPrices = Pick<Article, 'cost_price_cents' | 'transport_cost_cents' | 'sale_price_cents' | 'business_price_cents' | 'price_mode' | 'price_factor' | 'weight_grams'>

export function updateArticle(id: string, input: ArticleInput & { loaded?: LoadedPrices }, client: ApiClient = api): Promise<Article> {
  return client.request(articlePath(id), { method: 'PUT', body: input, schema: articleSchema })
}

/** The amounts of a composition that is not saved yet; the server calculates, the screen only shows. */
export function previewComposition(parts: CompositionPart[], fixedCents: number, client: ApiClient = api): Promise<Composition> {
  return client.request('/api/articles/composition/preview', { method: 'POST', body: { components: parts, composition_fixed_cents: fixedCents }, schema: compositionSchema })
}

export function archiveArticle(id: string, client: ApiClient = api): Promise<Article> {
  return client.request(`${articlePath(id)}/archive`, { method: 'POST', schema: articleSchema })
}

export function restoreArticle(id: string, client: ApiClient = api): Promise<Article> {
  return client.request(`${articlePath(id)}/restore`, { method: 'POST', schema: articleSchema })
}

/** Only for an article nothing uses yet; otherwise the server answers 422 and archiving is the way. */
export function deleteArticle(id: string, client: ApiClient = api): Promise<void> {
  return client.request(articlePath(id), { method: 'DELETE' })
}

const createdSubItemSchema = z.extend(articleSchema, { created_id: z.string() })

/** Adds a sub-article to a group; returns the group with its sub-articles and the id of the new sub-article (never the group's own id). */
export async function createSubItem(groupId: string, input: SubItemInput, client: ApiClient = api): Promise<{ group: Article; createdId: string }> {
  const { created_id: createdId, ...group } = await client.request(`${articlePath(groupId)}/sub-items`, { method: 'POST', body: input, schema: createdSubItemSchema })
  return { group, createdId }
}

/** Copies a sub-article (TAK-0137) into a new one with a new option value, name, code and prices; returns the new article. */
export function copySubItem(id: string, input: SubItemInput, client: ApiClient = api): Promise<Article> {
  return client.request(`${articlePath(id)}/copy`, { method: 'POST', body: input, schema: articleSchema })
}

/** Loose articles that become sub-articles of an existing group, in this order; `values` has the option value per article id. */
export function linkSubItems(groupId: string, ids: readonly string[], attributeName: string, values: Record<string, string>, move = false, client: ApiClient = api): Promise<Article> {
  return client.request(`${articlePath(groupId)}/link-items`, { method: 'POST', body: { ids, attribute_name: attributeName, values, move }, schema: articleSchema })
}

/** Changes the option value ("Optiewaarde in dropdown") of one sub-article; the answer is its group with all sub-articles (TAK-0157). */
export function setSubValue(id: string, value: string, client: ApiClient = api): Promise<Article> {
  return client.request(`${articlePath(id)}/sub-value`, { method: 'PUT', body: { value }, schema: articleSchema })
}

/** Changes only the name of one article, exactly as typed (TAK-0325); the answer is its group for a sub-article, else the article. */
export function renameArticle(id: string, name: string, client: ApiClient = api): Promise<Article> {
  return client.request(`${articlePath(id)}/name`, { method: 'PUT', body: { name }, schema: articleSchema })
}

/** Saves the order of the sub-articles of a group (also the order in the article list and the webshop). */
export function reorderSubItems(groupId: string, ids: readonly string[], client: ApiClient = api): Promise<Article> {
  return client.request(`${articlePath(groupId)}/sub-items/order`, { method: 'PUT', body: { ids }, schema: articleSchema })
}

/** A changed or new row of the Subartikelen list (Melding: TAK-0643); `id` is null for a new row. */
export interface SubItemRowInput {
  id: string | null
  number: string
  code?: string
  name?: string
  value?: string
  diameter?: string
  thread?: string
  /** The existing article the user chose to link. */
  link_id?: string | null
  /** The user chose "Toch nieuw" for a row that looks like an existing article. */
  confirmed?: boolean
}

const subItemRowsCheckSchema = z.object({
  rows: z.array(z.object({
    action: z.enum(['save', 'create', 'link', 'ask', 'incomplete', 'refuse']),
    message: z.string(),
    linkable: z.boolean(),
    article: z.nullable(z.object({ id: z.guid(), code: z.string(), name: z.string() })),
  })),
})
export type SubItemRowCheck = z.infer<typeof subItemRowsCheckSchema>['rows'][number]

/** What saving would do with these rows, in the same order; nothing is saved. */
export function checkSubItemRows(groupId: string, rows: readonly SubItemRowInput[], client: ApiClient = api): Promise<SubItemRowCheck[]> {
  return client.request(`${articlePath(groupId)}/sub-items/check`, { method: 'POST', body: { rows }, schema: subItemRowsCheckSchema }).then((answer) => answer.rows)
}

/** Saves all rows, or none when one of them cannot be saved. */
export function saveSubItemRows(groupId: string, rows: readonly SubItemRowInput[], client: ApiClient = api): Promise<Article> {
  return client.request(`${articlePath(groupId)}/sub-items`, { method: 'PUT', body: { rows }, schema: articleSchema })
}

/** "Losmaken" (no target) or "Verplaatsen" (to another group with a value of one of its options) of a sub-article. */
export function detachSubItem(id: string, client: ApiClient = api): Promise<Article> {
  return client.request(`${articlePath(id)}/regroup`, { method: 'POST', body: {}, schema: articleSchema })
}

/** Replaces the old numbers (search names) of an article. */
/** Gives an article another code (admin only); the old code stays searchable as old number and open documents follow. */
export function changeArticleCode(id: string, code: string, client: ApiClient = api): Promise<Article> {
  return client.request(`${articlePath(id)}/change-code`, { method: 'POST', body: { code }, schema: articleSchema })
}

export function updateAliases(id: string, aliases: string[], client: ApiClient = api): Promise<Article> {
  return client.request(`${articlePath(id)}/aliases`, { method: 'PUT', body: { aliases }, schema: articleSchema })
}

export function updateArticleSuppliers(id: string, suppliers: SupplierLinkInput[], client: ApiClient = api): Promise<Article> {
  return client.request(`${articlePath(id)}/suppliers`, { method: 'PUT', body: { suppliers }, schema: articleSchema })
}

export function updatePackagings(id: string, packagings: PackagingInput[], client: ApiClient = api): Promise<Article> {
  return client.request(`${articlePath(id)}/packagings`, { method: 'PUT', body: { packagings }, schema: articleSchema })
}

export interface CodeProposalQuery {
  kindId: string
  diameter: string
  thread: string
  isGroup: boolean
}

/** The code the server would build for this kind, diameter and thread, and whether it is taken. Writes nothing. */
export function proposeCode(query: CodeProposalQuery, client: ApiClient = api): Promise<CodeProposal> {
  const params = new URLSearchParams({ sub_group_id: query.kindId, diameter: query.diameter, thread: query.thread, is_group: query.isGroup ? '1' : '0' })
  return client.request(`/api/articles/code-proposal?${params.toString()}`, { schema: codeProposalSchema })
}

export interface CategoryInput {
  name: string
  parent_id: string | null
  sort: number | null
  archived: boolean
  /** Installation time per unit in hundredths of a minute; left out = unchanged. */
  install_minutes_hundredths?: number | null
}

export function createCategory(input: CategoryInput, client: ApiClient = api): Promise<{ id: string }> {
  return client.request('/api/articles/categories', { method: 'POST', body: input, schema: idSchema })
}

export function updateCategory(id: string, input: CategoryInput, client: ApiClient = api): Promise<{ id: string }> {
  return client.request(`/api/articles/categories/${encodeURIComponent(id)}`, { method: 'PUT', body: input, schema: idSchema })
}

export function deleteCategory(id: string, client: ApiClient = api): Promise<void> {
  return client.request(`/api/articles/categories/${encodeURIComponent(id)}`, { method: 'DELETE' })
}

export interface BrandInput {
  /** Only when creating: the code never changes. */
  code?: string
  name: string
  sort: number | null
  archived: boolean
}

export function createBrand(input: BrandInput, client: ApiClient = api): Promise<{ id: string }> {
  return client.request('/api/articles/brands', { method: 'POST', body: input, schema: idSchema })
}

export function updateBrand(id: string, input: BrandInput, client: ApiClient = api): Promise<{ id: string }> {
  return client.request(`/api/articles/brands/${encodeURIComponent(id)}`, { method: 'PUT', body: input, schema: idSchema })
}

export function deleteBrand(id: string, client: ApiClient = api): Promise<void> {
  return client.request(`/api/articles/brands/${encodeURIComponent(id)}`, { method: 'DELETE' })
}

export interface KindInput {
  /** Only when creating, like the brand: code and brand never change. */
  code?: string
  brand_id?: string | null
  name: string
  sort: number | null
  archived: boolean
}

export function createKind(input: KindInput, client: ApiClient = api): Promise<{ id: string }> {
  return client.request('/api/articles/kinds', { method: 'POST', body: input, schema: idSchema })
}

export function updateKind(id: string, input: KindInput, client: ApiClient = api): Promise<{ id: string }> {
  return client.request(`/api/articles/kinds/${encodeURIComponent(id)}`, { method: 'PUT', body: input, schema: idSchema })
}

export function deleteKind(id: string, client: ApiClient = api): Promise<void> {
  return client.request(`/api/articles/kinds/${encodeURIComponent(id)}`, { method: 'DELETE' })
}

export function createUnit(name: string, client: ApiClient = api): Promise<{ id: string; name: string }> {
  return client.request('/api/articles/units', { method: 'POST', body: { name }, schema: z.object({ id: z.guid(), name: z.string() }) })
}

export function deleteUnit(id: string, client: ApiClient = api): Promise<void> {
  return client.request(`/api/articles/units/${encodeURIComponent(id)}`, { method: 'DELETE' })
}

export function fetchPriceSettings(client: ApiClient = api): Promise<PriceSettings> {
  return client.request('/api/articles/price-settings', { schema: priceSettingsSchema })
}

/** Saves default, rounding and the factor lists (replaced); the server reprices at once and says how many changed. */
export function updatePriceSettings(input: PriceSettingsInput, client: ApiClient = api): Promise<PriceSettings> {
  return client.request('/api/articles/price-settings', { method: 'PUT', body: input, schema: priceSettingsSchema })
}

/** Where a factor comes from, in Dutch for the screen. */
export const FACTOR_SOURCES: Record<string, string> = {
  artikel: 'eigen factor van het artikel',
  leverancier: 'voorkeursleverancier',
  categorie: 'categorie',
  standaard: 'standaardfactor',
}

/** The categories as a tree path, "Beregening › Sproeiers › Rotors", for lists and dropdowns. */
export function categoryLabels(categories: readonly Category[]): Map<string, string> {
  const byId = new Map(categories.map((category) => [category.id, category]))
  const labels = new Map<string, string>()
  for (const category of categories) {
    const parts = [category.name]
    let parent = category.parent_id === null ? undefined : byId.get(category.parent_id)
    while (parent !== undefined) {
      parts.unshift(parent.name)
      parent = parent.parent_id === null ? undefined : byId.get(parent.parent_id)
    }
    labels.set(category.id, parts.join(' › '))
  }
  return labels
}

/** The categories in tree order: every category followed by the ones below it, each level by sort and name. */
export function categoryTreeOrder<T extends Pick<Category, 'id' | 'parent_id' | 'sort' | 'name'>>(categories: readonly T[]): T[] {
  const children = new Map<string | null, T[]>()
  for (const category of categories) {
    const siblings = children.get(category.parent_id) ?? []
    siblings.push(category)
    children.set(category.parent_id, siblings)
  }
  for (const siblings of children.values()) {
    siblings.sort((left, right) => left.sort - right.sort || left.name.localeCompare(right.name, 'nl'))
  }
  const ordered: T[] = []
  const seen = new Set<string>()
  const visit = (parentId: string | null): void => {
    for (const category of children.get(parentId) ?? []) {
      if (seen.has(category.id)) continue
      seen.add(category.id)
      ordered.push(category)
      visit(category.id)
    }
  }
  visit(null)
  // A category whose parent is missing still shows, at the end.
  return [...ordered, ...categories.filter((category) => !seen.has(category.id))]
}

/** First data of the Artikelen screen: the first page and the catalogue (filters, KPI's) together. */
export const articlesPreload = preloaded(() => Promise.all([fetchArticles({ perPage: ARTICLE_LIST_PAGE_SIZE }), fetchCatalogue()]))

/** First data of the Indeling and Artikel screens: the catalogue. */
export const cataloguePreload = preloaded(() => fetchCatalogue())

/** First data of the Prijsfactor screen: the settings and the catalogue (names of categories and suppliers). */
export const priceSettingsPreload = preloaded(() => Promise.all([fetchPriceSettings(), fetchCatalogue()]))

export const BULK_ARTICLE_ACTIONS = ['archive', 'restore', 'set'] as const
export type BulkArticleAction = (typeof BULK_ARTICLE_ACTIONS)[number]

const bulkArticlesResultSchema = z.object({
  action: z.enum(BULK_ARTICLE_ACTIONS),
  done: z.int().check(z.nonnegative()),
  /** Articles that were left alone, with the reason. */
  blocked: z.array(z.object({ id: z.string(), code: z.string(), name: z.string(), reason: z.string() })),
})
export type BulkArticlesResult = z.infer<typeof bulkArticlesResultSchema>

/**
 * What a bulk `set` changes: a field that is absent stays as it is. `brand_clear` and `promo_clear` remove the brand or
 * the temporary price change; `promo.percent` is signed (-15 = 15% lower).
 */
export interface BulkArticleChanges {
  category_id?: string | null
  unit?: string
  stock_managed?: boolean
  stock_display?: string
  stock_display_days?: number
  stock_display_days_min?: number
  supplier_delivers?: boolean
  phase_out?: boolean
  brand?: string
  brand_clear?: boolean
  promo?: { percent: number; from?: string; until?: string }
  promo_clear?: boolean
  shipping_class_id?: string
  /** The class follows the article group or category again. */
  shipping_class_clear?: boolean
}

/** Archives, restores or changes up to 500 articles at once; the server says which ones it left alone. */
export function bulkArticles(action: BulkArticleAction, ids: readonly string[], changes: BulkArticleChanges = {}, client: ApiClient = api): Promise<BulkArticlesResult> {
  return client.request('/api/articles/bulk', { method: 'POST', body: { action, ids, ...changes }, schema: bulkArticlesResultSchema })
}

const bulkArticlesPreviewSchema = z.object({
  action: z.enum(BULK_ARTICLE_ACTIONS),
  changing: z.int().check(z.nonnegative()),
  blocked: z.array(z.object({ id: z.string(), code: z.string(), name: z.string(), reason: z.string() })),
  /** Only when "Uitlopend" is switched on: how many go to the archive at once, open purchase orders and composed products. */
  phase_out: z.optional(z.nullable(z.object({ no_stock: z.int(), purchase_orders: z.array(z.string()), used_in: z.array(z.string()) }))),
  /** The first articles with old and new value per changed field; `changing` counts all of them. */
  rows: z.array(z.object({
    id: z.string(),
    code: z.string(),
    name: z.string(),
    fields: z.array(z.object({ field: z.string(), before: z.unknown(), after: z.unknown() })),
  })),
})
export type BulkArticlesPreview = z.infer<typeof bulkArticlesPreviewSchema>

/** What the same call would do, without writing anything: the check step of the bulk dialog. */
export function previewBulkArticles(action: BulkArticleAction, ids: readonly string[], changes: BulkArticleChanges = {}, client: ApiClient = api): Promise<BulkArticlesPreview> {
  return client.request('/api/articles/bulk', { method: 'POST', body: { action, ids, preview: true, ...changes }, schema: bulkArticlesPreviewSchema })
}

/** `add` keeps the suppliers that are there, `replace` takes the place of the preferred one (Melding: TAK-0673). */
export type BulkSupplierMode = 'add' | 'replace'

const supplierNamesSchema = z.array(z.object({ name: z.string(), preferred: z.boolean() }))
const bulkSupplierPreviewSchema = z.object({
  changing: z.int(),
  unchanged: z.int(),
  rows: z.array(z.object({
    id: z.string(),
    code: z.string(),
    name: z.string(),
    before: supplierNamesSchema,
    after: supplierNamesSchema,
    sale: z.nullable(z.object({ before: z.nullable(z.int()), after: z.nullable(z.int()) })),
  })),
})
export type BulkSupplierPreview = z.infer<typeof bulkSupplierPreviewSchema>

/** What linking this supplier to the articles would change; writes nothing. */
export function previewBulkSupplier(ids: readonly string[], supplierId: string, mode: BulkSupplierMode, client: ApiClient = api): Promise<BulkSupplierPreview> {
  return client.request('/api/articles/bulk-supplier', { method: 'POST', body: { ids, supplier_id: supplierId, mode, preview: true }, schema: bulkSupplierPreviewSchema })
}

export function applyBulkSupplier(ids: readonly string[], supplierId: string, mode: BulkSupplierMode, client: ApiClient = api): Promise<{ done: number }> {
  return client.request('/api/articles/bulk-supplier', { method: 'POST', body: { ids, supplier_id: supplierId, mode }, schema: z.object({ done: z.int() }) })
}

/** Sets one picture on up to 100 articles; an existing picture is replaced. */
export function bulkSetImage(ids: readonly string[], image: File, sizes: ShopImages | null = null, client: ApiClient = api): Promise<{ done: number; unknown: number }> {
  const body = new FormData()
  for (const id of ids) body.append('ids[]', id)
  body.append('image', image)
  for (const [size, file] of Object.entries(sizes ?? {})) body.append(size, file)
  return client.request('/api/articles/bulk-image', { method: 'POST', body, schema: z.object({ done: z.int(), unknown: z.int() }) })
}

const priceOverviewRowSchema = z.object({
  id: z.string(),
  code: z.string(),
  name: z.string(),
  unit: z.string(),
  cost_price_cents: sensitiveNullable(z.number()),
  factor: z.nullable(z.string()),
  source: z.nullable(z.string()),
  sale_price_cents: sensitiveNullable(z.number()),
  new_price_cents: z.nullable(z.number()),
  margin_pct: sensitiveNullable(z.number()),
  new_margin_pct: sensitiveNullable(z.number()),
  problem: z.string(),
})
export type PriceOverviewRow = z.infer<typeof priceOverviewRowSchema>

/** Every article that follows the factor, with the price it gets and its margin; remarks first. */
export async function fetchPriceOverview(client: ApiClient = api, signal?: AbortSignal): Promise<PriceOverviewRow[]> {
  const result = await client.request('/api/articles/price-overview', { schema: z.object({ data: z.array(priceOverviewRowSchema) }), signal })
  return result.data
}

/** The same overview as an Excel file. */
export function downloadPriceOverview(client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download('/api/articles/price-overview/export')
}

const priceProposalRowSchema = z.object({
  id: z.string(),
  code: z.string(),
  name: z.string(),
  cost_cents: sensitiveNullable(z.number()),
  current_cents: z.nullable(z.number()),
  proposed_cents: z.number(),
  difference_pct: z.nullable(z.number()),
})
export type PriceProposalRow = z.infer<typeof priceProposalRowSchema>

/** "Prijzen na te kijken": factor articles whose Kostprijs × factor differs from the sale price; `truncated` when rows were left out (Melding: TAK-0165). */
export function fetchPriceProposals(client: ApiClient = api): Promise<{ data: PriceProposalRow[]; truncated: boolean }> {
  return client.request('/api/articles/price-proposals', { schema: z.object({ data: z.array(priceProposalRowSchema), truncated: z.boolean() }) })
}

/** Overnemen: the proposed price becomes the sale price of these articles; answers how many changed. */
export async function acceptPriceProposals(ids: readonly string[], client: ApiClient = api): Promise<number> {
  const result = await client.request('/api/articles/price-proposals/accept', { method: 'POST', body: { ids }, schema: z.object({ changed: z.int() }) })
  return result.changed
}

/** Negeren: the sale price stays and this proposal is hidden until the Kostprijs or factor changes again. */
export async function dismissPriceProposals(ids: readonly string[], client: ApiClient = api): Promise<number> {
  const result = await client.request('/api/articles/price-proposals/dismiss', { method: 'POST', body: { ids }, schema: z.object({ changed: z.int() }) })
  return result.changed
}
