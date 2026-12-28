import { describe, expect, it } from 'vitest'
import { loadLab, quoteLinesFromPlan, summarizePlan, workOrderZones } from '../kern/plan-builder.js'

/*
 * Two gardens worked out by hand (TAK-0547). Every expected number below was calculated outside the kernel, from the rules
 * written beside it. A test that goes red here means a parts list or a quote changes: work the number out again by hand
 * and only then change it here. Never copy the new outcome of the kernel.
 *
 * Rules used: pipe in a zone = straight distance + 5%, main pipe + 15%, branch to a water point + 10%; on the parts list
 * + 10%, rounded up per size. 25 mm carries up to 1,870 l/h (1.5 m/s), the main pipe starts at 32 mm. A zone takes at most
 * 90% of the flow. Pressure loss: Hazen-Williams with C = 140 and + 10%, after 0.3 bar for the filter and 0.2 for the valve.
 */

type Point = { x: number; y: number }
const rect = (x: number, y: number, width: number, height: number): Point[] => [{ x, y }, { x: x + width, y }, { x: x + width, y: y + height }, { x, y: y + height }]
const head = (type: string, r: number, x: number, y: number, arc: number, start: number) => ({ id: [type, x, y].join('-'), type, r, x, y, arc, start })
/** Six heads on the edge of a lawn of two by one spacing: a quarter circle in each corner, a half circle in between. */
const sixHeads = (type: string, r: number, columns: [number, number, number], bottom: number) => [
  head(type, r, columns[0], 0, 90, 0), head(type, r, columns[1], 0, 180, 0), head(type, r, columns[2], 0, 90, 90),
  head(type, r, columns[0], bottom, 90, 270), head(type, r, columns[1], bottom, 180, 180), head(type, r, columns[2], bottom, 90, 180),
]
const element = (kind: string, x: number, y: number) => ({ id: kind, kind, x, y })

/** Lawn of 8 by 4 m with six spray heads; too much water for one zone. */
const smallGarden = {
  version: 1,
  meta: { name: 'Voortuin' },
  settings: { pressure: 3.5, flow: 1, level: 'expert', targetMm: 20, sessions: 3 },
  areas: [{ id: 'lawn', type: 'lawn', name: 'Gazon', pts: rect(0, 0, 8, 4) }],
  elements: [element('source', -6, -4), element('valvebox', -3, 0), element('controller', -3, -5)],
  sprinklers: sixHeads('spray', 4, [0, 4, 8], 4),
  zones: [],
}

/** Two lawns, a house on one of them, a border, a hedge, a planter and a water point: four zones of different kinds. */
const largeGarden = {
  version: 1,
  meta: { name: 'Achtertuin' },
  settings: { pressure: 4, flow: 3.5, level: 'expert', targetMm: 20, sessions: 3, methods: { bed: 'dripline', hedge: 'dripline', planter: 'drippers' } },
  areas: [
    { id: 'large', type: 'lawn', name: 'Groot gazon', pts: rect(0, 0, 20, 10) },
    { id: 'small', type: 'lawn', name: 'Klein gazon', pts: rect(-20, 0, 12, 6) },
    { id: 'house', type: 'dry', name: 'Huis', pts: rect(7, 3, 6, 4) },
    { id: 'border', type: 'bed', name: 'Border', pts: rect(0, -5, 10, 2) },
    { id: 'hedge', type: 'hedge', name: 'Haag', pts: rect(-16, -8.5, 6, 0.5) },
    { id: 'planter', type: 'planter', name: 'Bak', pts: rect(-9, -5, 2, 1) },
  ],
  elements: [element('source', -4, -8), element('valvebox', -4, 0), element('controller', -4, -10), element('outlet', -1, -6)],
  sprinklers: [...sixHeads('rotor', 10, [0, 10, 20], 10), ...sixHeads('rotator', 6, [-8, -14, -20], 6)],
  zones: [],
}

