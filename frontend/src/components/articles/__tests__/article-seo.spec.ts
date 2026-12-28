import { describe, expect, it } from 'vitest'

import { searchPreview, seoAdvice, type ArticleSeoInput } from '../article-seo'

const good: ArticleSeoInput = {
  name: 'Hunter PGP sproeier', brand: 'Hunter', seoTitle: 'Hunter PGP sproeier voor grote gazons',
  seoDescription: 'De Hunter PGP beregent grote gazons gelijkmatig. Verstelbaar van 40 tot 360 graden.',
  description: 'woord '.repeat(30), hasImage: true, brandNames: ['Hunter', 'Rain Bird'], inherited: null,
}
const fields = (change: Partial<ArticleSeoInput>) => seoAdvice({ ...good, ...change }).map((item) => item.field)

describe('seoAdvice', () => {
  it('has nothing to say when everything is in order', () => {
    expect(seoAdvice(good)).toEqual([])
  })

  it('names every empty field', () => {
    expect(fields({ brand: '', seoTitle: '', seoDescription: ' ', description: '', hasImage: false })).toEqual(['title', 'description', 'brand', 'text', 'image'])
  })

  it('names a long title, a short description, a keyword list, a short text and an unfinished name', () => {
    expect(fields({ seoTitle: 'x'.repeat(61) })).toEqual(['title'])
    expect(fields({ seoDescription: 'Te kort.' })).toEqual(['description'])
    expect(seoAdvice({ ...good, seoDescription: 'sproeier, tuin, gazon' })[0]?.text).toContain('lijst met zoekwoorden')
    expect(seoAdvice({ ...good, description: '## Kop\n* **vet** woord' })[0]?.text).toContain('(3 woorden)')
    expect(fields({ name: 'Hunter PGP (wordt aan gewerkt)' })).toEqual(['name'])
  })

  it('recognises a known brand in the name as a whole word', () => {
    expect(seoAdvice({ ...good, brand: '', name: 'Sproeier Rain-Bird 5004' })[0]?.text).toContain('Rain Bird')
    expect(seoAdvice({ ...good, brand: '', name: 'Hunterdop' })[0]?.text).not.toContain('Hunter')
  })

  it('does not ask a sub-article for what it takes over from its main product', () => {
    const inherited = { brand: 'Hunter', seo_description: 'Een zin over de sproeier.', description: 'woord '.repeat(30) }
    expect(fields({ brand: '', seoDescription: '', description: '', inherited })).toEqual([])
  })
})

describe('searchPreview', () => {
  it('shows the own texts, else what the shop makes itself', () => {
    expect(searchPreview(good)).toEqual({ title: good.seoTitle, description: good.seoDescription })
    expect(searchPreview({ ...good, seoTitle: '', seoDescription: 'tuin, gazon', description: '**Sterke** sproeier.' })).toEqual({ title: 'Hunter PGP sproeier – Aquatechshop.nl', description: 'Sterke sproeier.' })
  })
})
