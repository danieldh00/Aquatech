// Retires the old app's service worker. The old app registered /app/sw.js (offline pages and data cache) in every
// browser that used it; browsers re-check that address, find this file and replace the old worker with it.
// This worker deletes the page and data caches and unregisters itself. The new app registers no service worker.
//
// Unsent offline writes of the old app (IndexedDB 'aquatech-offline', store 'queue': hours, picks, count entries)
// are never deleted. While that queue still holds entries the worker stays registered and leaves everything alone,
// so the entries stay recoverable; the cutover runbook requires an empty queue on every device before the switch.
// Open pages are not reloaded, so unsaved input is never lost: they load fresh from the server on the next visit.

self.addEventListener('install', () => {
  self.skipWaiting()
})

self.addEventListener('activate', (event) => {
  event.waitUntil(retire())
})

/**
 * Counts the unsent writes in the old offline queue. A browser without that database counts as empty; an error
 * while reading counts as "unknown" and keeps the queue safe.
 * @returns {Promise<number>} number of queued writes, or -1 when the queue could not be read
 */
function pendingOfflineWrites() {
  return new Promise((resolve) => {
    let request
    try {
      request = indexedDB.open('aquatech-offline')
    } catch {
      resolve(-1)
      return
    }
    request.onupgradeneeded = () => {
      // The database did not exist: abort so no empty database is left behind.
      request.transaction.abort()
      resolve(0)
    }
    request.onerror = () => resolve(request.error && request.error.name === 'AbortError' ? 0 : -1)
    request.onsuccess = () => {
      const database = request.result
      if (!database.objectStoreNames.contains('queue')) {
        database.close()
        resolve(0)
        return
      }
      const count = database.transaction('queue', 'readonly').objectStore('queue').count()
      count.onsuccess = () => {
        database.close()
        resolve(count.result)
      }
      count.onerror = () => {
        database.close()
        resolve(-1)
      }
    }
  })
}

/** Deletes all caches of this origin and unregisters this worker, unless the old offline queue still holds writes. */
async function retire() {
  const pending = await pendingOfflineWrites()
  if (pending !== 0) {
    console.warn(
      `[sw] old offline queue not empty (${pending}); worker stays registered and keeps the queue`,
    )
    return
  }
  const names = await caches.keys()
  await Promise.all(names.map((name) => caches.delete(name)))
  await self.registration.unregister()
}
