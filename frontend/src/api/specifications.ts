import * as z from 'zod/mini'

import { readNumber } from '@/utils/number-input'

import { api, type ApiClient } from './http'
import { record } from './record'

/**
 * Client for the technical specifications (Melding: TAK-0160, TAK-0162), under /api/articles: the attributes of the
 * organisation, the attribute set per category (inherited down the tree, with the webshop filter settings) and the
 * values per article and sub-article. Reading needs voorraad; changing the attributes and category sets needs beheer.
 */

export const SPEC_TYPES = ['getal', 'bereik', 'keuzelijst', 'janee', 'tekst'] as const
export type SpecType = (typeof SPEC_TYPES)[number]

export const SPEC_TYPE_LABELS: Record<SpecType, string> = {
  getal: 'Getal',
  bereik: 'Bereik',
  keuzelijst: 'Keuzelijst',
  janee: 'Ja/nee',
  tekst: 'Tekst',
}

const attributeSchema = z.object({
  id: z.guid(),
  name: z.string(),
  type: z.enum(SPEC_TYPES),
  unit: z.string(),
  choices: z.array(z.string()),
  multiple: z.boolean(),
  /** Explanation behind the "?" in the webshop; empty = no "?" (Melding: TAK-0632). */
  customer_help: z.string(),
})
export type SpecAttribute = z.infer<typeof attributeSchema>

const attributeListSchema = z.object({
  attributes: z.array(z.extend(attributeSchema, {
    /** Search terms and hints for reading and looking up values; only here, never for customers (Melding: TAK-0642). */
    search_hints: z.string(),
    categories: z.int(), defaults: z.int(), articles: z.int() })),
})
export type SpecAttributeUsage = z.infer<typeof attributeListSchema>['attributes'][number]

const categoryRowSchema = z.extend(attributeSchema, {
  position: z.int(),
  required: z.boolean(),
  filter: z.boolean(),
  filter_position: z.int(),
  filter_mode: z.enum(['range', 'steps']),
  filter_step: z.nullable(z.number()),
  /** False when the row comes from a parent category. */
  own: z.boolean(),
  source_category_id: z.guid(),
  /** The default value set on this category itself; empty = none here (Melding: TAK-0629). */
  own_default: z.array(z.string()),
  /** The default that applies: of this category or of the nearest parent that has one. */
  default_values: z.array(z.string()),
})
export type CategorySpecRow = z.infer<typeof categoryRowSchema>

const categorySpecsSchema = z.object({
  category_id: z.guid(),
  attributes: z.array(categoryRowSchema),
  /** The switch "Pompcurve" of this category itself (Melding: TAK-0637). */
  pump_curve: z.boolean(),
  /** The parent category that switches it on for this one too. */
  pump_curve_from: z.nullable(z.guid()),
})
export type CategorySpecs = z.infer<typeof categorySpecsSchema>

const valuesSchema = record(z.array(z.string()))
const gridRowSchema = z.object({ id: z.guid(), code: z.string(), name: z.string(), label: z.string(),
  /** Added from a PDF: has a temporary code and stays out of the webshop until it has its own (Melding: TAK-0639). */
  new: z.boolean(), values: valuesSchema })
export type SpecGridRow = z.infer<typeof gridRowSchema>

const gridSchema = z.object({
  category_id: z.nullable(z.guid()),
  attributes: z.array(categoryRowSchema),
  /** The artikelgroep row ("Gelijk voor alle varianten"); null for a loose article. */
  group: z.nullable(gridRowSchema),
  rows: z.array(gridRowSchema),
})
export type SpecGrid = z.infer<typeof gridSchema>

export interface SpecAttributeInput {
  name: string
  type: SpecType
  unit: string
  choices: string[]
  multiple: boolean
  customer_help: string
  search_hints: string
}

export interface CategorySpecInput {
  spec_attribute_id: string
  position: number
  required: boolean
  filter: boolean
  filter_position: number
  filter_mode: 'range' | 'steps'
  filter_step: number | null
  /** The default value as typed; empty = none on this category. */
  default: string
}

/** Every attribute with in how many categories it is used, how many of those have a default value and how many articles have a value. */
export async function fetchSpecAttributes(client: ApiClient = api): Promise<SpecAttributeUsage[]> {
  return (await client.request('/api/articles/spec-attributes', { schema: attributeListSchema })).attributes
}

