---
titel: Verzendlabels van DPD in de orderpick-app
---

## Nieuws
- [orderpick] Bij een DPD-zending maakt de orderpick-app nu het verzendlabel: de picker tikt op de knop voor het label, drukt het af en de volgcode komt bij de bestelling en in de verzendmail. De inloggegevens van DPD vul je in bij Beheer > Koppelingen > DPD verzendlabels. De koppeling staat eerst in testmodus.

## Changelog
- Nieuwe koppeling met de DPD Shipper Webservice (REST): `webshop/dpd.js` (inloggen met bewaard token, storeOrders met A6-PDF, volgcode uit `parcelLabelNumber`, leesbare foutmeldingen) in de bestaande labelhaak; `createApp({ dpdFetch })` voor tests.
- Instellingen `dpd` (Delis ID, depot, afzender, testmodus) en geheim `dpdPassword` (`internal`, `liveOnly`, alleen hoofdtenant) via `GET|PUT /api/admin/dpd` en `POST /api/admin/dpd/test`; Beheer-sectie `dpd` in groep Koppelingen.
- Gewicht per zending naar verhouding van het bestelde gewicht (hoogstens 31,5 kg), product B2B bij klantgroep zakelijk, anders B2C. Geen migratie.
