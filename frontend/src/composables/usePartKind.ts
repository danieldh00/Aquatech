import { ref, watch, type Ref } from 'vue'

import type { QuoteKind } from '@/api/quote-installation'
import { part, partKind } from '@/part'

/** The filter Soort of a list: starts at the part somebody works in and follows another choice; the user can still change it. */
export function usePartKind(): Ref<QuoteKind | ''> {
  const kind = ref<QuoteKind | ''>(partKind())
  watch(part, () => {
    kind.value = partKind()
  })
  return kind
}
