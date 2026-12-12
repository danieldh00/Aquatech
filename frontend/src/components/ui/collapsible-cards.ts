import type { InjectionKey } from 'vue'

/**
 * A screen provides this to make every titled UiCard below it collapsible (closed at first). Raising `openAllToken`
 * opens them all, for example after a failed save so that no field error stays hidden in a closed card.
 */
export interface CollapsibleCards {
  enabled: boolean
  openAllToken: number
}

export const COLLAPSIBLE_CARDS: InjectionKey<CollapsibleCards> = Symbol('collapsible-cards')
