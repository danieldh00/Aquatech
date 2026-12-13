# ADR 0126: Transportkosten inkoop per artikel

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-13 · **Vult aan:** ADR 0023 (artikelen), ADR 0120 (vracht in de kostprijs)

## Context
Melding TAK-0007 vroeg in de oude app een veld *Transportkosten inkoop (€ per eenheid)* bij de inkoopprijs. De melder besloot: alleen vastleggen, het telt nergens mee. Later (TAK-0018) kwam vracht per FIFO-laag; de oude app zette daarna het veld op de vracht per eenheid van de laatste levering met vracht. De nieuwe stack had vracht per laag (ADR 0120) maar het veld niet, dus de waarden uit de oude database gingen bij de overname verloren.

## Opties
1. Geen veld: vracht per laag (ADR 0120) vervangt het. Verliest de ingevulde waarden en het overzicht per artikel.
2. Veld zonder koppeling met vracht. Raakt uit de pas zodra er vrachtfacturen geboekt worden.
3. **Veld zoals in de oude app**: handmatig in te vullen, en een nieuwe vracht op een laag zet het op de vracht per eenheid van de laatste levering.

## Besluit
Optie 3.
- `articles.transport_cost_cents` (centen excl. btw per eenheid, leeg = 0; migratie 0167). Een artikelgroep heeft geen waarde.
- Alleen intern: in het artikelscherm (blok Prijs), in Excel-import en -export (kolom *Transportkosten inkoop (€)*). Nooit in de webshop, offerte, factuur of de MCP-tools; geen invloed op marge, prijsfactor of voorraadwaarde. Voor de kostprijs telt alleen de vracht per laag (ADR 0120).
- `CostLayers::setFreight` (de enige plek die laagvracht wijzigt) zet het veld via `ArticleDirectory::setTransportCost` op `round(vracht / ontvangen aantal)` van de nieuwste laag met vracht. Een schatting bij ontvangst verandert niets (die is gelijk aan de vorige laag).
- Een aanroep zonder het veld (dialoog Nieuw artikel, MCP-tools) laat de waarde staan.
- Overname: `artikelen:import-oud` neemt `stock_items.transport_cost` mee (afgerond op centen).

## Gevolgen
Een waarde onder een cent per eenheid (de oude app bewaarde vier decimalen) wordt afgerond; voor intern overzicht is dat genoeg.
