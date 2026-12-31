import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'
import type { QuoteKind } from './quote-installation'
import { record } from './record'

/**
 * Client for Beheer > Instellingen, Modules, Kleuren and Documentopmaak (/api/admin/...). Every route needs the
 * right `beheer`. Secrets never come back in full: only whether they are set and their last 4 characters.
 */

const scalarSchema = z.union([z.string(), z.number(), z.boolean()])

export const settingSchema = z.object({
  type: z.enum(['bool', 'int', 'choice', 'url', 'text', 'secret']),
  /** Null for a secret. */
  value: z.nullable(scalarSchema),
  default: z.nullable(scalarSchema),
  /** Own stored value; for a secret: whether a secret is set. */
  set: z.boolean(),
  /** Last 4 characters of a secret (`…abcd`), only where that is allowed. */
  hint: z.nullable(z.string()),
  min: z.nullable(z.int()),
  max: z.nullable(z.int()),
  options: z.array(z.object({ value: z.string(), label: z.string() })),
})
export type Setting = z.infer<typeof settingSchema>

const settingsSchema = z.object({ data: record(settingSchema) })
export type SettingsMap = Record<string, Setting>

/** Changed values by key. An empty secret or address removes the stored value. */
export type SettingsPatch = Record<string, string | number | boolean>

export async function fetchSettings(client: ApiClient = api): Promise<SettingsMap> {
  return (await client.request('/api/admin/settings', { schema: settingsSchema })).data
}

export async function updateSettings(patch: SettingsPatch, client: ApiClient = api): Promise<SettingsMap> {
  return (await client.request('/api/admin/settings', { method: 'PUT', body: patch, schema: settingsSchema })).data
}

/** Tests the stored AI key with a read-only call (costs nothing). Returns the key of the model it answered for. */
export async function testAiKey(client: ApiClient = api): Promise<string> {
  return (await client.request('/api/admin/settings/test-ai', { method: 'POST', schema: z.object({ model: z.string() }) })).model
}

export const moduleSchema = z.object({
  key: z.string(),
  label: z.string(),
  summary: z.string(),
  /** Set for a module with a card of its own. */
  category: z.nullable(z.string()),
  /** Set for a part of a module. */
  part_of: z.nullable(z.string()),
  /** Only works while this module is on. */
  needs: z.nullable(z.string()),
  default: z.boolean(),
  /** The own switch. */
  enabled: z.boolean(),
  /** Whether it works now (own switch, module it is part of and module it needs). */
  on: z.boolean(),
})
export type ModuleSwitch = z.infer<typeof moduleSchema>

const modulesSchema = z.object({
  data: z.array(moduleSchema),
  categories: z.array(z.object({ key: z.string(), label: z.string() })),
})
export type ModulesOverview = z.infer<typeof modulesSchema>

export function fetchModules(client: ApiClient = api): Promise<ModulesOverview> {
  return client.request('/api/admin/modules', { schema: modulesSchema })
}

/** All or nothing: one unknown key or wrong value refuses the whole change. */
export function updateModules(flags: Record<string, boolean>, client: ApiClient = api): Promise<ModulesOverview> {
  return client.request('/api/admin/modules', { method: 'PUT', body: { flags }, schema: modulesSchema })
}

