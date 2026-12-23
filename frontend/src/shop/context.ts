// The shared state of a shop page (layout model and relative root) for all shop components, via provide/inject.
import { inject, provide, type InjectionKey } from 'vue'
import type { LayoutModel, ShopFlags, ShopPolicy } from './model'

/** What every shop component may read: the layout model of the page and the relative path to the shop start page. */
export interface ShopContext {
  layout: LayoutModel
  root: string
}

const KEY: InjectionKey<ShopContext> = Symbol('shop')

/**
 * Makes the page context available to the components below.
 * @param context The layout model and the root.
 */
export function provideShop(context: ShopContext): void {
  fillRights(context.layout)
  provide(KEY, context)
}

/**
 * The page context of the shop page this component is part of.
 * @returns The context.
 */
export function useShop(): ShopContext {
  const context = inject(KEY)
  if (!context) throw new Error('Shop component outside a shop page')
  return context
}

/** The addresses while the page Verzenden en retouren is not filled and published yet. */
const DEFAULT_POLICY: ShopPolicy = { shipping: '', returns: 'pagina/herroepingsrecht/', withdrawal: 'pagina/herroepingsrecht/', days: 14 }

/**
 * Where the shop explains delivery and returns, as paths below the shop root.
 * @param layout The layout model.
 * @returns The addresses and the cooling-off days.
 */
export function shopPolicy(layout: LayoutModel): ShopPolicy {
  return layout.policy ?? DEFAULT_POLICY
}

/**
 * Fills the rights map from the visitor flags when the storefront that built the model is older than this page and
 * sends no `can` yet (the two are released separately): the flags carry the same server-side decisions, and a flag
 * that is missing too counts as no right.
 * @param layout The layout model, changed in place.
 */
export function fillRights(layout: LayoutModel): void {
  if ((layout as Partial<LayoutModel>).can) return
  const flags: Partial<ShopFlags> = layout.shop
  layout.can = { beheer: flags.staff === true, stock: flags.canStock === true, businessPrices: flags.business === true, wholesale: flags.wholesale === true }
}
