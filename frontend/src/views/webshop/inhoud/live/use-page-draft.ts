import { computed, onBeforeUnmount, ref, shallowRef, watch, type Ref } from 'vue'

import { ApiError } from '@/api/errors'
import { previewContent, runContentAction, saveHome, savePage, type ContentPart, type ContentPreview, type ContentView } from '@/api/webshop-content'
import type { BlockContent, CmsBlock, CmsPageModel, HomePageModel } from '@/shop/model'

import { pageFields, pageForServer, startFields, type PageFields } from '../content-model'
import {
  asItems, asText, blocksForServer, blocksFrom, copyOf, duplicate, localContent, lookOf, newBlock, setAt, valueAt,
  MAX_BLOCKS, type BlockType, type EditorBlock, type EditorLook, type Loose,
} from './editor-blocks'

/**
 * The state of one page in the live editor (ADR 0177): its fields and blocks, undo and redo, saving the draft by itself,
 * and the page as the shop draws it. `slug` null = the start page.
 *
 * What the page shows comes from the server (previewContent), so it is always what the shop will show. A text someone is
 * typing in on the page is `held`: the answer for that block waits until the text is left, otherwise the cursor jumps.
 */

/** Everything of a page except its blocks; the start page only uses the texts for search engines. */
export type PageMeta = Omit<PageFields, 'blocks'>

/** A page as the shop components draw it. */
export type ShownPage = { component: 'home', model: HomePageModel } | { component: 'cms', model: CmsPageModel }

/** `page` = the title or introduction of the page itself, otherwise a block. */
type Held = number | 'page' | null

const SAVE_AFTER_MS = 2000
const PREVIEW_AFTER_MS = 350
/** Typing in one field within this time is one step of undo. */
const SAME_STEP_MS = 1500
const MAX_STEPS = 100

/** The stored version the editor starts from: the draft, else what is live, else the standard content. */
function startOf(view: ContentView, slug: string | null): { meta: PageMeta, blocks: EditorBlock[] } {
  if (slug === null) {
    const home = view.home.draft ?? view.home.published ?? view.defaults.home
    const { blocks, ...meta } = pageFields({ title: 'Startpagina', seoTitle: home.seoTitle, description: home.description, blocks: home.blocks })
    return { meta, blocks: blocksFrom(blocks) }
  }
  const { blocks, ...meta } = startFields(view, slug)
  return { meta, blocks: blocksFrom(blocks) }
}

