import { afterEach, describe, expect, it, vi } from 'vitest'

import { hasUnsavedInput, UPDATE_CHECK_MS, watchForUpdate } from '../app-update'

/** A page whose visibility the test sets, with fake timers from Vitest. */
function fakePage() {
  const listeners: (() => void)[] = []
  const page = {
    document: {
      visibilityState: 'visible' as DocumentVisibilityState,
      addEventListener: (_type: string, listener: () => void) => { listeners.push(listener) },
      removeEventListener: vi.fn(),
    },
    setInterval: (handler: () => void, timeout: number) => window.setInterval(handler, timeout),
    clearInterval: (id: number) => { window.clearInterval(id) },
  }
  return { page, resume: () => { for (const listener of listeners) listener() } }
}

describe('watchForUpdate', () => {
  afterEach(() => {
    vi.useRealTimers()
    document.body.innerHTML = ''
  })

  it('reports a new release on return to the foreground, once', async () => {
    const { page, resume } = fakePage()
    const releases = ['a', 'a', 'b', 'c']
    const onUpdate = vi.fn()
    watchForUpdate(page as never, () => Promise.resolve(releases.shift() ?? null), onUpdate)
    await vi.waitFor(() => { expect(releases).toHaveLength(3) })
    resume()
    await Promise.resolve()
    expect(onUpdate).not.toHaveBeenCalled()
    resume()
    await vi.waitFor(() => { expect(onUpdate).toHaveBeenCalledWith('resume') })
    resume()
    await Promise.resolve()
    expect(onUpdate).toHaveBeenCalledTimes(1)
  })

  it('checks on the timer while the app stays open, and ignores a missing connection', async () => {
    vi.useFakeTimers()
    const { page } = fakePage()
    const releases: (string | null)[] = [null, 'a', 'b']
    const onUpdate = vi.fn()
    watchForUpdate(page as never, () => Promise.resolve(releases.shift() ?? null), onUpdate)
    await vi.advanceTimersByTimeAsync(UPDATE_CHECK_MS)
    expect(onUpdate).not.toHaveBeenCalled()
    await vi.advanceTimersByTimeAsync(UPDATE_CHECK_MS)
    expect(onUpdate).toHaveBeenCalledWith('timer')
  })
})

describe('hasUnsavedInput', () => {
  it('sees typed text but not untouched fields or buttons', () => {
    document.body.innerHTML = '<input type="text"><input type="checkbox"><textarea></textarea>'
    expect(hasUnsavedInput(document)).toBe(false)
    const note = document.querySelector('textarea')
    if (note === null) throw new Error('no textarea')
    note.value = 'Leverancier belt morgen terug'
    expect(hasUnsavedInput(document)).toBe(true)
  })
})
