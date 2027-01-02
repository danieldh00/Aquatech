---
titel: Fabrikantnummers plakken bij Subartikelen
bump: minor
---

## Nieuws
- [artikelen.bewerken] In de lijst Subartikelen staat een eigen kolom "Fabrikantnummer". Klik in het eerste vak en plak een kolom uit Excel: de lijst vult zich van boven naar beneden en extra nummers worden nieuwe rijen. Er wordt pas iets bewaard als je op "Opslaan" klikt.
- [artikelen.bewerken] Een nummer dat al bestaat, wordt nooit een tweede artikel. Een los artikel wordt gekoppeld; staat het nummer ergens anders, dan zie je waar.

## Changelog
- Melding: TAK-0643. Nieuwe kolom `articles.manufacturer_code` (migratie 0700, uniek per bedrijf zonder spaties en voorloopnullen), los van het artikelnummer van de leverancier. `POST /api/articles/{id}/sub-items/check` beoordeelt de rijen, `PUT /api/articles/{id}/sub-items` bewaart ze allemaal of geen.
