import { afterEach, describe, expect, it, vi } from 'vitest'

import { resizedImage, thumbnailImage } from '../resize-image'

interface Canvas { width: number; height: number }

/** A canvas that records its size and answers toBlob with the given types in order. */
function stubCanvas(types: (string | null)[]): Canvas[] {
  const canvases: Canvas[] = []
  const context = { fillStyle: '', fillRect: vi.fn(), drawImage: vi.fn() }
  vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue(context as unknown as CanvasRenderingContext2D)
  const queue = [...types]
  vi.spyOn(HTMLCanvasElement.prototype, 'toBlob').mockImplementation(function (this: HTMLCanvasElement, callback) {
    canvases.push({ width: this.width, height: this.height })
    const type = queue.shift() ?? null
    callback(type === null ? null : new Blob(['x'], { type }))
  })
  return canvases
}

function stubBitmap(width: number, height: number): void {
  vi.stubGlobal('createImageBitmap', () => Promise.resolve({ width, height, close: vi.fn() }))
}

describe('thumbnailImage', () => {
  afterEach(() => {
    vi.restoreAllMocks()
    vi.unstubAllGlobals()
  })

  it('shrinks to 480 pixels and gives a WebP', async () => {
    stubBitmap(1200, 600)
    const canvases = stubCanvas(['image/webp'])
    const thumb = await thumbnailImage(new Blob(['x']), 'foto')
    expect(thumb?.name).toBe('foto.webp')
    expect(thumb?.type).toBe('image/webp')
    expect(canvases[0]).toEqual({ width: 480, height: 240 })
  })

  it('does not enlarge a small picture and falls back to JPEG', async () => {
    stubBitmap(100, 50)
    const canvases = stubCanvas(['image/png', 'image/jpeg'])
    const thumb = await thumbnailImage(new Blob(['x']))
    expect(thumb?.name).toBe('miniatuur.jpg')
    expect(canvases[0]).toEqual({ width: 100, height: 50 })
  })

  it('is null when the browser cannot read, draw or encode the picture', async () => {
    vi.stubGlobal('createImageBitmap', () => Promise.reject(new Error('geen plaatje')))
    expect(await thumbnailImage(new Blob(['x']))).toBeNull()

    stubBitmap(10, 10)
    vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue(null)
    expect(await thumbnailImage(new Blob(['x']))).toBeNull()

    vi.restoreAllMocks()
    stubCanvas([null, null])
    expect(await thumbnailImage(new Blob(['x']))).toBeNull()
    vi.restoreAllMocks()
    stubCanvas(['image/png', 'image/gif'])
    expect(await thumbnailImage(new Blob(['x']))).toBeNull()
  })
})

describe('resizedImage', () => {
  afterEach(() => {
    vi.restoreAllMocks()
    vi.unstubAllGlobals()
  })

  it('returns a small picture as it is and an unreadable file untouched', async () => {
    const file = new File(['x'], 'a.png', { type: 'image/png' })
    stubBitmap(100, 100)
    expect(await resizedImage(file)).toBe(file)
    vi.stubGlobal('createImageBitmap', () => Promise.reject(new Error('nee')))
    expect(await resizedImage(file)).toBe(file)
  })

  it('draws a large picture smaller as JPEG', async () => {
    stubBitmap(2400, 1200)
    stubCanvas(['image/jpeg'])
    const resized = await resizedImage(new File(['x'], 'grote.png', { type: 'image/png' }))
    expect(resized.name).toBe('grote.jpg')
    expect(resized.type).toBe('image/jpeg')
  })
})
