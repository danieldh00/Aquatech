import type { ContentView } from '@/api/webshop-content'
import type { BlockContent, BlockLook } from '@/shop/model'

import { asCodes, bodyForServer } from '../content-model'
import type { IconName } from './icons'

/**
 * The blocks of the live page editor (ADR 0177): per kind its name, its place in the list, the fields of the settings
 * panel and what a new one starts with. The server cleans every block again (BlockSanitizer), with the same limits.
 */

export type Loose = Record<string, unknown>

export type BlockType =
  | 'text' | 'image' | 'products' | 'faq' | 'cta'
  | 'hero' | 'assortment' | 'planner' | 'popular' | 'banners' | 'product-columns' | 'benefits' | 'brands' | 'quote' | 'business'
  | 'split' | 'columns' | 'space'
  | 'place-text'

/** The look of a block with every choice filled in; an empty text is the normal look. */
export interface EditorLook { bg: '' | 'wit' | 'groen' | 'navy', space: '' | 'klein' | 'ruim', pc: boolean, phone: boolean }

export interface EditorBlock { uid: number, type: BlockType, data: Loose, look: EditorLook }

/** One field of the settings panel; `key` is the field in the block. */
export type BlockField =
  | { kind: 'text' | 'area', key: string, label: string, max: number, hint?: string }
  | { kind: 'link', key: string, label: string, hint?: string }
  | { kind: 'image', key: string, label: string, optional?: boolean }
  | { kind: 'check', key: string, label: string }
  | { kind: 'choice', key: string, label: string, options: [value: string, label: string][] }
  | { kind: 'number', key: string, label: string, min: number, max: number, when?: (data: Loose) => boolean }
  | { kind: 'products', key: string, label: string, max: number, hint?: string, when?: (data: Loose) => boolean }
  | { kind: 'category' | 'group', key: string, label: string, when?: (data: Loose) => boolean }
  | { kind: 'hint', key: string, label: string }
  | { kind: 'items', key: string, label: string, one: string, max: number, fields: BlockField[], start: Loose }

export type BlockGroup = 'Sjabloon' | 'Basis' | 'Van de startpagina' | 'Nieuw'
/** The group `Sjabloon` only shows for the template of the place pages. */
export const BLOCK_GROUPS: readonly BlockGroup[] = ['Sjabloon', 'Basis', 'Van de startpagina', 'Nieuw']

interface BlockKind {
  label: string
  group: BlockGroup
  icon: IconName
  /** May get a background. */
  band?: boolean
  /** A page has it at most once. */
  once?: boolean
  fields: BlockField[]
  start: Loose
}

const title = (max = 120): BlockField => ({ kind: 'text', key: 'title', label: 'Kop', max })
const text = (max: number): BlockField => ({ kind: 'area', key: 'text', label: 'Tekst', max })
const button = (max: number, hint?: string): BlockField => ({ kind: 'text', key: 'button', label: 'Tekst op de knop', max, hint })
const link = (label = 'Knop gaat naar', hint?: string): BlockField => ({ kind: 'link', key: 'link', label, hint })
const image = (label = 'Afbeelding', optional = true): BlockField => ({ kind: 'image', key: 'image', label, optional })

