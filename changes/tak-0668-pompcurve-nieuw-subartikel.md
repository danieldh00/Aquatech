---
titel: Pompcurve vanzelf bij een nieuw subartikel
---

## Nieuws
- [artikelen.bewerken] Een nieuw subartikel van een pomp krijgt de pompcurve vanzelf uit de PDF van het hoofdproduct. Bij twijfel staat er "Controleer" met de reden, en komt de grafiek pas in de webshop na "Klopt". Bij het subartikel zie je nu ook de PDF's van het hoofdproduct.

## Changelog
Pompcurve wordt ingevuld bij elk nieuw subartikel (`NewSubItemCurves`, `ReadSeriesCurvesJob`, migratie 0709); `group_documents` in de media van een artikel. (Melding: TAK-0668)
Bij "Hier plakken" onder Subartikelen vult een PDF die dan pas gelezen wordt niets meer in bij de bestaande rijen, en een klik op "Opslaan" of "Annuleren" gaat niet meer verloren na het typen van een code. (Melding: TAK-0643)
