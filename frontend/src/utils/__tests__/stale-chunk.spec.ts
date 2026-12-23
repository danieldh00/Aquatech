import { describe, expect, it, vi } from 'vitest'
import type { Router } from 'vue-router'

import { isStaleChunkError, reloadOnStaleChunk } from '../stale-chunk'

function setup(mayReload?: () => boolean) {
  const store = new Map<string, string>()
  const listeners: Record<string, (event: Event) => void> = {}
  const reload = vi.fn()
  const target = {
    sessionStorage: { getItem: (key: string) => store.get(key) ?? null, setItem: (key: string, value: string) => void store.set(key, value) },
    addEventListener: (name: string, handler: (event: Event) => void) => { listeners[name] = handler },
    location: { reload },
  } as unknown as Window
  let onError: (error: unknown) => void = () => undefined
  const router = { onError: (handler: (error: unknown) => void) => { onError = handler } } as unknown as Router
  reloadOnStaleChunk(target, router, mayReload)
  return { listeners, reload, fail: (error: unknown) => { onError(error); } }
}

describe('reloadOnStaleChunk', () => {
  it('recognises the stale-file errors', () => {
    expect(isStaleChunkError(new TypeError('Failed to fetch dynamically imported module: https://x/app/spa-assets/a.js'))).toBe(true)
    expect(isStaleChunkError(new Error('Something else'))).toBe(false)
  })

  it('reloads once on a preload error and not again within a minute', () => {
    const { listeners, reload } = setup()
    const event = { preventDefault: vi.fn() } as unknown as Event
    listeners['vite:preloadError']?.(event)
    listeners['vite:preloadError']?.(event)
    expect(reload).toHaveBeenCalledTimes(1)
  })

  it('does not reload while typed input would be lost, and does after that', () => {
    let typed = true
    const { fail, reload } = setup(() => !typed)
    fail(new TypeError('error loading dynamically imported module'))
    expect(reload).not.toHaveBeenCalled()
    typed = false
    fail(new TypeError('error loading dynamically imported module'))
    expect(reload).toHaveBeenCalledTimes(1)
  })

  it('reloads on a router chunk error but ignores other errors', () => {
    const { fail, reload } = setup()
    fail(new Error('boom'))
    expect(reload).not.toHaveBeenCalled()
    fail(new TypeError('error loading dynamically imported module'))
    expect(reload).toHaveBeenCalledTimes(1)
  })
})
