import { describe, expect, it, vi } from 'vitest'
import { install as installBom } from '../kern/bom.js'
import { install as installCatalog } from '../kern/catalog.js'
import { install as installGeometry } from '../kern/geometry.js'
import { install as installHydraulics } from '../kern/hydraulics.js'
import { install as installPlanner } from '../kern/planner.js'
import { install as installSimulation } from '../kern/simulation.js'
import { install as installSprinklerLib } from '../kern/sprinklerlib.js'
import backendCodes from '../../../../backend/resources/planner/codes.json'
import { buildPlan, loadLab, quoteLinesFromPlan, summarizePlan, workOrderZones } from '../kern/plan-builder.js'

// These tests build whole designs: thousands of trial layouts, pure calculation of 0.2 to 0.7 s each. A busy CI runner needs up to
// nine times as long, over the standard limit of 5 s. The limit is only there to stop a test that hangs.
vi.setConfig({ testTimeout: 30_000 })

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

/** The corner points of a rectangle in metres. */
const rect = (x: number, y: number, width: number, height: number) => [{ x, y }, { x: x + width, y }, { x: x + width, y: y + height }, { x, y: y + height }]
/** The kernel with only the standard catalogue, to look at a built plan from the outside. */
const kernel = () => {
  const lab: Record<string, unknown> = {}
  for (const install of [installGeometry, installSprinklerLib, installCatalog, installSimulation, installPlanner, installHydraulics, installBom]) install(lab)
  return lab as {
    Simulation: { simulate: (state: unknown) => { stats: { coveredPct: number; dryM2?: number } } }
    Hydraulics: { calculate: (state: unknown) => { zones: { ok: boolean }[]; warnings: string[] } }
    BOM: { schedule: (state: unknown) => { pr: number }[] }
  }
}
type Head = { type: string; x: number; y: number; r: number; arc: number; model?: string }

