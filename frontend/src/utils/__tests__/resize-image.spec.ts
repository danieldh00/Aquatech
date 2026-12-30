import { afterEach, describe, expect, it, vi } from 'vitest'

import { resizedImage, shopImages } from '../resize-image'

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

describe('shopImages', () => {
  afterEach(() => {
    vi.restoreAllMocks()
    vi.unstubAllGlobals()
  })

  it('makes a small one of 480 and a medium one of 1100 pixels as WebP', async () => {
    stubBitmap(1536, 1024)
    const canvases = stubCanvas(['image/webp', 'image/webp'])
    const images = await shopImages(new Blob(['x']))
    expect(images?.thumb.name).toBe('thumb.webp')
    expect(images?.medium.type).toBe('image/webp')
    expect(canvases).toEqual([{ width: 480, height: 320 }, { width: 1100, height: 733 }])
  })

  it('does not enlarge a small picture and falls back to JPEG', async () => {
    stubBitmap(100, 50)
    const canvases = stubCanvas(['image/png', 'image/jpeg', 'image/png', 'image/jpeg'])
    const images = await shopImages(new Blob(['x']))
    expect(images?.medium.name).toBe('medium.jpg')
    expect(canvases[canvases.length - 1]).toEqual({ width: 100, height: 50 })
  })

  it('lowers the quality until the picture fits the limit of the server', async () => {
    stubBitmap(1100, 1100)
    vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue({ fillRect: vi.fn(), drawImage: vi.fn() } as unknown as CanvasRenderingContext2D)
    vi.spyOn(HTMLCanvasElement.prototype, 'toBlob').mockImplementation(function (this: HTMLCanvasElement, callback, type, quality) {
      callback(new Blob([new Uint8Array(this.width === 1100 && Number(quality) > 0.7 ? 400_000 : 90_000)], { type }))
    })
    expect((await shopImages(new Blob(['x'])))?.medium.size).toBe(90_000)
  })

  it('is null when the browser cannot read, draw or encode the picture', async () => {
    vi.stubGlobal('createImageBitmap', () => Promise.reject(new Error('geen plaatje')))
    expect(await shopImages(new Blob(['x']))).toBeNull()

    stubBitmap(10, 10)
    vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue(null)
    expect(await shopImages(new Blob(['x']))).toBeNull()

    vi.restoreAllMocks()
    stubCanvas([])
    expect(await shopImages(new Blob(['x']))).toBeNull()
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
