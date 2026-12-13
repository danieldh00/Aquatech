---
titel: Openbare offerte: documentlayout zoals in de oude app
---

## Nieuws
- De openbare offerte toont het offertedocument zoals de klant het kent: kopbalk, klantblok, tabel per sectie met optieregels, groene totaalbalk, voorwaarden en een Akkoord-kaart met handtekeningvak.

## Changelog
- Frontend: OpenbareOfferteView in documentlayout (infobalk met PDF / afdrukken, sectietabel, totaalbalk, Voor akkoord); op smal scherm blijven omschrijving, aantal en totaal staan.
- Backend: de openbare offerte (en Mijn portaal) geeft `reference` en `plan` {title, lawn_m2, sprinklers, zones} mee, alleen die velden van het gekoppelde plan; frontend toont "Uw referentie" en de ontwerpbalk.
