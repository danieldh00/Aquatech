import { afterEach, describe, expect, it, vi } from 'vitest'

import { runContentAction, type ContentView } from '@/api/webshop-content'
import { askConfirm } from '@/components/ui/ask-confirm'

import { usePartActions, type PartAction } from '../use-part-actions'

vi.mock('@/api/webshop-content', async (original) => ({ ...await original<object>(), runContentAction: vi.fn() }))
vi.mock('@/components/ui/ask-confirm', () => ({ askConfirm: vi.fn() }))

const view = {} as ContentView
const actions = () => usePartActions({ part: () => 'site', save: () => Promise.resolve(view), previewPath: () => '', adopt: vi.fn(), notify: vi.fn(), settled: vi.fn() })

afterEach(() => vi.clearAllMocks())

describe('usePartActions', () => {
  it.each<[PartAction, string]>([['discard', 'Concept weggooien'], ['revert', 'Vorige versie terugzetten']])('asks before %s, and does nothing after no', async (action, title) => {
    vi.mocked(askConfirm).mockResolvedValueOnce(false)
    expect(await actions().act(action)).toBe(false)
    expect(askConfirm).toHaveBeenCalledWith(expect.objectContaining({ title }))
    expect(runContentAction).not.toHaveBeenCalled()

    vi.mocked(askConfirm).mockResolvedValueOnce(true)
    vi.mocked(runContentAction).mockResolvedValue(view)
    expect(await actions().act(action)).toBe(true)
    expect(runContentAction).toHaveBeenCalledWith('site', action)
  })

  it('publishes without a question', async () => {
    vi.mocked(runContentAction).mockResolvedValue(view)
    expect(await actions().act('publish')).toBe(true)
    expect(askConfirm).not.toHaveBeenCalled()
  })
})
