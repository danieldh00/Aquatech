import { contentImageUrl, type ContentPart, type ContentView } from '@/api/webshop-content'

/**
 * The shapes of Beheer > Webshop-inhoud and their small rules: defaults for missing fields, picture addresses, the status
 * line, page addresses. The server sanitizes again on saving, so these only have to be good enough to edit.
 */

/** The details of the shop that every page shows: the notice bar, the contact details and the text in the footer. */
export interface SiteContent {
  notice: { enabled: boolean, text: string, color: string }
  contact: { phone: string, email: string, kvk: string, address: string }
  footer: { about: string }
}

type Loose = Record<string, unknown>

const asObject = (value: unknown): Loose => (value !== null && typeof value === 'object' && !Array.isArray(value) ? value as Loose : {})
const asText = (value: unknown): string => (typeof value === 'string' ? value : typeof value === 'number' ? String(value) : '')
const asList = (value: unknown): Loose[] => (Array.isArray(value) ? value.map(asObject) : [])
const asFlag = (value: unknown, fallback: boolean): boolean => (typeof value === 'boolean' ? value : fallback)
/** Codes from a list, or from a text with commas or lines between them. */
export const asCodes = (value: unknown): string[] => (Array.isArray(value) ? value.map(asText).filter((code) => code !== '') : asText(value).split(/[,;\n]+/).map((code) => code.trim()).filter((code) => code !== ''))
const codesText = (value: unknown): string => (Array.isArray(value) ? value.map(asText).join(', ') : asText(value))

/** The shop details as the form needs them: every field present. */
export function siteFrom(input: Loose): SiteContent {
  const notice = asObject(input.notice)
  const contact = asObject(input.contact)
  const footer = asObject(input.footer)
  return {
    notice: { enabled: asFlag(notice.enabled, false), text: asText(notice.text), color: asText(notice.color) || 'purple' },
    contact: { phone: asText(contact.phone), email: asText(contact.email), kvk: asText(contact.kvk), address: asText(contact.address) },
    footer: { about: asText(footer.about) },
  }
}

/** The details the form starts from: the draft, else the published version, else the defaults. */
export function workingSite(view: ContentView): SiteContent {
  return siteFrom(view.site.draft ?? view.site.published ?? view.defaults.site)
}

/** The address of a picture reference (`asset:<file>` of the shop or `media:<id>` uploaded) for showing in Beheer. */
export function imageUrl(reference: string): string {
  const [kind, name] = reference.split(':', 2)
  if (kind === 'asset' && name) return `/assets/${encodeURIComponent(name)}`
  return kind === 'media' && name ? contentImageUrl(name) : ''
}