export const BLOCK_KINDS: Record<BlockType, BlockKind> = {
  'place-text': {
    label: 'Eigen tekst van de plaats', group: 'Sjabloon', icon: 'pencil', once: true, start: {},
    fields: [{ kind: 'hint', key: '', label: 'Op deze plek staan de eigen blokken van elke plaats. Je vult ze in door een plaats te bewerken.' }],
  },
  text: {
    label: 'Tekst', group: 'Basis', icon: 'text', band: true, start: { html: '<h2>Nieuwe kop</h2><p>Typ hier je tekst.</p>' },
    fields: [{ kind: 'hint', key: 'html', label: 'Klik in de tekst op de pagina en typ. De knoppen voor koppen, lijsten en links verschijnen dan boven de pagina.' }],
  },
  image: {
    label: 'Afbeelding', group: 'Basis', icon: 'image', band: true, start: { image: 'asset:hero-tuin.jpg', alt: '', caption: '', link: '' },
    fields: [
      image('Afbeelding', false),
      { kind: 'text', key: 'alt', label: 'Beschrijving (voor slechtzienden en zoekmachines)', max: 160 },
      { kind: 'text', key: 'caption', label: 'Bijschrift (onder de afbeelding)', max: 200 },
      link('Afbeelding gaat naar'),
    ],
  },
  products: {
    label: 'Artikelen', group: 'Basis', icon: 'cart', band: true, start: { title: 'Aanbevolen artikelen', mode: 'codes', codes: [], category: '', limit: 6 },
    fields: [
      title(),
      { kind: 'choice', key: 'mode', label: 'Welke artikelen', options: [['codes', 'Zelf kiezen'], ['category', 'Uit een categorie']] },
      { kind: 'products', key: 'codes', label: 'Artikelen', max: 12, when: (data) => data.mode !== 'category' },
      { kind: 'category', key: 'category', label: 'Categorie', when: (data) => data.mode === 'category' },
      { kind: 'number', key: 'limit', label: 'Aantal artikelen', min: 3, max: 12, when: (data) => data.mode === 'category' },
    ],
  },
  faq: {
    label: 'Veelgestelde vragen', group: 'Basis', icon: 'faq', band: true, start: { title: 'Veelgestelde vragen', items: [{ topic: '', question: 'Nieuwe vraag', answer: 'Typ hier het antwoord.' }] },
    fields: [
      title(),
      {
        kind: 'items', key: 'items', label: 'Vragen', one: 'Vraag', max: 40, start: { topic: '', question: 'Nieuwe vraag', answer: 'Typ hier het antwoord.' },
        fields: [
          { kind: 'text', key: 'question', label: 'Vraag', max: 200 },
          { kind: 'area', key: 'answer', label: 'Antwoord', max: 2000 },
          { kind: 'text', key: 'topic', label: 'Onderwerp', max: 60, hint: 'Vragen met hetzelfde onderwerp staan bij elkaar. Leeg mag ook.' },
        ],
      },
    ],
  },
  cta: {
    label: 'Knop met tekst', group: 'Basis', icon: 'button', start: { title: 'Hulp nodig bij je project?', text: 'We denken graag met je mee.', button: 'Neem contact op', link: 'contact/' },
    fields: [title(), text(400), button(60), link('Knop gaat naar', 'Zonder link is er geen knop.')],
  },
  hero: {
    label: 'Grote kop met foto', group: 'Van de startpagina', icon: 'hero', start: { image: 'asset:hero-tuin.jpg', title: 'Nieuwe kop', text: '', button: '', link: '' },
    fields: [title(), text(300), button(40, 'Leeg = "Bekijk" met de eerste hoofdgroep.'), link('Knop gaat naar', 'Leeg = de eerste hoofdgroep.'), image()],
  },
  assortment: {
    label: 'Assortiment', group: 'Van de startpagina', icon: 'grid', once: true, start: { title: 'Assortiment', text: 'Alles voor jouw project' },
    fields: [title(60), { kind: 'text', key: 'text', label: 'Tekst', max: 120 }, { kind: 'hint', key: '', label: 'De hoofdgroepen komen vanzelf uit het menu van de webshop.' }],
  },
  planner: {
    label: 'Beregeningsplanner', group: 'Van de startpagina', icon: 'pencil', once: true, start: {},
    fields: [{ kind: 'hint', key: '', label: 'Vaste uitleg met een knop naar de planner. Alleen te zien als de planner aanstaat bij Beheer > Modules.' }],
  },
  popular: {
    label: 'Populaire artikelen', group: 'Van de startpagina', icon: 'star', once: true, start: {},
    fields: [{ kind: 'hint', key: '', label: 'De meest verkochte en de populaire artikelen. Die lijst maakt de webshop zelf.' }],
  },
  banners: {
    label: 'Banners', group: 'Van de startpagina', icon: 'banners', start: { items: [] },
    fields: [{
      kind: 'items', key: 'items', label: 'Banners', one: 'Banner', max: 4, start: { image: 'asset:banner-druppelslang.jpg', title: 'Nieuwe banner', button: 'Bekijken', link: '' },
      fields: [image('Afbeelding', false), title(), button(40), link()],
    }],
  },
  'product-columns': {
    label: 'Kolommen met artikelen', group: 'Van de startpagina', icon: 'list', start: { items: [] },
    fields: [{
      kind: 'items', key: 'items', label: 'Kolommen', one: 'Kolom', max: 3, start: { title: 'Nieuwe kolom', group: '', codes: [] },
      fields: [
        title(60), { kind: 'group', key: 'group', label: 'Hoofdgroep' },
        { kind: 'products', key: 'codes', label: 'Eigen keuze', max: 6, hint: 'Zonder eigen keuze staan hier de eerste artikelen van de hoofdgroep.' },
      ],
    }],
  },
  benefits: {
    label: 'Voordelen', group: 'Van de startpagina', icon: 'check', start: { items: [] },
    fields: [{
      kind: 'items', key: 'items', label: 'Voordelen', one: 'Voordeel', max: 6, start: { image: '', title: 'Nieuw voordeel', text: '' },
      fields: [title(80), { kind: 'text', key: 'text', label: 'Tekst', max: 160 }, image('Pictogram')],
    }],
  },
  brands: {
    label: 'Merken', group: 'Van de startpagina', icon: 'tag', start: { title: 'Onze merken', items: [] },
    fields: [title(80), {
      kind: 'items', key: 'items', label: "Logo's", one: 'Logo', max: 16, start: { image: 'asset:merk-dab.webp', name: '' },
      fields: [image('Logo', false), { kind: 'text', key: 'name', label: 'Naam van het merk', max: 60 }],
    }],
  },
  quote: {
    label: 'Citaat', group: 'Van de startpagina', icon: 'quote', start: { text: 'Duurzaamheid door kwaliteit!' },
    fields: [{ kind: 'text', key: 'text', label: 'Citaat', max: 200, hint: 'Het laatste woord krijgt een kleur. De drie punten ernaast staan vast.' }],
  },
  business: {
    label: 'Zakelijk account', group: 'Van de startpagina', icon: 'business', once: true, start: { image: '', title: 'Zakelijk account aanvragen', text: '', button: 'Account aanmaken', link: '', form: false },
    fields: [
      title(), text(300), { kind: 'check', key: 'form', label: 'Aanvraagformulier tonen in plaats van de knop' }, button(40),
      link('Knop gaat naar', 'Leeg = account aanmaken.'), image('Achtergrondafbeelding'),
    ],
  },
  split: {
    label: 'Tekst naast afbeelding', group: 'Nieuw', icon: 'split', band: true, start: { title: 'Kop naast een foto', text: 'Vertel hier kort je verhaal.', button: '', link: '', image: 'asset:banner-druppelslang.jpg', side: 'rechts' },
    fields: [title(), text(2000), button(60), link(), image(), { kind: 'choice', key: 'side', label: 'Foto staat', options: [['links', 'Links'], ['rechts', 'Rechts']] }],
  },
  columns: {
    label: 'Kolommen', group: 'Nieuw', icon: 'columns', band: true,
    start: { items: [1, 2, 3].map((number) => ({ title: `Kolom ${String(number)}`, text: 'Korte tekst over dit onderwerp.' })) },
    fields: [{ kind: 'items', key: 'items', label: 'Kolommen', one: 'Kolom', max: 4, start: { title: 'Nieuwe kolom', text: 'Korte tekst over dit onderwerp.' }, fields: [title(), text(600)] }],
  },
  space: {
    label: 'Witruimte', group: 'Basis', icon: 'space', start: { size: 'normaal' },
    fields: [{ kind: 'choice', key: 'size', label: 'Hoogte', options: [['klein', 'Klein'], ['normaal', 'Normaal'], ['ruim', 'Ruim'], ['extra', 'Extra']] }],
  },
}

