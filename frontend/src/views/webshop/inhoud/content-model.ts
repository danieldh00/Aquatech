import { contentImageUrl, type ContentPart, type ContentView } from '@/api/webshop-content'

/**
 * The shapes the Webshop-inhoud editor works with and the small rules of the old screen
 * (hub/frontend/beheer/webshop-inhoud.js): defaults for missing fields, new rows and blocks, picture addresses,
 * the status line. The server sanitizes again on saving, so these only have to be good enough to edit.
 */

export interface Benefit { image: string, title: string, text: string }
export interface Banner { image: string, title: string, button: string, link: string }
export interface Column { title: string, group: string, codes: string }
export interface Brand { image: string, name: string }

export interface SiteContent {
  notice: { enabled: boolean, text: string, color: string }
  hero: { image: string, title: string, text: string, button: string, link: string }
  banners: { enabled: boolean, items: Banner[] }
  columns: { enabled: boolean, items: Column[] }
  benefits: { enabled: boolean, items: Benefit[] }
  brands: { enabled: boolean, title: string, items: Brand[] }
  quote: { enabled: boolean, text: string }
  business: { enabled: boolean, form: boolean, image: string, title: string, text: string, button: string, link: string }
  contact: { phone: string, email: string, kvk: string, address: string }
  footer: { about: string }
}

/** How many rows each list may have, as in the old screen. */
export const LIST_LIMITS = { banners: 4, columns: 3, benefits: 6, brands: 16 } as const
export type SiteList = keyof typeof LIST_LIMITS

type Loose = Record<string, unknown>

const asObject = (value: unknown): Loose => (value !== null && typeof value === 'object' && !Array.isArray(value) ? value as Loose : {})
const asText = (value: unknown): string => (typeof value === 'string' ? value : typeof value === 'number' ? String(value) : '')
const asList = (value: unknown): Loose[] => (Array.isArray(value) ? value.map(asObject) : [])
const asFlag = (value: unknown, fallback: boolean): boolean => (typeof value === 'boolean' ? value : fallback)
const codesText = (value: unknown): string => (Array.isArray(value) ? value.map(asText).join(', ') : asText(value))

/** The blocks as the editor needs them: every field present, lists as rows, codes as one text. */
export function siteFrom(input: Loose): SiteContent {
  const notice = asObject(input.notice)
  const hero = asObject(input.hero)
  const banners = asObject(input.banners)
  const columns = asObject(input.columns)
  const benefits = asObject(input.benefits)
  const brands = asObject(input.brands)
  const quote = asObject(input.quote)
  const business = asObject(input.business)
  const contact = asObject(input.contact)
  const footer = asObject(input.footer)
  return {
    notice: { enabled: asFlag(notice.enabled, false), text: asText(notice.text), color: asText(notice.color) || 'purple' },
    hero: { image: asText(hero.image), title: asText(hero.title), text: asText(hero.text), button: asText(hero.button), link: asText(hero.link) },
    banners: { enabled: asFlag(banners.enabled, true), items: asList(banners.items).map((item) => ({ image: asText(item.image), title: asText(item.title), button: asText(item.button), link: asText(item.link) })) },
    columns: { enabled: asFlag(columns.enabled, true), items: asList(columns.items).map((item) => ({ title: asText(item.title), group: asText(item.group), codes: codesText(item.codes) })) },
    benefits: { enabled: asFlag(benefits.enabled, true), items: asList(benefits.items).map((item) => ({ image: asText(item.image), title: asText(item.title), text: asText(item.text) })) },
    brands: { enabled: asFlag(brands.enabled, true), title: asText(brands.title), items: asList(brands.items).map((item) => ({ image: asText(item.image), name: asText(item.name) })) },
    quote: { enabled: asFlag(quote.enabled, true), text: asText(quote.text) },
    business: {
      enabled: asFlag(business.enabled, true), form: asFlag(business.form, false), image: asText(business.image), title: asText(business.title),
      text: asText(business.text), button: asText(business.button), link: asText(business.link),
    },
    contact: { phone: asText(contact.phone), email: asText(contact.email), kvk: asText(contact.kvk), address: asText(contact.address) },
    footer: { about: asText(footer.about) },
  }
}

/** The blocks the editor starts from: the draft, else the published version, else the defaults. */
export function workingSite(view: ContentView): SiteContent {
  return siteFrom(view.site.draft ?? view.site.published ?? view.defaults.site)
}

