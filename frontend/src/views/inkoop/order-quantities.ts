import { ref, watch } from 'vue'

import { fetchOrderQuantities } from '@/api/purchasing'
import { inputToPositiveQuantity } from '@/utils/quantity'

import type { LineRow } from './order-lines'

/** What to say about a quantity that is no full box: the size of the box and the next full multiple. */
export interface BoxAdvice {
  per: number
  roundTo: number
}

/** Whole numbers of ten-thousandths, because a quantity has at most four decimals. */
const SCALE = 10_000

/** Null when the typed quantity is a multiple of `per`, cannot be read, or the line is ordered in a purchase pack. */
export function boxAdvice(row: Pick<LineRow, 'quantity' | 'pack'>, per: number): BoxAdvice | null {
  const quantity = inputToPositiveQuantity(row.quantity)
  if (per <= 1 || row.pack !== null || quantity === undefined) return null
  const units = Math.round(Number(quantity) * SCALE)
  const box = per * SCALE
  return units % box === 0 ? null : { per, roundTo: Math.ceil(units / box) * per }
}

/**
 * "Bestellen per" of the chosen supplier for the articles on a concept. `wanted` gives the supplier and the articles;
 * only what is not known yet is asked for. Without an answer there is no warning: ordering itself never waits for it.
 */
export function useOrderQuantities(wanted: () => { supplierId: string; articleIds: string[] }): (articleId: string) => number {
  const known = ref(new Map<string, number>())
  const keyOf = (supplierId: string, articleId: string): string => `${supplierId} ${articleId}`

  watch(() => {
    const { supplierId, articleIds } = wanted()
    return supplierId === '' ? '' : [supplierId, ...new Set(articleIds)].join(' ')
  }, async () => {
    const { supplierId, articleIds } = wanted()
    if (supplierId === '') return
    const missing = [...new Set(articleIds)].filter((id) => !known.value.has(keyOf(supplierId, id)))
    if (missing.length === 0) return
    const found = await fetchOrderQuantities(supplierId, missing).catch(() => null)
    if (found === null) return
    for (const id of missing) known.value.set(keyOf(supplierId, id), found.get(id) ?? 1)
  }, { immediate: true })

  return (articleId) => known.value.get(keyOf(wanted().supplierId, articleId)) ?? 1
}
