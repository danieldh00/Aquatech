import { reactive } from 'vue'
import * as z from 'zod/mini'

import { preloadGeneration } from '@/preload-generation'

import { api, type ApiClient } from './http'

/** Open tasks of the signed-in user (`/api/tasks`): the dashboard block and the bell show the same list. */

const itemSchema = z.object({
  label: z.string(),
  meta: z.string(),
  route: z.string(),
  /** Only on an undelivered mail: what resendMail sends again (`factuur/<id>`). */
  resend: z.optional(z.string()),
  /** The address that mail goes to; empty when the server picks it (the supplier). */
  to: z.optional(z.string()),
})
const taskSchema = z.object({
  key: z.string(),
  title: z.string(),
  count: z.int(),
  /** Screen of the SPA the task links to. */
  route: z.string(),
  items: z.array(itemSchema),
})
export type OpenTask = z.infer<typeof taskSchema>

export async function fetchTasks(client: ApiClient = api): Promise<OpenTask[]> {
  return (await client.request('/api/tasks', { schema: z.object({ tasks: z.array(taskSchema) }) })).tasks
}

/** Sends an undelivered mail again to the same address, with the standard text (Melding: TAK-0540). */
export function resendMail(document: string, client: ApiClient = api): Promise<void> {
  return client.request(`/api/tasks/mail/${document}`, { method: 'POST' })
}

/** Shared state: one request feeds the bell and the block. */
export const openTasks = reactive<{ tasks: OpenTask[]; loaded: boolean }>({ tasks: [], loaded: false })

/** Reloads the tasks; a failure keeps what was shown (the block simply stays as it was). */
export async function refreshTasks(): Promise<void> {
  const asked = preloadGeneration()
  try {
    const tasks = await fetchTasks()
    if (asked !== preloadGeneration()) return // the session ended meanwhile: this is the list of someone else
    openTasks.tasks = tasks
    openTasks.loaded = true
  } catch {
    /* no connection: keep the previous list */
  }
}

/** Empties the list: another user signs in on this device. */
export function clearTasks(): void {
  openTasks.tasks = []
  openTasks.loaded = false
}

/** Total number of open points over all tasks. */
export function taskTotal(tasks: readonly OpenTask[]): number {
  return tasks.reduce((sum, task) => sum + task.count, 0)
}
