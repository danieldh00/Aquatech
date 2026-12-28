/** From the sizes a visitor fills in to the areas of the planner (Melding: TAK-0550). Meters, x to the right, y down. */

export type GardenShape = 'rechthoek' | 'l-vorm' | 'huis'
export type ExtraKind = 'border' | 'haag' | 'terras'

export interface GardenArea {
  type: 'lawn' | 'bed' | 'hedge' | 'dry'
  name: string
  pts: { x: number; y: number }[]
}

/** What the visitor fills in; numbers stay text until they are used, so a half typed number is not changed. */
export interface GardenForm {
  shape: GardenShape
  width: string
  length: string
  /** The corner that is missing from an L shape, or the house the lawn runs around. */
  innerWidth: string
  innerLength: string
  /** Depth of each extra strip in meters; null = not there. */
  extras: Record<ExtraKind, string | null>
  /** Seconds to fill a bucket of 10 liters; only counts with `tapKnown`. */
  seconds: string
  tapKnown: boolean
}

export type SizeField = 'width' | 'length' | 'innerWidth' | 'innerLength' | ExtraKind

/** Water of an average tap in m³ per hour, the default of the planner. */
export const AVERAGE_FLOW = 2
const MIN_SIDE = 1
/** 50 by 50 meters is the largest lawn the automatic design takes (LIMITS.lawnM2 in plan-builder.js). */
const MAX_SIDE = 50
const MAX_STRIP = 20
const MIN_SECONDS = 4
const MAX_SECONDS = 180

export const emptyForm = (): GardenForm => ({
  shape: 'rechthoek', width: '10', length: '8', innerWidth: '4', innerLength: '3',
  extras: { border: null, haag: null, terras: null }, seconds: '', tapKnown: true,
})

/** A number as typed in Dutch ("8,5"), or null. */
export function toNumber(text: string): number | null {
  const clean = text.trim().replace(',', '.')
  return /^\d+(\.\d+)?$/.test(clean) ? Number(clean) : null
}

/** Depth of an extra strip, 0 when it is not there or not filled in. */
const stripDepth = (form: GardenForm, kind: ExtraKind): number => toNumber(form.extras[kind] ?? '') ?? 0

/** One message per field that cannot be used. */
export function sizeErrors(form: GardenForm): Partial<Record<SizeField, string>> {
  const errors: Partial<Record<SizeField, string>> = {}
  const side = (field: 'width' | 'length'): number | null => {
    const value = toNumber(form[field])
    if (value !== null && value >= MIN_SIDE && value <= MAX_SIDE) return value
    errors[field] = `Vul ${String(MIN_SIDE)} tot ${String(MAX_SIDE)} meter in.`
    return null
  }
  const width = side('width')
  const length = side('length')
  for (const kind of ['border', 'haag', 'terras'] as const) {
    const text = form.extras[kind]
    if (text === null) continue
    const depth = toNumber(text)
    if (depth === null || depth < 0.2 || depth > MAX_STRIP) errors[kind] = `Vul 0,2 tot ${String(MAX_STRIP)} meter in.`
  }
  if (form.shape === 'rechthoek') return errors
  const inner = (field: 'innerWidth' | 'innerLength', outer: number | null, taken: number): void => {
    const value = toNumber(form[field])
    if (value === null || value < MIN_SIDE) errors[field] = `Vul minstens ${String(MIN_SIDE)} meter in.`
    else if (outer !== null && value + taken > outer - MIN_SIDE) errors[field] = 'Dit is te groot voor je gazon.'
  }
  // A terrace against the house also takes from the lawn.
  const terrace = form.shape === 'huis' ? stripDepth(form, 'terras') : 0
  inner('innerWidth', width, 0)
  inner('innerLength', length, terrace)
  return errors
}

const rectangle = (left: number, top: number, right: number, bottom: number): GardenArea['pts'] => [
  { x: left, y: top }, { x: right, y: top }, { x: right, y: bottom }, { x: left, y: bottom },
]

