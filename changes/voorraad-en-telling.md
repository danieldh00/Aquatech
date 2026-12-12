---
titel: Voorraad en telling in de nieuwe app
---

## Nieuws
- [voorraad] Voorraad heeft een eigen scherm met KPI's: op voorraad, onder minimum, tekort en waarde.
- [voorraad] Mutaties en reserveringen zie je per artikel en in een eigen lijst.
- [voorraad] Een voorraadtelling start, tel en sluit je af in de nieuwe app; tellers zien geen verwacht aantal.
- [voorraad] Bij Artikelen kies je onder Toon nu ook *Met voorraad* en *Onder minimum*.

## Changelog
Voorraad en voorraadtelling naar de nieuwe stack (ADR 0030): domeinen `Stock` (migraties 0230-0231: stand, mutaties, reserveringen, FIFO-lagen) en `StockCounts` (migratie 0300), telling-import `POST /api/stock/count-import`, schermen Voorraad, Mutaties, Gereserveerd en Telling, Toon-filter op voorraad bij Artikelen. Geen nieuwe dependencies.
