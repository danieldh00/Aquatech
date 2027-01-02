import type { SeoCheck, SeoTip } from '@/api/website-tips'

/** How sure a tip is. */
export const LEVELS: Record<SeoCheck['level'], { label: string, hint: string }> = {
  error: { label: 'Fout', hint: 'Dit werkt niet.' },
  advice: { label: 'Advies van Google', hint: 'Google raadt dit aan in zijn documentatie.' },
  rule: { label: 'Vuistregel', hint: 'Google noemt hier geen grens; deze is van ons.' },
}

/** The tab Afbeeldingen with only the photos that a tip is about; null for a tip that is not solved there. */
export function photosFor(check: string): { to: string, label: string } | null {
  if (check === 'missing-alt') return { to: '/website/afbeeldingen?toon=zonder-alt', label: 'Alt-teksten invullen bij Afbeeldingen' }
  return check === 'large-image' ? { to: '/website/afbeeldingen?toon=zwaar', label: 'Lichter maken bij Afbeeldingen' } : null
}

/** The findings of one check together, in the order they come in. */
export function byCheck(tips: readonly SeoTip[]): [SeoTip, ...SeoTip[]][] {
  const groups = new Map<string, [SeoTip, ...SeoTip[]]>()
  for (const tip of tips) {
    const group = groups.get(tip.check)
    if (group) group.push(tip)
    else groups.set(tip.check, [tip])
  }
  return [...groups.values()]
}

const escaped = (text: string): string => text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')

/** A proposal of AI as HTML for a text field. It is plain text, so nothing in it can become a tag. */
export function textHtml(heading: string, paragraphs: readonly string[]): string {
  return [...(heading === '' ? [] : [`<h2>${escaped(heading)}</h2>`]), ...paragraphs.map((paragraph) => `<p>${escaped(paragraph)}</p>`)].join('')
}
