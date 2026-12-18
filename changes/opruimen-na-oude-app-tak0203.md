---
titel: Webshop veiliger en voorbeeld van concepten terug
---

## Nieuws
- [beheer] De knop Voorbeeld bij Webshop-inhoud toont weer het concept (blokken, menu en pagina's) vóór het publiceren. Alleen zichtbaar als je met beheerrechten in de app bent ingelogd; de voorbeeldpagina wordt niet bewaard of door zoekmachines gelezen.
- Prijzen en bestellingen van een klant in de webshop zijn alleen nog op te vragen met de inlog van die klant.

## Changelog
- Shop API (Melding: TAK-0203): `POST /api/shop/prices` and `POST /api/shop/orders` refuse a `customer_id` without the customer's shop session (401 `shop_session_required`); `OrderAccess` opens a customer order only through `X-Shop-Session`; `/api/shop/customers/{id}/orders|backorders` removed (the account routes stay). The Laravel shop passes the visitor's session to the in-process order API.
- `?voorbeeld=1` concept preview in Laravel (`ShopPreview`): drafts for staff with `beheer` signed in to the app; `no-store`, noindex, no measurement.
- Removed the one-time take-over code from the old app: all `*:import-oud` commands, `import:nieuws`, their importers and tests. Beheer keeps the read-only take-over list.
- Ops: test environment `hub-proef` removed (servertaak 0003, `compose.proef.yaml`, `DB_MODE=proef`, the old-app image pin in 0002); host tasks 025/026 are no-ops, 028/029 install 0006 for `hub-prod` only.
