---
titel: Nieuwe app: Inkooporders met datumfilter en Excel, Bestelvoorstel als platte secties
---

## Nieuws
- Inkooporders: filter op datum (Van / Tot en met) en een Excel-knop met dezelfde filters.
- Bestelvoorstel: platte secties zoals in de oude app, met Nu vernieuwen en Excel-export van het voorstel.

## Changelog
- API: `GET /api/purchasing/orders` kent `from` en `to` (aanmaakdatum); `GET /api/purchasing/orders/export` en `GET /api/purchasing/proposal/export` geven Excel. Meer dan 5000 orders geeft een melding in plaats van een afgekapt bestand.
- Filterrij: invoervelden en keuzelijsten houden hun breedte (specificiteit in `main.css`).