/** What the garden gives: areas, zones, running times, parts and hours, in the form the tables below are written in. */
function outcome(plan: Record<string, unknown>) {
  const report = summarizePlan(plan)
  const quote = quoteLinesFromPlan(plan, {}, { hourlyRate: 60, markupPct: 0, vatRate: 21, callOutFee: 0 })
  const lab = loadLab() as unknown as {
    Hydraulics: { autoZones: (state: unknown) => void; calculate: (state: unknown) => unknown }
    BOM: { schedule: (state: unknown) => { pr: number; minutesSession: number }[] }
  }
  const state = structuredClone(plan)
  lab.Hydraulics.autoZones(state)
  lab.Hydraulics.calculate(state)
  const design = workOrderZones(plan)
  return {
    mainPipe: design.design?.main_pipe,
    warnings: report.aandachtspunten,
    areas: report.vlakken.map((area) => [area.naam, area.oppervlakM2]),
    zones: design.zones.map((zone) => [zone.name, zone.parts, zone.flow_lph, zone.pipe_m, zone.pressure_bar, zone.required_bar, zone.ok]),
    schedule: lab.BOM.schedule(state).map((row) => [Math.round(row.pr * 100) / 100, Math.round(row.minutesSession * 10) / 10]),
    parts: Object.fromEntries(report.stuklijst.map((row) => [row.code, row.aantal])),
    total: report.totaalMateriaalExclBtw,
    hours: quote.lines.filter((line) => line.section === 'arbeid').map((line) => line.qty),
    quoteTotal: Math.round(quote.lines.reduce((sum, line) => sum + line.qty * line.price, 0) * 100) / 100,
  }
}

