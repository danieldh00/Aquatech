import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import { makeShopImagesQuietly } from '../shop-image-run'

const sizes = { thumb: new File(['x'], 'thumb.webp', { type: 'image/webp' }), medium: new File(['xx'], 'medium.webp', { type: 'image/webp' }) }
vi.mock('@/utils/resize-image', () => ({ shopImages: () => Promise.resolve(sizes) }))

const article = '0193a1c2-7d4e-7f00-8a00-0000000e0001'
const other = '0193a1c2-7d4e-7f00-8a00-0000000e0002'
const upload = (id: string): string => `PUT /api/articles/${id}/image/thumb`

/** The browser's locks: free, or held by another tab. */
function stubLocks(free: boolean): void {
  vi.stubGlobal('navigator', { locks: { request: (_name: string, _options: object, run: (lock: object | null) => unknown) => Promise.resolve(run(free ? {} : null)) } })
}

function stubServer(): string[] {
  const media = { image: null, documents: [] }
  return stubFetch({
    'GET /api/articles/image-thumbs': [200, { pending: 2, ids: [article, other], next: null }],
    [`GET /api/articles/${article}/image`]: [200, {}],
    [`GET /api/articles/${other}/image`]: [200, {}],
    [upload(article)]: [200, media],
    [upload(other)]: [200, media],
  })
}

describe('makeShopImagesQuietly', () => {
  beforeEach(() => {
    vi.useFakeTimers()
    localStorage.clear()
  })
  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
  })

  it('makes the missing pictures one by one with a rest and not again the same day', async () => {
    stubLocks(true)
    const calls = stubServer()
    const run = makeShopImagesQuietly(() => false)
    await vi.advanceTimersByTimeAsync(2900)
    expect(calls).toContain(upload(article))
    expect(calls).not.toContain(upload(other))
    await vi.advanceTimersByTimeAsync(4000)
    await run
    expect(calls).toContain(upload(other))

    const before = calls.length
    await makeShopImagesQuietly(() => false)
    expect(calls).toHaveLength(before)
  })

  it('goes on at the next start when it was stopped halfway', async () => {
    stubLocks(true)
    const calls = stubServer()
    let gone = false
    const run = makeShopImagesQuietly(() => gone)
    await vi.advanceTimersByTimeAsync(1000)
    gone = true
    await vi.advanceTimersByTimeAsync(4000)
    await run
    expect(calls).not.toContain(upload(other))
    const again = makeShopImagesQuietly(() => false)
    await vi.advanceTimersByTimeAsync(8000)
    await again
    expect(calls).toContain(upload(other))
  })

  it('does nothing while another tab is at it, and stays silent without an answer', async () => {
    stubLocks(false)
    const calls = stubServer()
    await makeShopImagesQuietly(() => false)
    expect(calls).toHaveLength(0)
    stubLocks(true)
    stubFetch({})
    await expect(makeShopImagesQuietly(() => false)).resolves.toBeUndefined()
  })
})
