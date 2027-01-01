// The drawing of the pump curves of a product (Melding: TAK-0637): scales, lines and names as numbers for the SVG, worked out
// on the server. The lines are straight between the measured points: nothing is drawn that the manufacturer did not measure.
import type { PumpCurveSeries } from './model'

const LETTER = 7.5
const LINE_HEIGHT = 15
const MARGIN = { top: 28, bottom: 44, left: 36 }
/** How many times the highest head of the shown pump the chart is high at most, so that pump stays readable. */
const HEADROOM = 2.5

export interface DrawnCurve {
  label: string
  current: boolean
  path: string
  /** Flow, head and their place in the drawing. */
  points: [number, number, number, number][]
  /** Empty label: no room for the name. Centred above the chart for a line that runs off the top, else behind its end. */
  name: { x: number; y: number; anchor: 'start' | 'middle' }
  /** From the end of the line to its name, when names had to move to make room for each other. */
  leader: string
}

export interface PumpCurveDrawing {
  plot: { left: number; top: number; right: number; bottom: number }
  xTicks: { text: string; at: number }[]
  yTicks: { text: string; at: number }[]
  /** The shown pump last, so it lies on top. */
  curves: DrawnCurve[]
}

const round = (value: number): number => Math.round(value * 10) / 10

const last = <T>(list: T[]): T | undefined => list[list.length - 1]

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

/** The values on the height axis: up to the highest line, but not so high that the shown pump becomes a flat line. */
function headTicks(series: PumpCurveSeries[]): number[] {
  const highest = (curves: PumpCurveSeries[]): number => Math.max(...curves.flatMap(({ points }) => points.map(([, head]) => head)))
  const limit = highest(series.filter(({ current }) => current)) * HEADROOM
  const all = highest(series)
  // Smaller steps when lines are cut off: the top then stays close to the limit.
  return all > limit ? ticks(limit, 8) : ticks(all, 5)
}

/**
 * The curves to draw with the shown pump (Melding: TAK-0656): those of the same flow group, which is the same highest
 * flow in the points, as the manufacturer has one chart per flow size. A pump that lies above the chart as a whole is left out.
 */
export function flowGroup(series: PumpCurveSeries[]): PumpCurveSeries[] {
  const highestFlow = (curve?: PumpCurveSeries): number => Math.max(...(curve?.points ?? []).map(([flow]) => flow))
  const shown = highestFlow(series.find(({ current }) => current))
  const group = uniqueCurves(series.filter((curve) => highestFlow(curve) === shown))
  const top = last(headTicks(group)) ?? 0
  return group.filter(({ points, current }) => current || points.some(([, head]) => head < top))
}

/** The part of a line under the top of the chart; `exit` is the flow where it runs off. */
function cutOff(points: [number, number][], top: number): { parts: [number, number][][]; exit?: number } {
  const parts: [number, number][][] = []
  let exit: number | undefined
  points.forEach(([flow, head], index) => {
    const [fromFlow, fromHead] = points[index - 1] ?? [flow, head]
    const crossing = fromFlow + ((flow - fromFlow) * (top - fromHead)) / (head - fromHead)
    if (head > top) {
      if (fromHead <= top) last(parts)?.push([exit = crossing, top])
      return
    }
    if (fromHead > top) parts.push([[exit = crossing, top]])
    else if (index === 0) parts.push([])
    last(parts)?.push([flow, head])
  })
  return { parts, exit }
}

/**
 * Places for names in a row, in order and never on top of each other.
 * @param wanted The best place of each name, rising.
 * @param fixed The name that keeps its place when it can (the shown pump).
 * @param size The room one name takes.
 * @param from The first place.
 * @param to The last place.
 * @returns A place per name; undefined where there is no room.
 */
function spread(wanted: number[], fixed: number, size: number, from: number, to: number): (number | undefined)[] {
  const kept = wanted.map((_, index) => index)
  // Too many names: the one closest to its neighbour goes.
  while (kept.length > 1 && (kept.length - 1) * size > to - from) {
    const gap = (at: number): number => (kept[at] === fixed || kept[at - 1] === undefined ? Infinity : (wanted[kept[at] ?? 0] ?? 0) - (wanted[kept[at - 1] ?? 0] ?? 0))
    const closest = kept.reduce((best, _, at) => (gap(at) < gap(best) ? at : best), 1)
    kept.splice(kept[closest] === fixed ? 0 : closest, 1)
  }
  const places = kept.map((index) => wanted[index] ?? 0)
  const start = Math.max(0, kept.indexOf(fixed))
  for (let at = start - 1; at >= 0; at--) places[at] = Math.min(places[at] ?? 0, (places[at + 1] ?? 0) - size)
  for (let at = start + 1; at < places.length; at++) places[at] = Math.max(places[at] ?? 0, (places[at - 1] ?? 0) + size)
  const inside = places.map((place, at) => round(Math.max(from + at * size, Math.min(place, to - (places.length - 1 - at) * size))))
  return wanted.map((_, index) => inside[kept.indexOf(index)])
}

