---
titel: Pakketten volgen bij DHL, op elke inkooporder
bump: minor
---

## Nieuws
- [inkoop.inzien] Track & trace en de link voor de leverancier staan nu op elke bestelde inkooporder, ook voor de eigen voorraad. In de lijst met inkooporders zie je de status en de verwachte dag.
- [inkoop.inzien] De status van pakketten van DHL komt nu rechtstreeks van DHL. 17TRACK is niet meer nodig. Voor andere vervoerders open je de link en zet je de status met de hand.
- [inkoop.inzien] Staat in een link geen volgnummer, dan vraagt de pagina van de leverancier er meteen om.
- [inkoop.inzien] Kies je op een inkooporder "Adres van de klant", dan staat het adres van de klantorder er meteen. Verandert het adres op de klantorder, dan gaat een concept mee. Een order met een onvolledig adres kun je niet meer versturen.
- [instellingen.inzien] Bij Beheer > Koppelingen > Track & trace staat welke vervoerders vanzelf worden gevolgd. Voor DHL Express en DHL buiten Nederland zet je daar een gratis sleutel van DHL.

## Changelog
Pakketten worden gevolgd bij de vervoerder zelf: `DhlEcommerceClient` (zonder sleutel) en `DhlUnifiedClient` (sleutel bij Beheer, hoogstens 240 vragen per dag, nummers na 30 dagen gewist) vervangen 17TRACK. Migratie 0707 ruimt de oude sleutel op. Nieuwe hosts in het uitgaande filter: `api-gw.dhlparcel.nl` en `api-eu.dhl.com`, servertaak 050 (apps01) en 016 (VPS). (Melding: TAK-0649) Pakketten, leverancierslink en `{invullink}` voor elke inkooporder, veld `tracking` in de lijst. (Melding: TAK-0659) `customer_delivery` op een concept, het concept volgt het adres van de klantorder en bestellen of mailen met een onvolledig adres wordt geweigerd. (Melding: TAK-0661)
