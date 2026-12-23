import { describe, expect, expectTypeOf, it } from 'vitest'
import * as z from 'zod/mini'

import { ApiContractError, ApiError, ApiValidationError } from '../errors'
import { createApiClient, LazySchema, readCookie } from '../http'

/** True while the update banner is in the page. */
const noticeShown = (): boolean => document.body.classList.contains('updating')
/** Removes the banner between tests. */
const markRecovered = (): void => {
  document.body.classList.remove('updating')
}

interface Call {
  url: string
  init: RequestInit | undefined
}

/** Fake backend: answers each call with the next queued response and records the requests. */
function fakeBackend(responses: Response[], initialCookies = '') {
  const calls: Call[] = []
  let cookies = initialCookies
  const fetcher: typeof fetch = (input, init) => {
    const url = typeof input === 'string' ? input : input instanceof URL ? input.href : input.url
    calls.push({ url, init })
    if (url === '/sanctum/csrf-cookie') {
      // The cookie appears only once the response arrives, like in a browser.
      return Promise.resolve().then(() => {
        cookies = 'XSRF-TOKEN=fresh%3Dtoken'
        return new Response(null, { status: 204 })
      })
    }
    const next = responses.shift()
    if (next === undefined) {
      throw new Error(`Unexpected request to ${url}`)
    }
    return Promise.resolve(next)
  }
  const client = createApiClient({ fetcher, readCookies: () => cookies })
  return { client, calls }
}

function json(status: number, body: unknown): Response {
  return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } })
}

function headersOf(call: Call | undefined): Record<string, string> {
  return (call?.init?.headers ?? {}) as Record<string, string>
}

const itemSchema = z.object({ id: z.uuid(), name: z.string() })
const item = { id: '0193a1c2-7d4e-7f00-8a00-000000000001', name: 'Test' }

describe('readCookie', () => {
  it('finds and decodes a cookie among others', () => {
    expect(readCookie('a=1; XSRF-TOKEN=abc%3D%3D; b=2', 'XSRF-TOKEN')).toBe('abc==')
  })

  it('returns null for a malformed percent-encoding', () => {
    expect(readCookie('XSRF-TOKEN=bad%', 'XSRF-TOKEN')).toBeNull()
  })

  it('returns null when the cookie is absent', () => {
    expect(readCookie('a=1', 'XSRF-TOKEN')).toBeNull()
  })
})

