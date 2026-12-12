# 0037 Voorraad overnemen uit de oude app

Datum: 2026-12-12 · Status: aangenomen · Vult aan: ADR 0030, ADR 0032, ADR 0036

## Context
De oude app bewaart de voorraad op het artikel (`stock_items`), met FIFO-lagen, een mutatielogboek en reserveringen. De nieuwe stack heeft ze in eigen tabellen (ADR 0030). Artikelen komen al over met dezelfde id's (ADR 0042), maar zonder voorraad.

## Besluit
`php artisan voorraad:import-oud [--dry-run] [--auto] [--organisatie=]` (`Stock\LegacyStockImport`):
- **Standen:** per artikel (geen artikelgroepen) aantal, minimum, bestellen tot en locatie in `stock_levels`.
- **Lagen:** de open FIFO-lagen (`remaining` boven nul) met inkoopprijs in centen. Dekken ze de stand niet, dan komt het tekort als één laag `beginstand` tegen de kostprijs van het artikel (zoals de oude app deed; zonder kostprijs blijft de prijs leeg, nooit geraden). Een overschot wordt alleen geteld.
- **Mutaties:** het logboek zoals het was, met dezelfde id's; lagen verwijzen er niet naar.
- **Reserveringen:** open reserveringen van werkorders en webbestellingen, één per eigenaar en artikel. De bestellingen zelf volgen met hun eigen overname; tot dan houdt de reservering de voorraad vast.
- **Niet overgenomen:** vracht op lagen en kostregels (afboekingen uit het verleden).
- **Idempotent:** een artikel dat hier al een voorraadrij heeft, houdt die met zijn lagen; boekingen in de nieuwe app worden nooit overschreven. Mutaties en reserveringen die er al zijn, worden overgeslagen.
- **Eerste start:** `--auto` draait één keer (instelling `stockImport`), pas als de artikelen er zijn, en stopt de start nooit.
- Geen migratie.

## Reden
Zonder voorraadstanden is bestellen in de webshop en het bestelvoorstel onbruikbaar op de dag van de overstap. De lagen houden de marge-berekening (FIFO) kloppend.

## Gevolg
Draai de overname voordat bestellingen worden overgenomen, zodat geen bestelling zonder voorraad komt te staan.
