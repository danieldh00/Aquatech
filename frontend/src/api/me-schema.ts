import * as z from 'zod/mini'

import { record } from './record'

/**
 * Shape of GET /api/me. In its own chunk (see `fetchMe` in me.ts), so Zod stays out of the main bundle (ADR 0014).
 */
export const meSchema = z.object({
  id: z.guid(),
  name: z.string(),
  email: z.email(),
  /** Start page of Mijn profiel (first segment of a path, e.g. `facturen`); empty for the overview. */
  start_page: z.optional(z.string()),
  two_factor_enabled: z.boolean(),
  /** True while the user has to choose a new password first (account created or reset by an administrator). */
  must_change_password: z.optional(z.boolean()),
  /** The role of the user (ADR 0020); null for an account without a role. */
  role: z.nullable(z.object({ key: z.string(), name: z.string(), kind: z.string() })),
  /** Rights of the role, for showing and hiding only: the API checks them itself (`right:<key>`). */
  rights: z.array(z.string()),
  /** Per module whether it works (Beheer > Modules); a missing key counts as on. For showing and hiding only. */
  modules: z.optional(record(z.boolean())),
  /** Unread news since the previous visit of Nieuws, for the badge in the sidebar; 0 while the module is off. */
  news_unread: z.optional(z.int().check(z.nonnegative())),
})
