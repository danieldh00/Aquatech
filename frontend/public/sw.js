// Retires the old app's service worker. The old app registered /app/sw.js (offline pages and data cache) in every
// browser that used it; browsers re-check that address, find this file and replace the old worker with it. This
// worker deletes every cache, unregisters itself and reloads the open pages, so they come from the server again.
// The new app registers no service worker.

self.addEventListener('install', () => {
  self.skipWaiting()
})

self.addEventListener('activate', (event) => {
  event.waitUntil(retire())
})

/** Deletes all caches of this origin, unregisters this worker and reloads the pages it controlled. */
async function retire() {
  const names = await caches.keys()
  await Promise.all(names.map((name) => caches.delete(name)))
  await self.registration.unregister()
  const windows = await self.clients.matchAll({ type: 'window' })
  await Promise.all(windows.map((client) => client.navigate(client.url).catch(() => undefined)))
}
