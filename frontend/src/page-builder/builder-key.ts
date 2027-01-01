import type { Component, InjectionKey, Ref } from 'vue'

import type { BlockSet, OwnField } from './blocks'

export interface LinkChoice { path: string, label: string }

/** What the builder needs to know of the part whose pages it edits: the shop or the website. */
export interface Builder {
  set: BlockSet
  /** Pages to choose from for the link of a button. */
  linkChoices: Readonly<Ref<readonly LinkChoice[]>>
  /** Says what is wrong with the link of a button; null when it is right. */
  linkError?: (link: string) => string | null
  /** The fields this part draws itself. Each gets `field` and `modelValue`. */
  own: Partial<Record<OwnField['kind'], Component>>
  /** The layout buttons above a text. */
  text: {
    buttons: (area: HTMLElement) => readonly (readonly [command: string, label: string])[]
    isLink: (link: string) => boolean
    linkHint: string
    /** Pages to choose from for a link in a text; none when a text only takes full addresses. */
    linkChoices?: Readonly<Ref<readonly LinkChoice[]>>
    /** Chooses a picture for in the text: emits `choose` with its address, or `close`. */
    images: Component
  }
  /** Shows an error in the bar of the editor. */
  fail: (message: string) => void
}

export const BUILDER_KEY: InjectionKey<Builder> = Symbol('page-builder')