describe('design around and inside areas (TAK-0526)', () => {
  it.each([
    ['house', 'dry', rect(0, 0, 20, 20), rect(6, 6, 8, 8), 336],
    ['terrace', 'dry', rect(0, 0, 20, 15), rect(7.5, 5.5, 5, 4), 280],
    ['border', 'bed', rect(0, 0, 18, 14), rect(7, 5.5, 4, 3), 240],
  ])('puts no head in a %s inside the lawn and leaves it out of the lawn area', (_name, kind, lawn, inner, net) => {
    const built = buildPlan({ vlakken: [{ soort: 'lawn', punten: lawn }, { soort: kind, punten: inner }], druk: 3.5, debiet: 3 })
    const [low, high] = [inner[0], inner[2]]
    const inside = (built.state?.sprinklers as Head[]).filter((head) => low && high && head.x > low.x + 0.15 && head.x < high.x - 0.15 && head.y > low.y + 0.15 && head.y < high.y - 0.15)
    expect(inside).toEqual([])
    expect(built.report?.sproeiers.totaal).toBeGreaterThan(4)
    expect(built.report?.vlakken[0]?.oppervlakM2).toBe(net)
    expect(built.report?.zones.every((zone) => zone.ok)).toBe(true)
    expect(kernel().Simulation.simulate(built.state).stats.coveredPct).toBeGreaterThan(95)
    expect(workOrderZones(built.state ?? {}).design?.lawn_m2).toBe(net)
    expect(quoteLinesFromPlan(built.state ?? {}).summary.lawnM2).toBe(net)
  })

  it('warns about a head that stands in a house on the lawn', () => {
    const built = buildPlan({ vlakken: [{ soort: 'lawn', punten: rect(0, 0, 20, 20) }], druk: 3.5, debiet: 3 })
    const state = { ...built.state, areas: [...(built.state?.areas ?? []), { id: 'h', type: 'dry', name: 'Huis', pts: rect(6, 6, 8, 8) }] }
    expect((built.state?.sprinklers as Head[]).some((head) => head.x > 6.2 && head.x < 13.8 && head.y > 6.2 && head.y < 13.8)).toBe(true)
    expect(summarizePlan(state).aandachtspunten.join(' ')).toContain('in een vlak dat geen gazon is')
  })

  it.each([
    ['pointed lawn of 2 by 7 m', [{ x: 0, y: 0 }, { x: 2, y: 0 }, { x: 1, y: 7 }]],
    ['lawn of 1.2 by 1.2 m', rect(0, 0, 1.2, 1.2)],
  ])('gives a %s water', (_name, points) => {
    const built = buildPlan({ vlakken: [{ soort: 'lawn', punten: points }] })
    expect((built.state?.sprinklers as Head[]).every((head) => head.type === 'strip' || head.arc >= 40)).toBe(true)
    expect(built.report?.zones.every((zone) => zone.ok && zone.debietLiterPerUur > 0)).toBe(true)
    expect(kernel().Simulation.simulate(built.state).stats.coveredPct).toBeGreaterThan(90)
  })

  it('does not call a zone without water in order and warns about dry lawn', () => {
    const state = {
      areas: [{ id: 'a1', type: 'lawn', name: 'Gazon', pts: [{ x: 0, y: 0 }, { x: 2, y: 0 }, { x: 1, y: 7 }] }], elements: [{ kind: 'source', x: 0, y: 0 }],
      sprinklers: [{ id: 's1', type: 'rotor', x: 1, y: 7, r: 7.9, arc: -4, start: 0 }], zones: [], settings: { pressure: 3.5, flow: 2 },
    }
    const report = summarizePlan(state)
    expect(report.zones.map((zone) => zone.ok)).toEqual([false])
    expect(report.aandachtspunten.join(' ')).toContain('er komt geen water uit')
    expect(report.aandachtspunten.join(' ')).toMatch(/Gazon.*%/)
  })

  it.each([[12, 8, 3.0, 2], [12, 8, 3.3, 2], [15, 10, 2.8, 2], [20, 20, 3.5, 1]])('chooses a type that works: %d by %d m, %d bar, %d m³/h', (width, height, pressure, flow) => {
    const report = buildPlan({ vlakken: [{ soort: 'lawn', punten: rect(0, 0, width, height) }], druk: pressure, debiet: flow }).report
    expect(report?.zones.every((zone) => zone.ok)).toBe(true)
    expect(report?.aandachtspunten).toEqual([])
  })

  it('uses the chosen nozzle for the run time and warns when heads in a zone differ', () => {
    const lab = kernel()
    const state = buildPlan({ vlakken: [{ soort: 'lawn', punten: rect(0, 0, 24, 24) }], sproeiertype: 'rotor', druk: 4, debiet: 4 }).state as Record<string, unknown> & { sprinklers: Head[] }
    lab.Hydraulics.calculate(state)
    const standard = lab.BOM.schedule(state).map((entry) => entry.pr)
    for (const head of state.sprinklers) head.model = 'RB5000-3.0'
    const calculated = lab.Hydraulics.calculate(state)
    const chosen = lab.BOM.schedule(state).map((entry) => entry.pr)
    expect(Math.min(...chosen)).toBeLessThan(Math.min(...standard) * 0.7)
    expect(calculated.warnings.join(' ')).toContain('ongelijk veel water')
  })
})

describe('own articles (TAK-0526)', () => {
  it('reports every part as missing when no own article has a code the planner knows', () => {
    for (const catalog of [{ articles: {}, assortment: ['KOP-123'] }, { articles: {}, assortment: [], unknownCodes: 1 }]) {
      const { report, state } = buildPlan(garden, { catalog })
      expect(state?.sprinklers.length, 'the design is still made').toBeGreaterThan(0)
      expect(report?.totaalMateriaalExclBtw).toBe(0)
      expect(report?.aandachtspunten.join(' ')).toContain('Niet in het eigen assortiment')
    }
  })

  it('finds an own article in lower case and keeps its id and own code for the quote', () => {
    const state = buildPlan(garden).state ?? {}
    const quote = quoteLinesFromPlan(state, { catalog: { articles: { 'pe-25': { id: 'article-1', code: 'BUIS-25-PN6', name: 'Eigen buis', price: 1.2, inStock: true } }, assortment: ['pe-25'] } })
    expect(quote.lines.filter((line) => line.section === 'materiaal')).toEqual([expect.objectContaining({ code: 'PE-25', articleId: 'article-1', ownCode: 'BUIS-25-PN6', description: 'Eigen buis', price: 1.2 })])
  })

  it('marks a line with a built-in price as indicative', () => {
    const material = quoteLinesFromPlan(buildPlan(garden).state ?? {}).lines.filter((line) => line.section === 'materiaal')
    expect(material.length).toBeGreaterThan(0)
    expect(material.every((line) => line.description.endsWith('(indicatieve prijs)'))).toBe(true)
  })

  it('has the same list of codes in the backend', () => {
    const { Catalog } = loadLab() as { Catalog: { articles: Record<string, unknown> } }
    expect(backendCodes).toEqual(Object.keys(Catalog.articles).sort())
  })
})
