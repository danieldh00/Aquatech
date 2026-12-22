import type { InjectionKey, Ref } from 'vue'

/**
 * A screen provides this to make every titled UiCard below it collapsible (closed at first). Raising `openAllToken`
 * opens them all, for example after a failed save so that no field error stays hidden in a closed card.
 */
export interface CollapsibleCards {
  enabled: boolean
  openAllToken: number
}

export const COLLAPSIBLE_CARDS: InjectionKey<CollapsibleCards> = Symbol('collapsible-cards')

/** True inside a UiEditArea the user may only view: the area disables every button, but a card must still open. */
export const READ_ONLY: InjectionKey<Readonly<Ref<boolean>>> = Symbol('read-only')
