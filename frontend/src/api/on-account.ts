import * as z from 'zod/mini'

import { api, type ApiClient } from './http'

/**
 * Ordering on account per customer (ADR 0173): `/api/customers/{id}/on-account`, for administrators only. Amounts are
 * cents; what is open and whether an invoice is overdue comes from the API.
 */

const onAccountSchema = z.object({
  allowed: z.boolean(),
  /** The most that may be open, or null without a maximum. */
  limit_cents: z.nullable(z.int()),
  /** Open invoices plus orders on account that are not invoiced yet. */
  open_cents: z.int(),
  overdue: z.boolean(),
})
export type OnAccount = z.infer<typeof onAccountSchema>

const answerSchema = z.object({ on_account: onAccountSchema })
const path = (customerId: string): string => `/api/customers/${encodeURIComponent(customerId)}/on-account`

export async function fetchOnAccount(customerId: string, client: ApiClient = api): Promise<OnAccount> {
  return (await client.request(path(customerId), { schema: answerSchema })).on_account
}

export async function saveOnAccount(customerId: string, input: Pick<OnAccount, 'allowed' | 'limit_cents'>, client: ApiClient = api): Promise<OnAccount> {
  return (await client.request(path(customerId), { method: 'PUT', body: input, schema: answerSchema })).on_account
}
