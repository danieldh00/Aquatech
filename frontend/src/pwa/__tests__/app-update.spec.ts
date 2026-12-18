import { afterEach, describe, expect, it, vi } from 'vitest'

import { NEW_BUILD_MESSAGE, trackInput, UPDATE_CHECK_MS, watchForUpdate, watchServiceWorker } from '../app-update'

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

describe('trackInput', () => {
  it('counts what the user typed or chose, not values the screen filled in itself', () => {
    document.body.innerHTML = '<input type="text"><input type="radio" name="supplier"><select><option>a</option><option>b</option></select>'
    const tracker = trackInput(document)
    const [text, radio] = document.querySelectorAll('input')
    const select = document.querySelector('select')
    if (text === undefined || radio === undefined || select === null) throw new Error('fields missing')
    text.value = '2026-12-16T19:00'
    expect(tracker.dirty()).toBe(false)
    radio.click()
    expect(tracker.dirty()).toBe(true)
    tracker.reset()
    expect(tracker.dirty()).toBe(false)
    select.dispatchEvent(new Event('change', { bubbles: true }))
    expect(tracker.dirty()).toBe(true)
    tracker.reset()
    text.dispatchEvent(new Event('input', { bubbles: true }))
    expect(tracker.dirty()).toBe(true)
    tracker.stop()
    tracker.reset()
    text.dispatchEvent(new Event('input', { bubbles: true }))
    expect(tracker.dirty()).toBe(false)
  })
})

describe('watchServiceWorker', () => {
  it('loads the new release once when the service worker says the app opened from an older copy', () => {
    const worker = new EventTarget()
    const onUpdate = vi.fn()
    const stop = watchServiceWorker(worker, onUpdate)

    worker.dispatchEvent(new MessageEvent('message', { data: { type: 'iets anders' } }))
    expect(onUpdate).not.toHaveBeenCalled()
    worker.dispatchEvent(new MessageEvent('message', { data: { type: NEW_BUILD_MESSAGE } }))
    worker.dispatchEvent(new MessageEvent('message', { data: { type: NEW_BUILD_MESSAGE } }))
    expect(onUpdate).toHaveBeenCalledTimes(1)
    expect(onUpdate).toHaveBeenCalledWith('resume')
    stop()
  })

  it('does nothing in a browser without service workers', () => {
    const stop = watchServiceWorker(undefined, vi.fn())
    expect(() => { stop() }).not.toThrow()
  })
})
