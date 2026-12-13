---
titel: Overzicht van backorders
---

## Nieuws
- [voorraad] Nieuw scherm Artikelen > Backorders: alle regels van gedeeltelijk geleverde bestellingen met besteld, geleverd, nog te leveren, nu leverbaar en de reden.

## Changelog
Nieuwe stack: `GET /api/orderpick/backorders` (recht `voorraad`, zonder prijzen), `Picking::backorders`, scherm `/artikelen/backorders`. Pakbon met Besteld/Eerder/Nu/Volgt en "Nalevering bij bestelling" bestond al; het bestelvoorstel telt backorders mee via de reservering. Melding: TAK-0023.
