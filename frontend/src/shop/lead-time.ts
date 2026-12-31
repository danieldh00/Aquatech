// The lead time in the shop (Melding: TAK-0633): Laravel writes the sentence ("Leverbaar in 5-10 werkdagen"), the page adds
// the "?" with one explanation, set in Beheer > Webshop > Verzenden.
import type { LayoutModel } from './model'

/** The explanation when Laravel sends none; the same text as ShippingSettings::LEAD_HELP. */
const DEFAULT_LEAD_HELP = 'Dit is de verwachte levertijd in werkdagen onder normale omstandigheden.'

/**
 * The explanation behind the "?" at every lead time.
 * @param layout The layout model.
 * @returns The text.
 */
export function leadHelp(layout: LayoutModel): string {
  return layout.leadHelp ?? DEFAULT_LEAD_HELP
}

/**
 * Whether a text is a lead time in working days; "Op voorraad", "Direct" or a date needs no explanation.
 * @param text The text as shown.
 * @returns Whether the "?" belongs behind it.
 */
export function isLeadTime(text: string): boolean {
  return /\bwerkdag(en)?\b/.test(text)
}

/**
 * A lead time for a narrow place: the line never breaks inside the range (an invisible word joiner behind the "-").
 * @param text The text as shown.
 * @returns The text, with only a lead time changed.
 */
export function unbrokenRange(text: string): string {
  return isLeadTime(text) ? text.replace(/(\d)-(\d)/, '$1-\u2060$2') : text
}

/**
 * Whether a page may show a lead time, so uitleg.js is needed. A page text that happens to have the word counts too: that
 * only loads a small script.
 * @param model The view model of the page.
 * @returns Whether the word is in the model, the layout left out.
 */
export function mayShowLeadTime(model: { layout: LayoutModel }): boolean {
  return isLeadTime(JSON.stringify({ ...model, layout: undefined }))
}
