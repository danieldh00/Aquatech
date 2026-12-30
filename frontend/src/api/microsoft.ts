import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/** Client for "Inloggen met Microsoft" (ADR 0186): signing in, and the link between the own account and a Microsoft account. */

const enabledSchema = z.object({ enabled: z.boolean() })
/** The browser only ever leaves for Microsoft itself. */
const addressSchema = z.object({ url: z.string().check(z.startsWith('https://login.microsoftonline.com/')) })
const outcomeSchema = z.union([
  z.object({ status: z.enum(['signed_in', 'code']), back: z.string() }),
  z.object({ status: z.literal('linked') }),
])
export type MicrosoftOutcome = z.infer<typeof outcomeSchema>

const linkSchema = z.object({ available: z.boolean(), account: z.nullable(z.string()), linked_at: z.nullable(z.string()) })
export type MicrosoftLink = z.infer<typeof linkSchema>

/** Whether the sign-in page offers it. */
export async function microsoftEnabled(client: ApiClient = api): Promise<boolean> {
  return (await client.request('/api/auth/microsoft', { schema: enabledSchema })).enabled
}

/** Starts a sign-in; the answer is the address at Microsoft. `choose` always shows the list of accounts there. */
export async function startMicrosoftSignIn(input: { remember: boolean; choose: boolean; back: string }, client: ApiClient = api): Promise<string> {
  return (await client.request('/api/auth/microsoft', { method: 'POST', body: input, schema: addressSchema })).url
}

/** Hands over what Microsoft put in the address of the return page. A refusal is a 409 with a readable message. */
export function completeMicrosoft(input: { state: string; code: string | null; error: string | null }, client: ApiClient = api): Promise<MicrosoftOutcome> {
  return client.request('/api/auth/microsoft/complete', { method: 'POST', body: input, schema: outcomeSchema })
}

export function fetchMicrosoftLink(client: ApiClient = api): Promise<MicrosoftLink> {
  return client.request('/api/account/microsoft', { schema: linkSchema })
}

/** Starts linking after the password and a code of the authenticator app; the answer is the address at Microsoft. */
export async function linkMicrosoft(input: { password: string; code: string }, client: ApiClient = api): Promise<string> {
  return (await client.request('/api/account/microsoft', { method: 'POST', body: input, schema: addressSchema })).url
}

export async function unlinkMicrosoft(client: ApiClient = api): Promise<void> {
  await client.request('/api/account/microsoft', { method: 'DELETE', schema: z.object({ unlinked: z.boolean() }) })
}
