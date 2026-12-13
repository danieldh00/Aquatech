---
titel: Rollen als rechtenmatrix
---

## Nieuws
- [beheer] Beheer > Rollen toont weer alle rechten per rol in één overzicht; een vinkje slaat direct op.

## Changelog
Rollen (nieuwe app): rechtenmatrix boven de rollenlijst, zoals in de oude app. Een vinkje bewaart de rol meteen via `PUT /api/team/roles/{id}` met de rechten die het nodig heeft; de vaste rol en vaste rechten zijn uitgeschakeld, een recht dat niet bij de soort past toont een streepje.
