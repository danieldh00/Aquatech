/**
 * The colli of a GO! label as the picker edits them (TAK-0042): the server works in millimetres and grams, the phone
 * shows centimetres and kilograms. Pure helpers, tested in __tests__/go-units-core.spec.ts.
 */
import type { GoUnit } from '@/api/orderpick'

/** One unit as text fields (cm and kg), so a half-typed number is never lost. */
export interface UnitDraft {
  quantity: string
  length: string
  width: string
  height: string
  weight: string
}

function fromMm(value: number | null): string {
  return value === null ? '' : String(Math.round((value / 10) * 10) / 10).replace('.', ',')
}

function fromGrams(value: number | null): string {
  return value === null ? '' : String(Math.round(value / 100) / 10).replace('.', ',')
}

/** Text of a number with a comma or a point, or null when it is empty or not a positive number. */
function positive(text: string): number | null {
  const value = Number(text.trim().replace(',', '.'))
  return text.trim() !== '' && Number.isFinite(value) && value > 0 ? value : null
}

/** The fields to show for a proposed unit. */
export function draftOf(unit: GoUnit): UnitDraft {
  return { quantity: String(unit.quantity), length: fromMm(unit.length_mm), width: fromMm(unit.width_mm), height: fromMm(unit.height_mm), weight: fromGrams(unit.weight_grams) }
}

/** The unit to send: the edited fields on top of the proposed unit (kind, contents and parts stay). */
export function unitOf(draft: UnitDraft, base: GoUnit): GoUnit {
  const quantity = Number(draft.quantity)
  const length = positive(draft.length)
  const width = positive(draft.width)
  const height = positive(draft.height)
  const weight = positive(draft.weight)
  return {
    ...base,
    quantity: Number.isInteger(quantity) && quantity >= 1 ? quantity : 1,
    length_mm: length === null ? null : Math.round(length * 10),
    width_mm: width === null ? null : Math.round(width * 10),
    height_mm: height === null ? null : Math.round(height * 10),
    weight_grams: weight === null ? null : Math.round(weight * 1000),
  }
}

/** Whether every unit has all three measures and a weight, so GO! can take it. */
export function complete(units: GoUnit[]): boolean {
  return units.length > 0 && units.every((unit) => unit.length_mm !== null && unit.width_mm !== null && unit.height_mm !== null && unit.weight_grams !== null)
}
