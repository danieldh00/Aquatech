import * as z from 'zod/mini'

import { api, type ApiClient } from '@/api/http'

/**
 * Push notifications in the mobile app (Melding: TAK-0146): the state (public key of the server, the user's choices,
 * how many phones), registering and forgetting this phone, the choices and a test notification.
 */
const topicSchema = z.object({ key: z.string(), label: z.string(), on: z.boolean(), available: z.boolean() })
export type PushTopicChoice = z.infer<typeof topicSchema>

const stateSchema = z.object({
  on: z.boolean(),
  public_key: z.nullable(z.string()),
  quiet: z.boolean(),
  devices: z.int(),
  topics: z.array(topicSchema),
})
export type PushState = z.infer<typeof stateSchema>

/** To how many phones the test notification went, and in words why it did not reach the others. */
const testSchema = z.object({ phones: z.int(), problems: z.array(z.string()) })
export type TestPush = z.infer<typeof testSchema>

/** What the browser's PushSubscription gives (toJSON). */
export interface PhoneSubscription {
  endpoint: string
  keys: { p256dh: string; auth: string }
}

export function fetchPushState(client: ApiClient = api): Promise<PushState> {
  return client.request('/api/push', { schema: stateSchema })
}

export function registerPhone(phone: PhoneSubscription, label: string, client: ApiClient = api): Promise<{ devices: number }> {
  return client.request('/api/push/subscriptions', { method: 'POST', body: { ...phone, label }, schema: z.object({ devices: z.int() }) })
}

export function forgetPhone(endpoint: string, client: ApiClient = api): Promise<void> {
  return client.request('/api/push/subscriptions', { method: 'DELETE', body: { endpoint } })
}

export function savePushChoices(changes: { topics?: Record<string, boolean>; quiet?: boolean }, client: ApiClient = api): Promise<PushState> {
  return client.request('/api/push/preferences', { method: 'PUT', body: changes, schema: stateSchema })
}

export function sendTestPush(client: ApiClient = api): Promise<TestPush> {
  return client.request('/api/push/test', { method: 'POST', schema: testSchema })
}
