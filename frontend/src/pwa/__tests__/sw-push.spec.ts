import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { runInNewContext } from 'node:vm'

import { describe, expect, it, vi } from 'vitest'

/**
 * Push notifications in the mobile app's service worker (Melding: TAK-0146): a message becomes a notification, and a
 * tap opens its screen inside /pwa/, never another address.
 */
const SOURCE = readFileSync(resolve(process.cwd(), 'public/pwa/sw.js'), 'utf8')
const ORIGIN = 'https://app.test'

type Handler = (event: Record<string, unknown>) => void

function loadWorker(windows: { url: string; focus: () => Promise<void>; navigate: (url: string) => Promise<unknown> }[] = []) {
  const handlers: Record<string, Handler> = {}
  const showNotification = vi.fn(() => Promise.resolve())
  const openWindow = vi.fn(() => Promise.resolve(null))
  const self = {
    location: { origin: ORIGIN },
    addEventListener: (name: string, handler: Handler) => { handlers[name] = handler },
    skipWaiting: () => undefined,
    registration: { showNotification },
    clients: { claim: () => Promise.resolve(), matchAll: () => Promise.resolve(windows), openWindow },
  }
  runInNewContext(SOURCE, { self, caches: {}, URL, Response, Promise, setTimeout, fetch: () => Promise.reject(new Error('offline')) })

  /** Fires an event and waits for the work it hands to waitUntil. */
  async function fire(name: string, event: Record<string, unknown>): Promise<void> {
    let work: Promise<unknown> = Promise.resolve()
    handlers[name]?.({ ...event, waitUntil: (promise: Promise<unknown>) => { work = promise } })
    await work
  }
  return { fire, showNotification, openWindow }
}

describe('push notifications in the service worker', () => {
  it('shows the message with its text and keeps only a path inside the app', async () => {
    const worker = loadWorker()
    await worker.fire('push', { data: { json: () => ({ title: 'Werkorder voor jou ingepland', body: 'WO-2026-0012', url: '/werkbonnen/abc', tag: 'werkorder-abc' }) } })
    expect(worker.showNotification).toHaveBeenCalledWith('Werkorder voor jou ingepland', expect.objectContaining({ body: 'WO-2026-0012', tag: 'werkorder-abc', data: { url: 'werkbonnen/abc' } }))

    await worker.fire('push', { data: { json: () => ({ title: 'Kwaad', url: 'https://evil.example/x' }) } })
    expect(worker.showNotification).toHaveBeenLastCalledWith('Kwaad', expect.objectContaining({ data: { url: '' } }))
  })

  it('shows a plain notification when the message cannot be read', async () => {
    const worker = loadWorker()
    await worker.fire('push', { data: { json: () => { throw new Error('geen json') } } })
    expect(worker.showNotification).toHaveBeenCalledWith('AquaTech', expect.objectContaining({ body: '' }))
  })

  it('a tap opens the screen in the open app window, or a new window', async () => {
    const focus = vi.fn(() => Promise.resolve())
    const navigate = vi.fn(() => Promise.resolve({}))
    const withWindow = loadWorker([{ url: `${ORIGIN}/pwa/planning`, focus, navigate }])
    const close = vi.fn()
    await withWindow.fire('notificationclick', { notification: { close, data: { url: 'werkbonnen/abc' } } })
    expect(close).toHaveBeenCalled()
    expect(focus).toHaveBeenCalled()
    expect(navigate).toHaveBeenCalledWith(`${ORIGIN}/pwa/werkbonnen/abc`)

    const without = loadWorker()
    await without.fire('notificationclick', { notification: { close, data: { url: '//evil.example' } } })
    expect(without.openWindow).toHaveBeenCalledWith(`${ORIGIN}/pwa/`)
  })
})
