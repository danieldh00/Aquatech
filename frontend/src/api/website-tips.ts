import * as z from 'zod/mini'

/** What an SEO check says about a page of the website, in the form and in the list of all tips (Melding: TAK-0635). */
export const checkShape = {
  check: z.string(),
  /** How sure it is: something is broken, Google advises it, or a limit of our own. */
  level: z.enum(['error', 'advice', 'rule']),
  title: z.string(),
  advice: z.string(),
  /** The page of Google with the explanation. */
  source: z.nullable(z.string()),
}
export const findingShape = {
  /** Label of the field, or '' for the whole page. */
  place: z.string(),
  detail: z.string(),
}
export const tipSchema = z.object({ ...checkShape, ...findingShape })
export type SeoTip = z.infer<typeof tipSchema>
export type SeoCheck = Omit<SeoTip, keyof typeof findingShape>