export const BLOCK_TYPES = Object.keys(BLOCK_KINDS) as BlockType[]

/** At most this many blocks on a page, as on the server. */
export const MAX_BLOCKS = 40

/* ---------- small helpers for loose data ---------- */

export const asText = (value: unknown): string => (typeof value === 'string' ? value : typeof value === 'number' ? String(value) : '')
export const asObject = (value: unknown): Loose => (value !== null && typeof value === 'object' && !Array.isArray(value) ? value as Loose : {})
export const asItems = (value: unknown): Loose[] => (Array.isArray(value) ? value.map(asObject) : [])

export { asCodes }

/** A copy without any link to the original (blocks are plain JSON). */
export function copyOf<Value>(value: Value): Value {
  return JSON.parse(JSON.stringify(value)) as Value
}

/** The value at a path such as `title` or `items.2.text`; undefined when it is not there. */
export function valueAt(data: unknown, path: string): unknown {
  let value = data
  for (const step of path.split('.')) {
    if (value === null || typeof value !== 'object') return undefined
    value = (value as Loose)[step]
  }
  return value
}

/** Sets the value at a path; a path that does not exist is left alone. */
export function setAt(data: unknown, path: string, next: unknown): void {
  const steps = path.split('.')
  const last = steps.pop() ?? ''
  const owner = steps.length === 0 ? data : valueAt(data, steps.join('.'))
  if (owner !== null && typeof owner === 'object') (owner as Loose)[last] = next
}

