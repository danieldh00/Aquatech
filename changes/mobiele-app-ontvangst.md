---
titel: Mobiele app (deel 4): ontvangst met scanner en foto's
---

## Nieuws
- [orderpick] In de mobiele app (/pwa) staat nu Ontvangst (snelknop Scannen). Scan de barcode met de camera of typ de code, controleer per regel het aantal (een afwijking zie je meteen) en boek de ontvangst. Met Pakbon / CMR en Schade + foto maak je een foto die bij de inkooporder komt, met een korte opmerking. Per rol aan te zetten met het recht Mobiele app: ontvangst.
- [voorraad] Foto's van pakbon, CMR en schade staan ook in het logboek van de inkooporder in de mobiele app, en je kunt er daar zelf een toevoegen.

## Changelog
Melding: TAK-0036. Tabel `purchase_order_photos` (migratie 0629: soort pakbon/cmr/schade, opmerking, beeld en miniatuur versleuteld, hoogstens 50 per order) met per foto een regel `foto` in `purchase_order_events`; tijdlijn geeft `photo_id`. Routes `GET|POST …/photos` en `GET …/photos/{photo}` onder `/api/orderpick/receipts/{order}` (recht `orderpick`) en `/api/purchasing/orders/{order}` (recht `voorraad`, toevoegen ook `pwa.inkoop`). Nieuw recht `pwa.ontvangst` (heeft `pwa` en `orderpick` nodig; migratie 0630 geeft het de vaste rol beheerder). Scherm `/pwa/ontvangst[/:id]` toont de ontvangstschermen van de orderpick-app; blok Foto's op de ontvangst en op de inkooporder in de app.
