---
titel: Visma-instellingen staan nu in Beheer
---

## Nieuws
- [beheer] De instellingen van Visma eAccounting (verbinden, app-gegevens, artikel per omzetcategorie, automatisch doorsturen, pauzeren) staan nu in Beheer > Koppelingen > Visma eAccounting. Doorsturen en het logboek blijven bij Facturen > Visma.

## Changelog
- Nieuwe Beheer-sectie `visma` (`beheer/visma.js`, groep Koppelingen, hoort bij de module Visma via `configuration.sections`) met status, verbinden/verbreken, bediening, toestemmingen, app-gegevens en de formulieren voor artikelen, betalingstermijn en automatisch doorsturen.
- Facturen > Visma toont nog de status, *Nu doorsturen* en het logboek, met een verwijzing naar Beheer.
- De terugkeer na het verbinden (`/api/visma/callback`) gaat naar `beheer/#visma`; meldingen en monitoringteksten verwijzen naar de nieuwe plek. Geen API- of databasewijzigingen.