/* ---------- blocks ---------- */

let lastUid = 0

function lookFrom(value: unknown): EditorLook {
  const look = asObject(value)
  return {
    bg: look.bg === 'wit' || look.bg === 'groen' || look.bg === 'navy' ? look.bg : '',
    space: look.space === 'klein' || look.space === 'ruim' ? look.space : '',
    pc: look.pc !== false,
    phone: look.phone !== false,
  }
}

/** Only what differs from the normal look, as it is stored; undefined when nothing does. */
export function lookOf(look: EditorLook): BlockLook | undefined {
  const stored: BlockLook = {}
  if (look.bg !== '') stored.bg = look.bg
  if (look.space !== '') stored.space = look.space
  if (!look.pc) stored.pc = false
  if (!look.phone) stored.phone = false
  return Object.keys(stored).length === 0 ? undefined : stored
}

/** The stored blocks for the editor; a kind this version does not know is left out. */
export function blocksFrom(value: unknown): EditorBlock[] {
  return asItems(value).flatMap((stored) => {
    const { type, look, ...data } = stored
    if (typeof type !== 'string' || !(type in BLOCK_KINDS)) return []
    const kind = type as BlockType
    return [{ uid: ++lastUid, type: kind, data: { ...emptyData(kind), ...copyOf(data) }, look: lookFrom(look) }]
  })
}

/** Every field of a kind, empty: a stored block may lack a field that came later. */
function emptyData(type: BlockType): Loose {
  const data: Loose = {}
  for (const [key, value] of Object.entries(BLOCK_KINDS[type].start)) data[key] = Array.isArray(value) ? [] : typeof value === 'string' ? '' : value
  return data
}

/** A new block: a section of the start page begins with the standard content of the shop, the rest with an example. */
export function newBlock(type: BlockType, view: Pick<ContentView, 'defaults' | 'assets'>): EditorBlock {
  const standard = asItems(view.defaults.home.blocks).find((block) => block.type === type)
  const fields = Object.fromEntries(Object.entries(standard ?? {}).filter(([key]) => key !== 'type' && key !== 'look'))
  return { uid: ++lastUid, type, data: copyOf({ ...BLOCK_KINDS[type].start, ...fields }), look: lookFrom({}) }
}

/** The same block once more. */
export function duplicate(block: EditorBlock): EditorBlock {
  return { ...copyOf(block), uid: ++lastUid }
}

/** The blocks as the server expects them. */
export function blocksForServer(blocks: readonly EditorBlock[]): Loose[] {
  return blocks.map(({ type, data, look }) => ({
    type,
    ...data,
    ...(type === 'text' ? { html: bodyForServer(asText(data.html)) } : {}),
    look: lookOf(look) ?? {},
  }))
}

/** What a block is called in the list: its own heading, else its kind. */
export function blockName(block: EditorBlock): string {
  return asText(block.data.title).trim() || BLOCK_KINDS[block.type].label
}

/**
 * What the shop draws for a block before the server has answered (a new block) or when it has nothing to draw (a text
 * that was emptied): the texts are already known here. Null for blocks that need the shop: articles, pictures, groups.
 */
export function localContent(block: EditorBlock): BlockContent | null {
  const { type, data } = block
  const field = (key: string): string => asText(data[key])
  if (type === 'text') return { type, html: field('html') }
  if (type === 'cta') return { type, title: field('title'), text: field('text'), link: field('link'), button: field('button') }
  if (type === 'split') return { type, title: field('title'), text: field('text'), button: field('button'), link: field('link'), image: null, side: data.side === 'links' ? 'links' : 'rechts' }
  if (type === 'columns') return { type, items: asItems(data.items).map((item) => ({ title: asText(item.title), text: asText(item.text) })) }
  if (type === 'space') return { type, size: data.size === 'klein' || data.size === 'ruim' || data.size === 'extra' ? data.size : 'normaal' }
  if (type === 'quote') return { type, head: field('text'), last: '' }
  if (type === 'hero') return { type, image: null, defaultImage: false, title: field('title'), text: field('text'), button: field('button'), href: field('link') }
  return null
}