/**
 * Works out the drawing for a size in pixels.
 * @param series The curves of one flow group (flowGroup): they all end at the same flow.
 * @param width The width of the drawing.
 * @param height The height of the drawing.
 * @returns Everything the SVG needs.
 */
export function drawPumpCurves(series: PumpCurveSeries[], width: number, height: number): PumpCurveDrawing {
  const longest = Math.max(4, Math.floor(width / 32))
  const names = series.length > 1 ? shortNames(series.map(({ label }) => label)).map((name) => (name.length > longest ? `${name.slice(0, longest - 1)}…` : name)) : ['']
  const nameWidth = Math.ceil(Math.max(...names.map((name) => name.length)) * LETTER)
  const flows = ticks(Math.max(...series.flatMap(({ points }) => points.map(([flow]) => flow))), width > 500 ? 8 : 5)
  const heads = headTicks(series)
  const top = last(heads) ?? 1
  const lines = series.map(({ points, current }, index) => ({ ...cutOff(points, top), points, current, name: names[index] ?? '' }))
  const end = ({ points }: { points: [number, number][] }): [number, number] => last(points) ?? [0, 0]
  const ending = lines.filter(({ exit }) => exit === undefined).sort((left, right) => end(right)[1] - end(left)[1])
  const leaving = lines.filter(({ exit }) => exit !== undefined).sort((left, right) => (left.exit ?? 0) - (right.exit ?? 0))

  // The names of lines that run off the top stand in a row of their own above the chart.
  const plotTop = MARGIN.top + (leaving.length > 0 ? LINE_HEIGHT : 0)
  const plotBottom = height - MARGIN.bottom
  const y = (head: number): number => round(plotBottom - (head / top) * (plotBottom - plotTop))
  const wantedRows = ending.map((line) => y(end(line)[1]) + 4)
  const rows = spread(wantedRows, ending.findIndex(({ current }) => current), LINE_HEIGHT, plotTop + 4, plotBottom - 3)
  const hasMoved = rows.some((row, index) => row !== undefined && Math.abs(row - (wantedRows[index] ?? 0)) > LINE_HEIGHT / 2)
  const nameGap = hasMoved ? 26 : 8

  const plot = { left: MARGIN.left, top: plotTop, right: width - 8 - nameGap - nameWidth, bottom: plotBottom }
  const x = (flow: number): number => round(plot.left + (flow / (last(flows) ?? 1)) * (plot.right - plot.left))
  const columns = spread(leaving.map(({ exit }) => x(exit ?? 0)), -1, nameWidth + 8, plot.left + nameWidth / 2, width - nameWidth / 2)

  const curves = lines
    .map((line): DrawnCurve => {
      const row = rows[ending.indexOf(line)]
      const column = columns[leaving.indexOf(line)]
      const [endX, endY] = [x(end(line)[0]), y(end(line)[1])]
      return {
        label: row === undefined && column === undefined ? '' : line.name,
        current: line.current,
        path: line.parts.map((part) => `M${part.map(([flow, head]) => `${String(x(flow))} ${String(y(head))}`).join('L')}`).join(''),
        points: line.points.filter(([, head]) => head <= top).map(([flow, head]) => [flow, head, x(flow), y(head)]),
        name: column === undefined ? { x: endX + nameGap, y: row ?? 0, anchor: 'start' } : { x: column, y: plot.top - 6, anchor: 'middle' },
        leader: hasMoved && row !== undefined ? `M${String(endX + 7)} ${String(endY)}L${String(endX + nameGap - 3)} ${String(round(row - 4))}` : '',
      }
    })
    .sort((left, right) => Number(left.current) - Number(right.current))

  return { plot, xTicks: flows.map((value) => ({ text: dutchNumber(value), at: x(value) })), yTicks: heads.map((value) => ({ text: dutchNumber(value), at: y(value) })), curves }
}
