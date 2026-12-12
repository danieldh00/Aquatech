---
titel: Prijzen in de webshop incl. of excl. btw
---

## Nieuws
- Bovenin de webshop staat een schakelaar *Incl. btw | Excl. btw*. Alle prijzen (productkaarten, productpagina met keuzelijsten, aanbiedingen, winkelwagenregels) wisselen mee en de keuze wordt onthouden. Standaard ziet iedereen prijzen incl. btw; een zakelijke klant ziet standaard excl. btw. Het te betalen bedrag verandert nooit.

## Changelog
Melding: TAK-0028. Alleen weergave; geen migratie.
- `webshop/vat-display.js`: keuze in cookie `aquatech_shop_btw` (`incl`|`excl`, een jaar), zonder keuze volgt de weergave de klantgroep (zakelijk excl.). Route `GET /btw/:keuze/` zet de cookie en keert terug naar het pad van de Referer (nooit een ander domein).
- `storefront-pages.js`: `activeShop.exclVat`; `shownPrice`, `priceText`, `vatLabel`, `promoNote` (oude prijs en besparing excl.) en het prijsblok van de productpagina volgen de keuze; schakelaar in de kop (`vatSwitch`, gewone links, geen script). Prijzen voor de meting (GA4) en JSON-LD blijven ongewijzigd.
- Winkelwagenregels volgen de keuze; totalen en afrekenen blijven zoals ze waren. Verpakkingsprijzen (`packagingsForMany`) volgen de keuze. Catalogus krijgt `priceExcl` op subartikelen en `regularExcl`/`saveExcl` bij een aanbieding.
- Test: `test/btw-weergave.test.js`.
