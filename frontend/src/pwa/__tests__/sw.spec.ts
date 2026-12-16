import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { runInNewContext } from 'node:vm'

import { afterEach, describe, expect, it, vi } from 'vitest'

/**
 * Runs the mobile app's service worker (public/pwa/sw.js) in a sandbox with a fake cache and network, and checks which
 * answer a request gets: the page from the network or the last copy, hashed files from the cache.
 */

const SOURCE = readFileSync(resolve(process.cwd(), 'public/pwa/sw.js'), 'utf8')
const ORIGIN = 'https://app.test'

type FetchHandler = (event: FakeFetchEvent) => void
interface FakeFetchEvent {
  request: { url: string; method: string; mode: string }
  respondWith: (answer: Promise<Response>) => void
  waitUntil: (work: Promise<unknown>) => void
}

/** Loads the worker with the given network and cached entries; returns a function that sends one request. */
function loadWorker(network: (url: string) => Promise<Response>, cached: Record<string, string> = {}) {
  const store = new Map<string, Response>(Object.entries(cached).map(([key, body]) => [key, new Response(body)]))
  const handlers: Record<string, FetchHandler> = {}
  const keyOf = (request: string | { url: string }) => {
    const url = new URL(typeof request === 'string' ? request : request.url, ORIGIN)
    return url.pathname
  }
  const caches = {
    match: (request: string | { url: string }) => Promise.resolve(store.get(keyOf(request))?.clone()),
    open: () => Promise.resolve({
      put: (request: string | { url: string }, response: Response) => {
        store.set(keyOf(request), response)
        return Promise.resolve()
      },
    }),
    keys: () => Promise.resolve([]),
    delete: () => Promise.resolve(true),
  }
  const self = {
    location: { origin: ORIGIN },
    addEventListener: (name: string, handler: FetchHandler) => { handlers[name] = handler },
    skipWaiting: () => undefined,
    clients: { claim: () => Promise.resolve(), matchAll: () => Promise.resolve([]) },
  }
  runInNewContext(SOURCE, {
    self, caches, URL, Response, Promise, setTimeout,
    fetch: (request: { url: string }) => network(request.url),
  })
  return async (path: string, mode = 'navigate') => {
    let answer: Promise<Response> | undefined
    handlers.fetch?.({
      request: { url: ORIGIN + path, method: 'GET', mode },
      respondWith: (value) => { answer = value },
      waitUntil: () => undefined,
    })
    return answer
  }
}

describe('service worker of the mobile app', () => {
  afterEach(() => { vi.useRealTimers() })

  it('serves the app page from the network when it answers in time', async () => {
    const request = loadWorker(() => Promise.resolve(new Response('nieuw', { status: 200 })), { '/pwa/': 'oud' })
    const answer = await request('/pwa/')
    expect(await answer?.text()).toBe('nieuw')
  })

  it('serves the last copy when the server answers fast with an error', async () => {
    const request = loadWorker(() => Promise.resolve(new Response('fout', { status: 502 })), { '/pwa/': 'oud' })
    const answer = await request('/pwa/')
    expect(answer?.status).toBe(200)
    expect(await answer?.text()).toBe('oud')
  })

  it('passes a server error on when there is no copy', async () => {
    const request = loadWorker(() => Promise.resolve(new Response('fout', { status: 503 })))
    const answer = await request('/pwa/')
    expect(answer?.status).toBe(503)
  })

  it('serves the last copy when the network is slow', async () => {
    vi.useFakeTimers()
    const request = loadWorker(() => new Promise<Response>(() => undefined), { '/pwa/': 'oud' })
    const pending = request('/pwa/')
    await vi.advanceTimersByTimeAsync(3000)
    expect(await (await pending)?.text()).toBe('oud')
  })

  it('shows the offline page without network and without copy', async () => {
    const request = loadWorker(() => Promise.reject(new TypeError('offline')))
    const answer = await request('/pwa/')
    expect(answer?.status).toBe(503)
    expect(await answer?.text()).toContain('Geen verbinding')
  })

  it('serves a hashed file from the cache without asking the network', async () => {
    const network = vi.fn(() => Promise.resolve(new Response('net')))
    const request = loadWorker(network, { '/app/spa-assets/main-abc.js': 'cache' })
    const answer = await request('/app/spa-assets/main-abc.js', 'no-cors')
    expect(await answer?.text()).toBe('cache')
    expect(network).not.toHaveBeenCalled()
  })

  it('leaves the API alone', async () => {
    const request = loadWorker(() => Promise.resolve(new Response('api')))
    expect(await request('/api/me', 'cors')).toBeUndefined()
  })
})