export function createSpecAttribute(input: SpecAttributeInput, client: ApiClient = api): Promise<SpecAttribute> {
  return client.request('/api/articles/spec-attributes', { method: 'POST', body: input, schema: attributeSchema })
}

export function updateSpecAttribute(id: string, input: SpecAttributeInput, client: ApiClient = api): Promise<SpecAttribute> {
  return client.request(`/api/articles/spec-attributes/${encodeURIComponent(id)}`, { method: 'PUT', body: input, schema: attributeSchema })
}

export function deleteSpecAttribute(id: string, client: ApiClient = api): Promise<void> {
  return client.request(`/api/articles/spec-attributes/${encodeURIComponent(id)}`, { method: 'DELETE' })
}

const rangeMergeSchema = z.object({
  merged: z.boolean(),
  /** Per article and category default what it becomes; those with a problem first, at most 1000. */
  rows: z.array(z.object({
    kind: z.enum(['category', 'article']), id: z.guid(), code: z.string(), name: z.string(), low: z.string(), high: z.string(), result: z.string(),
    /** `incomplete`: only one of the two numbers; `wrong`: the lowest is above the highest. */
    problem: z.enum(['', 'incomplete', 'wrong']),
  })),
  complete: z.int(),
  incomplete: z.int(),
  wrong: z.int(),
  /** Goes back with the confirmation, so exactly this preview is carried out. */
  fingerprint: z.string(),
})
export type SpecRangeMerge = z.infer<typeof rangeMergeSchema>

export interface SpecRangeChoice {
  low: string
  high: string
  name: string
}

/** What joining a minimum and a maximum into one range gives (Melding: TAK-0640); changes nothing. */
export function previewSpecRange(choice: SpecRangeChoice, client: ApiClient = api): Promise<SpecRangeMerge> {
  return client.request('/api/articles/spec-attributes/merge-range', { method: 'POST', body: choice, schema: rangeMergeSchema })
}

/** Carries out the preview with this fingerprint; refused (409) when a value changed since. */
export function mergeSpecRange(choice: SpecRangeChoice, fingerprint: string, client: ApiClient = api): Promise<SpecRangeMerge> {
  return client.request('/api/articles/spec-attributes/merge-range', { method: 'POST', body: { ...choice, fingerprint }, schema: rangeMergeSchema })
}

/** The effective attribute set of a category: own rows and the ones inherited from its parents. */
export function fetchCategorySpecs(categoryId: string, client: ApiClient = api): Promise<CategorySpecs> {
  return client.request(`/api/articles/categories/${encodeURIComponent(categoryId)}/specs`, { schema: categorySpecsSchema })
}

/** Replaces the own rows of a category and sets its switch "Pompcurve"; returns the effective set again. */
export function saveCategorySpecs(categoryId: string, rows: CategorySpecInput[], pumpCurve: boolean, client: ApiClient = api): Promise<CategorySpecs> {
  const path = `/api/articles/categories/${encodeURIComponent(categoryId)}/specs`
  return client.request(path, { method: 'PUT', body: { rows, pump_curve: pumpCurve }, schema: categorySpecsSchema })
}

/** The values of an article (and its sub-articles) per attribute of its category. */
export function fetchArticleSpecs(articleId: string, client: ApiClient = api): Promise<SpecGrid> {
  return client.request(`/api/articles/${encodeURIComponent(articleId)}/specs`, { schema: gridSchema })
}

/** Saves cells: article id, attribute id, the typed text (empty clears). All or nothing; returns the grid again. */
export function saveArticleSpecs(articleId: string, cells: Record<string, Record<string, string>>, client: ApiClient = api): Promise<SpecGrid> {
  return client.request(`/api/articles/${encodeURIComponent(articleId)}/specs`, { method: 'PUT', body: { cells }, schema: gridSchema })
}

