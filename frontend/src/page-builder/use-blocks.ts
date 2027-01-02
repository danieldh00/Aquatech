import { computed, onBeforeUnmount, ref, shallowRef, watch, type Ref } from 'vue'

import { ApiError } from '@/api/errors'

import { duplicate, MAX_BLOCKS, type EditorBlock, type EditorLook, type Loose } from './blocks'

/**
 * One page in the page builder, the part that is the same for the shop and the website: its blocks and other fields (`meta`), undo and
 * redo, moving and copying blocks, and the draft that saves itself. How the page is drawn is up to the part (use-page-draft.ts of each).
 */

const SAVE_AFTER_MS = 2000
/** Typing in one field within this time is one step of undo. */
const SAME_STEP_MS = 1500
const MAX_STEPS = 100
/** Of all steps together, in characters: a page can hold photos inside its texts. */
const MAX_HISTORY = 20_000_000

interface Content<Meta> { meta: Meta, blocks: EditorBlock[] }

interface Options<Meta> {
  start: Content<Meta>
  /** The page as the server stores it. */
  body: (content: Content<Meta>) => Loose
  /** Why this cannot be saved now; null when it can. */
  invalid?: (meta: Meta) => string | null
  /** Saves the draft; `over`: also over the version of someone else. */
  send: (body: Loose, over: boolean) => Promise<void>
  /** The page became another one at once: an undo step, or a version from the server. */
  replaced: () => void
}

/** Whether the server refused because someone else changed the page since it was opened here. */
export const isConflict = (error: unknown): boolean => error instanceof ApiError && error.code === 'changed_elsewhere'

