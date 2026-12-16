---
titel: Mobiele app (deel 3): gesprek vastleggen
---

## Nieuws
- [voorraad] In de mobiele app (/pwa) staat nu Gesprek vastleggen. Deel een WhatsApp-bericht van een leverancier naar AquaTech (Android: Delen > AquaTech) of tik op Plakken. De app herkent de leverancier aan het ordernummer, telefoonnummer of de naam, stelt de open inkooporder voor en vindt de datums in het bericht (18/12, 18 dec, vrijdag). Kies per datum of het de aankomst-, gereed- of verzenddatum is en sla op: de datums op de order veranderen en het gesprek staat in het logboek, met de oude datum erbij. Zonder order komt het gesprek alleen bij de leverancier. Ook vanaf een inkooporder met "+ Gesprek vastleggen".

## Changelog
Melding: TAK-0036. `POST /api/purchasing/conversations/recognize` (schrijft niets; leverancier via ordernummer, telefoonnummer van leverancier of contactpersoon, naam zonder rechtsvorm of contactpersoon; met open orders) en `POST /api/purchasing/conversations` (regel `gesprek` in `purchase_order_events`, met order wijzigen de aangevinkte datums; order moet van die leverancier en open zijn, anders 409). Beide met de rechten `voorraad` en `pwa.inkoop`. Migratie 0627: kolom `topic` (nieuwe_datum, afspraak, prijs, opmerking). Scherm `/pwa/gesprek`, `share_target` in het manifest, datums lezen in de browser (`conversation-text.ts`).
