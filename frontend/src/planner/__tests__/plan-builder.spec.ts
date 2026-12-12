import { describe, expect, it } from 'vitest'
import { buildPlan, summarizePlan } from '../kern/plan-builder.js'

const garden = {
  naam: 'Test',
  vlakken: [
    { soort: 'lawn', naam: 'Gazon', punten: [{ x: 0, y: 0 }, { x: 12, y: 0 }, { x: 12, y: 8 }, { x: 0, y: 8 }] },
    { soort: 'bed', naam: 'Border', punten: [{ x: 0, y: 8 }, { x: 12, y: 8 }, { x: 12, y: 10 }, { x: 0, y: 10 }] },
  ],
  druk: 3.2,
  debiet: 1.8,
}

describe('plannerkern', () => {
  it('plaatst sproeiers, maakt zones en een stuklijst', () => {
    const built = buildPlan(garden)
    expect(built.problems).toBeUndefined()
    expect(built.report?.sproeiers.totaal).toBeGreaterThan(0)
    expect(built.report?.zones.length).toBeGreaterThan(0)
    expect(built.report?.stuklijst.some((row) => row.code === 'PE-25')).toBe(true)
    expect(summarizePlan(built.state ?? { areas: [], elements: [], sprinklers: [], zones: [] }).naam).toBe('Test')
  })

  it('gebruikt alleen het eigen assortiment met de eigen prijs', () => {
    const built = buildPlan(garden, { catalog: { articles: { 'PE-25': { name: 'Buis', price: 1.2, inStock: true } }, assortment: ['PE-25'] } })
    expect(built.report?.sproeiers.totaal).toBe(0)
    expect(built.report?.aandachtspunten.join(' ')).toContain('eigen assortiment')
  })

  it('geeft leesbare fouten bij een onbruikbaar vlak', () => {
    expect(buildPlan({ vlakken: [{ soort: 'lawn', punten: [{ x: 0, y: 0 }] }] }).problems).toEqual(['vlak 1: geef 3 tot 60 hoekpunten.'])
  })

  it('isoleert elke bouw: een eerder assortiment blijft niet hangen', () => {
    buildPlan(garden, { catalog: { articles: {}, assortment: ['PE-25'] } })
    expect(buildPlan(garden).report?.sproeiers.totaal).toBeGreaterThan(0)
  })
})
