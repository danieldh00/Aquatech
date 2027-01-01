import type { IconName } from './icons'

/**
 * The blocks of the page builder (ADR 0177, ADR 0196). The builder is the same for the shop and for the website; which blocks a page
 * may have, and what their fields are, comes from a BlockSet of that part. The server cleans every block again, with the same limits.
 */

export type Loose = Record<string, unknown>

/** The look of a block with every choice filled in; an empty text is the normal look. */
export interface EditorLook { bg: string, space: '' | 'klein' | 'ruim', pc: boolean, phone: boolean }

/** Only what differs from the normal look, as it is stored. */
export interface StoredLook { bg?: string, space?: 'klein' | 'ruim', pc?: false, phone?: false }

export interface EditorBlock { uid: number, type: string, data: Loose, look: EditorLook }

/** One field of the settings panel; `key` is the field in the block. `when`: only shown for these values. */
export type BlockField = { when?: (data: Loose) => boolean } & (
  | { kind: 'text' | 'area', key: string, label: string, max: number, hint?: string }
  | { kind: 'link', key: string, label: string, hint?: string }
  | { kind: 'check', key: string, label: string }
  | { kind: 'choice', key: string, label: string, options: [value: string, label: string][] }
  | { kind: 'number', key: string, label: string, min: number, max: number }
  | { kind: 'hint', key: string, label: string }
  | { kind: 'items', key: string, label: string, one: string, max: number, fields: BlockField[], start: Loose }
  | OwnField
)

/** A field that the shop or the website draws itself (`own` of the builder), such as a picture or a list of articles. */
export interface OwnField { kind: 'image' | 'products' | 'category' | 'group', key: string, label: string, max?: number, hint?: string, optional?: boolean }

export interface BlockKind {
  label: string
  group: string
  icon: IconName
  /** May get a background. */
  band?: boolean
  /** A page has it at most once. */
  once?: boolean
  fields: BlockField[]
  start: Loose
}

/** The blocks that the pages of one part can have. */
export interface BlockSet {
  kinds: Readonly<Record<string, BlockKind>>
  /** The groups of the list, in order. */
  groups: readonly string[]
  backgrounds: readonly (readonly [value: string, label: string])[]
  /** Why a block cannot be added next to those that are there; null when it can. */
  refusal?: (type: string, used: readonly string[]) => string | null
}

/** At most this many blocks on a page, as on the server. */
export const MAX_BLOCKS = 40

/** Why this block cannot be added; null when it can. */
export function refusal(set: BlockSet, type: string, used: readonly string[]): string | null {
  if (kindOf(set, type).once === true && used.includes(type)) return 'Staat al op de pagina'
  return set.refusal?.(type, used) ?? null
}

export function kindOf(set: BlockSet, type: string): BlockKind {
  const kind = set.kinds[type]
  if (kind === undefined) throw new Error(`Unknown block: ${type}`)
  return kind
}

/* ---------- small helpers for loose data ---------- */

export const asText = (value: unknown): string => (typeof value === 'string' ? value : typeof value === 'number' ? String(value) : '')
export const asObject = (value: unknown): Loose => (value !== null && typeof value === 'object' && !Array.isArray(value) ? value as Loose : {})
export const asItems = (value: unknown): Loose[] => (Array.isArray(value) ? value.map(asObject) : [])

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

function lookFrom(set: BlockSet, value: unknown): EditorLook {
  const look = asObject(value)
  return {
    bg: set.backgrounds.some(([known]) => known === look.bg) ? asText(look.bg) : '',
    space: look.space === 'klein' || look.space === 'ruim' ? look.space : '',
    pc: look.pc !== false,
    phone: look.phone !== false,
  }
}

/** Only what differs from the normal look, as it is stored; undefined when nothing does. */
export function lookOf(look: EditorLook): StoredLook | undefined {
  const stored: StoredLook = {}
  if (look.bg !== '') stored.bg = look.bg
  if (look.space !== '') stored.space = look.space
  if (!look.pc) stored.pc = false
  if (!look.phone) stored.phone = false
  return Object.keys(stored).length === 0 ? undefined : stored
}

/** The stored blocks for the editor; a kind this version does not know is left out. */
export function blocksFrom(set: BlockSet, value: unknown): EditorBlock[] {
  return asItems(value).flatMap(({ type, look, ...data }) => {
    if (typeof type !== 'string' || !Object.keys(set.kinds).includes(type)) return []
    return [{ uid: ++lastUid, type, data: { ...emptyData(kindOf(set, type)), ...copyOf(data) }, look: lookFrom(set, look) }]
  })
}

/** Every field of a kind, empty: a stored block may lack a field that came later. */
function emptyData(kind: BlockKind): Loose {
  const data: Loose = {}
  for (const [key, value] of Object.entries(kind.start)) data[key] = Array.isArray(value) ? [] : typeof value === 'string' ? '' : value
  return data
}

/** A new block with an example in it; `start` replaces fields of that example. */
export function newBlock(set: BlockSet, type: string, start: Loose = {}): EditorBlock {
  return { uid: ++lastUid, type, data: copyOf({ ...kindOf(set, type).start, ...start }), look: lookFrom(set, {}) }
}

/** The same block once more. */
export function duplicate(block: EditorBlock): EditorBlock {
  return { ...copyOf(block), uid: ++lastUid }
}

/** The blocks as they are stored. */
export function storedBlocks(blocks: readonly EditorBlock[]): Loose[] {
  return blocks.map(({ type, data, look }) => ({ type, ...data, look: lookOf(look) ?? {} }))
}

/** What a block is called in the list: its own heading (that may hold HTML), else its kind. */
export function blockName(set: BlockSet, block: EditorBlock): string {
  const title = asText(block.data.title)
  const text = /[<&]/.test(title) ? new DOMParser().parseFromString(title, 'text/html').body.textContent : title
  return text.replace(/\s+/g, ' ').trim() || kindOf(set, block.type).label
}
