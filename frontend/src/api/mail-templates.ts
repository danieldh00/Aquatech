import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Beheer > Mail-opmaak > Mailteksten (right `beheer`): the subject and text of every editable mail. Only a changed
 * template is stored; `defaultSubject`/`defaultBody` is the built-in text to go back to.
 */

const templateSchema = z.object({
  key: z.string(),
  /** Versions of one mail share `base`; `variant` is the label of a version (Handel, Installatie or a language). */
  base: z.string(),
  variant: z.nullable(z.string()),
  /** The Installatie version: without an own text it uses the text of Handel. */
  followsHandel: z.boolean(),
  group: z.string(),
  name: z.string(),
  subject: z.string(),
  body: z.string(),
  defaultSubject: z.string(),
  defaultBody: z.string(),
  custom: z.boolean(),
  /** Fields that must stay in the text. */
  required: z.array(z.string()),
  /** The {fields} this mail fills in. */
  fields: z.array(z.object({ name: z.string(), explanation: z.string() })),
})
export type MailTemplateRow = z.infer<typeof templateSchema>

const listSchema = z.object({ data: z.array(templateSchema) })

export async function fetchMailTemplates(client: ApiClient = api): Promise<MailTemplateRow[]> {
  return (await client.request('/api/admin/mail-templates', { schema: listSchema })).data
}

export async function saveMailTemplate(key: string, text: { subject: string; body: string }, client: ApiClient = api): Promise<MailTemplateRow[]> {
  return (await client.request(`/api/admin/mail-templates/${key}`, { method: 'PUT', body: text, schema: listSchema })).data
}

/** Back to the built-in text. */
export async function resetMailTemplate(key: string, client: ApiClient = api): Promise<MailTemplateRow[]> {
  return (await client.request(`/api/admin/mail-templates/${key}`, { method: 'DELETE', schema: listSchema })).data
}

/** Draws a text that is not saved yet with sample values in the layout of the organisation; `url` is the preview page. */
export function previewMailTemplate(key: string, text: { subject: string; body: string }, client: ApiClient = api): Promise<{ subject: string; url: string }> {
  return client.request(`/api/admin/mail-templates/${key}/preview`, { method: 'POST', body: text, schema: z.object({ subject: z.string(), url: z.string() }) })
}

/**
 * Asks the preview page the way the frame will (same referrer policy) and returns a Dutch message when it does not
 * open, or null when it does. The frame itself would show the raw JSON of the error.
 */
export async function previewPageProblem(url: string): Promise<string | null> {
  let status = 0
  try {
    status = (await fetch(url, { credentials: 'same-origin', referrerPolicy: 'same-origin', headers: { Accept: 'text/html' } })).status
  } catch {
    status = 0
  }
  if (status >= 200 && status < 300) return null
  if (status === 401) return 'Je bent niet meer ingelogd. Log opnieuw in en probeer het voorbeeld nog eens.'
  return 'Het voorbeeld kon niet worden getoond. Probeer het opnieuw; blijft het fout, meld het dan met de tekst van deze mail.'
}
