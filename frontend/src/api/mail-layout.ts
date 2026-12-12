import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'

/**
 * Beheer > Mail-opmaak (ADR 0113, right `beheer`): the look of every e-mail of the organisation. The preview is a page
 * the server draws (`url`), shown in a sandboxed frame; the test mail goes to the own address.
 */

export const mailLayoutSchema = z.object({
  logoMode: z.enum(['document', 'custom', 'none']),
  /** PNG as data address, only with logoMode `custom`. */
  logo: z.string(),
  logoPosition: z.enum(['left', 'center']),
  logoHeight: z.int(),
  headerStyle: z.enum(['band', 'plain']),
  /** Empty = the colour of Documentopmaak or the theme. */
  headerColor: z.string(),
  buttonColor: z.string(),
  accentColor: z.string(),
  showCompanyInFooter: z.boolean(),
  footerText: z.string(),
})
export type MailLayout = z.infer<typeof mailLayoutSchema>

const overviewSchema = z.object({
  data: mailLayoutSchema,
  defaults: mailLayoutSchema,
  /** The colours that apply now (own, else Documentopmaak, else the theme). */
  effective: z.object({ headerColor: z.string(), buttonColor: z.string(), accentColor: z.string(), hasLogo: z.boolean() }),
})
export type MailLayoutOverview = z.infer<typeof overviewSchema>

export function fetchMailLayout(client: ApiClient = api): Promise<MailLayoutOverview> {
  return client.request('/api/admin/mail-layout', { schema: overviewSchema })
}

export function updateMailLayout(layout: MailLayout, client: ApiClient = api): Promise<MailLayoutOverview> {
  return client.request('/api/admin/mail-layout', { method: 'PUT', body: layout, schema: overviewSchema })
}

/** Draws a mail with a layout that is not saved yet; `url` is the page for the preview frame. */
export function previewMailLayout(layout: MailLayout, client: ApiClient = api): Promise<{ subject: string; url: string }> {
  return client.request('/api/admin/mail-layout/preview', { method: 'POST', body: layout, schema: z.object({ subject: z.string(), url: z.string() }) })
}

/** Queues a test mail with this layout to the own address; 409 `mail_not_configured` without a mail connection. */
export async function sendMailLayoutTest(layout: MailLayout, client: ApiClient = api): Promise<string> {
  return (await client.request('/api/admin/mail-layout/test', { method: 'POST', body: layout, schema: z.object({ message: z.string() }) })).message
}

export const mailLayoutPreload = preloaded(() => fetchMailLayout())
