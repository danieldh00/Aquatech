# Prijslijst van een leverancier: kortingen, ingangsdatum, onbekende en vervallen artikelen (2026-12-13)

## Wat
- Melding: TAK-0015 (ADR 0127, migratie 0274): kortingsregels per artikel of categorie (venster van de leverancier, `SupplierDiscountRules.vue`), ingangsdatum met klaargezette prijzen en uurronde `inkoop-prijswijzigingen` (`PriceListImport::applyDueChanges`), overzicht en schrappen van klaargezette prijzen (`PendingPriceChanges.vue`), onbekende regels koppelen (voorstellen op naam) of als nieuw artikel toevoegen, vervallen artikelen archiveren. Overname uit de oude app van kortingsregels en klaargezette prijzen.

## Volgt
- Een nieuw artikel uit de prijslijst krijgt nog geen categorie of soort; dat gaat via *Zonder categorie*.

## Handwerk voor de eigenaar
Geen.
