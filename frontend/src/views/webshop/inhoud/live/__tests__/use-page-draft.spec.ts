import { mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { shallowRef } from 'vue'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import type { ContentView } from '@/api/webshop-content'

import { MAX_BLOCKS } from '@/page-builder/blocks'
import { usePageDraft, type PageDraft } from '../use-page-draft'

const part = (over: Record<string, unknown>) => ({ draft: null, published: null, has_draft: false, can_revert: false, is_default: false, updated_at: '2026-12-01T09:00:00Z', published_at: '2026-12-01T09:00:00Z', ...over })
const stored = { seoTitle: '', description: '', blocks: [{ type: 'cta', title: 'Een', text: '', link: '', button: '' }, { type: 'quote', text: 'Twee' }, { type: 'quote', text: 'Drie' }] }

function contentView(home: Record<string, unknown> = {}): ContentView {
  return {
    site: part({}), home: part({ published: stored, ...home }), menu: part({}), unplaced: [], pages: [], images: [], notice_colors: {}, groups: {},
    defaults: { site: {}, home: stored, menu: { roots: [] }, about_body: '', legal: {} }, assets: [], limits: { pages: 1, images: 1, image_bytes: 1 },
  }
}

/** The answer of the preview: the shop shows the second block in capitals, so that it is recognisable. */
const preview = (blocks: Record<string, unknown>[]) => ({ component: 'home', model: { layout: { version: '1' }, page: { kind: 'home', empty: false, blocks } } })
const SHOWN = [{ type: 'cta', title: 'Een', text: '', link: '', button: '' }, { type: 'quote', head: 'TWEE', last: '' }, { type: 'quote', head: 'Drie', last: '' }]

function start(): PageDraft {
  const view = shallowRef(contentView())
  let draft: PageDraft | undefined
  mount({ setup() { draft = usePageDraft(null, view, (next) => { view.value = next }); return () => null } })
  if (draft === undefined) throw new Error('no draft')
  return draft
}

const labels = (draft: PageDraft) => draft.blocks.value.map((block) => block.data.title ?? block.data.text)
/** Answers from a route table and remembers the requests with their bodies. */
function serve(routes: Routes): void {
  stubFetch(routes)
  vi.spyOn(globalThis, 'fetch')
}
const calls = (method: string) => (vi.mocked(fetch).mock.calls as [string, RequestInit | undefined][]).filter(([url, init]) => init?.method === method && !url.includes('/preview'))
const bodyOf = (call: [string, RequestInit | undefined] | undefined) => JSON.parse(call?.[1]?.body as string) as Record<string, unknown>

beforeEach(() => {
  vi.useFakeTimers()
  serve({
    'POST /api/webshop/content/preview': [200, preview(SHOWN)],
    'PUT /api/webshop/content/home': [200, contentView({ has_draft: true, updated_at: '2026-12-02T09:00:00Z' })],
  })
})
afterEach(() => {
  vi.useRealTimers()
  vi.unstubAllGlobals()
})

describe('usePageDraft', () => {
  it('moves, copies and removes blocks, and undoes and redoes each step', () => {
    const draft = start()
    const [one, two] = draft.blocks.value
    if (one === undefined || two === undefined) throw new Error('no blocks')
    draft.moveTo(one.uid, 2)
    expect(labels(draft)).toEqual(['Twee', 'Een', 'Drie'])
    draft.moveTo(one.uid, 1)
    draft.moveTo(one.uid, 2)
    expect(draft.past.value).toHaveLength(1)
    draft.copy(two.uid)
    draft.remove(one.uid)
    expect(labels(draft)).toEqual(['Twee', 'Twee', 'Drie'])
    draft.undo()
    draft.undo()
    draft.undo()
    expect(labels(draft)).toEqual(['Een', 'Twee', 'Drie'])
    draft.redo()
    expect(labels(draft)).toEqual(['Twee', 'Een', 'Drie'])
  })

  it('makes one step of undo from typing in one field', () => {
    const draft = start()
    const uid = draft.blocks.value[0]?.uid ?? 0
    for (const text of ['E', 'Ee', 'Een!']) draft.typeField(uid, 'title', text)
    draft.setField(uid, 'text', 'Ander veld')
    expect(draft.past.value).toHaveLength(2)
    draft.undo()
    expect(labels(draft)[0]).toBe('Een!')
    draft.undo()
    expect(labels(draft)[0]).toBe('Een')
  })

  it('saves the draft by itself after the last change, with the version it knows', async () => {
    const draft = start()
    const uid = draft.blocks.value[0]?.uid ?? 0
    draft.setField(uid, 'title', 'Nieuw')
    await vi.advanceTimersByTimeAsync(1500)
    draft.setField(uid, 'title', 'Nieuwer')
    await vi.advanceTimersByTimeAsync(1500)
    expect(calls('PUT')).toHaveLength(0)
    await vi.advanceTimersByTimeAsync(600)
    expect(calls('PUT')).toHaveLength(1)
    expect(bodyOf(calls('PUT')[0])).toMatchObject({ seen: '2026-12-01T09:00:00Z', blocks: [{ title: 'Nieuwer' }, {}, {}] })
    expect(draft.unsaved.value).toBe(false)
    draft.setField(uid, 'title', 'Nog een')
    await draft.save()
    expect(bodyOf(calls('PUT')[1])).toMatchObject({ seen: '2026-12-02T09:00:00Z' })
  })

  it('stops saving after a change by someone else until that is answered', async () => {
    serve({ 'POST /api/webshop/content/preview': [200, preview(SHOWN)], 'PUT /api/webshop/content/home': [409, { code: 'changed_elsewhere', message: 'Iemand anders heeft deze pagina aangepast.' }] })
    const draft = start()
    const uid = draft.blocks.value[0]?.uid ?? 0
    draft.setField(uid, 'title', 'Van mij')
    await vi.advanceTimersByTimeAsync(2500)
    expect(draft.conflict.value).toBe(true)
    draft.setField(uid, 'title', 'Van mij, langer')
    await vi.advanceTimersByTimeAsync(5000)
    expect(calls('PUT')).toHaveLength(1)
    await draft.overwrite()
    expect(bodyOf(calls('PUT')[1])).not.toHaveProperty('seen')
  })

  it('saves by itself what was typed just before the screen heard that the question was closed', async () => {
    serve({ 'POST /api/webshop/content/preview': [200, preview(SHOWN)], 'PUT /api/webshop/content/home': [409, { code: 'changed_elsewhere', message: 'Intussen aangepast.' }] })
    const draft = start()
    const uid = draft.blocks.value[0]?.uid ?? 0
    draft.setField(uid, 'title', 'Nieuw')
    await vi.advanceTimersByTimeAsync(2500)
    expect(draft.conflict.value).toBe(true)
    // The browser hides the dialog first and tells the screen a moment later.
    draft.setField(uid, 'title', 'Nieuwer')
    await vi.advanceTimersByTimeAsync(10)
    draft.conflict.value = false
    await vi.advanceTimersByTimeAsync(2500)
    expect(calls('PUT')).toHaveLength(2)
    expect(draft.conflict.value).toBe(true)
  })

  it('saves over the version of someone else, also when nothing changed here since the last save', async () => {
    serve({
      'POST /api/webshop/content/preview': [200, preview(SHOWN)],
      'POST /api/webshop/content/home/publish': [409, { code: 'changed_elsewhere', message: 'Iemand anders heeft deze pagina aangepast.' }],
      'PUT /api/webshop/content/home': [200, contentView({ has_draft: true, updated_at: '2026-12-02T09:00:00Z' })],
    })
    const draft = start()
    await expect(draft.act('publish')).rejects.toThrow()
    expect(draft.conflict.value).toBe(true)
    expect(calls('PUT')).toHaveLength(0)
    expect(await draft.overwrite()).toBe(true)
    expect(calls('PUT')).toHaveLength(1)
    expect(bodyOf(calls('PUT')[0])).not.toHaveProperty('seen')
    expect(draft.conflict.value).toBe(false)
  })

  it('never has two saves on the way at once', async () => {
    let busy = 0
    let most = 0
    vi.mocked(fetch).mockImplementation(async (...call) => {
      if (call[1]?.method !== 'PUT') return Response.json(preview(SHOWN))
      most = Math.max(most, ++busy)
      await new Promise((resolve) => { setTimeout(resolve, 1000) })
      busy -= 1
      return Response.json(contentView({ has_draft: true, updated_at: '2026-12-02T09:00:00Z' }))
    })
    const draft = start()
    const uid = draft.blocks.value[0]?.uid ?? 0
    draft.setField(uid, 'title', 'Een')
    draft.setField(uid, 'title', 'Eerste')
    const first = draft.save()
    draft.setField(uid, 'title', 'Tweede')
    const others = [draft.save(), draft.save()]
    await vi.advanceTimersByTimeAsync(5000)
    expect(await Promise.all([first, ...others])).toEqual([true, true, true])
    expect(most).toBe(1)
    expect(calls('PUT')).toHaveLength(2)
  })

  it('makes no copy on a page that is full', () => {
    const draft = start()
    while (draft.blocks.value.length < MAX_BLOCKS) draft.add('quote')
    draft.copy(draft.blocks.value[0]?.uid ?? 0)
    expect(draft.blocks.value).toHaveLength(MAX_BLOCKS)
  })

  it('keeps the text someone is typing on the page out of the answer of the shop until it is left', async () => {
    const draft = start()
    await draft.refresh()
    const shown = () => (draft.page.value?.model.page as { blocks: { head?: string, editKey?: string }[] }).blocks[1]
    expect(shown()?.head).toBe('TWEE')
    const uid = draft.blocks.value[1]?.uid ?? 0
    const key = shown()?.editKey
    draft.hold(uid)
    draft.typeField(uid, 'text', 'Twee drie')
    serve({ 'POST /api/webshop/content/preview': [200, preview([SHOWN[0] ?? {}, { type: 'quote', head: 'TWEE DRIE', last: '' }, SHOWN[2] ?? {}])] })
    await draft.refresh()
    expect(shown()?.head).toBe('TWEE')
    expect(shown()?.editKey).toBe(key)
    draft.release()
    await vi.advanceTimersByTimeAsync(10)
    expect(shown()?.head).toBe('TWEE DRIE')
    expect(shown()?.editKey).not.toBe(key)
  })

  it('does not redraw a block without anything to show while someone types in it', async () => {
    serve({ 'POST /api/webshop/content/preview': [200, preview([{ type: 'empty', of: 'cta', note: '' }, SHOWN[1] ?? {}, SHOWN[2] ?? {}])] })
    const draft = start()
    await draft.refresh()
    const shown = () => (draft.page.value?.model.page as { blocks: { title?: string }[] }).blocks[0]?.title
    const uid = draft.blocks.value[0]?.uid ?? 0
    draft.hold(uid)
    draft.typeField(uid, 'title', 'Eentje')
    expect(shown()).toBe('Een')
    draft.release()
    await vi.advanceTimersByTimeAsync(10)
    expect(shown()).toBe('Eentje')
  })
})
