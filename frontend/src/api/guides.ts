import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/** Client for the page Handleidingen (/api/guides, Melding: TAK-0401). Only the test environment has it; elsewhere 404. */

/** A module or right the guide needs, and whether this user has it now. */
const requirementSchema = z.object({ label: z.string(), ok: z.boolean() })

const guideSchema = z.object({
  /** Code of the melding, e.g. TAK-0401. */
  melding: z.string(),
  title: z.string(),
  what: z.string(),
  /** Paths of the screens it is about; the first one opens from the guide. */
  screens: z.array(z.string()),
  steps: z.array(z.string()),
  modules: z.array(requirementSchema),
  rights: z.array(requirementSchema),
  /** What must be filled in or set up first. */
  settings: z.array(z.string()),
})
export type Guide = z.infer<typeof guideSchema>

const guidesSchema = z.object({ data: z.array(guideSchema) })

export async function fetchGuides(client: ApiClient = api): Promise<Guide[]> {
  return (await client.request('/api/guides', { schema: guidesSchema })).data
}
