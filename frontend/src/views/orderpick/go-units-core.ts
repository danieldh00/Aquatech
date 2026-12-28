/**
 * The colli of a GO! label as the picker edits them (TAK-0042): the server works in millimetres and grams, the phone
 * shows centimetres and kilograms. Pure helpers, tested in __tests__/go-units-core.spec.ts.
 */
import type { GoUnit } from '@/api/orderpick'
import { inputToInt, inputToScaled } from '@/utils/number-input'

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

/** One package without measures, for the picker to fill in when the articles have no shipping data. */
export function emptyColli(): GoUnit {
  return { kind: 'colli', quantity: 1, length_mm: null, width_mm: null, height_mm: null, weight_grams: null, contents: '' }
}

/** The fields to show for a proposed unit. */
export function draftOf(unit: GoUnit): UnitDraft {
  return { quantity: String(unit.quantity), length: fromMm(unit.length_mm), width: fromMm(unit.width_mm), height: fromMm(unit.height_mm), weight: fromGrams(unit.weight_grams) }
}

/** The unit to send: the edited fields on top of the proposed unit (kind, contents and parts stay). */
export function unitOf(draft: UnitDraft, base: GoUnit): GoUnit {
  return {
    ...base,
    quantity: inputToInt(draft.quantity) || 1,
    length_mm: inputToScaled(draft.length, 10) ?? null,
    width_mm: inputToScaled(draft.width, 10) ?? null,
    height_mm: inputToScaled(draft.height, 10) ?? null,
    weight_grams: inputToScaled(draft.weight, 1000) ?? null,
  }
}

/** Whether every unit has all three measures and a weight, so GO! can take it. */
export function complete(units: GoUnit[]): boolean {
  return units.length > 0 && units.every((unit) => unit.length_mm !== null && unit.width_mm !== null && unit.height_mm !== null && unit.weight_grams !== null)
}
