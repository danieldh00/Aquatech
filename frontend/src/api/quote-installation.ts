import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'
import { record } from './record'
import { sensitiveNullable, sensitiveNumber } from './sensitive'

/**
 * The Installatie side of a quote (ADR 0172): posts with their parts, labour, travel, the internal crew, what still
 * waits in "Nog in te delen", and the installation templates. Every amount, hour and total comes from the server.
 * Quantities are decimal text, money is whole cents, minutes are whole numbers in hundredths of a minute.
 */

export const QUOTE_KINDS = ['handel', 'installatie'] as const
export type QuoteKind = (typeof QUOTE_KINDS)[number]
/** What a quote is until the customer or the user says otherwise. */
export const DEFAULT_KIND: QuoteKind = 'handel'
export const QUOTE_KIND_LABELS: Record<QuoteKind, string> = { handel: 'Handel', installatie: 'Installatie' }
/** The versions of a layout or text that exists per kind of sale (ADR 0175). */
export const QUOTE_KIND_OPTIONS = QUOTE_KINDS.map((value) => ({ value, label: QUOTE_KIND_LABELS[value] }))

/** The filter Soort of the lists of quotes, orders, work orders and invoices (Melding: TAK-0360). */
export const KIND_FILTERS: { value: QuoteKind | ''; label: string }[] = [
  { value: '', label: 'Alle soorten' },
  ...QUOTE_KINDS.map((kind) => ({ value: kind, label: QUOTE_KIND_LABELS[kind] })),
]

export const POST_KINDS = ['materiaal_werk', 'werk'] as const
export type PostKind = (typeof POST_KINDS)[number]
export const POST_KIND_LABELS: Record<PostKind, string> = { materiaal_werk: 'Materiaal en werk', werk: 'Alleen werk' }

export const SITUATION_LABELS: Record<string, string> = { gazon: 'Gazon', border: 'Border', bestrating: 'Bestrating', anders: 'Anders' }
export const TEMPLATE_UNITS = ['zone', 'stuk', 'm', 'm²', 'dag', 'klus'] as const

/** The line the server makes for travel costs as a separate line; the editor never holds it. */
export const TRAVEL_KEY = 'reiskosten'
/** The line the quote makes itself for the labour of loose material lines (Melding: TAK-0362). */
export const LOOSE_LABOUR_KEY = 'arbeid-materiaal'

export const partSchema = z.object({
  key: z.string(),
  kind: z.enum(['artikel', 'kosten', 'arbeid']),
  article_id: z.nullable(z.string()),
  code: z.nullable(z.string()),
  description: z.string(),
  quantity: z.string(),
  unit: z.nullable(z.string()),
  unit_price_cents: sensitiveNumber(),
  price_manual: z.boolean(),
  minutes_hundredths: z.nullable(z.int()),
  time_manual: z.boolean(),
  note: z.nullable(z.string()),
  plan_key: z.nullable(z.string()),
  /** The combination and choice field this part fills in, with the quantity for one unit (Melding: TAK-0367). */
  row: z._default(z.nullable(z.string()), null),
  choice: z._default(z.nullable(z.string()), null),
  per_unit_hundredths: z._default(z.nullable(z.int()), null),
  /** Left out when the customer sees the contents of the post (Melding: TAK-0410). */
  hidden: z._default(z.boolean(), false),
  /** Prepared in the workshop (Melding: TAK-0417): for the work order only, it calculates nothing. */
  prefab: z._default(z.boolean(), false),
})
export type Part = z.infer<typeof partSchema>

/** A choice field of a template: choose from a category or a list of articles, with a default and a quantity per unit. */
const choiceSchema = z.object({
  key: z.string(),
  name: z.string(),
  category_id: z.nullable(z.string()),
  article_ids: z.array(z.string()),
  default_article_id: z.nullable(z.string()),
  quantity_hundredths: z.int(),
})
export type Choice = z.infer<typeof choiceSchema>
const choicesShape = { choices: z._default(z.array(choiceSchema), []), time_choice: z._default(z.nullable(z.string()), null) }

