// The shared state of a shop page (layout model and relative root) for all shop components, via provide/inject.
import { inject, provide, type InjectionKey } from 'vue'
import type { LayoutModel } from './model'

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
