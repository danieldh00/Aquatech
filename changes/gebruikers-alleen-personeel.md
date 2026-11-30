---
titel: Beheer > Gebruikers alleen voor personeel
---

## Nieuws
- [beheer] Beheer > Gebruikers toont alleen nog personeel, met zoeken en een rolfilter. Klanten staan op de pagina Klanten.

## Changelog
Beheer > Gebruikers (`beheer/beheer.js`, `beheer/index.html`) verbergt accounts met een rol van het soort klant, krijgt een zoekveld (naam of gebruikersnaam) en een rolfilter, en de rolkeuze bij toevoegen noemt alleen personeelsrollen. Sorteren en paginering komen van `shared/pager.js`. Alleen frontend; klantaccounts blijven beheerbaar via het rolfilter Klantaccounts; gasten volgen zoekveld en rolfilter.
