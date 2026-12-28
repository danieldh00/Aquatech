import { beforeEach, describe, expect, it } from 'vitest'

import { emptyForm, gardenAreas, loadForm, saveForm, sizeErrors, tapFlow, toNumber, type GardenForm } from '../garden'

const form = (changes: Partial<GardenForm>): GardenForm => ({ ...emptyForm(), ...changes })
const none = { border: null, haag: null, terras: null }

describe('the garden of a visitor (Melding: TAK-0550)', () => {
  beforeEach(() => { localStorage.clear() })

  it('reads a number with a comma and refuses anything else', () => {
    expect(toNumber(' 8,5 ')).toBe(8.5)
    for (const text of ['', '8,', '-3', '8m', '1e3']) expect(toNumber(text)).toBeNull()
  })

  it('makes a rectangle with a terrace in front and the border and hedge behind it', () => {
    const areas = gardenAreas(form({ extras: { border: '1', haag: '0,6', terras: '3' } }))
    expect(areas?.map((area) => [area.type, area.pts[0], area.pts[2]])).toEqual([
      ['lawn', { x: 0, y: 0 }, { x: 10, y: 8 }],
      ['dry', { x: 0, y: -3 }, { x: 10, y: 0 }],
      ['bed', { x: 0, y: 8 }, { x: 10, y: 9 }],
      ['hedge', { x: 0, y: 9 }, { x: 10, y: 9.6 }],
    ])
  })

  it('leaves a corner out of an L shape', () => {
    expect(gardenAreas(form({ shape: 'l-vorm' }))?.[0]?.pts).toEqual([
      { x: 0, y: 0 }, { x: 6, y: 0 }, { x: 6, y: 3 }, { x: 10, y: 3 }, { x: 10, y: 8 }, { x: 0, y: 8 },
    ])
  })

  it('runs the lawn around the house and its terrace', () => {
    const areas = gardenAreas(form({ shape: 'huis', extras: { ...none, terras: '2' } }))
    expect(areas?.map((area) => area.name)).toEqual(['Gazon', 'Huis', 'Terras'])
    expect(areas?.[0]?.pts[2]).toEqual({ x: 3, y: 5 })
    expect(areas?.[2]?.pts).toEqual([{ x: 3, y: 3 }, { x: 7, y: 3 }, { x: 7, y: 5 }, { x: 3, y: 5 }])
  })

  it('gives no garden while a size is missing, too large or does not fit', () => {
    expect(sizeErrors(form({ width: '' }))).toHaveProperty('width')
    expect(sizeErrors(form({ length: '51' }))).toHaveProperty('length')
    expect(sizeErrors(form({ shape: 'huis', innerWidth: '10' }))).toHaveProperty('innerWidth')
    expect(sizeErrors(form({ shape: 'huis', extras: { ...none, terras: '5' } }))).toHaveProperty('innerLength')
    expect(sizeErrors(form({ extras: { ...none, border: '' } }))).toHaveProperty('border')
    expect(gardenAreas(form({ width: '' }))).toBeNull()
    // A corner that is not asked for does not count.
    expect(sizeErrors(form({ innerWidth: '99' }))).toEqual({})
  })

  it('turns the bucket test into water per hour', () => {
    expect(tapFlow(form({ seconds: '18' }))).toBe(2)
    expect(tapFlow(form({ seconds: '30' }))).toBe(1.2)
    for (const seconds of ['', '0', '2', '900']) expect(tapFlow(form({ seconds }))).toBeNull()
    expect(tapFlow(form({ tapKnown: false }))).toBe(2)
  })

  it('remembers the answers and ignores what it does not know', () => {
    const answers = form({ shape: 'huis', width: '12,5', extras: { ...none, haag: '1' }, tapKnown: false })
    saveForm(answers)
    expect(loadForm()).toEqual(answers)
    localStorage.setItem('aquatech-planner-gast-maten', '{"width":5,"shape":"rond","extras":[1]}')
    expect(loadForm()).toEqual(emptyForm())
    localStorage.setItem('aquatech-planner-gast-maten', '{')
    expect(loadForm()).toEqual(emptyForm())
  })
})
