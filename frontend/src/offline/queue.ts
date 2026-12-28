import { ApiError } from '@/api/errors'

/**
 * Work done without a connection (ADR 0082, ADR 0142): what the screens keep in the browser's localStorage, and a queue
 * that sends it later, exactly once (Melding: TAK-0542). Everything is per signed-in user.
 *
 * Every piece of work carries its own `clientId`, which the server knows it by: sending it again gives the first one back.
 * A read cache has the prefix `aquatech_offline_` and is wiped on sign-out (session.ts). A queue has the prefix
 * `aquatech_wachtrij_` and stays: it holds work that is not sent yet, and only the same user ever sees or sends it.
 */
export const OFFLINE_PREFIX = 'aquatech_offline_'
export const QUEUE_PREFIX = 'aquatech_wachtrij_'
/** Fired on the window when work joins a queue, so the shell loads the list of what waits. */
export const QUEUE_EVENT = 'aquatech-wachtrij'

export interface Cached<T> {
  at: string
  value: T
}

export interface Queued {
  clientId: string
  queuedAt: string
  /** Why the server refused it; it is not sent again by itself. */
  error?: string
}

function store(): Storage | null {
  try {
    return typeof localStorage === 'undefined' ? null : localStorage
  } catch {
    return null
  }
}

/** The stored value, or the fallback when there is none or it cannot be read. */
export function readStored<T>(key: string, fallback: T): T {
  const raw = store()?.getItem(key)
  if (!raw) return fallback
  try {
    return JSON.parse(raw) as T
  } catch {
    return fallback
  }
}

/** False when the storage is full or blocked: a cache may go without, a queue may not. */
export function writeStored(key: string, value: unknown): boolean {
  const target = store()
  if (target === null) return false
  try {
    target.setItem(key, JSON.stringify(value))
    return true
  } catch {
    return false
  }
}

/** Removes a stored value. */
export function removeStored(key: string): void {
  store()?.removeItem(key)
}

/** Keeps the newest of a cache by key; the oldest drop off after the limit. */
export function newest<T>(cache: Record<string, Cached<T>>, limit: number): Record<string, Cached<T>> {
  return Object.fromEntries(Object.entries(cache).sort(([, left], [, right]) => right.at.localeCompare(left.at)).slice(0, limit))
}

/** True for an error that means "no connection" (no answer at all), as opposed to a refusal by the server. */
export function isOffline(error: unknown): boolean {
  return error instanceof ApiError && error.status === 0
}

/** A server error, an expired session or too many requests at once: not the work's fault, so it is tried again next round. */
function retryLater(error: unknown): boolean {
  return error instanceof ApiError && (error.status >= 500 || error.status === 401 || error.status === 419 || error.status === 429)
}

export interface FlushResult {
  sent: number
  failed: number
  /** Still no connection: the rest stays in the queue for the next attempt. */
  offline: boolean
}

export interface WorkQueue<Work extends Queued> {
  items: (userId: string) => Work[]
  /** False when the device cannot keep it (storage full or blocked): the work is then not done and stays typed. */
  add: (userId: string, work: Work) => boolean
  /** Sent, or thrown away by the user. */
  drop: (userId: string, clientId: string) => void
  flush: (userId: string, send: (work: Work) => Promise<unknown>) => Promise<FlushResult>
}

/** One queue in the storage, named after the part of the app it belongs to. */
export function workQueue<Work extends Queued>(name: string): WorkQueue<Work> {
  const key = (userId: string): string => `${QUEUE_PREFIX}${name}:${userId}`
  const items = (userId: string): Work[] => readStored<Work[]>(key(userId), [])
  const drop = (userId: string, clientId: string): void => { writeStored(key(userId), items(userId).filter((work) => work.clientId !== clientId)) }
  let running: Promise<FlushResult> | null = null

  /** Oldest first. A refusal stays with its reason; no connection, a server error or an expired session stops the round. */
  async function round(userId: string, send: (work: Work) => Promise<unknown>): Promise<FlushResult> {
    const result: FlushResult = { sent: 0, failed: 0, offline: false }
    for (const work of items(userId)) {
      if (work.error !== undefined) continue
      try {
        await send(work)
        drop(userId, work.clientId)
        result.sent += 1
      } catch (error) {
        if (isOffline(error) || retryLater(error)) {
          result.offline = true
          break
        }
        const message = error instanceof ApiError ? error.userMessage : 'Onbekende fout'
        writeStored(key(userId), items(userId).map((queued) => (queued.clientId === work.clientId ? { ...queued, error: message } : queued)))
        result.failed += 1
      }
    }
    return result
  }

  return {
    items,
    add(userId, work) {
      const all = items(userId)
      if (all.some((queued) => queued.clientId === work.clientId)) return true
      if (!writeStored(key(userId), [...all, work])) return false
      window.dispatchEvent(new Event(QUEUE_EVENT))
      return true
    },
    drop,
    // Only one round at a time: two rounds would send the same work twice.
    flush(userId, send) {
      running ??= round(userId, send).finally(() => { running = null })
      return running
    },
  }
}

/** Whether anything waits on this device, without loading the code that sends it. */
export function anythingQueued(): boolean {
  const target = store()
  return target !== null && Object.keys(target).some((key) => key.startsWith(QUEUE_PREFIX) && target.getItem(key) !== '[]')
}
