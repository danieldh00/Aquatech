// Service worker of the mobile app (Melding: TAK-0036), scope /pwa/. It keeps no data and caches nothing: the app works
// online only (offline is out of scope). It exists so Android offers "Toevoegen aan startscherm", and it shows a short
// Dutch page instead of the browser's error when the phone has no connection while opening the app.

self.addEventListener('install', () => {
  self.skipWaiting()
})

self.addEventListener('activate', (event) => {
  event.waitUntil(self.clients.claim())
})

const OFFLINE_PAGE =
  '<!DOCTYPE html><html lang="nl"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">' +
  '<title>AquaTech</title></head><body style="font-family:sans-serif;padding:24px;color:#172f5e">' +
  '<h1 style="font-size:20px">Geen verbinding</h1><p>De app werkt alleen met internet. Probeer het opnieuw zodra je weer verbinding hebt.</p>' +
  '<p><a href="/pwa/">Opnieuw proberen</a></p></body></html>'

self.addEventListener('fetch', (event) => {
  if (event.request.mode !== 'navigate') return
  event.respondWith(
    fetch(event.request).catch(
      () => new Response(OFFLINE_PAGE, { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } }),
    ),
  )
})