export function useBlocks<Meta extends object>({ start, body, invalid, send, replaced }: Options<Meta>) {
  const meta = ref(start.meta) as Ref<Meta>
  const blocks = ref<EditorBlock[]>(start.blocks)
  const selected = ref<number | null>(null)
  const forServer = (): Loose => body({ meta: meta.value, blocks: blocks.value })
  const current = computed(() => JSON.stringify(forServer()))

  /* ---------- undo and redo ---------- */

  const past = shallowRef<string[]>([])
  const future = shallowRef<string[]>([])
  let lastStep = { key: '', at: 0 }

  const snapshot = (): string => JSON.stringify({ meta: meta.value, blocks: blocks.value })

  function kept(steps: string[]): string[] {
    const list = steps.slice(-MAX_STEPS)
    let size = list.reduce((sum, step) => sum + step.length, 0)
    while (size > MAX_HISTORY && list.length > 1) size -= list.shift()?.length ?? 0
    return list
  }

  /** Remembers the page before a change; a `key` joins the changes of one field. */
  function mark(key = ''): void {
    const now = Date.now()
    if (key === '' || key !== lastStep.key || now - lastStep.at > SAME_STEP_MS) past.value = kept([...past.value, snapshot()])
    future.value = []
    lastStep = { key, at: now }
  }

  function step(from: Ref<string[]>, to: Ref<string[]>): void {
    const state = from.value[from.value.length - 1]
    if (state === undefined) return
    to.value = kept([...to.value, snapshot()])
    from.value = from.value.slice(0, -1)
    const stored = JSON.parse(state) as Content<Meta>
    meta.value = stored.meta
    blocks.value = stored.blocks
    lastStep = { key: '', at: 0 }
    if (!blocks.value.some((block) => block.uid === selected.value)) selected.value = null
    replaced()
  }

  /* ---------- saving ---------- */

  const saved = ref(current.value)
  const saving = ref(false)
  const saveError = ref<string | null>(null)
  /** Someone else changed this page since it was opened here. */
  const conflict = ref(false)
  const unsaved = computed(() => current.value !== saved.value)
  let saveTimer: ReturnType<typeof setTimeout> | undefined
  let running: Promise<boolean> | null = null

  async function sendNow(over: boolean): Promise<boolean> {
    const problem = invalid?.(meta.value) ?? null
    if (problem !== null) {
      saveError.value = problem
      return false
    }
    const sent = current.value
    saving.value = true
    try {
      await send(JSON.parse(sent) as Loose, over)
      saved.value = sent
      saveError.value = null
      return true
    } catch (error) {
      conflict.value = isConflict(error)
      saveError.value = error instanceof ApiError ? error.userMessage : 'Opslaan is mislukt.'
      return false
    } finally {
      saving.value = false
    }
  }

  /**
   * Saves the draft now when something changed; resolves true when the server holds what is on the screen. `over`: also over the version
   * of someone else. `always`: also when nothing changed.
   */
  async function save({ over = false, always = false } = {}): Promise<boolean> {
    clearTimeout(saveTimer)
    // Another save may start while this one waits: two at once would conflict with each other. The check and the start of the
    // save below stay in one step, without a wait in between.
    while (running !== null) await running
    // Only the first save goes over the version of someone else; after it this screen knows the stored version again.
    let must = over || always
    let blind = over
    while (must || unsaved.value) {
      running = sendNow(blind)
      const done = await running
      running = null
      if (!done) return false
      must = blind = false
    }
    return true
  }

  /** Saves over the version of someone else. */
  function overwrite(): Promise<boolean> {
    conflict.value = false
    return save({ over: true })
  }

  watch(current, () => {
    clearTimeout(saveTimer)
    if (!unsaved.value) return
    // Whether the question about someone else's version is open counts at the moment of saving: the browser can hide that
    // question a moment before this screen knows it, and a change made in between must be saved too.
    saveTimer = setTimeout(() => { if (!conflict.value) void save() }, SAVE_AFTER_MS)
  })
  onBeforeUnmount(() => { clearTimeout(saveTimer) })

  /** Shows what the server holds (after discarding, going back or a change by someone else). Undo brings the old page back. */
  function show(next: Content<Meta>): void {
    mark()
    meta.value = next.meta
    blocks.value = next.blocks
    selected.value = null
    conflict.value = false
    saveError.value = null
    saved.value = current.value
    replaced()
  }

  /** Runs an action on the stored version; what is changed here is saved first for `publish`. */
  async function act(publish: boolean, run: () => Promise<void>, always = false): Promise<void> {
    if (publish) {
      if (!await save({ always })) throw new Error(saveError.value ?? 'Opslaan is mislukt.')
    } else {
      clearTimeout(saveTimer)
      while (running !== null) await running
    }
    try {
      await run()
    } catch (error) {
      conflict.value = isConflict(error)
      throw error
    }
  }

  /* ---------- changes ---------- */

  const find = (uid: number | null): EditorBlock | undefined => blocks.value.find((block) => block.uid === uid)
  const placeOf = (uid: number | null): number => blocks.value.findIndex((block) => block.uid === uid)

  function setLook(uid: number, look: Partial<EditorLook>): void {
    const block = find(uid)
    if (block === undefined) return
    mark()
    block.look = { ...block.look, ...look }
  }

  /** Puts a block at a place (0 = on top), or below the selected one, and selects it. */
  function insert(block: EditorBlock, place?: number): void {
    mark()
    const below = placeOf(selected.value)
    blocks.value.splice(place ?? (below < 0 ? blocks.value.length : below + 1), 0, block)
    selected.value = block.uid
  }

  /** Moves a block to a place, counted between the blocks as they stand now. */
  function moveTo(uid: number, place: number): void {
    const from = placeOf(uid)
    if (from < 0 || place === from || place === from + 1 || place < 0 || place > blocks.value.length) return
    mark()
    const [block] = blocks.value.splice(from, 1)
    if (block !== undefined) blocks.value.splice(place > from ? place - 1 : place, 0, block)
  }

  /** Puts the same block below it once more. */
  function copy(uid: number): EditorBlock | null {
    const block = find(uid)
    if (block === undefined || blocks.value.length >= MAX_BLOCKS) return null
    const twin = duplicate(block)
    insert(twin, placeOf(uid) + 1)
    return twin
  }

  function remove(uid: number): void {
    const place = placeOf(uid)
    if (place < 0) return
    mark()
    blocks.value.splice(place, 1)
    selected.value = null
  }

  return {
    meta, blocks, selected, current, past, future, unsaved, saving, saveError, conflict,
    /** The question about the version of someone else is closed without an answer. */
    closeConflict: () => { conflict.value = false },
    undo: () => { step(past, future) },
    redo: () => { step(future, past) },
    forServer, mark, save, overwrite, show, act, find, placeOf, setLook, insert, moveTo, copy, remove,
  }
}

/** What the screen of the builder needs of the draft of a page (PageEditor.vue). */
export interface BuilderDraft extends Omit<ReturnType<typeof useBlocks<object>>, 'meta' | 'current' | 'forServer' | 'mark' | 'show' | 'act' | 'insert' | 'copy' | 'placeOf'> {
  add: (type: string, place?: number) => EditorBlock | null
  copy: (uid: number) => void
  setField: (uid: number, path: string, value: unknown) => void
  typeField: (uid: number, path: string, value: string) => void
  typePage?: (field: 'title' | 'intro', value: string) => void
  hold: (what: number | 'page') => void
  release: () => void
  /** Loads what someone else saved, in place of the changes made here. */
  takeTheirs: () => Promise<void>
}
