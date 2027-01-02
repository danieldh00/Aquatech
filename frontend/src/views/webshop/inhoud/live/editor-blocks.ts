import type { ContentView } from '@/api/webshop-content'
import { asItems, asText, newBlock, storedBlocks, type BlockField, type BlockKind, type BlockSet, type EditorBlock, type Loose } from '@/page-builder/blocks'
import type { BlockContent } from '@/shop/model'

import { bodyForServer } from '../content-model'

/** The blocks of the webshop for the page builder (ADR 0177). The server cleans every block again (BlockSanitizer), with the same limits. */

/** The group `Sjabloon` only shows for the template of the place pages. */
export const TEMPLATE_GROUP = 'Sjabloon'

const title = (max = 120): BlockField => ({ kind: 'text', key: 'title', label: 'Kop', max })
const text = (max: number): BlockField => ({ kind: 'area', key: 'text', label: 'Tekst', max })
const button = (max: number, hint?: string): BlockField => ({ kind: 'text', key: 'button', label: 'Tekst op de knop', max, hint })
const link = (label = 'Knop gaat naar', hint?: string): BlockField => ({ kind: 'link', key: 'link', label, hint })
const image = (label = 'Afbeelding', optional = true): BlockField => ({ kind: 'image', key: 'image', label, optional })

const KINDS = {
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
} satisfies Record<string, BlockKind>

export const SHOP_BLOCKS: BlockSet = {
  kinds: KINDS,
  groups: [TEMPLATE_GROUP, 'Basis', 'Van de startpagina', 'Nieuw'],
  backgrounds: [['', 'Geen'], ['wit', 'Wit'], ['groen', 'Groen'], ['navy', 'Navy']],
}

/** A new block: a section of the start page begins with the standard content of the shop, the rest with an example. */
export function newShopBlock(type: string, view: Pick<ContentView, 'defaults' | 'assets'>): EditorBlock {
  const standard = asItems(view.defaults.home.blocks).find((block) => block.type === type)
  return newBlock(SHOP_BLOCKS, type, Object.fromEntries(Object.entries(standard ?? {}).filter(([key]) => key !== 'type' && key !== 'look')))
}

/** The blocks as the server expects them. */
export function blocksForServer(blocks: readonly EditorBlock[]): Loose[] {
  return storedBlocks(blocks).map((block) => (block.type === 'text' ? { ...block, html: bodyForServer(asText(block.html)) } : block))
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
