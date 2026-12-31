import { afterEach, describe, expect, it, vi } from 'vitest'

import { preloaded, PRELOAD_TTL_MS } from '@/preload'
import { dropPreloads } from '@/preload-generation'

describe('preloaded', () => {
  afterEach(() => {
    vi.useRealTimers()
  })

  it('gives the warmed result to the first taker and loads again after that', async () => {
    const load = vi.fn<() => Promise<number>>().mockResolvedValueOnce(1).mockResolvedValueOnce(2)
    const data = preloaded(load)

    data.warm()
    data.warm()
    expect(load).toHaveBeenCalledTimes(1)

    await expect(data.take()).resolves.toBe(1)
    await expect(data.take()).resolves.toBe(2)
    expect(load).toHaveBeenCalledTimes(2)
  })

  it('loads again when the answer was made for something else, such as before the session was there', async () => {
    let kind = ''
    const data = preloaded(() => Promise.resolve(`rijen ${kind}`), () => kind)
    data.warm()
    kind = 'handel'
    await expect(data.take()).resolves.toBe('rijen handel')
  })

  it('keeps a failed warm-up quiet until the screen takes it', async () => {
    const data = preloaded(() => Promise.reject(new Error('weg')))

    data.warm()

    await expect(data.take()).rejects.toThrow('weg')
  })

  it('asks again after a warm-up that failed before the screen opened', async () => {
    const load = vi.fn<() => Promise<number>>().mockRejectedValueOnce(new Error('weg')).mockResolvedValueOnce(2)
    const data = preloaded(load)

    data.warm()
    await Promise.resolve()
    await Promise.resolve()

    await expect(data.take()).resolves.toBe(2)
  })

  it('does not show the next user what was loaded for the previous one', async () => {
    const load = vi.fn<() => Promise<string>>().mockResolvedValueOnce('van Bea').mockResolvedValueOnce('van Jan')
    const data = preloaded(load)

    data.warm()
    dropPreloads()

    await expect(data.take()).resolves.toBe('van Jan')
  })

  it('does not keep an answer for a screen that never opened', async () => {
    vi.useFakeTimers()
    const load = vi.fn<() => Promise<number>>().mockResolvedValueOnce(1).mockResolvedValueOnce(2)
    const data = preloaded(load)

    data.warm()
    await vi.advanceTimersByTimeAsync(PRELOAD_TTL_MS + 1)

    await expect(data.take()).resolves.toBe(2)
  })
})
