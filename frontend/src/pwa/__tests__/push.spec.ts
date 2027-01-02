import { afterEach, describe, expect, it, vi } from 'vitest'

import { deviceLabel, enablePush, keyBytes, pausePush, PUSH_CARD_KEY, pushCardLater, pushSupport, sameKey, showPushCard } from '../push'

/** Push notifications on the phone (Melding: TAK-0146): the helpers around the browser's push API. */

function memoryStorage(): Storage {
  const values = new Map<string, string>()
  return {
    get length() { return values.size },
    clear: () => { values.clear() },
    getItem: (key) => values.get(key) ?? null,
    key: (index) => [...values.keys()][index] ?? null,
    removeItem: (key) => { values.delete(key) },
    setItem: (key, value) => { values.set(key, value) },
  }
}

describe('push helpers', () => {
  it('turns the base64url key of the server into its bytes', () => {
    expect([...keyBytes('AQID_-8')]).toEqual([1, 2, 3, 255, 239])
  })

  it('recognises a subscription made for the same server key', () => {
    // A made-up 65-byte uncompressed point (0x04 then 64 counting bytes), written as base64url.
    const key = Buffer.from([4, ...Array.from({ length: 64 }, (_, index) => index)]).toString('base64url')
    const subscription = (bytes: Uint8Array<ArrayBuffer> | null) => ({ options: { applicationServerKey: bytes?.buffer ?? null } }) as unknown as PushSubscription
    expect(sameKey(subscription(keyBytes(key)), key)).toBe(true)
    expect(sameKey(subscription(keyBytes('AQID')), key)).toBe(false)
    expect(sameKey(subscription(null), key)).toBe(false)
  })

  it('puts the start card away for a week after Later', () => {
    const storage = memoryStorage()
    const now = Date.UTC(2026, 11, 17, 8)
    expect(showPushCard(storage, now)).toBe(true)
    pushCardLater(storage, now)
    expect(storage.getItem(PUSH_CARD_KEY)).toBe(String(now))
    expect(showPushCard(storage, now + 6 * 24 * 3600 * 1000)).toBe(false)
    expect(showPushCard(storage, now + 8 * 24 * 3600 * 1000)).toBe(true)
  })

  it('names the device', () => {
    expect(deviceLabel('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X)')).toBe('iPhone')
    expect(deviceLabel('Mozilla/5.0 (Linux; Android 15; Pixel 9)')).toBe('Android')
    expect(deviceLabel('Mozilla/5.0 (Windows NT 10.0)')).toBe('Browser')
  })

  it('an iPhone needs the app on the home screen first', () => {
    const iphone = {
      navigator: { userAgent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X)', maxTouchPoints: 5, standalone: false },
      matchMedia: () => ({ matches: false }),
    } as unknown as Window
    expect(pushSupport(iphone)).toBe('needs-home-screen')
    const oldBrowser = { navigator: { userAgent: 'Mozilla/5.0 (Linux; Android 15)', maxTouchPoints: 5 }, matchMedia: () => ({ matches: false }) } as unknown as Window
    expect(pushSupport(oldBrowser)).toBe('unsupported')
    const android = {
      navigator: { userAgent: 'Mozilla/5.0 (Linux; Android 15)', maxTouchPoints: 5, serviceWorker: {} },
      PushManager: Object, Notification: Object,
      matchMedia: () => ({ matches: true }),
    } as unknown as Window
    expect(pushSupport(android)).toBe('ok')
  })
})

describe('turning notifications on', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    Reflect.deleteProperty(navigator, 'serviceWorker')
    localStorage.clear()
  })

  it('forgets that they had to come back after the last sign-in', async () => {
    const subscription = { options: { applicationServerKey: keyBytes('AQID').buffer }, toJSON: () => ({ endpoint: 'https://push.example/1', keys: { p256dh: 'p', auth: 'a' } }) }
    Object.defineProperty(navigator, 'serviceWorker', { configurable: true, value: { ready: Promise.resolve({ pushManager: { getSubscription: () => Promise.resolve(subscription) } }) } })
    vi.stubGlobal('PushManager', Object)
    vi.stubGlobal('Notification', { permission: 'granted' })
    vi.stubGlobal('fetch', () => Promise.resolve(new Response(JSON.stringify({ devices: 1 }), { status: 201, headers: { 'Content-Type': 'application/json' } })))
    document.cookie = 'XSRF-TOKEN=test'
    localStorage.setItem('aquatech_pwa_push_resume', 'user-1')

    expect(await enablePush('AQID')).toBe(true)
    expect(localStorage.getItem('aquatech_pwa_push_resume')).toBeNull()
  })

  it('does not stay on in a browser the server refuses, but does after a lost connection', async () => {
    const unsubscribe = vi.fn(() => Promise.resolve(true))
    const subscription = { unsubscribe, options: { applicationServerKey: keyBytes('AQID').buffer }, toJSON: () => ({ endpoint: 'https://push.example/1', keys: { p256dh: 'p', auth: 'a' } }) }
    Object.defineProperty(navigator, 'serviceWorker', { configurable: true, value: { ready: Promise.resolve({ pushManager: { getSubscription: () => Promise.resolve(subscription) } }) } })
    vi.stubGlobal('PushManager', Object)
    vi.stubGlobal('Notification', { permission: 'granted' })
    document.cookie = 'XSRF-TOKEN=test'
    vi.stubGlobal('fetch', () => Promise.reject(new TypeError('offline')))
    await expect(enablePush('AQID')).rejects.toThrow()
    expect(unsubscribe).not.toHaveBeenCalled()

    vi.stubGlobal('fetch', () => Promise.resolve(new Response(JSON.stringify({ message: 'x', errors: { endpoint: ['Niet in Edge.'] } }), { status: 422, headers: { 'Content-Type': 'application/json' } })))
    await expect(enablePush('AQID')).rejects.toThrow()
    expect(unsubscribe).toHaveBeenCalledOnce()
  })

  it('stops them at sign-out in the menu of /app/, where the worker of /pwa/ is never "ready"', async () => {
    const unsubscribe = vi.fn(() => Promise.resolve(true))
    const getRegistration = vi.fn(() => Promise.resolve({ pushManager: { getSubscription: () => Promise.resolve({ endpoint: 'https://push.example/1', unsubscribe }) } }))
    Object.defineProperty(navigator, 'serviceWorker', { configurable: true, value: { ready: new Promise(() => undefined), getRegistration } })
    vi.stubGlobal('PushManager', Object)
    vi.stubGlobal('Notification', { permission: 'granted' })
    vi.stubGlobal('fetch', () => Promise.resolve(new Response(null, { status: 204 })))
    document.cookie = 'XSRF-TOKEN=test'

    await pausePush('user-1')
    expect(getRegistration).toHaveBeenCalledWith('/pwa/')
    expect(unsubscribe).toHaveBeenCalledOnce()
    expect(localStorage.getItem('aquatech_pwa_push_resume')).toBe('user-1')
  })
})
