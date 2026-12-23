import { describe, expect, it } from 'vitest'
import { install as installBom } from '../kern/bom.js'
import { install as installCatalog } from '../kern/catalog.js'
import { install as installGeometry } from '../kern/geometry.js'
import { install as installHydraulics } from '../kern/hydraulics.js'
import { install as installPlanner } from '../kern/planner.js'
import { install as installSimulation } from '../kern/simulation.js'
import { install as installSprinklerLib } from '../kern/sprinklerlib.js'
import { buildPlan, quoteLinesFromPlan, summarizePlan, workOrderZones } from '../kern/plan-builder.js'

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

  it('covers a lawn as the planner screen does, not with one head (TAK-0384)', () => {
    const lawn = (width: number, height: number) => ({ vlakken: [{ soort: 'lawn', punten: [{ x: 0, y: 0 }, { x: width, y: 0 }, { x: width, y: height }, { x: 0, y: height }] }] })
    expect(buildPlan(lawn(12, 8)).report?.sproeiers.totaal).toBeGreaterThanOrEqual(4)
    const built = buildPlan({ ...lawn(20, 15), sproeiertype: 'spray' })
    expect(built.report?.sproeiers.totaal).toBeGreaterThan(10)

    const kernel: { Simulation?: { simulate: (state: unknown) => { stats: { coveredPct: number } } } } & Record<string, unknown> = {}
    for (const install of [installGeometry, installSprinklerLib, installCatalog, installSimulation]) install(kernel)
    expect(kernel.Simulation?.simulate(built.state).stats.coveredPct).toBeGreaterThan(99)
  })

  it('lists tees in the size of the pipe, also for 40 and 50 mm (TAK-0384)', () => {
    const kernel: { Hydraulics?: { calculate: (state: unknown) => { pipes: { dn: number }[]; zones: { edges: { dn: number }[]; dnAt: number[] }[] } }; BOM?: { build: (state: unknown) => { code: string; qty: number }[] } } & Record<string, unknown> = {}
    for (const install of [installGeometry, installSprinklerLib, installCatalog, installSimulation, installPlanner, installHydraulics, installBom]) install(kernel)
    const built = buildPlan({ vlakken: [{ soort: 'lawn', punten: [{ x: 0, y: 0 }, { x: 40, y: 0 }, { x: 40, y: 25 }, { x: 0, y: 25 }] }], debiet: 10, sproeiertype: 'rotor' })
    const largest = Math.max(...(kernel.Hydraulics?.calculate(built.state).pipes ?? []).map((pipe) => pipe.dn))
    expect(largest).toBeGreaterThan(32)
    const codes = (built.report?.stuklijst ?? []).map((row) => row.code)
    expect(codes.some((code) => code === 'FIT-T-40' || code === 'FIT-T-50')).toBe(true)
  })

  it('geeft zones, ontwerp en kopafstelling voor een werkorder', () => {
    const built = buildPlan(garden)
    const result = workOrderZones(built.state ?? { areas: [], elements: [], sprinklers: [], zones: [] })
    expect(result.zones.length).toBeGreaterThan(0)
    expect(result.zones[0]?.parts).not.toBe('')
    expect(result.design?.sprinklers).toBe(built.report?.sproeiers.totaal)
    expect(result.heads.length).toBe(result.design?.sprinklers)
    expect(workOrderZones({ areas: [], elements: [], sprinklers: [], zones: [] }).zones).toEqual([])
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

  it('maakt offerteregels uit een plan: materiaal, arbeid op kwartieren en voorrijkosten', () => {
    const built = buildPlan(garden)
    const quote = quoteLinesFromPlan(built.state ?? { areas: [], elements: [], sprinklers: [], zones: [] }, {}, { hourlyRate: 60, markupPct: 10, vatRate: 21, callOutFee: 35 })
    const material = quote.lines.filter((line) => line.section === 'materiaal')
    const labour = quote.lines.filter((line) => line.section === 'arbeid')
    expect(material.length).toBeGreaterThan(0)
    expect(labour.length).toBeGreaterThan(0)
    expect(labour.every((line) => line.price === 60 && line.unit === 'uur' && Number.isInteger(line.qty * 4))).toBe(true)
    expect(quote.lines[quote.lines.length - 1]).toMatchObject({ section: 'overig', description: 'Voorrijkosten', qty: 1, price: 35, vat: 21 })
    expect(quote.summary.sprinklers).toBeGreaterThan(0)
  })

  it('slaat vlakken met kapotte hoekpunten over en meldt een plan zonder beregening', () => {
    const quote = quoteLinesFromPlan({ areas: [{ type: 'lawn', pts: [{ x: 0, y: 0 }] }], elements: [], sprinklers: [], zones: [] })
    expect(quote.lines).toEqual([])
    expect(quote.warnings.join(' ')).toContain('geen sproeiers')
  })
})
