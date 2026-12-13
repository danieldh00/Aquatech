import type { ContentView, UnplacedCategory } from '@/api/webshop-content'

/**
 * The menu tree of the shop as Beheer > Webshop-inhoud > Menu edits it (ADR 0138), as in the old screen: headings
 * (fixed groups, renameable) with categories and subcategories that can be renamed, moved, hidden, added and removed,
 * each with intro, SEO texts, a picture and the shop category names that place products in it.
 */

/** How many levels may stand under a heading; the same limit as the server. */
export const MAX_DEPTH = 6

/** One category while it is edited: the server fields plus screen state (open, details shown, new). */
export interface MenuNode {
  uid: number
  name: string
  slug: string
  intro: string
  seoTitle: string
  seoDescription: string
  image: string
  hidden: boolean
  match: string[]
  group: string | undefined
  children: MenuNode[]
  open: boolean
  detail: boolean
  isNew: boolean
}

type Loose = Record<string, unknown>

let nextUid = 1

const text = (value: unknown): string => (typeof value === 'string' ? value : '')

/** A fresh category under a heading or category. */
export function newNode(name: string, match: string[] = [], detail = true): MenuNode {
  return { uid: nextUid++, name, slug: '', intro: '', seoTitle: '', seoDescription: '', image: '', hidden: false, match, group: undefined, children: [], open: false, detail, isNew: true }
}

/** The server tree as an editable tree; headings start open. */
export function toEditable(list: unknown, depth = 0): MenuNode[] {
  if (!Array.isArray(list)) return []
  return list.filter((entry): entry is Loose => typeof entry === 'object' && entry !== null).map((node) => ({
    uid: nextUid++,
    name: text(node.name),
    slug: text(node.slug),
    intro: text(node.intro),
    seoTitle: text(node.seoTitle),
    seoDescription: text(node.seoDescription),
    image: text(node.image),
    hidden: node.hidden === true,
    match: Array.isArray(node.match) ? node.match.filter((entry): entry is string => typeof entry === 'string') : [],
    group: typeof node.group === 'string' ? node.group : undefined,
    children: toEditable(node.children, depth + 1),
    open: depth === 0,
    detail: false,
    isNew: false,
  }))
}

/** The tree on screen: the draft, else the published tree, else the default layout. */
export function currentTree(view: ContentView): MenuNode[] {
  const source = view.menu.draft ?? view.menu.published ?? view.defaults.menu
  return toEditable((source as { roots?: unknown }).roots)
}

/** The editable tree as the server expects it (without screen state). */
export function forServer(list: MenuNode[]): Record<string, unknown>[] {
  return list.map((node) => ({
    name: node.name,
    slug: node.slug,
    intro: node.intro,
    seoTitle: node.seoTitle,
    seoDescription: node.seoDescription,
    image: node.image,
    hidden: node.hidden,
    match: node.match,
    ...(node.group === undefined ? {} : { group: node.group }),
    children: forServer(node.children),
  }))
}

/** The number of levels of a category with everything below it (1 = only itself). */
export function heightOf(node: MenuNode): number {
  return 1 + Math.max(0, ...node.children.map(heightOf))
}

/** A comparable form of a category name, as the shop and the server compare names. */
export function plain(name: string): string {
  return name.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/&/g, ' en ').replace(/[^a-z0-9]+/g, ' ').trim()
}

/**
 * All names the tree places products on now (the shop category names, else the name), comparable. The headings
 * themselves place nothing: as in the shop, a category with only the name of a heading stays loose under it.
 */
export function placedNames(roots: MenuNode[]): Set<string> {
  const names = new Set<string>()
  const visit = (list: MenuNode[]): void => {
    for (const node of list) {
      for (const name of node.match.length > 0 ? node.match : [node.name]) names.add(plain(name))
      visit(node.children)
    }
  }
  for (const root of roots) visit(root.children)
  return names
}

