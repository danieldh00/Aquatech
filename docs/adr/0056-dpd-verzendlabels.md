# 0056 DPD-verzendlabels in de nieuwe stack

Datum: 2026-12-12. Status: aangenomen.

## Besluit
- De koppeling staat in Beheer > Koppelingen > DPD verzendlabels (`/app/beheer/koppelingen/dpd`, API `GET|PUT /api/admin/dpd`, `POST /api/admin/dpd/test`, recht `beheer`). Instelling `dpd` is intern (`SettingsRegistry`); het wachtwoord staat versleuteld in die instelling en gaat nooit terug naar de browser (`password_set`). Leeg wachtwoord bij opslaan = ongewijzigd.
- Zelfde DPD-diensten als de oude app: Shipper Webservice REST, login `LoginService/V2_1/getAuth`, zending `ShipmentService/V3_5/storeOrders`, A6-PDF, volgcode = `parcelLabelNumber`. Test (`wsshippertest.dpd.nl`) staat standaard aan. Het token staat 23 uur versleuteld in de cache; bij een afgewezen token één nieuwe poging.
- Een label kan alleen voor een zending met verzendmethode `dpd`. Het wordt één keer gemaakt (betaalde zending) en versleuteld bij de zending bewaard; daarna is het een herdruk. Vóór het opslaan staat een versleutelde kopie op de lokale schijf (`storage/app/private/orderpick-labels/`), zodat een databasefout nooit een tweede betaald pakket bestelt. Een gelijktijdige aanvraag krijgt 409 `label_busy` (cachelock). Een volgcode komt bij de zending.
- Gewicht = gewicht van de artikelen in de zending (max 31,5 kg, zonder gewicht 1 kg); B2B voor klantgroep zakelijk, anders B2C; één pakket per zending.
- Een DPD-fout geeft 502 `label_failed` met de leesbare melding van DPD.

## Waarom
- Instellingen van koppelingen horen in Beheer (projectregel), niet in de module.
- Bewaren van het label voorkomt een tweede betaalde zending bij een herdruk.

## Nog niet
- Afleverbewijs bij dropshipping, retourlabels, parcelshop, ZPL.
- Bewakingscontrole voor de DPD-koppeling.
