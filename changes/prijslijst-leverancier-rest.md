---
titel: Prijslijst van een leverancier met kortingen en ingangsdatum
---

## Nieuws
- [voorraad] Bij een leverancier leg je inkoopkortingen vast per categorie of per artikel. Een prijslijst met brutoprijzen rekent per artikel met de juiste korting.
- [voorraad] Een prijslijst kan een ingangsdatum krijgen. Ligt die later, dan worden de prijzen klaargezet en gaan ze op die dag vanzelf in. Klaargezette prijzen zie en schrap je bij het inlezen.
- [voorraad] Een onbekende regel uit de prijslijst kun je koppelen aan een bestaand artikel (met voorstellen op naam) of toevoegen als nieuw artikel. Artikelen die niet meer in de lijst staan kun je archiveren.

## Changelog
- Nieuwe stack, Melding: TAK-0015 (ADR 0127): migratie 0274 (`supplier_discount_rules`, `supplier_price_changes`, `supplier_price_lists.effective_on|archived`); `PriceListImport` met kortingsregels, `effective_on`, `links`/`creates`/`archive`, voorstellen en vervallen artikelen; routes `/api/purchasing/suppliers/{id}/discount-rules` en `/api/purchasing/price-changes`; uurronde `inkoop-prijswijzigingen`; `inkoop:import-oud` neemt kortingsregels en klaargezette prijzen mee.
