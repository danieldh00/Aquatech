import { sendLighterPhoto, type SitePhoto } from '@/api/website-photos'
import { smallPhoto } from '@/website/site/shrink-photo'

import { imageUrl, nameOf } from './site-images'

const FILTERS: { value: string, label: string, fits: (photo: SitePhoto) => boolean }[] = [
  { value: 'alles', label: 'Alle foto\'s', fits: () => true },
  { value: 'tekst', label: 'Foto\'s in een tekst', fits: (photo) => photo.pages.some((page) => page.alt !== null) },
  { value: 'zonder-alt', label: 'Zonder alt-tekst', fits: (photo) => photo.pages.some((page) => page.no_alt) },
  { value: 'zwaar', label: 'Zware foto\'s', fits: (photo) => photo.heavy && photo.pages.length > 0 },
  { value: 'ongebruikt', label: 'Op geen pagina', fits: (photo) => photo.pages.length === 0 },
]
export const PHOTO_FILTERS: readonly { value: string, label: string }[] = FILTERS

/** The photos that fit, by the words in their name or in that of a page. */
export function findPhotos(photos: SitePhoto[], filter: string, search: string): SitePhoto[] {
  const fits = FILTERS.find((entry) => entry.value === filter)?.fits ?? (() => true)
  const words = search.toLowerCase().split(/\s+/)
  return photos.filter((photo) => {
    if (!fits(photo)) return false
    const text = [nameOf(photo.path), ...photo.pages.map((page) => page.label)].join(' ').toLowerCase()
    return words.every((word) => text.includes(word))
  })
}

/** Whether the button can do something: not twice for one photo, and a GIF can move. */
export const canBeLighter = (photo: SitePhoto): boolean => photo.heavy && photo.original_size === null && !/\.gif$/i.test(photo.path)

const kilobytes = (size: number): string => `${String(Math.max(1, Math.round(size / 1000)))} kB`

export function sizeOf(photo: SitePhoto): string {
  if (photo.size === null) return 'Bestand ontbreekt'
  return kilobytes(photo.size) + (photo.original_size === null ? '' : `, was ${kilobytes(photo.original_size)}`)
}

/** Makes a photo of the website lighter in this browser, and shows that one everywhere. Gives why it did not work, or null. */
export async function lighten(path: string): Promise<string | null> {
  const answer = await fetch(imageUrl(path)).catch(() => null)
  if (answer?.ok !== true) return 'De foto kon niet worden opgehaald.'
  const blob = await answer.blob()
  const file = new File([blob], 'foto', { type: blob.type })
  const small = await smallPhoto(file, true)
  if (small === file) return 'Deze foto kan niet lichter.'
  if (small.type !== 'image/webp') return 'Deze browser kan geen WebP maken. Gebruik Chrome, Edge of Firefox.'
  await sendLighterPhoto(path, small)
  return null
}
