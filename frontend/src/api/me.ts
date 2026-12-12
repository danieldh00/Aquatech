import type * as z from 'zod/mini'

import { api, LazySchema, type ApiClient } from './http'
import type { meSchema } from './me-schema'

/**
 * The session calls of the main bundle: who is signed in (GET /api/me) and signing out. The schema of /api/me loads
 * as its own chunk in parallel with the request, so Zod is not part of the main bundle (ADR 0014).
 */

export type Me = z.infer<typeof meSchema>

const lazyMeSchema = new LazySchema<Me>(() => import('./me-schema').then((module) => module.meSchema))

export function fetchMe(client: ApiClient = api): Promise<Me> {
  return client.request('/api/me', { schema: lazyMeSchema })
}

export function logout(client: ApiClient = api): Promise<void> {
  return client.request('/api/auth/logout', { method: 'POST' })
}
