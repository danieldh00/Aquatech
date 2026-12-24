import type { ComputedRef, InjectionKey, Ref } from 'vue'

import type { ContentImage, ContentView } from '@/api/webshop-content'

/** What every part of the page editor needs from the screen around it. */
export interface EditorContext {
  view: Ref<ContentView>
  setImages: (images: ContentImage[]) => void
  /** Shows an error in the bar of the editor. */
  fail: (message: string) => void
  /** Pages, main categories and categories of the shop, for a link. */
  linkChoices: ComputedRef<{ path: string, label: string }[]>
  categories: ComputedRef<{ slug: string, label: string }[]>
}

export const EDITOR_KEY: InjectionKey<EditorContext> = Symbol('page-editor')
