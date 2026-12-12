# ADR 0021: Live na golf 3, offertes en werk als nawerk

**Status:** geldig · **Besluit van:** de eigenaar, 2026-12-12 · **Vult aan:** ADR 0010 en 0017

## Besluit
- **Volgorde van de golven:**
  1. Platform: rollen en gebruikers, instellingen, modules, kleurthema, documentopmaak, nieuws, inklapbare subkopjes in de zijbalk.
  2. Artikelen, voorraad, leveranciers, inkoop en voorraadtelling.
  3. Webshop-API (de bestaande shop praat tegen de nieuwe API), klanten, bestellingen, orderpick, facturen, Visma en beheer.
  4. Nawerk: offertes, werkorders, planning, klantportaal en de beregeningsplanner.
  - Laat: offline en de AI-rondes voor artikelen.
- **Live na golf 3:** de nieuwe stack gaat live (cutover, samen met de verhuizing naar de VPS) zodra golf 3 klaar is.
- **Tot golf 4:** offertes, werkorders, planning, het klantportaal en de planner staan na de cutover uit. Golf 4 bouwt ze in de nieuwe stack.
- **Prioriteit:** artikelen, webshop en inkoop gaan voor; planner en werkorders zijn nog niet in gebruik.

## Reden
Het bedrijf werkt nu als eenmanszaak en gebruikt planner en werkorders nog niet. Artikelen, webshop en inkoop dragen de dagelijkse omzet. Eerder live gaan met dat deel levert sneller waarde en houdt de cutover kleiner.

## Gevolg
- De facturen horen in golf 3: een betaalde webshopbestelling maakt een factuur.
- De cutover (DNS, oude code uitzetten, productiedata) blijft een onomkeerbare stap en gebeurt alleen na expliciet akkoord van de eigenaar.
- Modules uit golf 4 staan bij de cutover op uit in de moduleschakelaars; de omzetlijst houdt hun routes op `open`.
