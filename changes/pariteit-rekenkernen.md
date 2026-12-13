---
titel: Bedragen rekenen gelijk aan de oude app
---

## Nieuws
- [facturen, beheer] Factuur- en offertetotalen, prijsfactor en actieprijzen zijn naast de oude app gelegd en rekenen nu gelijk. Drie afrondingsverschillen zijn rechtgezet.

## Changelog
- Pariteitstest rekenkernen: `scripts/omzetting/pariteit/rekenkernen.mjs` maakt met de oude kernen (`invoice-core`, `quote-core`, `price-factor`, `item-promo`, `wholesale`) een vaste set gevallen in `backend/tests/Fixtures/Pariteit/rekenkernen.json`; `tests/Unit/Pariteit/RekenkernenTest.php` legt de nieuwe PHP-kernen ernaast.
- `InvoiceMath`: korting in procenten per omzetcategorie zelf (zoals oud per regel) en btw per categorie via `rateShares`; regels die elkaar bijna opheffen gaven tientallen centen verschil per categorie en tot 8 cent in de btw.
- `PriceRounding::priceFrom`: inkoopprijs x factor in hele getallen (839,70 x 1,15 = 965,66, was 965,65).
- `Promo::apply`: rondt de actieprijs af, niet de korting (2989,31 -50% = 1494,66, was 1494,65).
- Bewust verschil (ADR 0009): btw per tarief en totaal hoogstens 1 cent anders, omdat de nieuwe app de btw over het getoonde, afgeronde bedrag neemt.