export const postSchema = z.object({
  kind: z.enum(POST_KINDS),
  situation: z.nullable(z.string()),
  situation_text: z.nullable(z.string()),
  quantity: z.nullable(z.string()),
  unit: z.nullable(z.string()),
  unit_minutes_hundredths: z.nullable(z.int()),
  expected_minutes_hundredths: z.nullable(z.int()),
  expected_basis_hundredths: z.nullable(z.int()),
  reason: z.nullable(z.string()),
  amount_cents: sensitiveNullable(z.int()),
  links: z.array(z.string()),
  parts: z.array(partSchema),
  ...choicesShape,
  rows: z._default(z.array(z.object({ key: z.string(), quantity_hundredths: z.int() })), []),
  show_contents: z._default(z.boolean(), false),
})
export type Post = z.infer<typeof postSchema>

/** `labour_cents`, `total_cents`: the labour of a part of a post at the hourly rate, and its amount with that labour (Melding: TAK-0361); a quote from before that has none. */
const partCalcSchema = z.object({ amount_cents: sensitiveNumber(), minutes_hundredths: z.int(), labour_cents: z.optional(z.int()), total_cents: z.optional(z.int()) })
const partCalcsSchema = record(partCalcSchema)

export const postCalcSchema = z.object({
  normal_minutes_hundredths: z.int(),
  expected_minutes_hundredths: z.int(),
  material_cents: sensitiveNumber(),
  labour_cents: sensitiveNumber(),
  correction_cents: sensitiveNumber(),
  other_cents: sensitiveNumber(),
  calculated_cents: sensitiveNumber(),
  /** Labour that belongs to no part: a time per unit, or linked material lines. */
  other_labour_cents: z.optional(z.int()),
  /** Typed hours, the correction, a typed amount and rounding: with the parts it adds up to the post. */
  difference_cents: z.optional(z.int()),
  missing: z.int(),
  parts: partCalcsSchema,
  /** Material, costs and hours per combination. */
  rows: z._default(partCalcsSchema, {}),
})
export type PostCalc = z.infer<typeof postCalcSchema>

/** What the customer reads of the contents of a post: never a price or a time. The server decides what is in it. */
export const postContentSchema = z.object({ quantity: z.string(), unit: z.nullable(z.string()), name: z.string() })
export type PostContent = z.infer<typeof postContentSchema>

/** What an Installatie quote adds to a line, in the quote and in the preview. */
export const lineWorkShape = {
  base_unit_price_cents: z.optional(z.int()),
  minutes_hundredths: z.optional(z.nullable(z.int())),
  time_manual: z.optional(z.boolean()),
  prefab: z.optional(z.boolean()),
  post: z.optional(z.nullable(postSchema)),
  calc: z.optional(z.nullable(postCalcSchema)),
  contents: z._default(z.array(postContentSchema), []),
}

export const helperSchema = z.object({ key: z.string(), name: z.string(), cost_rate_cents: sensitiveNumber(), tempo_pct: z.int(), days: z.nullable(z.int()) })
export type Helper = z.infer<typeof helperSchema>
const companySchema = z.object({
  key: z.string(), name: z.string(), hourly: z.boolean(), amount_cents: sensitiveNumber(), hours_hundredths: z.int(), travel_cents: sensitiveNumber(),
})
export type Company = z.infer<typeof companySchema>
const crewSchema = z.object({ helpers: z.array(helperSchema), companies: z.array(companySchema) })

const crewResultSchema = z.object({
  days: z.int(),
  lead_minutes_hundredths: z.int(),
  helper_minutes_hundredths: z.int(),
  labour_cost_cents: sensitiveNumber(),
  travel_cost_cents: sensitiveNumber(),
  company_cost_cents: sensitiveNumber(),
  cost_cents: sensitiveNumber(),
  price_cents: sensitiveNumber(),
  margin_cents: sensitiveNumber(),
})

const travelResultSchema = z.object({
  amount_cents: sensitiveNumber(),
  days: z.int(),
  vans: z.int(),
  installers: z.int(),
  km_hundredths: z.int(),
  minutes_hundredths: z.int(),
  km_rate_cents: sensitiveNumber(),
  hour_rate_cents: sensitiveNumber(),
  km_cents: sensitiveNumber(),
  hours_cents: sensitiveNumber(),
})

