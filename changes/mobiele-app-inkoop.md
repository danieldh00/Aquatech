---
titel: Mobiele app (deel 2): inkooporders
---

## Nieuws
- [voorraad] In de mobiele app (/pwa) staat nu Inkooporders: tik op Bevestigd, Gereed of Verzonden en de datum van vandaag staat erbij. Met "Nieuwe datum van leverancier" leg je een nieuwe aankomst- of gereeddatum vast, met een opmerking. Het logboek toont wie wat wanneer veranderde, met de oude datum erbij ("was 12 dec"). Per rol aan te zetten met het recht Mobiele app: inkoop.

## Changelog
Melding: TAK-0036. Inkooporders krijgen de datums bevestigd/gereed/verzonden en een mijlpaal, plus een logboek `purchase_order_events` (migratie 0624); routes `GET /api/purchasing/orders/{id}/timeline`, `POST …/milestone`, `PUT …/dates` (rechten `voorraad` en `pwa.inkoop`). Nieuw recht `pwa.inkoop` (heeft `pwa` en `voorraad` nodig; migratie 0625 voor de rol beheerder). Schermen `/pwa/inkooporders` en `/pwa/inkooporders/{id}`.
