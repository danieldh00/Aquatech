import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/** "Mijn profiel": own name, e-mail address, phone and the personal preferences (GET|PUT /api/account/profile). */

const profileSchema = z.object({
  name: z.string(),
  email: z.string(),
  phone: z.string(),
  start_page: z.string(),
  mail_copy: z.boolean(),
  /** Read-only information for the info rows of the page. */
  username: z.optional(z.string()),
  role: z.optional(z.string()),
  created_at: z.optional(z.nullable(z.string())),
  version: z.optional(z.string()),
  recovery_codes_left: z.optional(z.nullable(z.int())),
})
export type Profile = z.infer<typeof profileSchema>

/** The profile sent to the server; `current_password` only when the e-mail address changes. */
export type ProfileInput = Pick<Profile, 'name' | 'email' | 'phone' | 'start_page' | 'mail_copy'> & { current_password?: string }

export function fetchProfile(client: ApiClient = api): Promise<Profile> {
  return client.request('/api/account/profile', { schema: profileSchema })
}

export function saveProfile(input: ProfileInput, client: ApiClient = api): Promise<Profile> {
  return client.request('/api/account/profile', { method: 'PUT', body: input, schema: profileSchema })
}