/** The areas of the garden, or null while a size is missing or wrong. */
export function gardenAreas(form: GardenForm): GardenArea[] | null {
  if (Object.keys(sizeErrors(form)).length > 0) return null
  const width = toNumber(form.width) ?? 0
  const length = toNumber(form.length) ?? 0
  const innerWidth = toNumber(form.innerWidth) ?? 0
  const innerLength = toNumber(form.innerLength) ?? 0
  const terrace = stripDepth(form, 'terras')
  const areas: GardenArea[] = []
  if (form.shape === 'huis') {
    const left = (width - innerWidth) / 2
    const right = left + innerWidth
    const bottom = innerLength + terrace
    areas.push({
      type: 'lawn', name: 'Gazon',
      pts: [{ x: 0, y: 0 }, { x: left, y: 0 }, { x: left, y: bottom }, { x: right, y: bottom }, { x: right, y: 0 }, { x: width, y: 0 }, { x: width, y: length }, { x: 0, y: length }],
    })
    areas.push({ type: 'dry', name: 'Huis', pts: rectangle(left, 0, right, innerLength) })
    if (terrace > 0) areas.push({ type: 'dry', name: 'Terras', pts: rectangle(left, innerLength, right, bottom) })
  } else {
    const topWidth = form.shape === 'l-vorm' ? width - innerWidth : width
    areas.push({
      type: 'lawn', name: 'Gazon',
      pts: form.shape === 'l-vorm'
        ? [{ x: 0, y: 0 }, { x: topWidth, y: 0 }, { x: topWidth, y: innerLength }, { x: width, y: innerLength }, { x: width, y: length }, { x: 0, y: length }]
        : rectangle(0, 0, width, length),
    })
    if (terrace > 0) areas.push({ type: 'dry', name: 'Terras', pts: rectangle(0, -terrace, topWidth, 0) })
  }
  // Border and hedge lie behind the lawn, the hedge at the back.
  const border = stripDepth(form, 'border')
  const hedge = stripDepth(form, 'haag')
  if (border > 0) areas.push({ type: 'bed', name: 'Border', pts: rectangle(0, length, width, length + border) })
  if (hedge > 0) areas.push({ type: 'hedge', name: 'Haag', pts: rectangle(0, length + border, width, length + border + hedge) })
  return areas
}

/** Water of the tap in m³ per hour: from the bucket test (10 liters in t seconds = 36 / t), or the average; null when the seconds cannot be right. */
export function tapFlow(form: GardenForm): number | null {
  if (!form.tapKnown) return AVERAGE_FLOW
  const seconds = toNumber(form.seconds)
  if (seconds === null || seconds < MIN_SECONDS || seconds > MAX_SECONDS) return null
  return Math.round((36 / seconds) * 100) / 100
}

const STORAGE_KEY = 'aquatech-planner-gast-maten'

/** Keeps the answers in this browser, next to the drawing itself. */
export function saveForm(form: GardenForm): void {
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(form))
  } catch {
    // No storage: the answers last until the page closes.
  }
}

/** The answers of the last time; anything that is not a known answer becomes the default. */
export function loadForm(): GardenForm {
  const form = emptyForm()
  let stored: unknown = null
  try {
    stored = JSON.parse(localStorage.getItem(STORAGE_KEY) ?? 'null')
  } catch {
    return form
  }
  if (typeof stored !== 'object' || stored === null) return form
  const known = stored as Record<string, unknown>
  for (const field of ['width', 'length', 'innerWidth', 'innerLength', 'seconds'] as const) {
    if (typeof known[field] === 'string') form[field] = known[field]
  }
  if (known.shape === 'rechthoek' || known.shape === 'l-vorm' || known.shape === 'huis') form.shape = known.shape
  if (typeof known.tapKnown === 'boolean') form.tapKnown = known.tapKnown
  const extras = known.extras
  if (typeof extras === 'object' && extras !== null) {
    for (const kind of ['border', 'haag', 'terras'] as const) {
      const depth = (extras as Record<string, unknown>)[kind]
      if (typeof depth === 'string') form.extras[kind] = depth
    }
  }
  return form
}
