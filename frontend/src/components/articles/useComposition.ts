import { onScopeDispose, ref, watch, type Ref } from 'vue'

import { previewComposition, type Composition, type CompositionPart } from '@/api/articles'
import { ApiError } from '@/api/errors'
import { can } from '@/session'
import { inputToCents } from '@/utils/money'
import { inputToQuantity } from '@/utils/quantity'

import type { ArticleFormState } from './article-form'

/**
 * The parts as the API expects them; undefined when a quantity is missing or is not a number above zero.
 */
export function readParts(form: ArticleFormState): CompositionPart[] | undefined {
  const parts: CompositionPart[] = []
  for (const row of form.parts) {
    const quantity = inputToQuantity(row.quantity)
    if (quantity === null || quantity === undefined || Number(quantity) <= 0) return undefined
    parts.push({ article_id: row.articleId, quantity })
  }
  return parts
}

/**
 * The amounts of the typed composition (Melding: TAK-0373). The server calculates them (ADR 0016), a moment after the
 * typing stops; a half-typed quantity keeps the last known amounts. What is saved already came with the article, so only a
 * change asks the server, and only for who may change it.
 */
export function useComposition(form: Ref<ArticleFormState>, saved: () => Composition | null): { amounts: Ref<Composition | null>; error: Ref<string | null> } {
  const amounts = ref<Composition | null>(null)
  const error = ref<string | null>(null)
  let timer: ReturnType<typeof setTimeout> | undefined
  let latest = 0

  async function load(parts: CompositionPart[], fixedCents: number): Promise<void> {
    latest += 1
    const mine = latest
    try {
      const answer = await previewComposition(parts, fixedCents)
      if (mine !== latest) return
      amounts.value = answer
      error.value = null
    } catch (caught) {
      if (mine === latest) error.value = caught instanceof ApiError ? caught.userMessage : 'De bedragen konden niet worden berekend.'
    }
  }

  function isSaved(stored: Composition, parts: CompositionPart[], fixedCents: number): boolean {
    return stored.fixed_sale_price_cents === fixedCents && stored.lines.length === parts.length
      && stored.lines.every((line, index) => line.article_id === parts[index]?.article_id && Number(line.quantity) === Number(parts[index].quantity))
  }

  watch(
    () => JSON.stringify([form.value.composed, form.value.fixed, form.value.parts.map((row) => [row.articleId, row.quantity])]),
    () => {
      clearTimeout(timer)
      const parts = readParts(form.value)
      const fixed = inputToCents(form.value.fixed)
      if (!form.value.composed || form.value.parts.length === 0) {
        latest += 1
        amounts.value = null
        error.value = null
        return
      }
      const stored = saved()
      if (stored !== null && (!can('artikelen.prijzen') || (parts !== undefined && fixed !== undefined && isSaved(stored, parts, fixed ?? 0)))) {
        latest += 1
        amounts.value = stored
        error.value = null
        return
      }
      if (parts === undefined || fixed === undefined) return
      timer = setTimeout(() => void load(parts, fixed ?? 0), 300)
    },
  )
  onScopeDispose(() => { clearTimeout(timer) })

  return { amounts, error }
}