const proposalSchema = z.object({
  article: z.guid(),
  attribute: z.guid(),
  /** `found` fills the field; `no_choice` is not in the list of the attribute; `row_unknown` is not clear for which article; `choose`: the user picks one of `options`. */
  status: z.enum(['found', 'no_choice', 'row_unknown', 'choose']),
  values: z.array(z.string()),
  /** The value as the source has it. */
  text: z.string(),
  /** Name of the PDF or photo, or the address of the web page. */
  source: z.string(),
  kind: z.enum(['pdf', 'foto', 'web']),
  row: z.string(),
  quote: z.string(),
  converted: z.boolean(),
  /** Why the value needs a look; empty when it is sure. */
  doubt: z.string(),
  /** The source says it about the whole series, so it also counts for variants in another part of the reading. */
  series: z.boolean(),
  /** The rows of the source that can all belong to the article, such as two motors (Melding: TAK-0641). */
  options: z.array(z.object({ label: z.string(), values: z.array(z.string()), text: z.string(), quote: z.string(), converted: z.boolean(), doubt: z.string() })),
})
export type SpecProposal = z.infer<typeof proposalSchema>
const proposalsSchema = z.object({ proposals: z.array(proposalSchema) })

/** A text on the screen that is not saved yet: the same fact then gets the same spelling (Melding: TAK-0641). */
export interface KnownSpelling {
  attribute: string
  value: string
}

/** What is filled in on the screen, per article and attribute: it tells which row of a table belongs to the article. */
export type FilledValues = Record<string, Record<string, string>>

/**
 * Lets the AI of the organisation read values for these attributes from the PDFs and photos of the article (Melding:
 * TAK-0631). Nothing is stored: the answer holds proposals for the fields.
 */
export async function readArticleSpecs(articleId: string, articles: string[], attributes: string[], known: KnownSpelling[], filled: FilledValues, client: ApiClient = api): Promise<SpecProposal[]> {
  const path = `/api/articles/${encodeURIComponent(articleId)}/documents/specs`
  return (await client.request(path, { method: 'POST', body: { articles, attributes, known, filled }, schema: proposalsSchema })).proposals
}

/** The same, from pages that the AI finds on the internet. */
export async function lookUpArticleSpecs(articleId: string, articles: string[], attributes: string[], known: KnownSpelling[], filled: FilledValues, client: ApiClient = api): Promise<SpecProposal[]> {
  const path = `/api/articles/${encodeURIComponent(articleId)}/specs/lookup`
  return (await client.request(path, { method: 'POST', body: { articles, attributes, known, filled }, schema: proposalsSchema })).proposals
}

const missingVariantSchema = z.object({
  name: z.string(),
  /** Name of the PDF. */
  source: z.string(),
  /** Why to look at it first, such as "Lijkt op …"; empty when it is clear. */
  doubt: z.string(),
})
export type MissingVariant = z.infer<typeof missingVariantSchema>
const unstockedSchema = z.object({ id: z.guid(), name: z.string() })
export type UnstockedVariant = z.infer<typeof unstockedSchema>

const pdfNumberSchema = z.object({
  number: z.string(),
  /** The type it belongs to, as the PDF writes it. */
  name: z.string(),
  /** The sub-article of that type; null when it is not in the system or not clear. */
  article: z.nullable(z.guid()),
})
export type PdfNumber = z.infer<typeof pdfNumberSchema>

const seriesVariantsSchema = z.object({
  /** Whether the main product has a PDF to read. */
  pdf: z.boolean(),
  missing: z.array(missingVariantSchema),
  unstocked: z.array(unstockedSchema),
  /** The manufacturer numbers in the PDFs (Melding: TAK-0643). */
  numbers: z.array(pdfNumberSchema),
})
export type SeriesVariants = z.infer<typeof seriesVariantsSchema>

/** The variants of the series in the PDFs of a main product that it does not have, and those that are not stocked (Melding: TAK-0639). Stores nothing. */
export function readMissingVariants(groupId: string, client: ApiClient = api): Promise<SeriesVariants> {
  return client.request(`/api/articles/${encodeURIComponent(groupId)}/documents/variants`, { method: 'POST', schema: seriesVariantsSchema })
}

/** "Toevoegen": makes the variant under the main product; returns its row in the grid. */
export async function addSeriesVariant(groupId: string, name: string, client: ApiClient = api): Promise<SpecGridRow> {
  return (await client.request(`/api/articles/${encodeURIComponent(groupId)}/series-variants`, { method: 'POST', body: { name }, schema: z.object({ row: gridRowSchema }) })).row
}

