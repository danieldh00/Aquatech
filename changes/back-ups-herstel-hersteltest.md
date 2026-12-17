---
titel: Back-ups terugzetten en volledige hersteltest
bump: minor
---

## Nieuws
- [beheer] Back-ups: elke dag een incrementele en elke week een volledige back-up. Het schema en de bewaartermijn stel je zelf in bij Beheer > Systeem > Back-ups.
- [beheer] Terugzetten kan nu vanuit de app: de hele database (met eerst automatisch een veiligheidsback-up) of losse records uit een back-up, met een overzicht van wat er verandert.
- [beheer] De wekelijkse hersteltest zet het hele systeem uit een back-up op in losse tijdelijke containers en meet hoe lang het duurt van leeg tot live. Uitslag, tijd per stap en de historie staan bij Back-ups en in het Excel-rapport; Bewaking waarschuwt bij een mislukte test.

## Changelog
- Melding: TAK-0182. ADR 0156. Servertaak 0009 (schema, incrementele PostgreSQL 17-back-ups, volledig terugzetten, bronschema voor terugzetten per record) en 0007 herschreven (volledig systeem in een wegwerp-compose-project, tijden per stap, historie). Hosttaak 032 installeert beide.
