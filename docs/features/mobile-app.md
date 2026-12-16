# Mobiele app (PWA)
The backoffice as an installable app on the phone at /pwa: start screen with search and shortcuts, and the ☰ menu equal to the pc menu. Inkooporders (/pwa/inkooporders, right `pwa.inkoop`): status buttons Bevestigd/Gereed/Verzonden (one tap = today), "Nieuwe datum van leverancier" and a logbook that keeps the old date.
Where: frontend/pwa/index.html, frontend/src/pwa/, frontend/public/pwa/, ops/docker/web/nginx.conf, backend/app/Domains/Team/Rights.php (rights `pwa`, `pwa.inkoop`), backend/app/Domains/Settings/ModuleRegistry.php (module `pwa`), backend/app/Domains/Purchasing/PurchaseOrderTimeline.php (dates, milestone, logbook; routes /api/purchasing/orders/{id}/timeline|milestone|dates)
ADR: 0151
