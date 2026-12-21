---
titel: Voorraad boeken voor veel artikelen tegelijk
bump: minor
---

## Nieuws
- [voorraad] Nieuw menu-item Artikelen > Voorraad > Voorraad boeken: boek een ontvangst, afboeking of telling voor een hele categorie of leverancier tegelijk, met inkoopprijs per artikel.
- [voorraad] Kies in de artikellijst meerdere artikelen en klik op Voorraad boeken om alleen die te boeken.
- [voorraad] Download de lijst als Excel, vul Aantal en Inkoopprijs in en lees het bestand weer in. Ook Fabrikantcode, Minimum en Maximum voorraad en Bestellen per worden zo bijgewerkt.
- [voorraad] Een nieuwe tussentelling kan nu beperkt worden tot een of meer categorieën en een leverancier.

## Changelog
Melding: TAK-0322. Nieuwe pagina `/artikelen/voorraad-boeken` en API `GET /api/stock/book-lines`, `GET /api/stock/book-sheet`, `POST /api/stock/bulk-book` (domein Stock, `Stock\Booking`). Boekt per artikel één mutatie via `StockLedger::bookFor` (ontvangst, afboeking als correctie met reden, telling); het Excel-bestand werkt ook `supplier_sku`, `order_qty`, `min_qty` en `reorder_qty` bij. `POST /api/stock-counts` accepteert `categories[]` en `supplier` voor een tussentelling. `CategoryScope` (Articles) geeft een categorie met onderliggende categorieën.
