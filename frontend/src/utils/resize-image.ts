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

/**
 * A small picture of `source` (a file or a downloaded blob) for the cards of the webshop: at most THUMB_SIDE on a
 * white canvas, as WebP, or JPEG where the browser cannot make WebP. Null when the browser cannot read the picture.
 */
export async function thumbnailImage(source: Blob, name = 'miniatuur'): Promise<File | null> {
  let bitmap: ImageBitmap
  try {
    bitmap = await createImageBitmap(source)
  } catch {
    return null
  }
  try {
    const scale = Math.min(1, THUMB_SIDE / Math.max(bitmap.width, bitmap.height))
    const canvas = document.createElement('canvas')
    canvas.width = Math.max(1, Math.round(bitmap.width * scale))
    canvas.height = Math.max(1, Math.round(bitmap.height * scale))
    const context = canvas.getContext('2d')
    if (context === null) return null
    context.fillStyle = '#ffffff'
    context.fillRect(0, 0, canvas.width, canvas.height)
    context.drawImage(bitmap, 0, 0, canvas.width, canvas.height)
    let blob = await new Promise<Blob | null>((resolve) => { canvas.toBlob(resolve, 'image/webp', 0.8) })
    if (blob === null || blob.type !== 'image/webp') blob = await new Promise<Blob | null>((resolve) => { canvas.toBlob(resolve, 'image/jpeg', 0.8) })
    if (blob === null || !/^image\/(webp|jpeg)$/.test(blob.type)) return null
    return new File([blob], `${name}.${blob.type === 'image/webp' ? 'webp' : 'jpg'}`, { type: blob.type })
  } finally {
    bitmap.close()
  }
}