describe('gardens worked out by hand', () => {
  it('small garden: six spray heads in two zones', () => {
    const garden = outcome(smallGarden)
    expect(garden.warnings).toEqual([])
    expect(garden.areas).toEqual([['Gazon', 32]])
    expect(garden.mainPipe).toBe('PE 32 mm, 5,8 m') // 5 m + 15% = 5.75
    // Corner: 40 mm/h × 4² m × 90/360 = 160 l/h, half circle 320: 1,280 together, over the 900 of one zone. Two zones of 640.
    // Zone 1: 3 m to the first head and twice 4 m = 11 m + 5%. Zone 2: √65 m to (4, 4) and twice 4 m = 16.06 m + 5%.
    // Pressure: 3.5 - 0.5 - 0.0033 (main pipe 5.75 m) = 2.997; zone 1 loses 0.009 more, zone 2 0.020.
    expect(garden.zones).toEqual([
      ['Zone 1', '3× Sproeier', 640, 11.55, 2.99, 2, true],
      ['Zone 2', '3× Sproeier', 640, 16.87, 2.98, 2, true],
    ])
    // 20 mm a week at 40 mm/h = 30 minutes, in three turns.
    expect(garden.schedule).toEqual([[40, 10], [40, 10]])
    expect(garden.parts).toEqual({
      'SPR-POP10-PRS': 6, 'SPR-VAN': 6, 'CON-FLEX': 6,
      'PE-25': 32, // 28.42 m + 10%
      'PE-32': 7, // source to valve box 5 m, + 15%, + 10%
      'FIT-T-25': 4, 'FIT-L-25': 3, // zone 1: a head with two branches and two ends; zone 2: two heads in line and one end
      'FIT-ADAPT': 2, 'VAL-24V': 2, 'VAL-MANIFOLD': 2, 'BOX-STD': 1, 'CTRL-WIFI': 1, 'SEN-RAIN': 1,
      'CAB-7': 9, // 5 m × 1.2 + 3
      'CAB-CON': 6, // two valves and the common core, both ends
      'MAIN-VALVE': 1, 'BACKFLOW': 1, 'FILTER': 1, 'TAPE': 1,
    })
    expect(garden.total).toBe(519.7)
    // Heads 6 × 0.4 = 2.4; trench 34.17 m × 0.1 = 3.42; box 1.5 + 2 × 0.5; computer 1.5 + 9 × 0.02 = 1.68; water connection 2;
    // delivery 1 + 2 × 0.25. Each rounded up to a quarter of an hour: 13.75 hours.
    expect(garden.hours).toEqual([2.5, 3.5, 2.5, 1.75, 2, 1.5])
    expect(garden.quoteTotal).toBe(1344.7) // 519.70 + 13.75 × 60
  })

  it('large garden: turbines, rotators, drip line and drippers with a 32 mm branch', () => {
    const garden = outcome(largeGarden)
    expect(garden.warnings).toEqual([])
    expect(garden.areas).toEqual([['Groot gazon', 176], ['Klein gazon', 72], ['Huis', 24], ['Border', 20], ['Haag', 3], ['Bak', 2]])
    expect(garden.mainPipe).toBe('PE 32 mm, 9,2 m') // 8 m + 15%
    // Rotators (MP2000): the table says 410 l/h for a full circle of 6.4 m, so at 6 m 410 × (6 / 6.4)² = 360.4 l/h. Four
    // quarters and two halves are two full circles: 721 l/h. 4 m and five times 6 m of pipe, + 5%.
    // Turbines: 13 × 10² × 90/360 = 325 l/h in a corner, 2,600 together. 4 m and five times 10 m, + 5%.
    // Drip line: border 20 m² / 0.4 = 50 m, hedge one row of 6 m; 56 m × 2.2 / 0.33 = 373 l/h. 5 m and 10 m of pipe, + 5%.
    // Drippers: 2 m² × 4 = 8 of 2 l/h. 5 m of pipe, + 5%.
    // Pressure: 4 - 0.5 less the loss up to the last point: 0.028, 0.181, 0.005 and 0.000 bar.
    expect(garden.zones).toEqual([
      ['Zone 1', '6× Rotator', 721, 35.7, 3.47, 2.8, true],
      ['Zone 2', '6× Turbine', 2600, 56.7, 3.32, 2.5, true],
      ['Zone 3', '50 m druppelslang (beplanting / border), 6 m druppelslang (haag)', 373, 15.75, 3.49, 1.8, true],
      ['Zone 4', '8 druppelaars (plantenbak)', 16, 5.25, 3.5, 1.8, true],
    ])
    // 20 mm in three turns: 400 / mm per hour. Rotators 410 / 6.4² = 10.01 mm/h. Drip line 373.33 l/h over 23 m², drippers 16 l/h over 2 m².
    expect(garden.schedule).toEqual([[10.01, 40], [13, 30.8], [16.23, 24.6], [8, 50]])
    expect(garden.parts).toEqual({
      'ROT-POP10-PRS': 6, 'ROT-MP2000': 6, 'CON-FLEX': 6, 'TURB-10': 6, 'CON-FLEX-TURB': 6,
      'PE-25': 109, // 35.7 + 42 + 15.75 + 5.25 = 98.7 m, + 10%
      'PE-32': 30, // turbines 14.7 (over 1,870 l/h), main pipe 8 m + 15%, water point 3 m + 10% = 27.2 m, + 10%
      'FIT-T-25': 7, // rotators 5, the last branch of the turbines 1, two drip pipes from the valve 1
      'FIT-T-32': 5, // two turbines with two branches on 32 mm, and the water point
      'FIT-RED': 3, // the three 25 mm branches of those two turbines
      'FIT-L-25': 6, 'FIT-ADAPT': 4,
      'VAL-24V': 4, 'VAL-MANIFOLD': 4, 'BOX-JUMBO': 1, 'CTRL-WIFI': 1, 'SEN-RAIN': 1,
      'CAB-7': 15, 'CAB-CON': 10, 'MAIN-VALVE': 1, 'BACKFLOW': 1, 'FILTER': 1, 'OUTLET': 1,
      'DRIP-16': 59, // 56 m + 5%
      'DRIP-PRV': 2, 'DRIP-T': 9, 'DRIP-END': 6, 'DRIP-ADAPT': 3,
      'DRIP-PIN': 59, // 56 m of drip line and 3 m of supply pipe
      'DRIP-FLUSH': 2,
      'DRIP-PE16': 4, // 3 m + 5%
      'DRIPPER-2': 8,
      'MICRO-46': 6, // 8 × 0.6 m = 5 m, + 10%
      'MICRO-CON': 16, 'MICRO-PIN': 8, 'PUNCH': 1, 'TAPE': 1,
    })
    expect(garden.total).toBe(1051.15)
    // Heads 4.8; trench 125.9 m = 12.59; box 3.5; computer 1.8; drip line 2.36; drippers 0.4; water 2; water point 1; delivery 2.
    expect(garden.hours).toEqual([5, 12.75, 3.5, 2, 2.5, 0.5, 2, 1, 2])
    expect(garden.quoteTotal).toBe(2926.15) // 1,051.15 + 31.25 × 60
  })
})
