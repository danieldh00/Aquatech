// The drawing of the pump curves of a product (Melding: TAK-0637): scales, lines and names as numbers for the SVG, worked out
// on the server. The lines are straight between the measured points: nothing is drawn that the manufacturer did not measure.
import type { PumpCurveSeries } from './model'

const LETTER = 7.5
const LINE_HEIGHT = 15
const MARGIN = { top: 28, bottom: 44, left: 36 }

export interface DrawnCurve {
  label: string
  current: boolean
  path: string
  /** Flow, head and their place in the drawing. */
  points: [number, number, number, number][]
  name: { x: number; y: number }
}

export interface PumpCurveDrawing {
  plot: { left: number; top: number; right: number; bottom: number }
  xTicks: { text: string; at: number }[]
  yTicks: { text: string; at: number }[]
  /** The shown pump last, so it lies on top. */
  curves: DrawnCurve[]
}

const round = (value: number): number => Math.round(value * 10) / 10

/** A number the Dutch way; a flow always has at least one decimal. */
export function dutchNumber(value: number, minimum = 0): string {
  return value.toLocaleString('nl-NL', { minimumFractionDigits: minimum, maximumFractionDigits: 3, useGrouping: false })
}

/** Round steps from 0 to just above the highest value. */
function ticks(highest: number, count: number): number[] {
  const rough = (highest || 1) / count
  const power = 10 ** Math.floor(Math.log10(rough))
  const step = ([1, 2, 2.5, 5, 10].find((factor) => factor * power >= rough - 1e-9) ?? 10) * power
  return Array.from({ length: Math.ceil(highest / step - 1e-9) + 1 }, (_, index) => Number((index * step).toPrecision(6)))
}

/**
 * Short names for at the lines: the words that all variants start with go, and of the rest only as many as needed to tell
 * them apart. "4/9 M KIT 230V" and "4/14 M 230V" become "4/9" and "4/14".
 */
export function shortNames(labels: string[]): string[] {
  let words = labels.map((label) => label.split(/[\s|]+/).filter((word) => word !== '' && word !== '-'))
  while (words.length > 1 && words.every((list) => list.length > 1 && list[0] === words[0]?.[0])) words = words.map((list) => list.slice(1))
  return words.map((list, index) => {
    for (let count = 1; count < list.length; count++) {
      const start = list.slice(0, count).join(' ')
      if (words.every((other, at) => at === index || other.slice(0, count).join(' ') !== start)) return start
    }
    return list.join(' ')
  })
}

/** One line per different curve: the same pump for another voltage would lie exactly under it. The shown pump goes first. */
export function uniqueCurves(series: PumpCurveSeries[]): PumpCurveSeries[] {
  const seen = new Set<string>()
  const ordered = [...series.filter(({ current }) => current), ...series.filter(({ current }) => !current)]
  const kept = new Set(ordered.filter(({ points }) => {
    const key = JSON.stringify(points)
    return seen.has(key) ? false : seen.add(key)
  }))
  return series.filter((curve) => kept.has(curve))
}

/**
 * Works out the drawing for a size in pixels.
 * @param series The different curves (uniqueCurves).
 * @param width The width of the drawing.
 * @param height The height of the drawing.
 * @returns Everything the SVG needs.
 */
export function drawPumpCurves(series: PumpCurveSeries[], width: number, height: number): PumpCurveDrawing {
  const longest = Math.max(4, Math.floor(width / 32))
  const names = series.length > 1 ? shortNames(series.map(({ label }) => label)).map((name) => (name.length > longest ? `${name.slice(0, longest - 1)}…` : name)) : ['']
  const all = series.flatMap(({ points }) => points)
  const flows = ticks(Math.max(...all.map(([flow]) => flow)), width > 500 ? 8 : 5)
  const heads = ticks(Math.max(...all.map(([, head]) => head)), 5)
  const plot = { left: MARGIN.left, top: MARGIN.top, right: width - 16 - Math.ceil(Math.max(...names.map((name) => name.length)) * LETTER), bottom: height - MARGIN.bottom }
  const x = (flow: number): number => round(plot.left + (flow / (flows[flows.length - 1] ?? 1)) * (plot.right - plot.left))
  const y = (head: number): number => round(plot.bottom - (head / (heads[heads.length - 1] ?? 1)) * (plot.bottom - plot.top))

  // Every line as points a few pixels apart, to keep the names off them.
  const lines = series.map(({ points }) => points.slice(1).flatMap(([flow, head], index) => {
    const [fromFlow, fromHead] = points[index] ?? [flow, head]
    return Array.from({ length: 21 }, (_, step): [number, number] => [x(fromFlow + ((flow - fromFlow) * step) / 20), y(fromHead + ((head - fromHead) * step) / 20)])
  }))
  const taken: { left: number; right: number; y: number }[] = []
  const curves = series
    .map((curve, index) => ({ curve, name: names[index] ?? '' }))
    // The shown pump gets the first choice of a place for its name.
    .sort((left, right) => Number(right.curve.current) - Number(left.curve.current))
    .map(({ curve, name }): DrawnCurve => {
      const points = curve.points.map(([flow, head]): [number, number, number, number] => [flow, head, x(flow), y(head)])
      const [, , endX, endY] = points[points.length - 1] ?? [0, 0, 0, 0]
      const box = { left: endX + 8, right: endX + 8 + name.length * LETTER }
      const places = [0, -1, 1, -2, 2, -3, 3, -4, 4].map((step) => round(endY + 4 + step * (LINE_HEIGHT / 2)))
      const isFree = (at: number): boolean => at > plot.top - 6 && at < plot.bottom - 2 && taken.every((other) => other.right < box.left || other.left > box.right || Math.abs(other.y - at) >= LINE_HEIGHT)
      // Rather not on a line that runs on behind it; on another name never.
      const isClear = (at: number): boolean => isFree(at) && lines.every((line) => line.every(([px, py]) => px < box.left - 2 || px > box.right || py < at - 12 || py > at + 3))
      const nameY = places.find(isClear) ?? places.find(isFree) ?? round(endY + 4)
      taken.push({ ...box, y: nameY })
      return { label: name, current: curve.current, path: `M${points.map(([, , px, py]) => `${String(px)} ${String(py)}`).join('L')}`, points, name: { x: box.left, y: nameY } }
    })
    .reverse()

  return { plot, xTicks: flows.map((value) => ({ text: dutchNumber(value), at: x(value) })), yTicks: heads.map((value) => ({ text: dutchNumber(value), at: y(value) })), curves }
}
