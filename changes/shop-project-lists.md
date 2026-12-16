---
titel: Projectlijsten voor zakelijke klanten (API)
---

## Nieuws
- [beheer] Zakelijke webshopklanten kunnen straks hun winkelwagen opslaan als projectlijst. Deze eerste stap maakt de opslag en de koppeling klaar; de pagina's in de webshop volgen.

## Changelog
Projectlijsten deel 1 (Melding: TAK-0044): migration 0618 `shop_project_lists` en `shop_project_list_lines`; `GET|POST /api/shop/account/project-lists`, `GET|PUT|DELETE /api/shop/account/project-lists/{list}`, `POST …/{list}/copy` (alleen zakelijke klant met shopsessie, prijzen altijd actueel).
