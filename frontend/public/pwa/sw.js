// Service worker of the mobile app (Melding: TAK-0036), scope /pwa/. It keeps no user data and never caches the API
// (except the colour theme). It makes opening the app fast, so the phone does not show a black screen while waiting:
// - the app page (/pwa/…): network first; when the network is slow (over NAVIGATE_TIMEOUT_MS) or gone, the last copy;
// - files with a hash in the name (/app/spa-assets/…) and fonts: from the cache, fetched once;
// - the style sheets and the colour theme: from the cache at once and refreshed in the background for the next start.
// The cache has a version in its name (CACHE); a new name removes the old cache. When the app opened from the copy and
// the network then brings another page (a new release), the app is told at once and loads it (app-update.ts).
// Push notifications (Melding: TAK-0146): a message from the server (encrypted by the push service, decrypted by the
// browser) becomes a notification; a tap opens its screen in the app, in the open window when there is one.

const CACHE = 'aquatech-pwa-v2'
const NAVIGATE_TIMEOUT_MS = 2500
const SHELL = '/pwa/'
/** Message to the app: a newer release than the copy it opened with is live (app-update.ts reloads). */
const NEW_BUILD = 'aquatech-pwa-new-build'
const IMMUTABLE = /^\/app\/(spa-assets|fonts)\//
const REFRESHED = /^\/(app\/(huisstijl|app-shell)\.css|api\/theme\.css|app\/logo-white\.png)$/

const OFFLINE_PAGE =
  '<!DOCTYPE html><html lang="nl"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">' +
  '<title>AquaTech</title></head><body style="font-family:sans-serif;padding:24px;color:#172f5e">' +
  '<h1 style="font-size:20px">Geen verbinding</h1><p>De app werkt alleen met internet. Probeer het opnieuw zodra je weer verbinding hebt.</p>' +
  '<p><a href="/pwa/">Opnieuw proberen</a></p></body></html>'

self.addEventListener('install', () => {
  self.skipWaiting()
})

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((key) => key.startsWith('aquatech-pwa-') && key !== CACHE).map((key) => caches.delete(key))))
      .then(() => self.clients.claim()),
  )
})

/** Keeps a good, same-origin answer in the cache under the given key. */
async function keep(key, response) {
  if (response.ok && response.type === 'basic') {
    const cache = await caches.open(CACHE)
    await cache.put(key, response.clone())
  }
  return response
}

/**
 * When the app opened from the last copy, checks the page the network brings later: another page means another
 * release (the page names its build files, which change with every release), so the app is told to load it.
 */
async function announceNewBuild(copy, network) {
  const fresh = await network
  if (!fresh.ok) return
  const [oldPage, newPage] = await Promise.all([copy.text(), fresh.clone().text()])
  if (oldPage === newPage) return
  const clients = await self.clients.matchAll({ type: 'window' })
  for (const client of clients) client.postMessage({ type: NEW_BUILD })
}

/** The app page: the network, or the last copy when the network is slow or gone. */
async function page(request, event) {
  const network = fetch(request).then((response) => keep(SHELL, response))
  const timeout = new Promise((resolve) => { setTimeout(resolve, NAVIGATE_TIMEOUT_MS, null) })
  try {
    const first = await Promise.race([network, timeout])
    if (first?.ok) return first
  } catch {
    // No network: fall back to the copy below.
  }
  const copy = await caches.match(SHELL)
  if (copy) {
    event.waitUntil(announceNewBuild(copy.clone(), network).catch(() => undefined))
    return copy
  }
  try {
    return await network
  } catch {
    return new Response(OFFLINE_PAGE, { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } })
  }
}

/** A file with a hash in its name never changes: the cache, else the network once. */
async function immutable(request) {
  const copy = await caches.match(request)
  return copy ?? keep(request, await fetch(request))
}

/** A file that may change per release: the copy at once, refreshed in the background. */
async function refreshed(request, event) {
  const copy = await caches.match(request)
  const network = fetch(request).then((response) => keep(request, response))
  if (copy) {
    event.waitUntil(network.catch(() => undefined))
    return copy
  }
  return network
}

self.addEventListener('fetch', (event) => {
  const request = event.request
  if (request.method !== 'GET') return
  const url = new URL(request.url)
  if (url.origin !== self.location.origin) return
  if (request.mode === 'navigate' && url.pathname.startsWith('/pwa/')) {
    event.respondWith(page(request, event))
  } else if (IMMUTABLE.test(url.pathname)) {
    event.respondWith(immutable(request))
  } else if (REFRESHED.test(url.pathname)) {
    event.respondWith(refreshed(request, event))
  }
})

/** The screen of a notification as a path below /pwa/ without its leading slash: only a path, never another address. */
function appPath(url) {
  return typeof url === 'string' && url.startsWith('/') && !url.startsWith('//') ? url.replace(/^\/+/, '') : ''
}

self.addEventListener('push', (event) => {
  let message = {}
  try {
    message = event.data ? event.data.json() : {}
  } catch {
    message = {}
  }
  const title = typeof message.title === 'string' && message.title !== '' ? message.title : 'AquaTech'
  event.waitUntil(self.registration.showNotification(title, {
    body: typeof message.body === 'string' ? message.body : '',
    icon: '/pwa/icon-192.png',
    badge: '/pwa/icon-192.png',
    tag: typeof message.tag === 'string' && message.tag !== '' ? message.tag : undefined,
    data: { url: appPath(message.url) },
  }))
})

self.addEventListener('notificationclick', (event) => {
  event.notification.close()
  const kept = event.notification.data && typeof event.notification.data.url === 'string' ? event.notification.data.url : ''
  const target = new URL(SHELL + appPath('/' + kept), self.location.origin).href
  event.waitUntil((async () => {
    const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true })
    const open = windows.find((client) => new URL(client.url).pathname.startsWith(SHELL))
    if (open) {
      await open.focus()
      return open.navigate(target).catch(() => self.clients.openWindow(target))
    }
    return self.clients.openWindow(target)
  })())
})
