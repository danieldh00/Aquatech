# ADR 0101: Installatiedossier per locatie

Datum: 2026-12-12 · Status: aangenomen

## Context
De oude app groepeert werkorders, meldingen, offertes, plannen en geplaatst materiaal per adres (`uitvoering/locations.js`, geen tabel). De sleutel `l-<sha256>` komt uit een genormaliseerd adres (`photos.js` `locationKey`). Medewerkers zien het in het klantdossier, de klant in het portaal.

## Besluit
- **Domein `Locations`** zonder tabel. `Locations::keyOf` normaliseert precies als de oude app (kleine letters, alles behalve letters en cijfers wordt een spatie, postcode en huisnummer-toevoeging aan elkaar), zodat sleutels in oude links gelijk blijven.
- **Medewerkers** (recht `werkorders`, module `klantdossier`): `GET /api/locations` (adressen met tellingen) en `GET /api/locations/{key}` (installaties, meldingen, offertes met bedrag alleen met recht `offertes`, plannen, materiaal geplaatst en verbruikt, klanten).
- **Klant** (recht en module `portaal`, module `installatiedossier`): `GET /api/portal/locations/{key}` met alleen eigen werkorders en meldingen, geen bedragen, verbruik, uitvoerder of interne velden; een adres zonder eigen werkorder of melding = 404. Module uit = 409 `module_off`, ook bij lezen.
- Werkorders in het portaal krijgen `location`; het scherm `/portaal/locaties/:key` opent vanaf een werkorder.

## Gevolgen
- Het medewerkersscherm *Per locatie* in het klantdossier volgt met de omzetting van het klantdossier; de API staat klaar.
