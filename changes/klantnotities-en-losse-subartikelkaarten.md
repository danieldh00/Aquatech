---
titel: Klantnotities en losse subartikelkaarten bij filters
---

## Nieuws
- [klanten] Notities over een klant inspreken of typen in de mobiele app en laten melden aan een collega; de notitie staat op de klantkaart en onder Klanten > Notities.
- In de webshop toont een actief specificatiefilter elk passend subartikel als eigen productkaart.

## Changelog
Melding: TAK-0343: tabel `customer_notes` (migratie 0652), domein `CustomerNotes`, pushonderwerp `klantnotities`, modulevakken `pwa-klantnotities` en `pwa-push-klantnotities`, instelling `customerNoteDefaultUser`, AVG-bron `CustomerNotePersonData`, `/api/me` kent `customer_notes_mine`, PWA-scherm `/pwa/klanten/:id/notitie`, klantkaart en Klanten > Notities op de pc.
Melding: TAK-0340: `ShopSpecFilters::apply()` maakt bij een actief filter per passend subartikel een losse kaart (`variantCode`); sorteren op prijs houdt de kaarten van een groep bij elkaar; pariteitsfixture `winkelmodellen-zoeken.json` (3 gevallen) opnieuw uit PHP gegenereerd.