const resultSchema = z.object({
  hourly_rate_cents: sensitiveNumber(),
  /** Labour of material lines that no labour post links; the quote has a line of its own for it. */
  loose: z._default(z.nullable(z.object({ amount_cents: sensitiveNumber(), minutes_hundredths: z.int() })), null),
  normal_minutes_hundredths: z.int(),
  expected_minutes_hundredths: z.int(),
  labour_cents: sensitiveNumber(),
  missing: z.int(),
  km_rate_missing: z.boolean(),
  unplaced: z.object({ count: z.int(), amount_cents: sensitiveNumber(), minutes_hundredths: z.int(), parts: partCalcsSchema }),
  travel: travelResultSchema,
  /** Internal cost of the job: left out for whoever may not see the nacalculatie. */
  own_crew_result: z.optional(crewResultSchema),
  crew_prices: z.optional(z.array(z.object({ installers: z.int(), days: z.int(), price_cents: sensitiveNumber() }))),
  /** The time on site and the travel of the job, for the planning only (Melding: TAK-0411, TAK-0417). */
  planning: z._default(z.nullable(z.object({
    onsite_minutes_hundredths: z.int(), travel_minutes_hundredths: z.int(), total_minutes_hundredths: z.int(), days: z.int(), installers: z.int(),
  })), null),
})
export type InstallationResult = z.infer<typeof resultSchema>

const travelSchema = z.object({
  mode: z.enum(['verdelen', 'regel', 'niet']),
  km_hundredths: z.nullable(z.int()),
  minutes_hundredths: z.nullable(z.int()),
  manual: z.boolean(),
  installers: z.nullable(z.int()),
  days: z.nullable(z.int()),
  vans: z.nullable(z.int()),
})

export const installationSchema = z.object({
  hourly_rate_cents: sensitiveNullable(z.int()),
  correction_bp: z.int(),
  workshop_minutes_hundredths: z._default(z.nullable(z.int()), null),
  travel: travelSchema,
  own_crew: z.optional(crewSchema),
  unplaced: z.array(partSchema),
  result: z.nullable(resultSchema),
})
export type Installation = z.infer<typeof installationSchema>

export interface DraftInstallation {
  hourly_rate_cents: number | null
  correction_bp: number
  workshop_minutes_hundredths: number | null
  travel: z.infer<typeof travelSchema>
  own_crew?: z.infer<typeof crewSchema>
  unplaced: Part[]
}

// --- Installation templates (Beheer > Installatiesjablonen) ---

export const installationTemplateSchema = z.object({
  id: z.string(),
  name: z.string(),
  kind: z.enum(POST_KINDS),
  unit: z.string(),
  unit_minutes_hundredths: z.nullable(z.int()),
  unit_amount_cents: sensitiveNullable(z.int()),
  parts: z.array(partSchema),
  show_contents: z._default(z.boolean(), false),
  ...choicesShape,
})
export type InstallationTemplate = z.infer<typeof installationTemplateSchema>

const base = '/api/quotes/installation-templates'
const templatesSchema = z.object({ templates: z.array(installationTemplateSchema), categories: z._default(z.array(z.object({ id: z.string(), name: z.string() })), []) })

export async function fetchInstallationTemplates(client: ApiClient = api): Promise<InstallationTemplate[]> {
  return (await client.request(base, { schema: templatesSchema })).templates
}

/** The templates with the article categories a choice field can use. */
export const installationTemplatesPreload = preloaded(() => api.request(base, { schema: templatesSchema }))

/** Saves one template (right `instellingen.bewerken`); without an id it is a new one. Answers the new list. */
export async function saveInstallationTemplate(template: Omit<InstallationTemplate, 'id'> & { id: string | null }, client: ApiClient = api): Promise<InstallationTemplate[]> {
  return (await client.request(base, { method: 'PUT', body: { template }, schema: templatesSchema })).templates
}

