import type { Builder } from '@/page-builder/builder-key'

import TextImages from './TextImages.vue'

const INLINE = [['bold', 'Vet'], ['italic', 'Cursief']] as const
const BLOCKS = [
  ['h2', 'Kop'], ['h3', 'Subkop'], ['p', 'Tekst'], ['insertUnorderedList', 'Lijst'], ['insertOrderedList', 'Genummerd'],
  ['justifyLeft', 'Links'], ['justifyCenter', 'Midden'], ['image', 'Afbeelding'],
] as const
const REST = [['link', 'Link'], ['unlink', 'Link weg'], ['removeFormat', 'Opmaak wissen']] as const

/** Whether the server keeps this address of a link (Html::link). */
export const isLink = (link: string): boolean => /^(?:https?:\/\/[^/]|mailto:|tel:)/i.test(link) || /^(?!\/\/)[^:/?#]*(?:[/?#]|$)/.test(link)

/** The layout buttons for a text of the website, in the page builder and in the forms. */
export function siteText(linkChoices: Builder['linkChoices']): Builder['text'] {
  return {
    // The text inside a heading has no blocks of its own.
    buttons: (area) => (area.getAttribute('data-rich') === 'title' ? [...INLINE, ...REST] : [...INLINE, ...BLOCKS, ...REST]),
    isLink,
    linkHint: 'Kies een pagina, of gebruik een adres dat begint met https://, mailto: of tel:',
    linkChoices,
    images: TextImages,
  }
}
