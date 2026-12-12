import * as z from 'zod/mini'

import { preloaded } from '@/preload'

import { api, type ApiClient } from './http'

/**
 * Client for the AI connection (/api/ai-connector, ADR 0025): the consent screen for an AI app that asks for access,
 * and the list of connected apps with revoking. The OAuth endpoints themselves are called by the AI apps, not here.
 */

export const scopeSchema = z.object({ key: z.string(), label: z.string() })
export type ConnectorScope = z.infer<typeof scopeSchema>

const consentSchema = z.object({
  data: z.object({
    /** Name of the app; for a known host the server's own name, never what the app says about itself. */
    app: z.string(),
    /** Where the browser returns to after the decision. */
    host: z.string(),
    account: z.string(),
    /** Only the scopes this user's role allows. */
    scopes: z.array(scopeSchema),
  }),
})
export type ConsentRequest = z.infer<typeof consentSchema>['data']

/** Only http(s): the server sends a checked address of the app, the SPA never follows anything else. */
const decisionSchema = z.object({ redirect: z.string().check(z.regex(/^https?:\/\//)) })

export const connectionSchema = z.object({
  id: z.uuid(),
  app: z.string(),
  host: z.string(),
  scopes: z.array(scopeSchema),
  created_at: z.nullable(z.string()),
  last_used_at: z.nullable(z.string()),
  valid_until: z.string(),
  /** Only in the list of all connections (right beheer). */
  user: z.optional(z.object({ id: z.uuid(), name: z.string() })),
})
export type Connection = z.infer<typeof connectionSchema>

const connectionsSchema = z.object({
  data: z.array(connectionSchema),
  /** The connection is switched on and this user's role may give an AI app at least one scope. */
  available: z.boolean(),
  /** The address of the MCP server, to enter in the AI app. */
  url: z.string(),
  can_manage_all: z.boolean(),
})
export type ConnectionsPage = z.infer<typeof connectionsSchema>

export async function fetchConsentRequest(id: string, client: ApiClient = api): Promise<ConsentRequest> {
  return (await client.request(`/api/ai-connector/requests/${encodeURIComponent(id)}`, { schema: consentSchema })).data
}

/** Allows or denies; the answer is the address back to the app (with a code or with access_denied). */
export async function decideConsent(id: string, allow: boolean, client: ApiClient = api): Promise<string> {
  const body = { decision: allow ? 'allow' : 'deny' }
  return (await client.request(`/api/ai-connector/requests/${encodeURIComponent(id)}`, { method: 'POST', body, schema: decisionSchema })).redirect
}

/** Own connections, or with `all` (right beheer) those of everyone. */
export function fetchConnections(all = false, client: ApiClient = api): Promise<ConnectionsPage> {
  return client.request(all ? '/api/ai-connector/connections?all=1' : '/api/ai-connector/connections', { schema: connectionsSchema })
}

export function revokeConnection(id: string, client: ApiClient = api): Promise<void> {
  return client.request(`/api/ai-connector/connections/${encodeURIComponent(id)}`, { method: 'DELETE' })
}

export const toolSchema = z.object({
  name: z.string(),
  title: z.string(),
  summary: z.string(),
  /** lezen, concept or schrijft: what the tool may do. */
  kind: z.string(),
  scopes: z.array(z.string()),
  rights: z.array(z.string()),
  available: z.boolean(),
})
export type ConnectorTool = z.infer<typeof toolSchema>

/** The tools the AI connection offers and what each one needs (right beheer). */
export async function fetchTools(client: ApiClient = api): Promise<ConnectorTool[]> {
  return (await client.request('/api/admin/ai-connector/tools', { schema: z.object({ tools: z.array(toolSchema) }) })).tools
}

/** First data of the screen AI-koppeling. */
export const connectionsPreload = preloaded(() => fetchConnections())

/**
 * An Excel report an AI app made for this user (maak_rapport_excel). Only the user who asked for it gets it, for
 * 15 minutes; 404 otherwise.
 */
export function downloadAiReport(token: string, client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download(`/api/mcp-download/${encodeURIComponent(token)}`)
}