/** A new, empty row for a list; banners and brands start with the first shop picture of their kind. */
export function newRow(list: SiteList, assets: readonly string[]): Banner | Column | Benefit | Brand {
  const first = (prefix: string): string => {
    const name = assets.find((candidate) => candidate.startsWith(prefix))
    return name === undefined ? '' : `asset:${name}`
  }
  if (list === 'banners') return { image: first('banner-'), title: '', button: '', link: '' }
  if (list === 'columns') return { title: '', group: '', codes: '' }
  if (list === 'brands') return { image: first('merk-'), name: '' }
  return { image: '', title: '', text: '' }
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

export type BlockType = 'text' | 'image' | 'products' | 'faq' | 'cta'

export const BLOCK_LABELS: Record<BlockType, string> = { text: 'Tekst', image: 'Afbeelding', products: 'Artikelen', faq: 'Veelgestelde vragen', cta: 'Knop met tekst' }

export interface TextBlock { type: 'text', html: string }
export interface ImageBlock { type: 'image', image: string, alt: string, caption: string, link: string }
export interface ProductsBlock { type: 'products', title: string, mode: 'codes' | 'category', codes: string, category: string, limit: number }
export interface FaqBlock { type: 'faq', title: string, items: { topic: string, question: string, answer: string }[] }
export interface CtaBlock { type: 'cta', title: string, text: string, button: string, link: string }
export type PageBlock = TextBlock | ImageBlock | ProductsBlock | FaqBlock | CtaBlock

export interface PageFields {
  title: string
  description: string
  seoTitle: string
  blocks: PageBlock[]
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

export type PageType = 'informatie' | 'artikel' | 'landing'
export type Rubriek = 'installatiegidsen' | 'tips' | 'blog'
export type FooterColumn = 'niet' | 'kennisbank' | 'klantenservice' | 'account' | 'over-ons'

export const PAGE_TYPE_LABELS: Record<PageType, string> = { informatie: 'Informatiepagina', artikel: 'Artikel', landing: 'Landingspagina' }
export const RUBRIEK_LABELS: Record<Rubriek, string> = { installatiegidsen: 'Installatiegidsen', tips: 'Tips', blog: 'Blog' }
export const COLUMN_LABELS: Record<FooterColumn, string> = { niet: 'Niet in de voet', kennisbank: 'Kennisbank', klantenservice: 'Klantenservice', account: 'Account', 'over-ons': 'Over ons' }

/** A new, empty block of a kind. */
export function newBlock(type: BlockType): PageBlock {
  if (type === 'image') return { type, image: '', alt: '', caption: '', link: '' }
  if (type === 'products') return { type, title: '', mode: 'codes', codes: '', category: '', limit: 6 }
  if (type === 'faq') return { type, title: '', items: [{ topic: '', question: '', answer: '' }] }
  if (type === 'cta') return { type, title: '', text: '', button: '', link: '' }
  return { type: 'text', html: '' }
}

/** A stored block for the editor; an unknown kind becomes an empty text. */
export function blockFrom(input: Loose): PageBlock {
  const type = asText(input.type)
  if (type === 'image') return { type, image: asText(input.image), alt: asText(input.alt), caption: asText(input.caption), link: asText(input.link) }
  if (type === 'products') {
    const limit = Number(input.limit)
    return { type, title: asText(input.title), mode: input.mode === 'category' ? 'category' : 'codes', codes: codesText(input.codes), category: asText(input.category), limit: Number.isFinite(limit) && limit > 0 ? limit : 6 }
  }
  if (type === 'faq') return { type, title: asText(input.title), items: asList(input.items).map((item) => ({ topic: asText(item.topic), question: asText(item.question), answer: asText(item.answer) })) }
  if (type === 'cta') return { type, title: asText(input.title), text: asText(input.text), button: asText(input.button), link: asText(input.link) }
  return { type: 'text', html: asText(input.html) }
}

/** The fields of a stored page; a page with only a body gets one text block. */
export function pageFields(input: Loose): PageFields {
  const blocks = Array.isArray(input.blocks) ? asList(input.blocks).map(blockFrom) : (asText(input.body) !== '' ? [{ type: 'text' as const, html: asText(input.body) }] : [])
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

/** The page type of a stored page; pages from before the types are information pages. */
export function pageTypeOf(value: unknown): PageType {
  return value === 'artikel' || value === 'landing' ? value : 'informatie'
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
  if (slug === 'over-ons') return pageFields({ title: 'Over ons', body: view.defaults.about_body, menu: false, footer: false })
  const legal = view.defaults.legal[slug]
  if (legal) return pageFields({ title: legal.title, description: legal.description, body: legal.body, menu: false, footer: false })
  return pageFields({})
}

/** Pictures in a text block: `media:<id>` gets an address Beheer can show… */
export function bodyForEditor(html: string): string {
  return html.replace(/src="media:([0-9a-f-]{36})"/g, (_match, id: string) => `src="${contentImageUrl(id)}"`)
}

/** …and back to `media:<id>` for the server. */
export function bodyForServer(html: string): string {
  return html.replace(/src="[^"]*\/api\/webshop\/content\/images\/([0-9a-f-]{36})"/g, (_match, id: string) => `src="media:${id}"`)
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
    codes: fields.codes,
    categories: fields.categories,
    column: fields.column,
    blocks: fields.blocks.map((block) => (block.type === 'text' ? { type: 'text', html: bodyForServer(block.html) } : block)),
  }
}

/** The address of a page in the shop. */
export function pagePath(slug: string, type: PageType = 'informatie', rubriek: Rubriek = 'tips'): string {
  if (type === 'artikel') return `kennisbank/${rubriek}/${slug}/`
  if (type === 'landing') return `advies/${slug}/`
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