describe('api client', () => {
  it('validates a GET response and sends no CSRF header', async () => {
    const { client, calls } = fakeBackend([json(200, item)])
    await expect(client.request('/api/items/1', { schema: itemSchema })).resolves.toEqual(item)
    expect(calls).toHaveLength(1)
    expect(headersOf(calls[0])['X-XSRF-TOKEN']).toBeUndefined()
    expect(calls[0]?.init?.credentials).toBe('same-origin')
  })

  it('throws ApiContractError when the response does not match the schema', async () => {
    const { client } = fakeBackend([json(200, { id: 'not-a-uuid', name: 'Test' })])
    const error: unknown = await client.request('/api/items/1', { schema: itemSchema }).catch((e: unknown) => e)
    expect(error).toBeInstanceOf(ApiContractError)
    expect((error as ApiContractError).status).toBe(200)
  })

  it('fetches the CSRF cookie before the first mutating request', async () => {
    const { client, calls } = fakeBackend([json(201, item)])
    await client.request('/api/items', { method: 'POST', body: { name: 'Test' }, schema: itemSchema })
    expect(calls.map((c) => c.url)).toEqual(['/sanctum/csrf-cookie', '/api/items'])
    expect(headersOf(calls[1])['X-XSRF-TOKEN']).toBe('fresh=token')
    expect(headersOf(calls[1])['Content-Type']).toBe('application/json')
    expect(calls[1]?.init?.body).toBe(JSON.stringify({ name: 'Test' }))
  })

  it('fetches the CSRF cookie once for concurrent mutating requests', async () => {
    const { client, calls } = fakeBackend([new Response(null, { status: 204 }), new Response(null, { status: 204 })])
    await Promise.all([
      client.request('/api/items/1', { method: 'DELETE' }),
      client.request('/api/items/2', { method: 'DELETE' }),
    ])
    expect(calls.filter((c) => c.url === '/sanctum/csrf-cookie')).toHaveLength(1)
  })

  it('reuses an existing CSRF cookie', async () => {
    const { client, calls } = fakeBackend([new Response(null, { status: 204 })], 'XSRF-TOKEN=existing')
    await client.request('/api/items/1', { method: 'DELETE' })
    expect(calls.map((c) => c.url)).toEqual(['/api/items/1'])
    expect(headersOf(calls[0])['X-XSRF-TOKEN']).toBe('existing')
  })

  it('refreshes the CSRF cookie once and retries on HTTP 419', async () => {
    const { client, calls } = fakeBackend([json(419, { message: 'CSRF token mismatch.' }), json(200, item)], 'XSRF-TOKEN=stale')
    await expect(client.request('/api/items/1', { method: 'PATCH', body: {}, schema: itemSchema })).resolves.toEqual(item)
    expect(calls.map((c) => c.url)).toEqual(['/api/items/1', '/sanctum/csrf-cookie', '/api/items/1'])
    expect(headersOf(calls[2])['X-XSRF-TOKEN']).toBe('fresh=token')
  })

  it('maps HTTP 422 to ApiValidationError with field errors', async () => {
    const body = { message: 'De naam is verplicht.', errors: { name: ['De naam is verplicht.'] } }
    const { client } = fakeBackend([json(422, body)], 'XSRF-TOKEN=t')
    const error: unknown = await client.request('/api/items', { method: 'POST', body: {} }).catch((e: unknown) => e)
    expect(error).toBeInstanceOf(ApiValidationError)
    expect((error as ApiValidationError).fieldErrors).toEqual({ name: ['De naam is verplicht.'] })
    expect((error as ApiValidationError).userMessage).toBe('Controleer de invoer.')
  })

  it('maps a malformed HTTP 422 body to a plain ApiError', async () => {
    const { client } = fakeBackend([json(422, { message: 'x', errors: { name: [1] } })], 'XSRF-TOKEN=t')
    const error: unknown = await client.request('/api/items', { method: 'POST', body: {} }).catch((e: unknown) => e)
    expect(error).toBeInstanceOf(ApiError)
    expect(error).not.toBeInstanceOf(ApiValidationError)
  })

  it('maps an HTTP 422 refusal with a code to its Dutch message', async () => {
    const { client } = fakeBackend([json(422, { message: 'Geef een toelichting.', code: 'note_required' })], 'XSRF-TOKEN=t')
    const error: unknown = await client.request('/api/items', { method: 'POST', body: {} }).catch((e: unknown) => e)
    expect(error).toBeInstanceOf(ApiError)
    expect((error as ApiError).userMessage).toBe('Geef een toelichting.')
    expect((error as ApiError).code).toBe('note_required')
  })

  it('validates with a lazy schema that loads together with the request', async () => {
    let loads = 0
    const lazy = new LazySchema(() => {
      loads += 1
      return Promise.resolve(itemSchema)
    })
    const { client } = fakeBackend([json(200, item), json(200, { id: 'not-a-uuid', name: 'Test' })])
    await expect(client.request('/api/items/1', { schema: lazy })).resolves.toEqual(item)
    await expect(client.request('/api/items/1', { schema: lazy })).rejects.toBeInstanceOf(ApiContractError)
    expect(loads).toBe(1)
  })

  it('tries a lazy schema again after a failed load', async () => {
    let loads = 0
    const lazy = new LazySchema(() => {
      loads += 1
      return loads === 1 ? Promise.reject(new Error('chunk offline')) : Promise.resolve(itemSchema)
    })
    const { client } = fakeBackend([json(200, item), json(200, item)])
    await expect(client.request('/api/items/1', { schema: lazy })).rejects.toThrow('chunk offline')
    await expect(client.request('/api/items/1', { schema: lazy })).resolves.toEqual(item)
    expect(loads).toBe(2)
  })

  it.each([
    [401, 'Je bent niet (meer) ingelogd.'],
    [403, 'Je hebt geen toegang tot deze actie.'],
    [404, 'Niet gevonden.'],
  ])('maps HTTP %i to an ApiError with a Dutch message', async (status, message) => {
    const { client } = fakeBackend([json(status, { message: 'x' })])
    const error: unknown = await client.request('/api/items/1').catch((e: unknown) => e)
    expect(error).toBeInstanceOf(ApiError)
    expect((error as ApiError).status).toBe(status)
    expect((error as ApiError).userMessage).toBe(message)
  })

  it('adds the debug-mode details of the server to the message', async () => {
    const body = { message: 'Server Error', debug: { cause: 'RuntimeException: kapot', place: 'app/X.php:12' } }
    const { client } = fakeBackend([json(500, body)])
    const error: unknown = await client.request('/api/items/1').catch((e: unknown) => e)
    expect((error as ApiError).userMessage).toBe(
      'Er ging iets mis. Probeer het later opnieuw. Details: RuntimeException: kapot (app/X.php:12)',
    )
  })

  it('throws when no CSRF cookie can be obtained', async () => {
    const fetcher: typeof fetch = () => Promise.resolve(new Response(null, { status: 500 }))
    const client = createApiClient({ fetcher, readCookies: () => '' })
    await expect(client.request('/api/items', { method: 'POST' })).rejects.toThrow('CSRF token')
  })

  it('turns a network failure into an ApiError with a Dutch message', async () => {
    const fetcher: typeof fetch = () => Promise.reject(new TypeError('Failed to fetch'))
    const client = createApiClient({ fetcher, readCookies: () => '' })
    const error: unknown = await client.request('/api/status').catch((e: unknown) => e)
    expect(error).toBeInstanceOf(ApiError)
    expect((error as ApiError).status).toBe(0)
    expect((error as ApiError).userMessage).toBe('De server is niet bereikbaar.')
  })

  it('turns a network failure while fetching the CSRF cookie into an ApiError', async () => {
    const fetcher: typeof fetch = () => Promise.reject(new TypeError('Failed to fetch'))
    const client = createApiClient({ fetcher, readCookies: () => '' })
    await expect(client.request('/api/items', { method: 'POST' })).rejects.toBeInstanceOf(ApiError)
  })

  it.each(['https://evil.example/api', '//evil.example/api', '/\\evil.example/api', 'api/items'])('refuses the non same-origin path %s', async (path) => {
    const { client, calls } = fakeBackend([])
    await expect(client.request(path, { method: 'POST' })).rejects.toThrow('same-origin')
    expect(calls).toHaveLength(0)
  })

  it('lets an abort with a custom reason through unchanged', async () => {
    const controller = new AbortController()
    controller.abort('route change')
    const fetcher: typeof fetch = (_input, init) => Promise.reject(init?.signal?.reason as Error)
    const client = createApiClient({ fetcher, readCookies: () => '' })
    await expect(client.request('/api/status', { signal: controller.signal })).rejects.toBe('route change')
  })

  it('lets an abort through unchanged', async () => {
    const abort = new DOMException('Aborted', 'AbortError')
    const fetcher: typeof fetch = () => Promise.reject(abort)
    const client = createApiClient({ fetcher, readCookies: () => '' })
    await expect(client.request('/api/status')).rejects.toBe(abort)
  })
})

