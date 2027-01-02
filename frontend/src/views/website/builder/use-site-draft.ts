import { computed, ref, shallowRef } from 'vue'

import { fetchLayoutState, runLayoutAction, saveLayout, type BuilderAction, type LayoutState, type SitePageBuilder } from '@/api/website-builder'
import { asItems, blocksFrom, copyOf, MAX_BLOCKS, newBlock, setAt, storedBlocks, type EditorBlock } from '@/page-builder/blocks'
import { useBlocks } from '@/page-builder/use-blocks'
import type { BuiltBlock } from '@/website/site/blocks'

import { shown } from './shown'
import { SITE_BLOCKS } from './site-blocks'

/**
 * One page of the website in the page builder (ADR 0196): its blocks (useBlocks) and how they are drawn. The browser draws them itself;
 * the server only keeps them. A text someone is typing in on the page is `held`: that block is not drawn again until the text is left,
 * otherwise the cursor jumps.
 */
export function useSiteDraft({ id, state: start, lists }: SitePageBuilder) {
  const state = shallowRef<LayoutState>(start)
  const from = ({ blocks }: LayoutState) => ({ meta: {}, blocks: blocksFrom(SITE_BLOCKS, blocks) })
  const page = useBlocks<object>({
    start: from(start),
    body: ({ blocks }) => ({ blocks: storedBlocks(blocks) }),
    send: async ({ blocks }, over) => { state.value = await saveLayout(id, blocks, over ? undefined : state.value.version) },
    replaced: () => { for (const { uid } of page.blocks.value) redraw(uid) },
  })
  const { blocks, find, mark } = page

  /* ---------- the page as it is drawn ---------- */

  /** Counts up when a block must be drawn from scratch: the browser changed its elements while someone typed. */
  const epochs = ref<Record<number, number>>({})
  const held = shallowRef<{ uid: number, as: BuiltBlock } | null>(null)
  let typed = false

  const draw = (block: EditorBlock): BuiltBlock => shown(block, lists, true, epochs.value[block.uid] ?? 0)
  function redraw(uid: number): void {
    epochs.value = { ...epochs.value, [uid]: (epochs.value[uid] ?? 0) + 1 }
  }

  const drawn = computed(() => blocks.value.map((block) => (held.value?.uid === block.uid ? held.value.as : draw(block))))
  /** The page for the example: as a visitor gets it. */
  const example = computed(() => blocks.value.map((block) => shown(block, lists, false, 0)))

  function hold(uid: number | 'page'): void {
    if (uid === 'page' || held.value?.uid === uid) return
    release()
    const block = find(uid)
    // A copy: typing changes the block itself.
    if (block !== undefined) held.value = { uid, as: draw(copyOf(block)) }
  }

  /** The text on the page is left. */
  function release(): void {
    const left = held.value?.uid
    held.value = null
    if (left !== undefined && typed) redraw(left)
    typed = false
  }

  /* ---------- versions ---------- */

  /** Takes over what the server holds, in place of what is on the screen. */
  function show(next: LayoutState): void {
    state.value = next
    page.show(from(next))
  }

  /** Publishes (saves first), throws the draft away, goes back, or turns the page builder off for this page. */
  async function act(action: BuilderAction): Promise<void> {
    // A page that nobody changed yet has nothing on the server.
    await page.act(action === 'publish', async () => {
      const next = await runLayoutAction(id, action, state.value.version)
      if (next.blocks === undefined) state.value = next
      else show(next)
    }, state.value.version === null)
  }

  /* ---------- changes ---------- */

  /** Changes a field of a block in the settings panel. */
  function setField(uid: number, path: string, value: unknown): void {
    const block = find(uid)
    if (block === undefined) return
    mark(`${String(uid)}:${path}`)
    setAt(block.data, path, value)
  }

  /** A text typed on the page itself. */
  function typeField(uid: number, path: string, value: string): void {
    hold(uid)
    typed = true
    setField(uid, path, value)
  }

  /** Adds a block at a place (0 = on top), or below the selected one, and selects it. */
  function add(type: string, place?: number): EditorBlock | null {
    if (blocks.value.length >= MAX_BLOCKS) return null
    const block = newBlock(SITE_BLOCKS, type)
    page.insert(block, place)
    return block
  }

  return {
    ...page, state, drawn, example, act, setField, typeField, add, hold, release,
    /** Loads what someone else saved, in place of the changes made here. */
    takeTheirs: async () => { show(await fetchLayoutState(id)) },
    /** Whether there is anything on the page; an empty page is not published. */
    isEmpty: computed(() => asItems(page.forServer().blocks).length === 0),
  }
}