export function usePageDraft(slug: string | null, view: Ref<ContentView>, adopt: (view: ContentView) => void) {
  const start = startOf(view.value, slug)
  const meta = ref<PageMeta>(start.meta)
  const blocks = ref<EditorBlock[]>(start.blocks)
  const selected = ref<number | null>(null)

  /** What is stored about this page; null for a standard page that was never changed. */
  const part = computed<ContentPart | null>(() => (slug === null ? view.value.home : view.value.pages.find((page) => page.slug === slug) ?? null))

  function forServer(): Loose {
    const list = blocksForServer(blocks.value)
    return slug === null
      ? { seoTitle: meta.value.seoTitle, description: meta.value.description, blocks: list }
      : { ...pageForServer({ ...meta.value, blocks: [] }), blocks: list }
  }
  const current = computed(() => JSON.stringify(forServer()))

  /* ---------- undo and redo ---------- */

  const past = ref<string[]>([])
  const future = ref<string[]>([])
  let lastStep = { key: '', at: 0 }

  const snapshot = (): string => JSON.stringify({ meta: meta.value, blocks: blocks.value })

  /** Remembers the page before a change; a `key` joins the changes of one field. */
  function mark(key = ''): void {
    const now = Date.now()
    if (key === '' || key !== lastStep.key || now - lastStep.at > SAME_STEP_MS) past.value = [...past.value.slice(1 - MAX_STEPS), snapshot()]
    future.value = []
    lastStep = { key, at: now }
  }

  function step(from: Ref<string[]>, to: Ref<string[]>): void {
    const state = from.value[from.value.length - 1]
    if (state === undefined) return
    to.value = [...to.value, snapshot()]
    from.value = from.value.slice(0, -1)
    const stored = JSON.parse(state) as { meta: PageMeta, blocks: EditorBlock[] }
    meta.value = stored.meta
    blocks.value = stored.blocks
    lastStep = { key: '', at: 0 }
    if (!blocks.value.some((block) => block.uid === selected.value)) selected.value = null
    void refresh()
  }

  /* ---------- the page as the shop draws it ---------- */

  const answer = shallowRef<ShownPage | null>(null)
  const previewError = ref<string | null>(null)
  const drawn = shallowRef(new Map<number, CmsBlock>())
  /** Counts up when a block must be drawn from scratch, because someone typed in it on the page. */
  const epochs = ref<Record<number, number>>({})
  const pageEpoch = ref(0)
  let held: Held = null
  /** Typed in on the page since the last answer of the server. */
  const typed = new Set<number | 'page'>()
  let previewTimer: ReturnType<typeof setTimeout> | undefined
  let previewing: AbortController | null = null

  function redraw(uid: number, content: CmsBlock): void {
    drawn.value = new Map(drawn.value).set(uid, content)
  }

  /** Asks the server what the shop shows now. */
  async function refresh(): Promise<void> {
    clearTimeout(previewTimer)
    previewing?.abort()
    const request = new AbortController()
    previewing = request
    const uids = blocks.value.map((block) => block.uid)
    try {
      take(await previewContent(slug, forServer(), request.signal), uids)
      previewError.value = null
    } catch (error) {
      if (request.signal.aborted) return
      previewError.value = error instanceof ApiError ? error.userMessage : 'De pagina kan niet worden getekend.'
    } finally {
      if (previewing === request) previewing = null
    }
  }

  /** Takes over an answer, except for what someone is typing in right now. */
  function take(next: ContentPreview, uids: readonly number[]): void {
    const shown = { component: next.component, model: next.model } as unknown as ShownPage
    const page = shown.model.page as Loose
    const answered = asItems(page.blocks) as unknown as CmsBlock[]
    const map = new Map<number, CmsBlock>()
    uids.forEach((uid, index) => {
      const old = drawn.value.get(uid)
      const block = uid === held && old !== undefined ? old : answered[index]
      if (block !== undefined) map.set(uid, block)
      if (uid !== held && typed.delete(uid)) epochs.value = { ...epochs.value, [uid]: (epochs.value[uid] ?? 0) + 1 }
    })
    if (held === 'page' && answer.value !== null) {
      const before = answer.value.model.page as Loose
      page.title = before.title
      if ('intro' in page) page.intro = before.intro
    } else if (typed.delete('page')) {
      pageEpoch.value += 1
    }
    drawn.value = map
    answer.value = shown
  }

  /** The page with the blocks as they are now: a move, a new block or another look shows before the server has answered. */
  const page = computed<ShownPage | null>(() => {
    const base = answer.value
    if (base === null) return null
    const list = blocks.value.map((block): CmsBlock => {
      const known = drawn.value.get(block.uid)
      const own = known === undefined || known.type === 'empty' ? localContent(block) : null
      const content: BlockContent & { at?: number[] } = own ?? known ?? { type: 'empty', of: block.type, note: 'Laden…' }
      return { ...content, look: lookOf(block.look), editKey: `${String(block.uid)}.${String(epochs.value[block.uid] ?? 0)}` }
    })
    return { ...base, model: { ...base.model, page: { ...base.model.page, blocks: list } } } as ShownPage
  })

  /* ---------- saving ---------- */

  const saved = ref(current.value)
  const seen = ref(part.value?.updated_at ?? null)
  const saving = ref(false)
  const saveError = ref<string | null>(null)
  /** Someone else changed this page since it was opened here. */
  const conflict = ref(false)
  const unsaved = computed(() => current.value !== saved.value)
  let saveTimer: ReturnType<typeof setTimeout> | undefined
  let running: Promise<boolean> | null = null

  async function send(known: string | null | undefined): Promise<boolean> {
    if (slug !== null && meta.value.title.trim() === '') {
      saveError.value = 'Vul bij Pagina een titel in.'
      return false
    }
    const sent = current.value
    const body = JSON.parse(sent) as Loose
    saving.value = true
    try {
      const next = slug === null ? await saveHome(body, known) : await savePage(slug, body, known)
      adopt(next)
      seen.value = part.value?.updated_at ?? null
      saved.value = sent
      saveError.value = null
      return true
    } catch (error) {
      conflict.value = error instanceof ApiError && error.code === 'changed_elsewhere'
      saveError.value = error instanceof ApiError ? error.userMessage : 'Opslaan is mislukt.'
      return false
    } finally {
      saving.value = false
    }
  }

  /** Saves the draft now when something changed; resolves true when the server holds what is on the screen. */
  async function save(over = false): Promise<boolean> {
    clearTimeout(saveTimer)
    // Another save may start while this one waits: two at once would send the same `seen` and conflict with each other.
    while (running !== null) await running
    // Only the first save goes over the version of someone else, also when nothing changed here since the last save;
    // after it this screen knows the stored version again.
    let known = over ? undefined : seen.value
    while (known === undefined || unsaved.value) {
      running = send(known)
      const done = await running
      running = null
      if (!done) return false
      known = seen.value
    }
    return true
  }

  /** Saves over the version of someone else. */
  async function overwrite(): Promise<boolean> {
    conflict.value = false
    return save(true)
  }

  watch(current, () => {
    clearTimeout(previewTimer)
    previewTimer = setTimeout(() => { void refresh() }, PREVIEW_AFTER_MS)
    clearTimeout(saveTimer)
    if (!unsaved.value) return
    // Whether the question about someone else's version is open counts at the moment of saving: the browser can hide that
    // question a moment before this screen knows it, and a change made in between must be saved too.
    saveTimer = setTimeout(() => { if (!conflict.value) void save() }, SAVE_AFTER_MS)
  })
  onBeforeUnmount(() => {
    clearTimeout(previewTimer)
    clearTimeout(saveTimer)
    previewing?.abort()
  })

  /** Shows what the server holds again (after discarding, going back or a change by someone else). Undo brings the old text back. */
  function reload(): void {
    mark()
    const next = startOf(view.value, slug)
    meta.value = next.meta
    blocks.value = next.blocks
    selected.value = null
    conflict.value = false
    saveError.value = null
    seen.value = part.value?.updated_at ?? null
    saved.value = current.value
    void refresh()
  }

  /** Publishes, discards or goes back; publishing saves first. */
  async function act(action: 'publish' | 'discard' | 'revert'): Promise<void> {
    clearTimeout(saveTimer)
    if (action === 'publish') {
      if (!await save()) throw new Error(saveError.value ?? 'Opslaan is mislukt.')
    } else {
      while (running !== null) await running
    }
    try {
      adopt(await runContentAction(slug === null ? 'home' : `page:${slug}`, action, seen.value))
    } catch (error) {
      conflict.value = error instanceof ApiError && error.code === 'changed_elsewhere'
      throw error
    }
    seen.value = part.value?.updated_at ?? null
    if (action !== 'publish') reload()
  }

  /* ---------- changes ---------- */

  const find = (uid: number | null): EditorBlock | undefined => blocks.value.find((block) => block.uid === uid)
  const placeOf = (uid: number | null): number => blocks.value.findIndex((block) => block.uid === uid)

  /** Changes a field of a block in the settings panel; the page shows a text at once. */
  function setField(uid: number, path: string, value: unknown): void {
    const block = find(uid)
    if (block === undefined) return
    mark(`${String(uid)}:${path}`)
    setAt(block.data, path, value)
    const known = drawn.value.get(uid)
    if (known === undefined || typeof value !== 'string' || uid === held) return
    const shownPath = path.replace(/^items\.(\d+)/, (_match, row: string) => `items.${String(known.at === undefined ? row : known.at.indexOf(Number(row)))}`)
    if (typeof valueAt(known, shownPath) !== 'string' || /(^|\.)(image|link|href|src|html)$/.test(path)) return
    const next = copyOf(known)
    setAt(next, shownPath, value)
    redraw(uid, next)
  }

  /** A text typed on the page itself; `shownPath` counts only the items that are shown. */
  function typeField(uid: number, shownPath: string, value: string): string {
    const known = drawn.value.get(uid)
    const path = shownPath.replace(/^items\.(\d+)/, (_match, row: string) => `items.${String(known?.at?.[Number(row)] ?? Number(row))}`)
    const block = find(uid)
    if (block === undefined) return path
    mark(`${String(uid)}:${path}`)
    typed.add(uid)
    setAt(block.data, path, value)
    return path
  }

  function typePage(field: 'title' | 'intro', value: string): void {
    mark(`page:${field}`)
    typed.add('page')
    meta.value[field] = value
  }

  function setMeta<Key extends keyof PageMeta>(key: Key, value: PageMeta[Key]): void {
    mark(`page:${key}`)
    meta.value[key] = value
  }

  function setLook(uid: number, look: Partial<EditorLook>): void {
    const block = find(uid)
    if (block === undefined) return
    mark()
    block.look = { ...block.look, ...look }
  }

  /** Adds a block at a place (0 = on top), or below the selected one, and selects it. */
  function add(type: BlockType, place?: number): EditorBlock {
    mark()
    const block = newBlock(type, view.value)
    const below = placeOf(selected.value)
    blocks.value.splice(place ?? (below < 0 ? blocks.value.length : below + 1), 0, block)
    selected.value = block.uid
    void refresh()
    return block
  }

  /** Moves a block to a place, counted between the blocks as they stand now. */
  function moveTo(uid: number, place: number): void {
    const from = placeOf(uid)
    if (from < 0 || place === from || place === from + 1 || place < 0 || place > blocks.value.length) return
    mark()
    const [block] = blocks.value.splice(from, 1)
    if (block !== undefined) blocks.value.splice(place > from ? place - 1 : place, 0, block)
  }

  function copy(uid: number): void {
    const block = find(uid)
    if (block === undefined || blocks.value.length >= MAX_BLOCKS) return
    mark()
    const twin = duplicate(block)
    const shown = drawn.value.get(uid)
    if (shown !== undefined) redraw(twin.uid, shown)
    blocks.value.splice(placeOf(uid) + 1, 0, twin)
    selected.value = twin.uid
  }

  function remove(uid: number): void {
    const place = placeOf(uid)
    if (place < 0) return
    mark()
    blocks.value.splice(place, 1)
    selected.value = null
  }

  /** Someone starts typing on the page in a block or in the title. */
  function hold(what: number | 'page'): void {
    held = what
    if (what === 'page') return
    // A block that the editor draws itself follows its data; while someone types in it, it must stand still.
    const block = find(what)
    const known = drawn.value.get(what)
    const own = block !== undefined && (known === undefined || known.type === 'empty') ? localContent(copyOf(block)) : null
    if (own !== null) redraw(what, own)
  }

  /** The text on the page is left: show the answer of the server for it. */
  function release(): void {
    const left = held
    held = null
    if (left !== null && typed.has(left)) void refresh()
  }

  return {
    slug, meta, blocks, selected, part, page, pageEpoch, previewError, past, future, unsaved, saving, saveError, conflict,
    undo: () => { step(past, future) },
    redo: () => { step(future, past) },
    refresh, save, overwrite, reload, act, setField, typeField, typePage, setMeta, setLook, add, moveTo, copy, remove, hold, release, find, placeOf,
    title: computed(() => (slug === null ? 'Startpagina' : asText(meta.value.title) || 'Pagina zonder titel')),
  }
}

export type PageDraft = ReturnType<typeof usePageDraft>
