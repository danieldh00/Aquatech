import { expect, test, type Page } from '@playwright/test'

/**
 * The retiring service worker (/app/sw.js) replaces the old app's offline worker. It may only clean up when the old
 * offline queue is empty: unsent hours, picks or count entries must never be dropped.
 */
test.skip(({ viewport }) => viewport?.width !== 1440, 'viewport-independent; runs once')

/** Fills the old app's offline queue (IndexedDB 'aquatech-offline', store 'queue') and a page cache. */
async function seedOldApp(page: Page, queued: number): Promise<void> {
  await page.evaluate(async (count) => {
    await caches
      .open('aquatech-hub-shell-oud')
      .then((cache) => cache.put('./oud.html', new Response('oud')))
    await new Promise<void>((resolve, reject) => {
      const request = indexedDB.open('aquatech-offline', 1)
      request.onupgradeneeded = () => {
        request.result.createObjectStore('queue', { keyPath: 'id' })
        request.result.createObjectStore('meta')
      }
      request.onerror = () => {
        reject(new Error('cannot open the offline database'))
      }
      request.onsuccess = () => {
        const database = request.result
        const transaction = database.transaction('queue', 'readwrite')
        for (let i = 0; i < count; i++)
          transaction
            .objectStore('queue')
            .put({ id: `q${String(i)}`, seq: i, url: 'api/x', method: 'POST' })
        transaction.oncomplete = () => {
          database.close()
          resolve()
        }
        transaction.onerror = () => {
          reject(new Error('cannot fill the offline queue'))
        }
      }
    })
  }, queued)
}

/** Registers the retiring worker, waits for it to finish activating and reports what is left (queue null = no database). */
async function runRetire(
  page: Page,
): Promise<{ caches: string[]; registered: boolean; queue: number | null }> {
  return page.evaluate(async () => {
    const registration = await navigator.serviceWorker.register('./sw.js')
    const worker = registration.installing ?? registration.waiting ?? registration.active
    if (worker && worker.state !== 'activated') {
      await new Promise<void>((resolve) => {
        worker.addEventListener('statechange', () => {
          if (worker.state === 'activated' || worker.state === 'redundant') resolve()
        })
      })
    }
    // activate's waitUntil (retire) may still finish unregistering just after the state change.
    await new Promise((resolve) => setTimeout(resolve, 300))
    const registrations = await navigator.serviceWorker.getRegistrations()
    // null = the database does not exist (reading it would create it).
    const exists = (await indexedDB.databases()).some(
      (database) => database.name === 'aquatech-offline',
    )
    const queue = !exists
      ? null
      : await new Promise<number>((resolve) => {
          const request = indexedDB.open('aquatech-offline')
          request.onsuccess = () => {
            const database = request.result
            if (!database.objectStoreNames.contains('queue')) {
              database.close()
              resolve(0)
              return
            }
            const count = database.transaction('queue').objectStore('queue').count()
            count.onsuccess = () => {
              database.close()
              resolve(count.result)
            }
          }
        })
    return { caches: await caches.keys(), registered: registrations.length > 0, queue }
  })
}

test('cleans up caches and unregisters when the old offline queue is empty', async ({ page }) => {
  await page.goto('./icon.svg')
  await seedOldApp(page, 0)
  const result = await runRetire(page)
  expect(result).toEqual({ caches: [], registered: false, queue: 0 })
})

test('keeps the old offline queue, its caches and the worker while unsent writes remain', async ({
  page,
}) => {
  await page.goto('./icon.svg')
  await seedOldApp(page, 2)
  const result = await runRetire(page)
  expect(result).toEqual({ caches: ['aquatech-hub-shell-oud'], registered: true, queue: 2 })
})

test('unregisters in a browser that never had the old offline database, without creating it', async ({
  page,
}) => {
  await page.goto('./icon.svg')
  const result = await runRetire(page)
  expect(result).toEqual({ caches: [], registered: false, queue: null })
})
