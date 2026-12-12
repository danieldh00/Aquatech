---
titel: Nieuw artikel met alle velden
---

## Nieuws
- [voorraad] Het scherm Nieuw artikel heeft nu dezelfde velden als het bewerkscherm: omschrijving, EAN, gewicht, inkoop-, verkoop- en zakelijke prijs en notities. Leveranciers, verpakkingen en subartikelen volgen na het opslaan.

## Changelog
Nieuwe stack: dialoog Nieuw artikel in `ArtikelenView.vue` stuurt extra velden mee naar `POST /api/articles`; ongeldige bedragen worden bij het veld gemeld. Melding: TAK-0004.