describe('api client types', () => {
  // Compile-time checks: vue-tsc fails the build if these types drift. The calls are never executed.
  it('only yields typed data when a schema is given', () => {
    const client = createApiClient({ readCookies: () => '' })
    const deleteItem = () => client.request('/api/items/1', { method: 'DELETE' })
    const getItem = () => client.request('/api/items/1', { schema: itemSchema })
    // @ts-expect-error a type argument without a schema would be unvalidated data
    const unvalidated = () => client.request<{ id: string }>('/api/items/1')

    expectTypeOf(deleteItem).returns.toEqualTypeOf<Promise<void>>()
    expectTypeOf(getItem).returns.toEqualTypeOf<Promise<{ id: string; name: string }>>()
    expect(typeof unvalidated).toBe('function')
  })
})

describe('prefetch', () => {
  it('lets the first GET for the same path take the early answer, once', async () => {
    let calls = 0
    const fetcher: typeof fetch = () => {
      calls++
      return Promise.resolve(Response.json({ count: calls }))
    }
    const client = createApiClient({ fetcher, readCookies: () => '' })
    const schema = z.object({ count: z.number() })

    client.prefetch('/api/news')
    client.prefetch('/api/news')
    expect(calls).toBe(1)
    await expect(client.request('/api/news', { schema })).resolves.toEqual({ count: 1 })
    await expect(client.request('/api/news', { schema })).resolves.toEqual({ count: 2 })
  })

  it('never hands an early GET answer to a request with another method', async () => {
    const methods: string[] = []
    const fetcher: typeof fetch = (_input, init) => {
      methods.push(init?.method ?? 'GET')
      return Promise.resolve(new Response(null, { status: 204 }))
    }
    const client = createApiClient({ fetcher, readCookies: () => 'XSRF-TOKEN=t' })

    client.prefetch('/api/news/seen')
    await client.request('/api/news/seen', { method: 'POST' })
    expect(methods).toEqual(['GET', 'POST'])
  })
})

