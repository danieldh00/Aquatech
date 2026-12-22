---
titel: Zakelijke prijs in de webshop gelijk aan de winkelwagen, factuur en bestelling op de cent gelijk
---

## Nieuws
- Een ingelogde zakelijke klant ziet op product-, categorie-, zoek- en groothandelpagina nu dezelfde prijs als in de winkelwagen: die van zijn eigen prijsafspraken.
- [beheer] Bij een zakelijke bestelling met verzendkosten wijken bestelling, online betaling en factuur niet langer 1 cent af: de btw wordt per tarief één keer berekend, net als op de factuur.
- [artikelen] De tabel Subartikelen op de artikelkaart heeft nu dezelfde stijl als de andere tabellen in de app, met het ⋯-menu en de keuzelijst-voorbeeld in de vaste app-onderdelen.

## Changelog
- Melding: TAK-0332 (audit F-02): shop pages show a signed-in business customer the prices of its Prijsafspraken (`ShopPricer::customerCatalogue` / `unitPrices`, `CustomerShopPrices`, `ShopCatalogue::withBusinessPrices`); the wholesale window prices every row and tier with the cart's own line price and drops the fixed-discount note.
- Melding: TAK-0332 (audit F-03): `ManualOrders::totals` computes VAT once per rate over lines plus shipping (as `InvoiceMath`); `OrderPlacer` and `OrderEditor` use it, `OrderEditor` also updates `shipping_vat_cents`.
- Melding: TAK-0339: Subartikelen card uses `UiTable` (new `rowAttrs` prop), new shared `UiRowMenu` and `UiField` + `UiSelect` for the dropdown preview.
