/** A picture is sent at most this wide or high; the server accepts more, but a phone photo does not need it. */
export const MAX_IMAGE_SIDE = 1200

/**
 * The file as it should go up: a picture larger than `maxSide` (default MAX_IMAGE_SIDE) is drawn smaller on a white canvas and sent as
 * JPEG; a smaller picture goes up unchanged. A file the browser cannot read as a picture is returned as it is, so the
 * server gives the reason.
 */
export async function resizedImage(file: File, maxSide: number = MAX_IMAGE_SIDE): Promise<File> {
  let bitmap: ImageBitmap
  try {
    bitmap = await createImageBitmap(file)
  } catch {
    return file
  }
  try {
    const scale = Math.min(1, maxSide / Math.max(bitmap.width, bitmap.height))
    if (scale === 1) return file
    const canvas = document.createElement('canvas')
    canvas.width = Math.max(1, Math.round(bitmap.width * scale))
    canvas.height = Math.max(1, Math.round(bitmap.height * scale))
    const context = canvas.getContext('2d')
    if (context === null) return file
    context.fillStyle = '#ffffff'
    context.fillRect(0, 0, canvas.width, canvas.height)
    context.drawImage(bitmap, 0, 0, canvas.width, canvas.height)
    const blob = await new Promise<Blob | null>((resolve) => { canvas.toBlob(resolve, 'image/jpeg', 0.85) })
    if (blob === null) return file
    return new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' })
  } finally {
    bitmap.close()
  }
}

/** The small picture for the webshop cards: at most this wide or high. */
export const THUMB_SIDE = 480

/** The smaller versions of an article picture for the webshop: the names and limits of PictureSize in the backend. */
const SHOP_SIZES = {
  /** For the product cards. */
  thumb: { side: THUMB_SIDE, maxBytes: 102_400 },
  /** For the product page, sharp on a phone and on a screen with double pixels. */
  medium: { side: 1100, maxBytes: 307_200 },
}
export type ShopImages = Record<keyof typeof SHOP_SIZES, File>

/** From good to smaller: the first quality that stays within the limit is used. */
const QUALITIES = [0.82, 0.7, 0.55]

/** The canvas as WebP, or as JPEG where the browser cannot make WebP; null when it can do neither within `maxBytes`. */
async function encoded(canvas: HTMLCanvasElement, maxBytes: number): Promise<Blob | null> {
  for (const quality of QUALITIES) {
    for (const type of ['image/webp', 'image/jpeg']) {
      const blob = await new Promise<Blob | null>((resolve) => { canvas.toBlob(resolve, type, quality) })
      if (blob?.type !== type) continue
      if (blob.size <= maxBytes) return blob
      break
    }
  }
  return null
}

/**
 * The smaller versions of `source` (a file or a downloaded blob) for the webshop, on a white canvas and never enlarged.
 * Null when the browser cannot read or draw the picture.
 */
export async function shopImages(source: Blob): Promise<ShopImages | null> {
  let bitmap: ImageBitmap
  try {
    bitmap = await createImageBitmap(source)
  } catch {
    return null
  }
  const draw = async (name: keyof ShopImages): Promise<File | null> => {
    const { side, maxBytes } = SHOP_SIZES[name]
    const scale = Math.min(1, side / Math.max(bitmap.width, bitmap.height))
    const canvas = document.createElement('canvas')
    canvas.width = Math.max(1, Math.round(bitmap.width * scale))
    canvas.height = Math.max(1, Math.round(bitmap.height * scale))
    const context = canvas.getContext('2d')
    if (context === null) return null
    context.fillStyle = '#ffffff'
    context.fillRect(0, 0, canvas.width, canvas.height)
    context.imageSmoothingQuality = 'high'
    context.drawImage(bitmap, 0, 0, canvas.width, canvas.height)
    const blob = await encoded(canvas, maxBytes)
    return blob === null ? null : new File([blob], `${name}.${blob.type === 'image/webp' ? 'webp' : 'jpg'}`, { type: blob.type })
  }
  try {
    const thumb = await draw('thumb')
    const medium = await draw('medium')
    return thumb === null || medium === null ? null : { thumb, medium }
  } finally {
    bitmap.close()
  }
}
