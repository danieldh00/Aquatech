---
titel: Inkoopprijs met ingangsdatum en prijsgeschiedenis per artikel
---

## Nieuws
- [voorraad] Op een artikel kun je nu bij een leverancier een inkoopprijs met ingangsdatum toevoegen: vandaag geldt direct, een latere datum wacht tot die dag. De verkoopprijs volgt de prijsfactor.
- [voorraad] Onder het artikel staat de geschiedenis van de inkoopprijzen (uit prijslijsten en met de hand ingevoerd), met de prijzen die nog moeten ingaan.

## Changelog
Melding: TAK-0065. Migratie 0610 `supplier_price_history` (alleen een nieuwe tabel). `PriceListImport::commit` schrijft elke doorgevoerde prijs naar de geschiedenis (bron `prijslijst` of `handmatig`); `enterPrice` voert een getypte prijs direct door of zet hem klaar in `supplier_price_changes` (zonder prijslijst). Routes `POST /api/purchasing/articles/{article}/prices` en `GET …/price-history` (recht `voorraad`). Frontend: kaart `ArticlePriceHistory` op het artikel. Prijzen van vóór deze wijziging staan niet in de geschiedenis.
