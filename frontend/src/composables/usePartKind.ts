import { ref, watch, type Ref } from 'vue'

import { KIND_FILTERS, type QuoteKind } from '@/api/quote-installation'
import { part, partKind } from '@/part'

import { choiceField, type ListField } from './useListAddress'

/** The filter Soort of a list: starts at the part somebody works in and follows another choice; the user can still change it. */
export function usePartKind(): Ref<QuoteKind | ''> {
  const kind = ref<QuoteKind | ''>(partKind())
  watch(part, () => {
    kind.value = partKind()
  })
  return kind
}

/** That filter in the address of the list. */
export function partKindField(kind: Ref<QuoteKind | ''>): ListField {
  return { ...choiceField(kind, KIND_FILTERS), start: partKind }
}
