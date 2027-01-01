// The pump curve on the product page (Melding: TAK-0637): names, scales and lines, the section in the page, the script only
// where it is needed, and pompcurve.js run for real.
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { describe, expect, it } from 'vitest'
import { golden } from './golden'
import type { ProductPageModel, PumpCurveSeries } from '../model'
import { productPageHead } from '../pages/product-head'
import ProductPage from '../pages/ProductPage.vue'
import { drawPumpCurves, flowGroup, shortNames, uniqueCurves } from '../pump-curve'
import * as fixtures from './product-fixtures'

const productModel = golden<[fixtures.Scenario], ProductPageModel>('product-page', 'modelOf')
const scenarios = fixtures.scenarios({
  normalizePage: golden<[string, Record<string, unknown>], { page: unknown }>('product-page', 'normalizePage'),
  site: golden<[], Record<string, unknown>>('product-page', 'DEFAULT_SITE')(),
})

const S49: [number, number][] = [[0, 62], [1.8, 56], [2.4, 53], [3, 49], [4.2, 39], [5.4, 25]]
const series = (current: string): PumpCurveSeries[] => [
  { label: '3/9 M KIT 230V | 0,55 kW- 0,75pk', current: current === '3/9', points: [[0, 50], [1.2, 47], [4.2, 20]] },
  { label: '4/9 M KIT 230V 0,75 kW- 1', current: current === '4/9', points: S49 },
  { label: '4/14 M 230V 1.1', current: false, points: [[0, 96], [5.4, 39]] },
  { label: '8/7 M KIT 230V |1,1 kW- 1,5 pk', current: current === '8/7', points: [[0, 42], [5.4, 38], [10.8, 16]] },
  { label: '8/9 M 230V 1,5 2', current: false, points: [[0, 54], [5.4, 49], [10.8, 20]] },
]

/** The values of the manufacturer for S4 8 and S4 4 (the higher ones of S4 4 follow from 4/9). */
const Q8 = [0, 3, 4.2, 5.4, 6, 7.2, 8.4, 9.6, 10.8]
const H8: Record<string, number[]> = {
  '8/5': [30, 30, 28, 27, 26, 24, 21, 16, 11],
  '8/7': [42, 41, 39, 38, 37, 34, 29, 23, 16],
  '8/9': [54, 52, 50, 49, 48, 44, 37, 29, 20],
  '8/15': [90, 86, 83, 81, 79, 73, 62, 48, 33],
  '8/21': [130, 125, 120, 117, 112, 103, 86, 68, 47],
}
const s4 = (current: string): PumpCurveSeries[] => [
  { label: '3/9', current: current === '3/9', points: [[0, 50], [1.2, 47], [4.2, 20]] },
  ...[9, 14, 28, 36, 48, 62].map((stages): PumpCurveSeries => ({ label: `4/${String(stages)}`, current: current === `4/${String(stages)}`, points: S49.map(([flow, head]) => [flow, (head * stages) / 9]) })),
  ...Object.entries(H8).map(([label, heads]): PumpCurveSeries => ({ label, current: current === label, points: heads.map((head, index) => [Q8[index] ?? 0, head]) })),
]

/** Draws the product page with these curves. */
async function draw(curves?: PumpCurveSeries[]): Promise<{ html: string; head: string }> {
  const model = structuredClone(productModel(Object.values(scenarios)[0] as fixtures.Scenario))
  model.details = { ...model.details, description: 'Een pomp.', specifications: [{ name: 'Vermogen', value: '0,75 kW' }], ...(curves ? { pumpCurves: curves } : {}) }
  document.body.innerHTML = await renderToString(createSSRApp(ProductPage, { model }))
  return { html: document.body.innerHTML, head: productPageHead(model).head }
}

