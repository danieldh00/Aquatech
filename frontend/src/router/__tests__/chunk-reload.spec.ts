import { beforeEach, describe, expect, it, vi } from 'vitest'

import { isStaleChunkError, reloadOnStaleChunk } from '../chunk-reload'

describe('chunk reload', () => {
  beforeEach(() => {
    sessionStorage.clear()
  })

  it('knows the browser messages for a missing screen file', () => {
    expect(isStaleChunkError(new TypeError('Failed to fetch dynamically imported module: /app/assets/X-1.js'))).toBe(true)
    expect(isStaleChunkError(new Error('Importing a module script failed.'))).toBe(true)
    expect(isStaleChunkError(new Error('Network down'))).toBe(false)
  })

  it('reloads the target once, not in a loop', () => {
    const reload = vi.fn()
    const error = new TypeError('Failed to fetch dynamically imported module')
    expect(reloadOnStaleChunk(error, '/app/bestellingen/1', 1_000_000, reload)).toBe(true)
    expect(reloadOnStaleChunk(error, '/app/bestellingen/1', 1_005_000, reload)).toBe(false)
    expect(reload).toHaveBeenCalledTimes(1)
    expect(reload).toHaveBeenCalledWith('/app/bestellingen/1')
  })

  it('ignores other errors', () => {
    const reload = vi.fn()
    expect(reloadOnStaleChunk(new Error('boom'), '/x', 1, reload)).toBe(false)
    expect(reload).not.toHaveBeenCalled()
  })
})