describe('update window', () => {
  const html = (status: number): Response => new Response('<html>bad gateway</html>', { status, headers: { 'Content-Type': 'text/html' } })

  it('retries a GET after a 502 and recovers without an error', async () => {
    let waited = 0
    const responses = [html(502), html(502), json(200, item)]
    const calls: string[] = []
    const fetcher: typeof fetch = (input) => {
      calls.push(typeof input === 'string' ? input : 'x')
      return Promise.resolve(responses.shift() as Response)
    }
    const client = createApiClient({ fetcher, readCookies: () => '', sleep: () => { waited += 1; return Promise.resolve() } })
    await expect(client.request('/api/items/1', { schema: itemSchema })).resolves.toEqual(item)
    expect(calls).toHaveLength(3)
    expect(waited).toBe(2)
    expect(noticeShown()).toBe(false)
  })

  it('treats an HTML page with status 200 as the update gap, not as a contract error', async () => {
    const responses = [html(200), json(200, item)]
    const fetcher: typeof fetch = () => Promise.resolve(responses.shift() as Response)
    const client = createApiClient({ fetcher, readCookies: () => '', sleep: () => Promise.resolve() })
    await expect(client.request('/api/items/1', { schema: itemSchema })).resolves.toEqual(item)
  })

  it('passes a JSON 503 of the API through as a normal error, without retry', async () => {
    const { client, calls } = fakeBackend([json(503, { message: 'Mollie unavailable' })])
    const error: unknown = await client.request('/api/items/1', { schema: itemSchema }).catch((e: unknown) => e)
    expect((error as ApiError).status).toBe(503)
    expect(calls).toHaveLength(1)
    expect(noticeShown()).toBe(false)
  })

  it('never repeats a write: shows the notice and fails with the update message', async () => {
    const fetcher: typeof fetch = (input) => (input === '/sanctum/csrf-cookie' ? Promise.resolve(new Response(null, { status: 204 })) : Promise.resolve(html(503)))
    const client = createApiClient({ fetcher, readCookies: () => 'XSRF-TOKEN=t', sleep: () => Promise.resolve() })
    const error: unknown = await client.request('/api/items', { method: 'POST', body: {}, schema: itemSchema }).catch((e: unknown) => e)
    expect(error).toBeInstanceOf(ApiError)
    expect((error as ApiError).userMessage).toContain('Update')
    expect(noticeShown()).toBe(true)
    markRecovered()
  })

  it('reads an HTML refusal (413) as a file that is too large, not as an update', async () => {
    const fetcher: typeof fetch = (input) => (input === '/sanctum/csrf-cookie' ? Promise.resolve(new Response(null, { status: 204 })) : Promise.resolve(html(413)))
    const client = createApiClient({ fetcher, readCookies: () => 'XSRF-TOKEN=t', sleep: () => Promise.resolve() })
    const error: unknown = await client.request('/api/items', { method: 'POST', body: {}, schema: itemSchema }).catch((e: unknown) => e)
    expect((error as ApiError).status).toBe(413)
    expect((error as ApiError).userMessage).toContain('te groot')
    expect(noticeShown()).toBe(false)
  })

  it('does not send more than the server takes (12 MB): a form with a file or a photo in JSON', async () => {
    let sent = 0
    const fetcher: typeof fetch = () => {
      sent++
      return Promise.resolve(json(200, { id: 1, name: 'x' }))
    }
    const client = createApiClient({ fetcher, readCookies: () => 'XSRF-TOKEN=t' })
    const form = (bytes: number) => {
      const data = new FormData()
      data.append('file', new File([new Uint8Array(bytes)], 'groot.pdf'))
      return data
    }
    for (const body of [form(13 * 1024 * 1024), form(12 * 1024 * 1024 - 100), { photo: 'x'.repeat(13 * 1024 * 1024) }, { note: '€'.repeat(5 * 1024 * 1024) }]) {
      const error: unknown = await client.request('/api/items', { method: 'POST', body }).catch((e: unknown) => e)
      expect((error as ApiError).status).toBe(413)
      expect((error as ApiError).userMessage).toContain('te groot')
    }
    expect(sent).toBe(0)
    await client.request('/api/items', { method: 'POST', body: form(10 * 1024 * 1024) })
    expect(sent).toBe(1)
  })

  it('gives up after the retries with the update message', async () => {
    const fetcher: typeof fetch = () => Promise.resolve(html(502))
    const client = createApiClient({ fetcher, readCookies: () => '', sleep: () => Promise.resolve() })
    const error: unknown = await client.request('/api/items/1', { schema: itemSchema }).catch((e: unknown) => e)
    expect((error as ApiError).userMessage).toContain('Update')
    markRecovered()
  })
})
