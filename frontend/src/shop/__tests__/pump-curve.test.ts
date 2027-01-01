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
import { drawPumpCurves, shortNames, uniqueCurves } from '../pump-curve'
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
  { label: '8/7 M KIT 230V |1,1 kW- 1,5 pk', current: current === '8/7', points: [[0, 42], [5.4, 38], [10.8, 16]] },
  { label: '8/9 M 230V 1,5 2', current: false, points: [[0, 54], [5.4, 49], [10.8, 20]] },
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
    expect(shortNames(series('4/9').map(({ label }) => label))).toEqual(['3/9', '4/9', '8/7', '8/9'])
    expect(shortNames(['Pomp 4/14 230V', 'Pomp 4/14 400V', 'Pomp 4/9 230V'])).toEqual(['4/14 230V', '4/14 400V', '4/9'])
    expect(shortNames(['', 'x'])).toEqual(['', 'x'])
  })

  it('draws the same curve once and keeps the shown pump', () => {
    const twin = { label: '4/9 T 400V', current: true, points: S49 }
    expect(uniqueCurves([...series('3/9').map((curve) => ({ ...curve, current: false })), twin]).map(({ label }) => label)).toEqual([expect.stringMatching(/^3/), expect.stringMatching(/^8\/7/), expect.stringMatching(/^8\/9/), '4/9 T 400V'])
  })

  it.each([[720, 380], [340, 300]])('keeps lines and names inside %i pixels without names on top of each other', (width, height) => {
    const drawing = drawPumpCurves(series('4/9'), width, height)
    expect(drawing.curves[3]?.label).toBe('4/9')
    expect(drawing.yTicks.map(({ text }) => text)).toEqual(['0', '20', '40', '60', '80'])
    for (const curve of drawing.curves) {
      expect(curve.name.x + curve.label.length * 7).toBeLessThanOrEqual(width)
      for (const [, , x, y] of curve.points) expect(x >= drawing.plot.left && x <= drawing.plot.right && y >= drawing.plot.top && y <= drawing.plot.bottom).toBe(true)
    }
    const [first, second] = drawing.curves.filter(({ label }) => label.startsWith('8/')).map(({ name }) => name.y)
    expect(Math.abs((first ?? 0) - (second ?? 0))).toBeGreaterThanOrEqual(15)
  })
})

describe('the names at the lines', () => {
  it('keep off a line that runs on behind them', () => {
    const drawing = drawPumpCurves([
      { label: '4/14', current: false, points: [[0, 96], [5.4, 39]] },
      { label: '8/7', current: true, points: [[0, 42], [5.4, 38], [10.8, 16]] },
    ], 720, 380)
    const name = drawing.curves.find(({ label }) => label === '4/14')?.name.y ?? 0
    const passing = drawing.curves.find(({ label }) => label === '8/7')?.points[1]?.[3] ?? 0
    expect(passing > name + 3 || passing < name - 12).toBe(true)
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
    expect(large?.querySelectorAll('.pump-curve-line')).toHaveLength(4)
    expect(large?.querySelector('.pump-curve-name.current')?.textContent).toBe('4/9')
    expect(document.body.textContent).toContain('grijs zijn de andere pompen uit deze serie.')
    // No text under the table.
    expect(document.querySelector('.pump-curve-points')?.nextElementSibling?.tagName).toBe('H2')
  })

  it('does not speak of other pumps when there is one', async () => {
    await draw([{ label: '', current: true, points: S49 }])
    expect(document.body.textContent).toContain('Dit is de opgave van de fabrikant.')
    expect(document.body.textContent).not.toContain('grijs zijn')
    expect(document.querySelector('.pump-curve-name')).toBeNull()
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
    const points = drawPumpCurves(series('4/9'), 720, 380).curves[3]?.points ?? []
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
