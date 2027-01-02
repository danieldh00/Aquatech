import { describe, expect, it } from 'vitest'

import type { SeoTip } from '@/api/website-tips'

import { readLinks, writeLinks } from '../footer-links'
import { byCheck, photosFor, textHtml } from '../seo'

const tip = (check: string, detail: string): SeoTip => ({ check, level: 'advice', title: check, advice: '', source: null, place: '', detail })

describe('SEO tips and links of the website (TAK-0635)', () => {
  it('puts the findings of one check together and keeps the order', () => {
    expect(byCheck([tip('a', '1'), tip('b', '2'), tip('a', '3')]).map((group) => group.map((found) => found.detail))).toEqual([['1', '3'], ['2']])
  })

  it('leads to the photos only for a tip that is solved there', () => {
    expect(photosFor('missing-alt')?.to).toBe('/website/afbeeldingen?toon=zonder-alt')
    expect(photosFor('long-title')).toBeNull()
  })

  it('reads the links of the footer and writes them back', () => {
    const lines = 'Home | /\nVoorwaarden | /pdf/voorwaarden.pdf'
    expect(writeLinks(readLinks(lines))).toBe(lines)
    expect(writeLinks([{ label: ' A|B ', path: '/a' }, { label: '', path: '' }, { label: 'Half', path: '' }])).toBe('A B | /a\nHalf | ')
  })
})

describe('a new text of AI', () => {
  it('cannot bring tags along', () => {
    expect(textHtml('Kop & <b>', ['<script>', 'Twee'])).toBe('<h2>Kop &amp; &lt;b&gt;</h2><p>&lt;script&gt;</p><p>Twee</p>')
    expect(textHtml('', ['Een'])).toBe('<p>Een</p>')
  })
})
