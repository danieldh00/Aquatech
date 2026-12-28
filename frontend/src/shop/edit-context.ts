// Marks for the page editor in Beheer (ADR 0177). The editor draws a page with these same shop components and provides this
// context; it then finds the block, text or picture someone clicks by these attributes. In the shop itself nothing is
// provided, so no attribute and no empty text ever reaches a visitor.
import { inject, type InjectionKey } from 'vue'

/** Attributes for one element; empty in the shop. */
export type EditAttributes = Record<string, string>

export interface EditContext {
  /** Marks the outer element of a block. */
  block: (key: string) => EditAttributes
  /** Makes one line of plain text editable; `path` is the field in the block, such as `title` or `items.0.text`. */
  text: (path: string, placeholder: string) => EditAttributes
  /** Makes the text of a text block editable with layout. */
  rich: (path: string) => EditAttributes
  /** Marks a picture that a click changes. */
  picture: (path: string) => EditAttributes
  /** Makes a field of the page itself editable (its title or introduction). */
  page: (field: 'title' | 'intro', placeholder: string) => EditAttributes
}

/** Null = the part of the page below is not edited here (the template around a place page). */
export const EDIT_KEY: InjectionKey<EditContext | null> = Symbol('shop-edit')

const NONE: EditAttributes = {}

const SHOP: EditContext & { on: boolean } = { on: false, block: () => NONE, text: () => NONE, rich: () => NONE, picture: () => NONE, page: () => NONE }

/**
 * The marks of the editor, or marks that do nothing in the shop.
 * @returns The context; `on` tells whether the page is being edited (then empty texts are drawn too, to type in).
 */
export function useEdit(): EditContext & { on: boolean } {
  const context = inject(EDIT_KEY, null)
  return context === null ? SHOP : { ...context, on: true }
}
