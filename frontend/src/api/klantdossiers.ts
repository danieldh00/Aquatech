import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Klantdossiers (installatiedossier per locatie, ADR 0101) for staff: every address with its installations, meldingen,
 * offers and placed material. The customer sees their own part in Mijn portaal.
 */

const listItemSchema = z.object({
  key: z.string(),
  address: z.string(),
  customers: z.array(z.string()),
  installations: z.int(),
  completed: z.int(),
  photos: z.int(),
  requests: z.int(),
  open_requests: z.int(),
  last_completed_on: z.string(),
  last_activity: z.string(),
})
export type LocationSummary = z.infer<typeof listItemSchema>

const listSchema = z.object({ items: z.array(listItemSchema) })

const dossierSchema = z.object({
  key: z.string(),
  address: z.string(),
  customers: z.array(z.object({ name: z.string(), customer_id: z.nullable(z.string()) })),
  installations: z.array(z.object({
    id: z.string(), number: z.string(), status: z.string(), status_label: z.string(), title: z.string(),
    planned_date: z.nullable(z.string()), completed_on: z.string(), quote_number: z.string(),
    // Staff-only extras (the same payload for the customer leaves them out).
    address: z._default(z.string(), ''), quote_id: z._default(z.nullable(z.string()), null), plan_id: z._default(z.nullable(z.string()), null),
    plan_title: z._default(z.string(), ''), installer: z._default(z.string(), ''), assignee_name: z._default(z.string(), ''),
    materials: z._default(z.array(z.object({ code: z.string(), description: z.string(), unit: z.string(), placed_hundredths: z.int() })), []),
    report: z.object({ notes: z.string(), completed_on: z.string(), signed_by: z.string() }),
    design: z.nullable(z.object({
      // The design is copied from the work order unfiltered: a missing or odd value counts as 0 and is not shown.
      lawn_m2: z._default(z.catch(z.number(), 0), 0), sprinklers: z._default(z.catch(z.number(), 0), 0), zones: z._default(z.catch(z.number(), 0), 0),
      pressure_bar: z._default(z.catch(z.number(), 0), 0), flow_m3h: z._default(z.catch(z.number(), 0), 0),
      main_pipe: z._default(z.catch(z.string(), ''), ''),
    })),
    zones: z.array(z.object({
      name: z.string(), kind: z.string(), parts: z.string(),
      flow_lph: z._default(z.number(), 0), pipe_m: z._default(z.number(), 0), pressure_bar: z._default(z.number(), 0), ok: z._default(z.boolean(), true),
    })),
    photos: z.array(z.object({
      id: z.string(), kind: z.string(), caption: z.string(),
      customer_visible: z._default(z.boolean(), true), taken_at: z._default(z.nullable(z.string()), null), created_at: z._default(z.nullable(z.string()), null),
    })),
  })),
  plans: z.array(z.object({ title: z.string(), work_order_number: z.string() })),
  quotes: z.array(z.object({
    id: z.string(), number: z.string(), status: z.string(), title: z.string(), quote_date: z.string(), total_cents: z.optional(z.number()),
  })),
  requests: z.array(z.object({
    id: z.string(), number: z.string(), kind_label: z.string(), urgent: z.boolean(), subject: z.string(), status: z.string(), status_label: z.string(),
    created_at: z.nullable(z.string()),
  })),
  materials: z.array(z.object({ code: z.string(), description: z.string(), unit: z.string(), placed_hundredths: z.int(), used_hundredths: z._default(z.int(), 0) })),
})
export type LocationDossier = z.infer<typeof dossierSchema>

export async function fetchLocations(client: ApiClient = api): Promise<LocationSummary[]> {
  const result = await client.request('/api/locations', { schema: listSchema })
  return result.items
}

export function downloadLocations(client: ApiClient = api): Promise<{ blob: Blob; filename: string }> {
  return client.download('/api/locations/export')
}

export function fetchLocation(key: string, client: ApiClient = api): Promise<LocationDossier> {
  return client.request(`/api/locations/${encodeURIComponent(key)}`, { schema: dossierSchema })
}