export async function deleteInstallationTemplate(id: string, client: ApiClient = api): Promise<InstallationTemplate[]> {
  return (await client.request(`${base}/${encodeURIComponent(id)}`, { method: 'DELETE', schema: templatesSchema })).templates
}

/** The post of a template for a number of units, with the prices of the customer. */
export function postFromTemplate(id: string, input: { quantity: string; customer_id: string | null }, client: ApiClient = api): Promise<{ name: string; post: Post }> {
  return client.request(`${base}/${encodeURIComponent(id)}/post`, { method: 'POST', body: input, schema: z.object({ name: z.string(), post: postSchema }) })
}

// --- Articles on a quote ---

const factSchema = z.object({
  id: z.string(),
  code: z.string(),
  name: z.string(),
  unit: z.string(),
  unit_price_cents: sensitiveNumber(),
  vat_rate: z.int(),
  minutes_hundredths: z.nullable(z.int()),
  category: z.nullable(z.string()),
  /** Free stock in whole units; null without the right to see stock. */
  stock: z._default(z.nullable(z.int()), null),
})
export type ArticleFact = z.infer<typeof factSchema>

/** `fits`: the articles of the field the time depends on that have a "Past bij" link with this one. */
const optionSchema = z.extend(factSchema, { fits: z.array(z.string()) })
export type ChoiceOption = z.infer<typeof optionSchema>

/** What can be chosen per choice field, by its key, at the price of the customer. */
export async function fetchChoiceOptions(choices: Choice[], timeChoice: string | null, customerId: string | null, client: ApiClient = api): Promise<Map<string, ChoiceOption[]>> {
  const answer = await client.request('/api/quotes/installation-choices', {
    method: 'POST', body: { choices, time_choice: timeChoice, customer_id: customerId }, schema: z.object({ data: z.array(z.object({ key: z.string(), options: z.array(optionSchema) })) }),
  })
  return new Map(answer.data.map((field) => [field.key, field.options]))
}

/** Price for this customer and kind of quote, installation time and main category of articles, per article id. */
export async function fetchArticleFacts(ids: string[], customerId: string | null, kind: QuoteKind, client: ApiClient = api): Promise<Map<string, ArticleFact>> {
  if (ids.length === 0) return new Map()
  const answer = await client.request('/api/quotes/article-facts', {
    method: 'POST', body: { article_ids: [...new Set(ids)], customer_id: customerId, kind }, schema: z.object({ data: z.array(factSchema) }),
  })
  return new Map(answer.data.map((fact) => [fact.id, fact]))
}

/** Keeps a typed time as the default of the article: without `replace` only when the article had none. */
export async function saveArticleTime(articleId: string, minutesHundredths: number, replace: boolean, client: ApiClient = api): Promise<boolean> {
  const answer = await client.request(`/api/quotes/article-times/${encodeURIComponent(articleId)}`, {
    method: 'PUT', body: { minutes_hundredths: minutesHundredths, replace }, schema: z.object({ saved: z.boolean() }),
  })
  return answer.saved
}

const travelTimeSchema = z.object({ travel: z.nullable(z.object({ km_hundredths: z.int(), minutes_hundredths: z.int() })), message: z.string() })

/** Kilometres and minutes by road, there and back; `travel` is null with a reason when it cannot be looked up. */
export function fetchTravelTime(address: string, client: ApiClient = api): Promise<z.infer<typeof travelTimeSchema>> {
  return client.request('/api/quotes/travel-time', { method: 'POST', body: { address }, schema: travelTimeSchema })
}

const changesSchema = z.object({ changes: z.array(z.object({ plan_key: z.string(), description: z.string(), unit: z.nullable(z.string()), before: z.string(), after: z.string() })) })
export type PlanChange = z.infer<typeof changesSchema>['changes'][number]

/** What changed in the plan since the quote took it over. */
export async function fetchPlanChanges(quoteId: string, client: ApiClient = api): Promise<PlanChange[]> {
  return (await client.request(`/api/quotes/${encodeURIComponent(quoteId)}/plan-update`, { schema: changesSchema })).changes
}
