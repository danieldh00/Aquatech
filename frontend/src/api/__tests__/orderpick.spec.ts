import { describe, expect, it } from 'vitest'

import { scanMatches, shippingLabel } from '@/api/orderpick'

describe('scanMatches', () => {
  const line = { scan_codes: ['8712345678906', 'UD.KBI.20.12@DOOS'] }

  it('matches an EAN or code exactly, ignoring capitals and spaces', () => {
    expect(scanMatches(line, '8712345678906')).toBe(true)
    expect(scanMatches(line, ' ud.kbi.20.12@doos ')).toBe(true)
  })

  it('matches an EAN with or without leading zeros', () => {
    expect(scanMatches({ scan_codes: ['0012345678905'] }, '12345678905')).toBe(true)
    expect(scanMatches({ scan_codes: ['12345678905'] }, '012345678905')).toBe(true)
  })

  it('refuses an empty or unknown code', () => {
    expect(scanMatches(line, '  ')).toBe(false)
    expect(scanMatches(line, 'UD.KBI.20.12')).toBe(false)
    expect(scanMatches(line, '8712345678907')).toBe(false)
  })
})

describe('shippingLabel', () => {
  it('names known methods and passes unknown ones', () => {
    expect(shippingLabel('dpd')).toBe('DPD')
    expect(shippingLabel('ophalen')).toBe('Afhalen')
    expect(shippingLabel('koerier')).toBe('koerier')
  })
})
