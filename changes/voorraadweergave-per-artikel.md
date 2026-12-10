---
titel: Voorraadweergave in de webshop per artikel instellen
---

## Nieuws
- [voorraad] Per artikel kies je nu wat de klant in de webshop onder de prijs ziet: automatisch, op voorraad, op voorraad met aantal, in nalevering (met levertijd in dagen), niet leverbaar of wordt samengesteld. Bestellen blijft zoals het was.

## Changelog
Voorraadweergave per artikel (Melding: TAK-0011, stap 1: per artikel; de artikelgroep volgt later).
- Migratie 116: `stock_items.stock_display` (standaard `auto`) en `stock_display_days`.
- `webshop/stock-display.js`: vaste statussen, controle (`sanitize`) en tekst (`displayOf`); `sanitizeItem` en `saveDetails` slaan ze op, de artikel-API geeft ze terug.
- Productpagina en productregel tonen de gekozen tekst; bij nalevering, niet leverbaar en samengesteld vervalt de standaard levertijdregel. Bij `auto` verandert niets.
- Artikelformulier: keuzelijst "Voorraadweergave in de webshop" met dagenveld bij nalevering.