const colorSchema = z.string().check(z.regex(/^#[0-9a-f]{6}$/))
const colorsSchema = z.object({ navy: colorSchema, green: colorSchema, teal: colorSchema })
export type ThemeColors = z.infer<typeof colorsSchema>
export type ThemeField = keyof ThemeColors

const themeSchema = z.object({
  data: colorsSchema,
  defaults: colorsSchema,
  /** Minimal contrast with white text per colour; 0 = no requirement. */
  minimum_contrast: z.object({ navy: z.number(), green: z.number(), teal: z.number() }),
})
export type ThemeOverview = z.infer<typeof themeSchema>

export function fetchTheme(client: ApiClient = api): Promise<ThemeOverview> {
  return client.request('/api/admin/theme', { schema: themeSchema })
}

/** An empty colour means the default. The server refuses a colour with too little contrast (422). */
export function updateTheme(colors: Record<ThemeField, string>, client: ApiClient = api): Promise<ThemeOverview> {
  return client.request('/api/admin/theme', { method: 'PUT', body: colors, schema: themeSchema })
}

export const documentLayoutSchema = z.object({
  logoMode: z.enum(['default', 'custom', 'none']),
  /** PNG as data address, only with logoMode `custom`. */
  logo: z.string(),
  logoPosition: z.enum(['left', 'right']),
  logoHeight: z.int(),
  headerStyle: z.enum(['band', 'plain']),
  /** Empty = the colour of the theme. */
  headerColor: z.string(),
  accentColor: z.string(),
  font: z.enum(['sans', 'serif']),
  showCompanyInHeader: z.boolean(),
  footerCompanyInfo: z.boolean(),
  footerText: z.string(),
  pageNumbers: z.boolean(),
  /** The company block; an empty field takes the general company details. */
  companyName: z.string(),
  companyWebsite: z.string(),
  companyEmail: z.string(),
  companyPhone: z.string(),
  companyAddress: z.string(),
  companyIban: z.string(),
})
export type DocumentLayout = z.infer<typeof documentLayoutSchema>

const documentLayoutOverviewSchema = z.object({ data: documentLayoutSchema, defaults: documentLayoutSchema })
export type DocumentLayoutOverview = z.infer<typeof documentLayoutOverviewSchema>

/** The layout of Handel or Installatie (ADR 0175). */
export function fetchDocumentLayout(kind: QuoteKind = 'handel', client: ApiClient = api): Promise<DocumentLayoutOverview> {
  return client.request(`/api/admin/document-layout?kind=${kind}`, { schema: documentLayoutOverviewSchema })
}

export function updateDocumentLayout(layout: DocumentLayout, kind: QuoteKind, client: ApiClient = api): Promise<DocumentLayoutOverview> {
  return client.request(`/api/admin/document-layout?kind=${kind}`, { method: 'PUT', body: layout, schema: documentLayoutOverviewSchema })
}

/** A sample PDF in the layout of the form (not saved), to judge it before saving. */
export async function previewDocumentLayout(layout: DocumentLayout, client: ApiClient = api): Promise<Blob> {
  return (await client.download('/api/admin/document-layout/preview', undefined, 'POST', undefined, layout)).blob
}

const mailStatusSchema = z.object({
  /** Where the mail settings in use come from: Instellingen, the server environment, or nowhere yet. */
  source: z.enum(['settings', 'environment', 'none']),
  /** The day the client secret of the settings ends (yyyy-mm-dd); null = unknown. */
  secret_until: z.optional(z.nullable(z.string())),
  /** Where mail really goes: Graph, `log` (only written to the server log; nothing is sent) or another mailer. */
  delivery: z.enum(['graph', 'test', 'log', 'other']),
  /** The automatic take-over from the old app at the first start, if it ran. */
  import: z.nullable(
    z.object({
      at: z.nullable(z.string()),
      complete: z.boolean(),
      secret: z.enum(['imported', 'missing', 'no_key', 'unreadable']),
    }),
  ),
})
export type MailStatus = z.infer<typeof mailStatusSchema>
export type MailSource = MailStatus['source']

export function fetchMailStatus(client: ApiClient = api): Promise<MailStatus> {
  return client.request('/api/admin/mail', { schema: mailStatusSchema })
}

/** Queues a test mail to the signed-in administrator's own address; 409 `mail_not_configured` without settings. */
export async function sendTestMail(client: ApiClient = api): Promise<string> {
  return (await client.request('/api/admin/mail/test', { method: 'POST', schema: z.object({ message: z.string() }) })).message
}

/** First data of the four Beheer screens. */
export const settingsPreload = preloaded(() => fetchSettings())
export const modulesPreload = preloaded(() => fetchModules())
export const themePreload = preloaded(() => fetchTheme())
export const documentLayoutPreload = preloaded(() => fetchDocumentLayout())

const graphLoginSchema = z.object({
  id: z.string(),
  userCode: z.string(),
  verificationUri: z.string(),
  expiresIn: z.int(),
  interval: z.int(),
})
export type GraphLogin = z.infer<typeof graphLoginSchema>

const graphPollSchema = z.object({
  status: z.enum(['pending', 'expired', 'denied', 'done']),
  message: z.optional(z.nullable(z.string())),
  tenantId: z.optional(z.string()),
  clientId: z.optional(z.string()),
  expiresAt: z.optional(z.string()),
  organization: z.optional(z.string()),
})
export type GraphPoll = z.infer<typeof graphPollSchema>

/** The links with Microsoft that can be set up automatically, by their address in the API. */
export type MicrosoftSetupPath = '/api/admin/mail/graph-setup' | '/api/admin/microsoft-login/setup' | '/api/admin/inquiry-mail/setup'

/**
 * Starts the automatic setup of a link with Microsoft: Microsoft gives a code and a link; the administrator signs in there.
 * `from` (mail only) is the sender mailbox to store together with the new app (empty keeps the current one).
 */
export function startGraphSetup(path: MicrosoftSetupPath, from: string, client: ApiClient = api): Promise<GraphLogin> {
  return client.request(path, { method: 'POST', body: from === '' ? {} : { from }, schema: graphLoginSchema })
}

/** Asks once whether the sign-in is done; `done` means app, permission and secret are created and stored. */
export function pollGraphSetup(path: MicrosoftSetupPath, id: string, client: ApiClient = api): Promise<GraphPoll> {
  return client.request(`${path}/${encodeURIComponent(id)}/poll`, { method: 'POST', schema: graphPollSchema })
}

/** Breaks off a sign-in session. */
export async function cancelGraphSetup(path: MicrosoftSetupPath, id: string, client: ApiClient = api): Promise<void> {
  await client.request(`${path}/${encodeURIComponent(id)}`, { method: 'DELETE', schema: z.object({ ok: z.boolean() }) })
}

const microsoftLoginSchema = z.object({
  configured: z.boolean(),
  /** The address Microsoft returns to; it has to be registered with the app registration. */
  redirect_uri: z.string(),
  /** The day the client secret ends (yyyy-mm-dd); null = unknown. */
  secret_until: z.nullable(z.string()),
})
export type MicrosoftLoginStatus = z.infer<typeof microsoftLoginSchema>

export function fetchMicrosoftLogin(client: ApiClient = api): Promise<MicrosoftLoginStatus> {
  return client.request('/api/admin/microsoft-login', { schema: microsoftLoginSchema })
}
