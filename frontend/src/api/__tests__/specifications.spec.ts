import { describe, expect, it } from 'vitest'

import type { ApiClient } from '../http'
import { cellText, downloadSpecExport, horsepowerFromKw, isHorsepower } from '../specifications'

describe('cellText', () => {
  it('is empty without values', () => {
    expect(cellText({ type: 'getal' }, undefined)).toBe('')
    expect(cellText({ type: 'tekst' }, [])).toBe('')
  })

  it('writes numbers with a Dutch comma', () => {
    expect(cellText({ type: 'getal' }, ['0.37', '2'])).toBe('0,37; 2')
  })

  it('writes yes and no as words and keeps other text', () => {
    expect(cellText({ type: 'janee' }, ['ja', 'nee', 'onbekend'])).toBe('Ja; Nee; onbekend')
  })

  it('joins choices and text as they are', () => {
    expect(cellText({ type: 'keuzelijst' }, ['RVS', 'Messing'])).toBe('RVS; Messing')
  })
})

describe('isHorsepower', () => {
  it('only matches a number attribute in pk', () => {
    expect(isHorsepower({ type: 'getal', unit: ' PK ' })).toBe(true)
    expect(isHorsepower({ type: 'getal', unit: 'kW' })).toBe(false)
    expect(isHorsepower({ type: 'tekst', unit: 'pk' })).toBe(false)
  })
})

describe('horsepowerFromKw', () => {
  it('multiplies by 1,36 with two decimals', () => {
    expect(horsepowerFromKw('0,37')).toBe('0,5')
    expect(horsepowerFromKw('1,1')).toBe('1,5')
  })

  it('is empty for empty or non-numeric text', () => {
    expect(horsepowerFromKw('  ')).toBe('')
    expect(horsepowerFromKw('veel')).toBe('')
  })
})

describe('downloadSpecExport', () => {
  /**
   * A client that only records the download path.
   * @param paths receives every requested path
   * @returns the stub client
   */
  const recorder = (paths: string[]): ApiClient =>
    ({
      download: (path: string) => {
        paths.push(path)
        return Promise.resolve({ blob: new Blob(), filename: 'x.xlsx' })
      },
    }) as unknown as ApiClient

  it('sends only the category without filters', async () => {
    const paths: string[] = []
    await downloadSpecExport({ categoryId: 'c1' }, recorder(paths))
    expect(paths).toEqual(['/api/articles/specs/export?category_id=c1'])
  })

  it('adds brand, supplier and only-empty when given', async () => {
    const paths: string[] = []
    await downloadSpecExport({ categoryId: 'c1', brandId: 'b1', supplierId: 's1', onlyEmpty: true }, recorder(paths))
    expect(paths).toEqual(['/api/articles/specs/export?category_id=c1&brand_id=b1&supplier_id=s1&only_empty=1'])
  })
})
