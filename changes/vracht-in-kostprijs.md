---
titel: Vracht verdeeld over de kostprijs
---

## Nieuws
- [voorraad] Nieuw tabblad Inkoop > Vracht: boek een vrachtfactuur op een of meer ontvangsten en de vracht wordt automatisch over de artikelen verdeeld, zodat de kostprijs klopt. Zonder factuur rekent het systeem met een schatting (standaard 3% van de inkoopwaarde); per artikel, artikelgroep of categorie kun je een eigen percentage of een aantal stuks per eenheid (bijv. per europallet) instellen.

## Changelog
Vracht in de FIFO-kostprijs (TAK-0018, migratie 118): `stock_layers` krijgt `freight_unit_cost`, `freight_amount` en `freight_source` (geschat, handmatig, factuur); de kostprijs van een afboeking, de voorraadwaarde en de gemiddelden van de voorraadtelling rekenen met inkoopprijs plus vracht. Tabellen `freight_invoices` en `freight_invoice_layers`; vrachtregels op `stock_items` en `item_categories` (`freight_mode|pct|per_qty|unit`); instelling `freightSettings` (standaardpercentage, eenheden met laadmeters). Nieuw `artikelen/freight.js` (verdeling: percentage-regels eerst, de rest naar laadmeters, anders naar inkoopwaarde; totaal klopt op de cent) met routes `/api/stock/freight/*`, `/api/stock/items/:id/freight` en `/api/stock/categories/:id/freight`. Een latere factuur wijzigt alleen wat nog op voorraad is; wat al verkocht is behoudt zijn kostprijs. `stock_items.transport_cost` volgt de laatste levering. Verkoopprijzen worden niet automatisch aangepast. Testdata met een vrachtfactuur.
