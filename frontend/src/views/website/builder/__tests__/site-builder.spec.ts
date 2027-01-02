import { beforeEach, describe, expect, it, vi } from 'vitest'

import { saveLayout, type SitePageBuilder } from '@/api/website-builder'
import { blocksFrom } from '@/page-builder/blocks'

import { shown } from '../shown'
import { SITE_BLOCKS } from '../site-blocks'
import { useSiteDraft } from '../use-site-draft'

vi.mock('@/api/website-builder', () => ({ saveLayout: vi.fn(), fetchLayoutState: vi.fn(), runLayoutAction: vi.fn() }))

const lists: SitePageBuilder['lists'] = { services: [{ path: '/diensten/bron', image: 'images/b.jpg', title: 'Bron' }], projects: [], reviews: [], steps: [], locations: [] }
const state = { version: 3, live: false, has_draft: true, can_revert: false, published_at: null }
const page = { id: 'p1', title: 'Home', address: '/', site: null, is_draft: false, pages: [], lists, styles: [], state: { ...state, blocks: [{ type: 'text', html: '<p>Een</p>' }, { type: 'services' }] } } as unknown as SitePageBuilder

beforeEach(() => { vi.mocked(saveLayout).mockResolvedValue({ ...state, version: 4 }) })

describe('website in the page builder (TAK-0635)', () => {
  it('fills a block of the site with what the site has, and keeps the stored text to type in', () => {
    const [text, services] = blocksFrom(SITE_BLOCKS, page.state.blocks ?? [])
    if (text === undefined || services === undefined) throw new Error('blocks are missing')
    expect(shown(services, lists, true, 0)).toMatchObject({ type: 'services', list: lists.services })
    expect(shown(text, lists, true, 0)).toMatchObject({ html: { html: '', raw: '<p>Een</p>' } })
    expect(shown(text, lists, false, 0)).toMatchObject({ html: { html: '<p>Een</p>', nodes: 1 } })
  })

  it('does not draw a block again while someone types in it', () => {
    const draft = useSiteDraft(page)
    const uid = draft.blocks.value[0]?.uid ?? 0
    const before = draft.drawn.value[0]
    draft.typeField(uid, 'html', '<p>Twee</p>')
    expect(draft.drawn.value[0]).toMatchObject({ html: { raw: '<p>Een</p>' }, editKey: before?.editKey })
    draft.release()
    expect(draft.drawn.value[0]).toMatchObject({ html: { raw: '<p>Twee</p>' } })
    expect(draft.drawn.value[0]?.editKey).not.toBe(before?.editKey)
  })

  it('adds a block with a start text', () => {
    const draft = useSiteDraft(page)
    expect(draft.add('text', 0)).not.toBeNull()
    expect(draft.blocks.value.map(({ type }) => type)).toEqual(['text', 'text', 'services'])
  })
})