/** Date and time in Dutch, Amsterdam time; – without a moment. */
export function when(iso: string | null): string {
  return iso === null ? '–' : new Date(iso).toLocaleString('nl-NL', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Europe/Amsterdam' })
}

/** The status line of a part: live or draft, when published, and whether unpublished changes exist. */
export function partStatus(part: Pick<ContentPart, 'has_draft' | 'published_at' | 'is_default'> & { isNew?: boolean }): { live: boolean, text: string } {
  const text = part.published_at !== null
    ? `Gepubliceerd op ${when(part.published_at)}`
    : (part.is_default && part.isNew !== true ? 'Nog niet aangepast: de shop toont de standaardtekst' : 'Nog niet gepubliceerd')
  return { live: !part.has_draft && (part.published_at !== null || (part.is_default && part.isNew !== true)), text }
}

/* ---------- pages ---------- */

export interface PageFields {
  title: string
  description: string
  seoTitle: string
  /** The blocks as they are stored (the live editor reads them, editor-blocks.ts). */
  blocks: Loose[]
  menu: boolean
  footer: boolean
  order: number
  type: PageType
  rubriek: Rubriek
  intro: string
  cover: string
  publishedOn: string
  codes: string
  categories: string
  column: FooterColumn
}

export type PageType = 'informatie' | 'artikel' | 'landing' | 'plaats' | 'sjabloon'
/** The kinds an admin chooses for a page; a place and the template of the places keep their kind. */
export const CHOOSABLE_TYPES = ['informatie', 'artikel', 'landing'] as const satisfies readonly PageType[]
/** The page that holds the template of all place pages (ADR 0178). */
export const TEMPLATE_SLUG = 'plaatspagina-sjabloon'
export type Rubriek = 'installatiegidsen' | 'tips' | 'blog'
export type FooterColumn = 'niet' | 'kennisbank' | 'klantenservice' | 'account' | 'over-ons'

export const PAGE_TYPE_LABELS: Record<PageType, string> = { informatie: 'Informatiepagina', artikel: 'Artikel', landing: 'Landingspagina', plaats: 'Plaatspagina', sjabloon: 'Sjabloon plaatspagina' }
export const RUBRIEK_LABELS: Record<Rubriek, string> = { installatiegidsen: 'Installatiegidsen', tips: 'Tips', blog: 'Blog' }
export const COLUMN_LABELS: Record<FooterColumn, string> = { niet: 'Niet in de voet', kennisbank: 'Kennisbank', klantenservice: 'Klantenservice', account: 'Account', 'over-ons': 'Over ons' }

/** The fields of a stored page; a page with only a body gets one text block. */
export function pageFields(input: Loose): PageFields {
  const blocks = Array.isArray(input.blocks) ? asList(input.blocks) : (asText(input.body) !== '' ? [{ type: 'text', html: asText(input.body) }] : [])
  const order = Number(input.order)
  return {
    title: asText(input.title),
    description: asText(input.description),
    seoTitle: asText(input.seoTitle),
    blocks,
    menu: input.menu === true,
    footer: input.footer !== false,
    order: Number.isFinite(order) && input.order !== undefined && input.order !== null ? order : 100,
    type: pageTypeOf(input.type),
    rubriek: input.rubriek === 'installatiegidsen' || input.rubriek === 'blog' ? input.rubriek : 'tips',
    intro: asText(input.intro),
    cover: asText(input.cover),
    publishedOn: asText(input.publishedOn),
    codes: codesText(input.codes),
    categories: codesText(input.categories),
    column: columnOf(input),
  }
}

/** The most articles and categories that the server links to a page (SaveShopPageRequest). */
export const MAX_LINKED_PRODUCTS = 12
export const MAX_LINKED_CATEGORIES = 6

/** The page type of a stored page; pages from before the types are information pages. */
export function pageTypeOf(value: unknown): PageType {
  return typeof value === 'string' && value in PAGE_TYPE_LABELS ? value as PageType : 'informatie'
}

/** The footer column of a stored page: the column, else the old footer flag (on = Over ons). */
function columnOf(input: Loose): FooterColumn {
  const column = asText(input.column)
  if (column in COLUMN_LABELS) return column as FooterColumn
  return pageTypeOf(input.type) === 'informatie' && input.footer !== false ? 'over-ons' : 'niet'
}

/** The fields a page starts with: stored, else the default About us or legal page, else empty. */
export function startFields(view: ContentView, slug: string): PageFields {
  const stored = view.pages.find((page) => page.slug === slug)
  const saved = stored?.draft ?? stored?.published
  if (saved) return pageFields(saved)
  if (slug === TEMPLATE_SLUG) return pageFields(view.defaults.place_template ?? {})
  if (slug === 'over-ons') return pageFields({ title: 'Over ons', body: view.defaults.about_body, menu: false, footer: false })
  const legal = view.defaults.legal[slug]
  if (legal) return pageFields({ title: legal.title, description: legal.description, body: legal.body, menu: false, footer: false })
  return pageFields({})
}

/**
 * The html of a text block for the server: own pictures by their name (`media:<id>`) again. On the page they have the
 * address of the shop (`/media/<id>`), one that was just put in has the address of Beheer.
 */
export function bodyForServer(html: string): string {
  return html.replace(/src="[^"]*\/(?:media|api\/webshop\/content\/images)\/([0-9a-f-]{36})"/g, (_match, id: string) => `src="media:${id}"`)
}

/** A page as the server expects it. */
export function pageForServer(fields: PageFields): Record<string, unknown> {
  return {
    title: fields.title,
    description: fields.description,
    seoTitle: fields.seoTitle,
    menu: fields.menu,
    footer: fields.column !== 'niet',
    order: fields.order,
    type: fields.type,
    rubriek: fields.rubriek,
    intro: fields.intro,
    cover: fields.cover,
    publishedOn: fields.publishedOn,
    codes: asCodes(fields.codes),
    categories: asCodes(fields.categories),
    column: fields.column,
    blocks: fields.blocks,
  }
}

/** The address of a page in the shop. */
export function pagePath(slug: string, type: PageType = 'informatie', rubriek: Rubriek = 'tips'): string {
  if (type === 'artikel') return `kennisbank/${rubriek}/${slug}/`
  if (type === 'landing') return `advies/${slug}/`
  if (type === 'plaats') return `beregening/${slug}/`
  if (type === 'sjabloon') return 'beregening/'
  return slug === 'over-ons' ? 'over-ons/' : `pagina/${slug}/`
}

/** All categories of the menu tree (draft, else published, else default) as a flat list with indentation. */
export function categoryChoices(view: ContentView): { slug: string, label: string }[] {
  const roots = asList(asObject(view.menu.draft ?? view.menu.published ?? view.defaults.menu).roots)
  const list: { slug: string, label: string }[] = []
  const walk = (node: Loose, depth: number): void => {
    const slug = asText(node.slug)
    if (slug !== '') list.push({ slug, label: `${'– '.repeat(depth)}${asText(node.name)}` })
    asList(node.children).forEach((child) => { walk(child, depth + 1) })
  }
  roots.forEach((root) => { walk(root, 0) })
  return list
}

/** A slug as typed: lower case, as the server checks it. */
export const SLUG_PATTERN = /^[a-z0-9][a-z0-9-]{1,58}[a-z0-9]$/
