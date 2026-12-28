import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * The public appointment page of a work order (ADR 0081): the customer opens the link from the mail (token in the
 * fragment, `#t=…`) and confirms the moment or asks another one. The token only travels as the header
 * `X-Afspraak-Token`, never in the address.
 */

export const publicAppointmentSchema = z.object({
  number: z.string(),
  status: z.string(),
  title: z.string(),
  customer: z.string(),
  address: z.string(),
  planned_date: z.nullable(z.string()),
  start_time: z.nullable(z.string()),
  end_time: z.nullable(z.string()),
  days: z.int(),
  dates: z.array(z.string()),
  quote_number: z.nullable(z.string()),
  appointment: z.object({
    state: z.string(),
    response: z.nullable(z.object({ answer: z.string(), name: z.string(), at: z.string(), reason: z.string(), current: z.boolean() })),
  }),
  today: z.string(),
})
export type PublicAppointment = z.infer<typeof publicAppointmentSchema>

const profileSchema = z.object({ company_name: z.string(), phone: z.string(), email: z.string(), website: z.string() })
export type CompanyContact = z.infer<typeof profileSchema>

const showSchema = z.object({ appointment: publicAppointmentSchema, profile: profileSchema })
const answerSchema = z.object({ appointment: publicAppointmentSchema })

const PATH = '/api/public/appointment'

/** The token from the fragment of the address (`#t=…`); null when it is missing or does not look like one. */
export function tokenFromHash(hash: string): string | null {
  const token = new URLSearchParams(hash.replace(/^#/, '')).get('t') ?? ''
  return /^[A-Za-z0-9_-]{20,64}$/.test(token) ? token : null
}

export function fetchAppointment(token: string, preview: boolean, client: ApiClient = api): Promise<z.infer<typeof showSchema>> {
  return client.request(preview ? `${PATH}?preview=1` : PATH, { schema: showSchema, headers: { 'X-Afspraak-Token': token } })
}

/** Sends the answer of the customer, for the moment he saw. */
export function answerAppointment(
  token: string,
  /** The appointment as it was on the screen: the server refuses the answer (409 `moment_changed`) when it moved since. */
  shown: Pick<PublicAppointment, 'planned_date' | 'start_time' | 'end_time' | 'days'>,
  input: { answer: 'bevestigd' | 'ander_moment'; name: string; reason: string },
  client: ApiClient = api,
): Promise<PublicAppointment> {
  const moment = { planned_date: shown.planned_date, start_time: shown.start_time, end_time: shown.end_time, days: shown.days }
  return client
    .request(`${PATH}/respond`, { method: 'POST', body: { ...input, moment }, schema: answerSchema, headers: { 'X-Afspraak-Token': token } })
    .then((result) => result.appointment)
}
