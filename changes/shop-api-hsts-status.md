---
titel: Veiliger: HSTS overal, oude winkel-API weg, status zonder buildnummer
---

## Nieuws
- De beveiliging is aangescherpt: de browser onthoudt dat de site alleen via https werkt, ook in de app en de planner.

## Changelog
- TAK-0303: `Strict-Transport-Security` op elk https-antwoord (SPA, PWA, planner, `/api/*`), met een smoke-test die het afdwingt.
- TAK-0304: de oude token-API `/api/shop/*` (`shp_`-tokens), `ShopClient`, `AuthenticateShopClient` en de Beheer-endpoints voor winkelclients zijn verwijderd; migratie 0648 verwijdert `shop_clients`. De Vue-winkel draait de controllers in hetzelfde proces en werkt ongewijzigd. ADR 0161.
- TAK-0307: `/api/status` geeft alleen `{"status":"ok"}`; de mobiele app leest het release-nummer van `/api/health`.
