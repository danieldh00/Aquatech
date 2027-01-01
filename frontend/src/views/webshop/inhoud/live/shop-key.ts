import type { ComputedRef, InjectionKey, Ref } from 'vue'

import type { ContentImage, ContentView } from '@/api/webshop-content'

/** What the parts of the page builder that only the shop has need from the screen around them. */
export interface ShopContext {
  view: Ref<ContentView>
  setImages: (images: ContentImage[]) => void
  /** Shows an error in the bar of the editor. */
  fail: (message: string) => void
  categories: ComputedRef<{ slug: string, label: string }[]>
}

export const SHOP_KEY: InjectionKey<ShopContext> = Symbol('shop-page-builder')
