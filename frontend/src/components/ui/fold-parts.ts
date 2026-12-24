import type { InjectionKey } from 'vue'

/** The parts that are open below a UiFoldGroup, by `part`. The screen owns the set, so it can open a part itself. */
export const FOLD_PARTS: InjectionKey<Set<string>> = Symbol('fold-parts')

/** The part a field stands in, so a problem with that field can be shown on the closed line. */
export const FOLD_PART: InjectionKey<string> = Symbol('fold-part')

/** The first line of a free text, for the summary of a closed part. */
export function firstLine(text: string, empty: string): string {
  return text.trim().split('\n', 1)[0]?.trim() || empty
}
