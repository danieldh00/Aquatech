import { describe, expect, it, vi } from 'vitest'

import { preloaded } from '@/preload'

describe('preloaded', () => {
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

  it('keeps a failed warm-up quiet until the screen takes it', async () => {
    const data = preloaded(() => Promise.reject(new Error('weg')))

    data.warm()

    await expect(data.take()).rejects.toThrow('weg')
  })
})
