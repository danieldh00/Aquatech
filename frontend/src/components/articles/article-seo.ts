/**
 * Suggestions for the search engine texts of an article, from what is in the form now and without AI (Melding: TAK-0463).
 * The limits are practical guidelines, not rules of Google.
 */

export interface ArticleSeoInput {
  name: string
  brand: string
  seoTitle: string
  seoDescription: string
  /** The product text in the form ("Omschrijving"). */
  description: string
  /** Null while it is not known. */
  hasImage: boolean | null
  /** The brands the app knows, to recognise one in the name. */
  brandNames: readonly string[]
  /** What a sub-article takes over from its main product when it has none of its own. */
  inherited: { brand: string; seo_description: string; description: string } | null
}

export type SeoField = 'title' | 'description' | 'brand' | 'text' | 'image' | 'name'
export interface SeoAdvice { field: SeoField; text: string }

/** Google often cuts a longer title. */
export const GOOD_TITLE = 60
export const SHORT_DESCRIPTION = 70
/** The same number as SeoSuggestion::MIN_TEXT_WORDS on the server. */
export const MIN_TEXT_WORDS = 30
const SHOP_NAME = 'Aquatechshop.nl'
const UNFINISHED = /wordt (nog )?aan gewerkt|in ontwikkeling|nog in te vullen|\btodo\b/i

/** A comma separated list instead of a sentence; the same rule as KeywordLists::isKeywordList on the server. */
export function isKeywordList(text: string): boolean {
  return text.includes(',') && !/[.!?](\s|$)/.test(text)
}

/** The product text as one line without the marks for headings, lists and bold (description-format.ts). */
function plain(text: string): string {
  return text.replace(/^\s*(#{2,3}|[*•-])\s+/gm, '').replace(/\*\*(?=\S)(.+?)\*\*/g, '$1').replace(/\s+/g, ' ').trim()
}

function wordCount(text: string): number {
  const line = plain(text)
  return line === '' ? 0 : line.split(' ').length
}

/** A brand the app knows that stands as a word in the name. */
function brandIn(name: string, brands: readonly string[]): string {
  const words = ` ${name.toLowerCase().replace(/[^\p{L}\p{N}]+/gu, ' ')} `
  return brands.find((brand) => brand.trim() !== '' && words.includes(` ${brand.toLowerCase().replace(/[^\p{L}\p{N}]+/gu, ' ').trim()} `)) ?? ''
}

export function seoAdvice(input: ArticleSeoInput): SeoAdvice[] {
  const advice: SeoAdvice[] = []
  const title = input.seoTitle.trim()
  const description = input.seoDescription.trim()
  if (title === '') advice.push({ field: 'title', text: 'Vul een titel voor zoekmachines in. Nu gebruikt de webshop de artikelnaam.' })
  else if (title.length > GOOD_TITLE) advice.push({ field: 'title', text: `De titel heeft ${String(title.length)} tekens. Boven de ${String(GOOD_TITLE)} kapt Google hem vaak af.` })
  if (description === '') {
    if ((input.inherited?.seo_description ?? '') === '') advice.push({ field: 'description', text: 'Vul een omschrijving voor zoekmachines in. Nu gebruikt de webshop het begin van de producttekst.' })
  } else if (isKeywordList(description)) advice.push({ field: 'description', text: 'De omschrijving is een lijst met zoekwoorden. De webshop toont hem niet: maak er een zin van en zet de woorden bij Zoekwoorden.' })
  else if (description.length < SHORT_DESCRIPTION) advice.push({ field: 'description', text: `De omschrijving is kort (${String(description.length)} tekens). Schrijf er ${String(SHORT_DESCRIPTION)} tot 160.` })
  if (input.brand.trim() === '' && (input.inherited?.brand ?? '') === '') {
    const known = brandIn(input.name, input.brandNames)
    advice.push({ field: 'brand', text: known === '' ? 'Vul het merk in, als het artikel er een heeft.' : `Vul het merk in. In de naam staat ${known}.` })
  }
  const words = wordCount(input.description.trim() === '' ? (input.inherited?.description ?? '') : input.description)
  if (words === 0) advice.push({ field: 'text', text: 'Er is geen producttekst. Schrijf bij "Webshoptekst en weergave" wat het is en waar je het voor gebruikt.' })
  else if (words < MIN_TEXT_WORDS) advice.push({ field: 'text', text: `De producttekst is kort (${String(words)} ${words === 1 ? 'woord' : 'woorden'}). Schrijf er minstens ${String(MIN_TEXT_WORDS)}.` })
  if (input.hasImage === false) advice.push({ field: 'image', text: 'Er is geen afbeelding.' })
  if (UNFINISHED.test(input.name)) advice.push({ field: 'name', text: 'De artikelnaam ziet er onaf uit. Bezoekers en Google zien deze naam.' })
  return advice
}

/** The search result as Google shows it more or less, with the texts the shop would use now (ProductPageModel). */
export function searchPreview(input: ArticleSeoInput): { title: string; description: string } {
  const own = input.seoDescription.trim()
  const chosen = own !== '' && !isKeywordList(own) ? own : (input.inherited?.seo_description ?? '')
  const text = plain(input.description.trim() === '' ? (input.inherited?.description ?? '') : input.description)
  const start = text.length > 155 ? `${text.slice(0, 154).replace(/\s+\S*$/, '')}…` : text
  return {
    title: input.seoTitle.trim() === '' ? `${input.name.trim()} – ${SHOP_NAME}` : input.seoTitle.trim(),
    description: chosen !== '' && !isKeywordList(chosen) ? chosen : start === '' ? `${input.name.trim()} bij AquaTech Service.` : start,
  }
}