/** The shop categories that are not in the edited tree yet. */
export function looseCategories(unplaced: UnplacedCategory[], roots: MenuNode[]): UnplacedCategory[] {
  const placed = placedNames(roots)
  return unplaced.filter((entry) => !placed.has(plain(entry.name)))
}

/** The list a category stands in (its siblings). */
function siblingsOf(roots: MenuNode[], path: number[]): MenuNode[] {
  let list = roots
  for (const index of path.slice(0, -1)) list = list[index]?.children ?? []
  return list
}

/** The category at a path (indexes per level). */
export function nodeAt(roots: MenuNode[], path: number[]): MenuNode | undefined {
  return siblingsOf(roots, path)[path[path.length - 1] ?? -1]
}

/** Which moves are possible for the category at a path (the buttons of its row). */
export function movesOf(roots: MenuNode[], path: number[]): { up: boolean, down: boolean, out: boolean, into: boolean, add: boolean } {
  const node = nodeAt(roots, path)
  const index = path[path.length - 1] ?? 0
  const depth = path.length - 1
  const siblings = siblingsOf(roots, path)
  return {
    up: depth > 0 && index > 0,
    down: depth > 0 && index < siblings.length - 1,
    out: depth >= 2,
    into: depth > 0 && index > 0 && node !== undefined && depth + heightOf(node) <= MAX_DEPTH,
    add: depth < MAX_DEPTH,
  }
}

export type MenuMove = 'up' | 'down' | 'out' | 'into' | 'add' | 'remove'

/** Moves, adds or removes a category in place. */
export function applyMove(roots: MenuNode[], path: number[], move: MenuMove): void {
  const node = nodeAt(roots, path)
  if (node === undefined || !movesOfAllows(roots, path, move)) return
  const siblings = siblingsOf(roots, path)
  const index = path[path.length - 1] ?? 0
  if (move === 'add') {
    node.children.push(newNode('Nieuwe categorie'))
    node.open = true
  } else if (move === 'up') {
    siblings.splice(index - 1, 2, node, siblings[index - 1] as MenuNode)
  } else if (move === 'down') {
    siblings.splice(index, 2, siblings[index + 1] as MenuNode, node)
  } else if (move === 'into') {
    const above = siblings[index - 1] as MenuNode
    siblings.splice(index, 1)
    above.children.push(node)
    above.open = true
  } else if (move === 'out') {
    const parentPath = path.slice(0, -1)
    siblings.splice(index, 1)
    siblingsOf(roots, parentPath).splice((parentPath[parentPath.length - 1] ?? 0) + 1, 0, node)
  } else {
    siblings.splice(index, 1)
  }
}

function movesOfAllows(roots: MenuNode[], path: number[], move: MenuMove): boolean {
  if (move === 'remove') return path.length > 1
  const moves = movesOf(roots, path)
  return move === 'into' ? moves.into : moves[move]
}

/** Whether removing asks first: the category has subcategories or own content. */
export function removeAsks(node: MenuNode): boolean {
  return node.children.length > 0 || node.intro !== '' || node.image !== '' || node.match.length > 0
}

/** Adds a shop category that is not in the tree yet as a new category under its heading (else the first). */
export function placeCategory(roots: MenuNode[], entry: UnplacedCategory): void {
  const heading = roots.find((root) => root.group === entry.group) ?? roots[0]
  if (heading === undefined) return
  heading.children.push(newNode(entry.name, [entry.name], false))
  heading.open = true
}

/** A new name keeps the layout of an existing category: the old name becomes its shop category. */
export function rename(node: MenuNode, name: string): void {
  if (!node.isNew && node.match.length === 0 && node.name !== '') node.match = [node.name]
  node.name = name
}

/** The shop category names as typed in the field ("A | B"). */
export function matchFrom(value: string): string[] {
  return value.split('|').map((entry) => entry.trim()).filter((entry) => entry !== '')
}
