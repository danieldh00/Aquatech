import { ref } from 'vue'

import type { BulkPriceChanges, BulkPriceMode, BulkPriceSpec, BulkPriceUnit } from '@/api/articleBulkPrices'
import { inputToCents } from '@/utils/money'

/** The state of one price field in the bulk edit dialog. */
export interface BulkPriceField {
  mode: '' | BulkPriceMode
  unit: BulkPriceUnit
  value: string
}

export const BULK_PRICE_LABELS = { cost: 'Inkoopprijs', sale: 'Verkoopprijs', factor: 'Factor' } as const

export const BULK_PRICE_MODES = [
  { value: '', label: 'Geen verandering' },
  { value: 'set', label: 'Wijzig naar' },
  { value: 'raise', label: 'Verhoog met' },
  { value: 'lower', label: 'Verlaag met' },
]

export const BULK_PRICE_UNITS = [
  { value: 'pct', label: '%' },
  { value: 'amount', label: '€' },
]

function emptyFields(): Record<'cost' | 'sale' | 'factor', BulkPriceField> {
  return {
    cost: { mode: '', unit: 'pct', value: '' },
    sale: { mode: '', unit: 'pct', value: '' },
    factor: { mode: '', unit: 'pct', value: '' },
  }
}

/**
 * The price fields (inkoopprijs, verkoopprijs, factor) of the bulk edit dialog, each "Geen verandering", "Wijzig
 * naar", "Verhoog met" or "Verlaag met" (€ or %), with the date a new purchase price takes effect.
 * `build()` gives the changes as the server wants them, or an error text for an invalid value; no price chosen is no
 * error (the dialog may change other things).
 */
export function useBulkPriceFields() {
  const fields = ref(emptyFields())
  /** Y-m-d the new purchase price takes effect on; empty = at once. */
  const costDate = ref('')

  /** Whether any price field has a choice. */
  function chosen(): boolean {
    return Object.values(fields.value).some((state) => state.mode !== '')
  }

  /** The chosen price changes, or a problem for an invalid value. */
  function build(): { changes: BulkPriceChanges; problem: string | null } {
    const changes: BulkPriceChanges = {}
    for (const key of ['cost', 'sale', 'factor'] as const) {
      const state = fields.value[key]
      if (state.mode === '') continue
      const unit = state.mode === 'set' ? 'amount' : state.unit
      const text = state.value.trim()
      let value: string
      if (key !== 'factor' && unit === 'amount') {
        const cents = inputToCents(text)
        if (cents === undefined || cents === null || cents <= 0) return { changes, problem: `${BULK_PRICE_LABELS[key]}: vul een bedrag groter dan 0 in.` }
        value = String(cents)
      } else {
        const number = Number(text.replace(',', '.'))
        if (text === '' || !Number.isFinite(number) || number <= 0) return { changes, problem: `${BULK_PRICE_LABELS[key]}: vul een getal groter dan 0 in.` }
        value = String(number)
      }
      const spec: BulkPriceSpec = { mode: state.mode, unit, value }
      changes[key] = spec
    }
    if (changes.sale && changes.factor) return { changes, problem: 'Kies óf een verkoopprijs óf een factor: de verkoopprijs wordt dan uit de factor berekend.' }
    return { changes, problem: null }
  }

  /** Back to "Geen verandering" everywhere. */
  function reset(): void {
    fields.value = emptyFields()
    costDate.value = ''
  }

  return { fields, costDate, chosen, build, reset }
}
