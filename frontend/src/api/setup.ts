import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Client for the first-start screen: it exists only while the server has no account and a setup code (SETUP_CODE).
 */

const statusSchema = z.object({ data: z.object({ open: z.boolean() }) })

export interface SetupInput {
  code: string
  name: string
  email: string
  password: string
  password_confirmation: string
}

/** Whether the first-start screen is available. */
export async function fetchSetupOpen(client: ApiClient = api): Promise<boolean> {
  return (await client.request('/api/setup', { schema: statusSchema })).data.open
}

/** Creates the owner with the setup code; the first sign-in then sets up the mandatory two-factor authentication. */
export async function createOwner(input: SetupInput, client: ApiClient = api): Promise<void> {
  await client.request('/api/setup', { method: 'POST', body: input })
}
