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
  /** 2FA is mandatory with the rights of this user and not set up yet (ADR 0198): only the set-up is open. */
  two_factor_missing: z.optional(z.boolean()),
  /** The role of the user (ADR 0020); null for an account without a role. */
  role: z.nullable(z.object({ key: z.string(), name: z.string(), kind: z.string() })),
  /** Rights of the role, for showing and hiding only: the API checks them itself (`right:<key>`). */
  rights: z.array(z.string()),
  /** Per module whether it works (Beheer > Modules); a missing key counts as on. For showing and hiding only. */
  modules: z.optional(record(z.boolean())),
  /** Unread news since the previous visit of Nieuws, for the badge in the sidebar; 0 while the module is off. */
  news_unread: z.optional(z.int().check(z.nonnegative())),
  /** Open customer notes for this user (Melding: TAK-0343), for the badge next to Klantnotities; 0 without the right or while the part is off. */
  customer_notes_mine: z.optional(z.int().check(z.nonnegative())),
  /** Per site the aanvragen that wait for us (Melding: TAK-0620), for the badges in the menu; 0 without the right. */
  inquiries_shop: z.optional(z.int().check(z.nonnegative())),
  inquiries_service: z.optional(z.int().check(z.nonnegative())),
  /** Test environment only (Melding: TAK-0401): per guide the paths of its screens, for the button in the top bar; empty elsewhere. */
  guides: z.optional(z.array(z.array(z.string()))),
})
