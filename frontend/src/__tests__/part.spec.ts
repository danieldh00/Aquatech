import { beforeEach, describe, expect, it } from 'vitest'

import { choosePart, ofBothParts } from '@/part'
import { signIn } from './fake-api'

describe('ofBothParts', () => {
  beforeEach(async () => {
    localStorage.clear()
    await signIn()
  })

  it('asks a list behind a count for both parts, only while one part is chosen', () => {
    choosePart('')
    expect(ofBothParts('/facturen')).toBe('/facturen')
    choosePart('aquatechshop')
    expect(ofBothParts('/facturen')).toBe('/facturen?soort=')
    expect(ofBothParts('/werkorders?status=gereed')).toBe('/werkorders?status=gereed&soort=')
    expect(ofBothParts('/werkorders/abc')).toBe('/werkorders/abc')
    expect(ofBothParts('/meldingen')).toBe('/meldingen')
    choosePart('')
  })
})
