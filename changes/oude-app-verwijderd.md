---
titel: Oude app verwijderd
---

## Nieuws
- [beheer] De oude app is weg: de app en de webshop draaien volledig op de nieuwe techniek. Een oude bladwijzer onder /app/ opent de startpagina. De schakelaars onder Instellingen > Webshop: nieuwe techniek en de bewakingscontrole op verkeer naar de oude winkel zijn vervallen.

## Changelog
Melding: TAK-0201. Removed `hub/` (old Node app and storefront) from the repository.
- nginx: every `/app/` path goes to the SPA (`/app/api/` 404), every shop address to Laravel; `@old_shop`, the `:8082` view-model server, `/__old_shop_seen`, `spa-routes.conf`, `old-app.conf` and `OLD_APP_UPSTREAM` removed. SPA router catch-all to the start page.
- Backend: `OldShopPage`, `OldShopTraffic`, `OldShopSeenController`, `ShopSwitch`, `ProductPageRenderer`, the `shopVue*`/`shopPhpModels` settings and the Bewaking check `oude-winkel-verkeer` removed; shop controllers draw `NativeShopPages` directly. `?voorbeeld=1` shows published content.
- Shop parity tests read golden answers; shop assets live in `frontend/shop-assets/`.
- Release tooling in `scripts/release/` writing `VERSION`, `CHANGELOG.md` and `backend/resources/releases/releases.js`.
- App entrypoint no longer runs `*:import-oud --auto`; the stack no longer mounts the old master key.
- Servertaak 034 (`ops/servertaken/0013-oude-app-verwijderen.sh`): final database backup, old app units off, `compose.zonder-oude-app.yml`, old container and images removed, `app_migrate` rights on schema `aquatech` revoked. Database, backups, WAL, tunnel and old data stay.
- Host script tests moved to `deploy/apps01/tests/`; docs rewritten for the stack without `hub/`.
