import * as z from 'zod/mini'

import { api, type ApiClient } from './http'
import { record } from './record'

/** The settings of the website (Melding: TAK-0635). The server says which fields each part has; every value is text. */
const BASE = '/api/website/settings'

export const SETTING_PARTS = ['contact', 'company', 'measuring', 'area'] as const
export type SettingPart = (typeof SETTING_PARTS)[number]

const partSchema = z.object({
  fields: z.array(z.object({
    name: z.string(),
    label: z.string(),
    /** `check` is '1' or '', `links` has one link per line. */
    type: z.enum(['text', 'area', 'check', 'links']),
    section: z.string(),
    hint: z.nullable(z.string()),
    required: z.boolean(),
  })),
  values: record(z.string()),
  /** Goes back with a save: when somebody else changed it meanwhile, the server refuses. */
  version: z.string(),
})
export type SettingForm = z.infer<typeof partSchema>

const turnstileSchema = z.object({
  /** '' when it is off. */
  site_key: z.string(),
  /** New keys that no visitor passed yet: until then every form goes through. */
  unproven: z.boolean(),
  /** When a form last went through without a check. */
  problem: z.nullable(z.string()),
  /** The addresses that have to be with the widget. */
  hosts: z.array(z.string()),
})
export type TurnstileState = z.infer<typeof turnstileSchema>

const settingsSchema = z.object({ contact: partSchema, company: partSchema, measuring: partSchema, area: partSchema, turnstile: turnstileSchema, can_mail: z.boolean() })
export type SiteSettings = z.infer<typeof settingsSchema>

export function fetchSiteSettings(client: ApiClient = api): Promise<SiteSettings> {
  return client.request(BASE, { schema: settingsSchema })
}

export function saveSiteSettings(part: SettingPart, body: Record<string, string>, client: ApiClient = api): Promise<SettingForm> {
  return client.request(`${BASE}/${part}`, { method: 'PUT', body, schema: partSchema })
}

export function saveTurnstile(body: { key: string, secret: string }, client: ApiClient = api): Promise<TurnstileState> {
  return client.request(`${BASE}/turnstile`, { method: 'PUT', body, schema: turnstileSchema })
}

export function removeTurnstile(client: ApiClient = api): Promise<TurnstileState> {
  return client.request(`${BASE}/turnstile`, { method: 'DELETE', schema: turnstileSchema })
}