/** "Niet voeren": the variant is not reported again for this main product. */
export function unstockVariant(groupId: string, name: string, client: ApiClient = api): Promise<UnstockedVariant> {
  return client.request(`/api/articles/${encodeURIComponent(groupId)}/unstocked-variants`, { method: 'POST', body: { name }, schema: unstockedSchema })
}

/** "Toch voeren": takes "Niet voeren" back. */
export async function stockVariant(groupId: string, variantId: string, client: ApiClient = api): Promise<void> {
  await client.request(`/api/articles/${encodeURIComponent(groupId)}/unstocked-variants/${encodeURIComponent(variantId)}`, { method: 'DELETE' })
}

export interface SpecExportQuery {
  categoryId: string
  brandId?: string
  supplierId?: string
  onlyEmpty?: boolean
}

/** The specifications of a category (and below) as an Excel file to fill in. */
export function downloadSpecExport(query: SpecExportQuery, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  const params = new URLSearchParams({ category_id: query.categoryId })
  if (query.brandId) params.set('brand_id', query.brandId)
  if (query.supplierId) params.set('supplier_id', query.supplierId)
  if (query.onlyEmpty) params.set('only_empty', '1')
  return client.download(`/api/articles/specs/export?${params.toString()}`)
}

export const specImportPreviewSchema = z.object({
  rows: z.int(),
  change_count: z.int(),
  unchanged: z.int(),
  error_count: z.int(),
  /** The first 2000 changes and errors; the counts are complete. */
  changes: z.array(z.object({ code: z.string(), attribute: z.string(), old: z.string(), new: z.string() })),
  errors: z.array(z.object({ line: z.int(), code: z.string(), attribute: z.string(), message: z.string() })),
})
export type SpecImportPreview = z.infer<typeof specImportPreviewSchema>

const specImportDoneSchema = z.object({ changed: z.int(), error_count: z.int() })

/** Reads a filled-in specifications file; writes nothing. */
export function previewSpecImport(file: File, client: ApiClient = api): Promise<SpecImportPreview> {
  const form = new FormData()
  form.set('file', file)
  return client.request('/api/articles/specs/import', { method: 'POST', body: form, schema: specImportPreviewSchema })
}

/** Writes the changes of the same file (refused while it has errors). */
export function applySpecImport(file: File, client: ApiClient = api): Promise<{ changed: number; error_count: number }> {
  const form = new FormData()
  form.set('file', file)
  form.set('apply', '1')
  return client.request('/api/articles/specs/import', { method: 'POST', body: form, schema: specImportDoneSchema })
}

/** "Vermogen (kW)" for lists. */
export function attributeLabel(attribute: Pick<SpecAttribute, 'name' | 'unit'>): string {
  return attribute.unit === '' ? attribute.name : `${attribute.name} (${attribute.unit})`
}

/** Text for one stored value list: "0,37" style numbers, a range as "1800-5400", "Ja"/"Nee", choices joined with "; ". */
export function cellText(attribute: Pick<SpecAttribute, 'type'>, values: readonly string[] | undefined): string {
  if (values === undefined || values.length === 0) return ''
  if (attribute.type === 'getal') return values.map((value) => value.replace('.', ',')).join('; ')
  if (attribute.type === 'bereik') return values.map((value) => value.replace('.', ',')).join(values.some((value) => value.startsWith('-')) ? ' tot ' : '-')
  if (attribute.type === 'janee') return values.map((value) => (value === 'ja' ? 'Ja' : value === 'nee' ? 'Nee' : value)).join('; ')
  return values.join('; ')
}

/** Is this the horsepower attribute that may be filled from the kW value (×1,36)? */
export function isHorsepower(attribute: Pick<SpecAttribute, 'type' | 'unit'>): boolean {
  return attribute.type === 'getal' && attribute.unit.trim().toLowerCase() === 'pk'
}

/** Horsepower from kilowatt, two decimals, Dutch comma; empty for text that is not a number. */
export function horsepowerFromKw(kwText: string): string {
  const kw = readNumber(kwText)
  if (kw === null || kw === undefined) return ''
  return (Math.round(Number(kw) * 1.36 * 100) / 100).toString().replace('.', ',')
}
