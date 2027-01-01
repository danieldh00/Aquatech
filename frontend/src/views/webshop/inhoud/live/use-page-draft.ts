import { computed, onBeforeUnmount, ref, shallowRef, watch, type Ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchContent, previewContent, runContentAction, saveHome, savePage, type ContentPart, type ContentPreview, type ContentView } from '@/api/webshop-content'
import type { BlockContent, BlockLook, CmsBlock, CmsPageModel, HomePageModel } from '@/shop/model'
import { asItems, asText, blocksFrom, copyOf, lookOf, MAX_BLOCKS, setAt, valueAt, type EditorBlock, type Loose } from '@/page-builder/blocks'
import { useBlocks } from '@/page-builder/use-blocks'

import { pageFields, pageForServer, startFields, type PageFields } from '../content-model'
import { blocksForServer, localContent, newShopBlock, SHOP_BLOCKS } from './editor-blocks'

/**
 * One page of the shop in the page builder (ADR 0177): its fields and blocks (useBlocks), and the page as the shop draws it.
 * `slug` null = the start page.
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

const PREVIEW_AFTER_MS = 350

/** The stored version the editor starts from: the draft, else what is live, else the standard content. */
function startOf(view: ContentView, slug: string | null): { meta: PageMeta, blocks: EditorBlock[] } {
  if (slug === null) {
    const home = view.home.draft ?? view.home.published ?? view.defaults.home
    const { blocks, ...meta } = pageFields({ title: 'Startpagina', seoTitle: home.seoTitle, description: home.description, blocks: home.blocks })
    return { meta, blocks: blocksFrom(SHOP_BLOCKS, blocks) }
  }
  const { blocks, ...meta } = startFields(view, slug)
  return { meta, blocks: blocksFrom(SHOP_BLOCKS, blocks) }
}

export function usePageDraft(slug: string | null, view: Ref<ContentView>, adopt: (view: ContentView) => void) {
  /** What is stored about this page; null for a standard page that was never changed. */
  const part = computed<ContentPart | null>(() => (slug === null ? view.value.home : view.value.pages.find((page) => page.slug === slug) ?? null))
  const seen = ref(part.value?.updated_at ?? null)

  function take(next: ContentView): void {
    adopt(next)
    seen.value = part.value?.updated_at ?? null
  }

  const page = useBlocks<PageMeta>({
    start: startOf(view.value, slug),
    body: ({ meta, blocks }) => {
      const list = blocksForServer(blocks)
      return slug === null ? { seoTitle: meta.seoTitle, description: meta.description, blocks: list } : { ...pageForServer({ ...meta, blocks: [] }), blocks: list }
    },
    invalid: (meta) => (slug !== null && meta.title.trim() === '' ? 'Vul bij Pagina een titel in.' : null),
    send: async (body, over) => {
      const known = over ? undefined : seen.value
      take(slug === null ? await saveHome(body, known) : await savePage(slug, body, known))
    },
    replaced: () => { void refresh() },
  })
  const { meta, blocks, find, mark, forServer } = page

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
      draw(await previewContent(slug, forServer(), request.signal), uids)
      previewError.value = null
    } catch (error) {
      if (request.signal.aborted) return
      previewError.value = error instanceof ApiError ? error.userMessage : 'De pagina kan niet worden getekend.'
    } finally {
      if (previewing === request) previewing = null
    }
  }

  /** Takes over an answer, except for what someone is typing in right now. */
  function draw(next: ContentPreview, uids: readonly number[]): void {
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
  const shown = computed<ShownPage | null>(() => {
    const base = answer.value
    if (base === null) return null
    const list = blocks.value.map((block): CmsBlock => {
      const known = drawn.value.get(block.uid)
      const own = known === undefined || known.type === 'empty' ? localContent(block) : null
      const content: BlockContent & { at?: number[] } = own ?? known ?? { type: 'empty', of: block.type, note: 'Laden…' }
      return { ...content, look: lookOf(block.look) as BlockLook | undefined, editKey: `${String(block.uid)}.${String(epochs.value[block.uid] ?? 0)}` }
    })
    return { ...base, model: { ...base.model, page: { ...base.model.page, blocks: list } } } as ShownPage
  })

  /** The document of the page is made once, with the version of the first answer. */
  const version = ref<string | null>(null)
  watch(answer, (first) => { version.value ??= first?.model.layout.version ?? null })

  watch(page.current, () => {
    clearTimeout(previewTimer)
    previewTimer = setTimeout(() => { void refresh() }, PREVIEW_AFTER_MS)
  })
  onBeforeUnmount(() => {
    clearTimeout(previewTimer)
    previewing?.abort()
  })

  /** Shows what the server holds again (after discarding, going back or a change by someone else). */
  function reload(): void {
    seen.value = part.value?.updated_at ?? null
    page.show(startOf(view.value, slug))
  }

  /** Publishes, discards or goes back; publishing saves first. */
  async function act(action: 'publish' | 'discard' | 'revert'): Promise<void> {
    await page.act(action === 'publish', async () => { take(await runContentAction(slug === null ? 'home' : `page:${slug}`, action, seen.value)) })
    if (action !== 'publish') reload()
  }

  /* ---------- changes ---------- */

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

  /** Adds a block at a place (0 = on top), or below the selected one, and selects it. */
  function add(type: string, place?: number): EditorBlock | null {
    if (blocks.value.length >= MAX_BLOCKS) return null
    const block = newShopBlock(type, view.value)
    page.insert(block, place)
    void refresh()
    return block
  }

  function copy(uid: number): void {
    const known = drawn.value.get(uid)
    const twin = page.copy(uid)
    if (twin !== null && known !== undefined) redraw(twin.uid, known)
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

  /** Loads what someone else saved, in place of the changes made here. */
  async function takeTheirs(): Promise<void> {
    adopt(await fetchContent())
    reload()
  }

  return {
    ...page, slug, part, page: shown, pageEpoch, previewError, version,
    refresh, reload, act, takeTheirs, setField, typeField, typePage, setMeta, add, copy, hold, release,
    title: computed(() => (slug === null ? 'Startpagina' : asText(meta.value.title) || 'Pagina zonder titel')),
  }
}

export type PageDraft = ReturnType<typeof usePageDraft>
