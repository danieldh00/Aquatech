# ADR 0161: Remove the shop token API /api/shop/*

Status: accepted (2026-12-20). Supersedes ADR 0045 (the token API part).

## Context
ADR 0045 gave the Node storefront a bearer token API (`shp_` tokens, `/api/shop/*`). The Node storefront is gone (Melding:
TAK-0201) and the Vue storefront runs the same controllers inside the app (Storefront/Forms/ShopAccountApi). The routes
stayed live: a holder of an old token could still place orders, and the go-live audit (N-02) called this dead attack surface.

## Decision
1. All routes behind `AuthenticateShopClient` are removed, with the middleware, `ShopClient`, the Beheer client endpoints and, by
   migration 0648, the table `shop_clients`. Every `/api/shop/*` address is 404.
2. The controllers the Vue storefront runs in-process stay; their limits (`ThrottleShopVisitors`, now without a client key) and the
   session check (`RequireShopSession`) stay.
3. The HTTP-level tests of those controllers keep running through a test-only copy of the routes (`tests/Support/shop-api-routes.php`).
   Removing the controllers without a production caller, with their tests, is a separate follow-up.

## Consequences
- No shared secret can place an order or read the catalogue over HTTP. `0004-overstap.sh` (cutover, already run) still mentions
  `shop_clients`; it is not run again.