describe('the drawing', () => {
  it('names the lines as short as possible', () => {
    expect(shortNames(series('4/9').map(({ label }) => label))).toEqual(['3/9', '4/9', '4/14', '8/7', '8/9'])
    expect(shortNames(['Pomp 4/14 230V', 'Pomp 4/14 400V', 'Pomp 4/9 230V'])).toEqual(['4/14 230V', '4/14 400V', '4/9'])
    expect(shortNames(['', 'x'])).toEqual(['', 'x'])
  })

  it('draws the same curve once and keeps the shown pump', () => {
    const twin = { label: '4/9 T 400V', current: true, points: S49 }
    expect(uniqueCurves([...series('3/9').map((curve) => ({ ...curve, current: false })), twin]).map(({ label }) => label)).toEqual([expect.stringMatching(/^3/), expect.stringMatching(/^4\/14/), expect.stringMatching(/^8\/7/), expect.stringMatching(/^8\/9/), '4/9 T 400V'])
  })

  it('has only the pumps with the same highest flow as the shown one', () => {
    const names = (current: string): string[] => flowGroup(s4(current)).map(({ label }) => label)
    expect(names('8/9')).toEqual(['8/5', '8/7', '8/9', '8/15', '8/21'])
    // 4/62 lies above the chart as a whole: 172 m at its highest flow.
    expect(names('4/9')).toEqual(['4/9', '4/14', '4/28', '4/36', '4/48'])
    expect(names('4/62')).toEqual(['4/9', '4/14', '4/28', '4/36', '4/48', '4/62'])
    expect(names('3/9')).toEqual(['3/9'])
  })

  it('keeps the shown pump when its line is flat at the top of the chart', () => {
    const flat: PumpCurveSeries = { label: 'vlak', current: true, points: [[0, 50], [5, 50]] }
    expect(flowGroup([flat])).toEqual([flat])
    expect(flowGroup([{ label: 'lager', current: false, points: [[0, 40], [5, 20]] }, flat])).toHaveLength(2)
  })

  it('keeps the shown pump readable and names a higher line where it runs off the top', () => {
    const { yTicks, curves, plot } = drawPumpCurves(flowGroup(s4('4/9')), 720, 380)
    expect(yTicks.slice(-1)[0]?.text).toBe('160')
    const named = (label: string) => curves.find((curve) => curve.label === label)
    expect(named('4/14')?.name.anchor).toBe('start')
    for (const label of ['4/28', '4/36', '4/48']) {
      const start = Number(/^M([\d.]+) /.exec(named(label)?.path ?? '')?.[1])
      expect(named(label)?.path).toMatch(new RegExp(`^M[\\d.]+ ${String(plot.top)}L`))
      expect(named(label)?.name).toEqual({ x: start, y: plot.top - 6, anchor: 'middle' })
    }
    // Never lower than the shown pump itself needs, and no empty room when the group is not higher.
    expect(drawPumpCurves(flowGroup(s4('4/62')), 720, 380).yTicks.slice(-1)[0]?.text).toBe('500')
    expect(drawPumpCurves(flowGroup(s4('8/9')), 720, 380).yTicks.slice(-1)[0]?.text).toBe('150')
  })

  it('ties a name to its line when names had to make room', () => {
    const close = Array.from({ length: 8 }, (_, index): PumpCurveSeries => ({ label: `5/${String(index)}`, current: index === 7, points: [[0, 400], [5.4, 100 + index * 5]] }))
    const drawing = drawPumpCurves(flowGroup(close), 340, 300)
    for (const { leader, points, name } of drawing.curves) {
      const [, , , endY] = points[points.length - 1] ?? [0, 0, 0, 0]
      expect(leader).toMatch(new RegExp(`^M[\\d.]+ ${String(endY)}L${String(name.x - 3)} `))
    }
    expect(drawPumpCurves(flowGroup(s4('4/9')), 720, 380).curves.map(({ leader }) => leader).join('')).toBe('')
  })

  it.each([[720, 380], [340, 300]])('keeps lines and names inside %i pixels without names on top of each other', (width, height) => {
    const crowd = Array.from({ length: 30 }, (_, index): PumpCurveSeries => ({ label: `9/${String(index)}`, current: index === 17, points: [[0, 60 + index * 8], [6, 20 + index * 2]] }))
    for (const group of [...s4('').map(({ label }) => flowGroup(s4(label))), flowGroup(crowd)]) {
      const { curves, plot } = drawPumpCurves(group, width, height)
      expect(group.length === 1 || curves.slice(-1)[0]?.label !== '').toBe(true)
      const boxes = curves.filter(({ label }) => label !== '').map(({ label, name }) => ({ left: name.anchor === 'middle' ? name.x - label.length * 3.5 : name.x, width: label.length * 7, y: name.y }))
      for (const box of boxes) {
        expect(box.left >= 0 && box.left + box.width <= width && box.y > 24 && box.y <= plot.bottom).toBe(true)
        expect(boxes.filter((other) => other !== box && Math.abs(other.y - box.y) < 14.5 && other.left < box.left + box.width && box.left < other.left + other.width)).toEqual([])
      }
      for (const { path } of curves) {
        for (const [, x, y] of path.matchAll(/([\d.]+) ([\d.]+)/g)) expect(Number(x) >= plot.left && Number(x) <= plot.right && Number(y) >= plot.top && Number(y) <= plot.bottom).toBe(true)
      }
    }
  })
})

