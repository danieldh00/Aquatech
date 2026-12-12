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
