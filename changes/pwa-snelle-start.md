---
titel: Mobiele app start zonder zwart scherm
---

## Nieuws
- [voorraad, orderpick] De mobiele app opent sneller en toont op de iPhone bij het starten het logo op wit in plaats van een zwart scherm. Zet de app één keer opnieuw op het beginscherm om het startbeeld te krijgen.

## Changelog
- PWA (Melding: TAK-0036): `apple-touch-startup-image` per iPhone-maat (`frontend/public/pwa/icon-splash-*.png`) en `apple-mobile-web-app-capable`.
- Service worker `/pwa/sw.js` (cache `aquatech-pwa-v2`): app-pagina network-first met terugval na 2,5 s op de laatste kopie, `/app/spa-assets/` en fonts uit de cache, `huisstijl.css`/`app-shell.css`/`/api/theme.css`/logo stale-while-revalidate. Geen andere API-antwoorden in de cache. Opent de app uit de kopie terwijl er een nieuwe release live is, dan meldt de service worker dat (`aquatech-pwa-new-build`) en laadt de app direct de nieuwe versie (`watchServiceWorker` in app-update.ts). De cache heeft een versie in de naam; een nieuwe naam ruimt de oude op.
