// Service worker of the mobile app (Melding: TAK-0036), scope /pwa/. It keeps no user data and never caches the API
// (except the colour theme). It makes opening the app fast, so the phone does not show a black screen while waiting:
// - the app page (/pwa/…): network first; when the network is slow (over NAVIGATE_TIMEOUT_MS) or gone, the last copy;
// - files with a hash in the name (/app/spa-assets/…) and fonts: from the cache, fetched once;
// - the style sheets and the colour theme: from the cache at once and refreshed in the background for the next start.
// The app checks the release itself (app-update.ts), so a copy that was older reloads to the new release.

const CACHE = 'aquatech-pwa-v2'
const NAVIGATE_TIMEOUT_MS = 2500
const SHELL = '/pwa/'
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

/** The app page: the network, or the last copy when the network is slow or gone. */
async function page(request) {
  const network = fetch(request).then((response) => keep(SHELL, response))
  const timeout = new Promise((resolve) => { setTimeout(resolve, NAVIGATE_TIMEOUT_MS, null) })
  try {
    const first = await Promise.race([network, timeout])
    if (first) return first
  } catch {
    // No network: fall back to the copy below.
  }
  const copy = await caches.match(SHELL)
  if (copy) return copy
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
    event.respondWith(page(request))
  } else if (IMMUTABLE.test(url.pathname)) {
    event.respondWith(immutable(request))
  } else if (REFRESHED.test(url.pathname)) {
    event.respondWith(refreshed(request, event))
  }
})