describe('the section on the product page', () => {
  it('is not there without points', async () => {
    const { html, head } = await draw()
    expect(html).not.toContain('Pompcurve')
    expect(head).not.toContain('pompcurve.js')
  })

  it('stands between the description and the specifications, with the points of the shown pump', async () => {
    const { head } = await draw(series('4/9'))
    expect(head).toContain('pompcurve.js')
    expect([...document.querySelectorAll('.product-details h2')].map((title) => title.textContent).slice(0, 3)).toEqual(['Omschrijving', 'Pompcurve', 'Specificaties'])
    expect([...document.querySelectorAll('.pump-curve-points tbody tr')].map((row) => [...row.children].map((cell) => cell.textContent))).toEqual([['0,0', '62'], ['1,8', '56'], ['2,4', '53'], ['3,0', '49'], ['4,2', '39'], ['5,4', '25']])
    const large = document.querySelector('.pump-curve-large')
    expect(large?.querySelectorAll('.pump-curve-line')).toHaveLength(2)
    expect(large?.querySelector('.pump-curve-name.current')?.textContent).toBe('4/9')
    expect(document.body.textContent).toContain('grijs zijn de andere pompen met hetzelfde debiet.')
    // No text under the table.
    expect(document.querySelector('.pump-curve-points')?.nextElementSibling?.tagName).toBe('H2')
  })

  it('does not speak of other pumps when there is one', async () => {
    await draw([{ label: '', current: true, points: S49 }])
    expect(document.body.textContent).toContain('Dit is de opgave van de fabrikant.')
    expect(document.body.textContent).not.toContain('grijs zijn')
    expect(document.querySelector('.pump-curve-name')).toBeNull()
  })

  it('does not speak of other pumps when the shown one is alone in its flow group', async () => {
    await draw(series('3/9'))
    expect(document.querySelectorAll('.pump-curve-large .pump-curve-line')).toHaveLength(1)
    expect(document.body.textContent).not.toContain('grijs zijn')
  })

  it('reads the line for a mouse and a finger', async () => {
    await draw(series('4/9'))
    const svg = document.querySelector<SVGSVGElement>('.pump-curve-large')
    const tip = document.querySelector<HTMLElement>('.pump-curve-tip')
    if (svg === null || tip === null) throw new Error('no chart')
    svg.getBoundingClientRect = () => ({ left: 100, width: 720 }) as DOMRect
    Object.defineProperty(svg, 'viewBox', { value: { baseVal: { width: 720 } } })
    // eslint-disable-next-line @typescript-eslint/no-implied-eval -- the script of the page itself
    new Function(readFileSync(resolve('shop-assets/pompcurve.js'), 'utf8'))()
    const points = drawPumpCurves(flowGroup(series('4/9')), 720, 380).curves.slice(-1)[0]?.points ?? []
    const at = (x: number, type = 'pointermove'): string | null => {
      svg.dispatchEvent(new MouseEvent(type, { clientX: 100 + x, bubbles: true }))
      return tip.hidden ? null : tip.textContent
    }
    const x = (index: number): number => points[index]?.[2] ?? 0
    expect(tip.hidden).toBe(true)
    expect(at(x(3) + 3)).toBe('3,0 m³/uur → 49 m, ongeveer 4,9 bar aan de pomp')
    // Halfway between 4,2 (39 m) and 5,4 (25 m).
    expect(at((x(4) + x(5)) / 2, 'pointerdown')).toBe('4,8 m³/uur → 32 m, ongeveer 3,2 bar aan de pomp')
    expect(at(700)).toContain('5,4 m³/uur → 25 m')
    document.body.dispatchEvent(new MouseEvent('pointerdown', { bubbles: true }))
    expect(tip.hidden).toBe(true)
  })
})
