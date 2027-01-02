import { describe, expect, it } from 'vitest'

import type { PhotoPlace, SitePhoto } from '@/api/website-photos'

import { canBeLighter, findPhotos, sizeOf } from '../photos'

const place = (values: Partial<PhotoPlace> = {}): PhotoPlace => ({ kind: 'paginas', id: '1', label: 'Over ons', places: ['Foto 1'], alt: null, no_alt: false, ...values })
const photo = (path: string, values: Partial<SitePhoto> = {}): SitePhoto => ({ path, size: 88_000, original_size: null, heavy: false, pages: [place()], ...values })

const photos = [
  photo('images/1700000000_tuin.webp', { heavy: true }),
  photo('images/pomp.webp', { pages: [place({ alt: '', no_alt: true, label: 'Waterbron' })] }),
  photo('images/los.webp', { heavy: true, pages: [] }),
]
const found = (filter: string, search = ''): string[] => findPhotos(photos, filter, search).map((entry) => entry.path)

describe('the photos of the website', () => {
  it('finds them by kind, name and page', () => {
    expect(found('alles')).toHaveLength(3)
    expect(found('tekst')).toEqual(['images/pomp.webp'])
    expect(found('zonder-alt')).toEqual(['images/pomp.webp'])
    // A heavy photo that nobody sees slows nothing down.
    expect(found('zwaar')).toEqual(['images/1700000000_tuin.webp'])
    expect(found('ongebruikt')).toEqual(['images/los.webp'])
    expect(found('alles', 'over TUIN')).toEqual(['images/1700000000_tuin.webp'])
    expect(found('alles', 'waterbron')).toEqual(['images/pomp.webp'])
  })

  it('knows which one can be lighter and how large it was', () => {
    expect(canBeLighter(photo('images/a.webp', { heavy: true }))).toBe(true)
    expect(canBeLighter(photo('images/a.gif', { heavy: true }))).toBe(false)
    expect(canBeLighter(photo('images/a.webp', { heavy: true, original_size: 900_000 }))).toBe(false)
    expect(sizeOf(photo('images/a.webp', { original_size: 612_400 }))).toBe('88 kB, was 612 kB')
    expect(sizeOf(photo('images/a.webp', { size: null }))).toBe('Bestand ontbreekt')
  })
})
