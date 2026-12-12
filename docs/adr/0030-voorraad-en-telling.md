# ADR 0030: Voorraad en voorraadtelling in de nieuwe stack

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-12 · **Vult aan:** ADR 0016, 0017 en 0023

## Besluit
- **Twee domeinen.** `Stock` (blok 0230: `stock_levels`, `stock_movements`, `stock_reservations`, `stock_layers`, `stock_cost_entries`) en `StockCounts` (blok 0300: `stock_counts`, `stock_count_lines`, `stock_count_entries`). Artikelgegevens leest Voorraad alleen via `App\Domains\Articles\ArticleDirectory`; Telling boekt alleen via `StockLedger`.
- **Stand los van het artikel.** `stock_levels` heeft per artikel de stand, het minimum, *bestellen tot* en de locatie. Een artikel zonder rij heeft stand 0. Artikelgroepen hebben geen stand.
- **Aantallen** zijn `numeric(14,4)`; in PHP rekent `Quantity` in tienduizendsten (geen float). Bedragen in centen.
- **Eén ingang voor boeken.** Elke mutatie gaat via `StockLedger` (ontvangst, correctie, telling, verbruik, retour) en langs de FIFO-lagen: oudste laag eerst, onbekende prijs blijft leeg (nooit raden). Een tekort (negatieve stand) wordt tegen de huidige inkoopprijs gewaardeerd, zoals in de oude app. Inkoop praat via zijn eigen `StockGateway` met `StockLedger` (afspraak met de thread Inkoop: wie als tweede merget schrijft de adapter).
- **Reserveringen** hebben een `source` (werkorder, bestelling) en een bron-id zonder foreign key. De koppeling met werkorders volgt in golf 4 (nawerk), met bestellingen bij de webshop-API.
- **KPI-tegels** op Voorraad: op voorraad, onder minimum, tekort en waarde inkoop (met het aantal artikelen zonder prijs ernaast).
- **Toon-keuzes op Artikelen** uitgebreid met *Met voorraad* en *Onder minimum* (een artikelgroep komt mee als een subartikel past).
- **Telling** zoals in de oude app: bevroren tellijst per peildatum, blind tellen (de teller ziet nooit verwacht aantal of prijs), verschil tegen de stand op het telmoment, hertellen boven een drempel, afsluiten met wachtwoord boekt alles of niets (soort `telling`). Een conflict (al een lopende telling, open regels, regels op hertellen) geeft 409 met een `code`.
- **Blind tellen** staat onder `/api/stock-counts/open` en `/{telling}/blind-lines` met recht `orderpick`. Het scherm voor de picker (orderpick-app) komt in golf 4; de API staat er al.
- **Telling uit Excel**: de browser leest het bestand, de server controleert en boekt via `POST /api/stock/count-import` (`apply: false` = voorbeeld). De knop staat op de pagina Import/export (thread Artikelen-rest).
- **Schermpaden:** `/app/artikelen/voorraad`, `/app/artikelen/mutaties`, `/app/artikelen/gereserveerd`, `/app/artikelen/telling` en `/app/artikelen/telling/:id`.
- **Bundel:** de basisonderdelen staan in één chunk `ui` en Vue draait zonder Options API (zelfde instelling als de golf 1-PR), zodat de hoofdbundel onder 50 KB blijft.

## Reden
Artikelen, webshop en inkoop gaan voor (eigenaar 2026-12-12). Voorraad is de basis voor inkoop, orderpick en de webshop-API; door één boekingsingang te houden kunnen die threads apart bouwen.

## Gevolg
- Gedaan in ADR 0031: telstaat, telformulier en telrapport.
- Nog `open`: bestelvoorstel en vracht (bij Inkoop), reserveren en afboeken op werkorders (golf 4), het tellen in de orderpick-app (golf 4), de veldenlijst voor de Excel-import (pagina Import/export).
- Bevroren in `hub/`: de telling (`stock-counts.js`, `stock-count-excel.js`, de telschermen). `stock.js` en `stock-costs.js` blijven open, want inkoop, webshop en werkorders in de oude app boeken er nog mee.
- De gegevens uit de oude database komen met de import (blok 0900) en de cutover over.
