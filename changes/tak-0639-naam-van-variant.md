---
titel: Naam van een toegevoegde variant
---

## Nieuws
- [artikelen.bewerken] Voeg je een ontbrekende variant uit de PDF toe, dan volgen de naam en de optiewaarde de andere subartikelen. Je controleert ze eerst. Wat niet duidelijk in de PDF staat, staat tussen [ ] en vul je zelf in.

## Changelog
"Toevoegen" bij een ontbrekende variant toont eerst een voorstel voor naam en optiewaarde naar het voorbeeld van de bestaande subartikelen (`VariantTitle.php`); getallen die de PDF niet noemt worden gemarkeerd en opslaan kan pas zonder markering. (Melding: TAK-0639)

De webserver wacht nu ook bij het lezen van ontbrekende varianten en van pompcurves 130 in plaats van 60 seconden op het AI-antwoord (`ops/docker/web/nginx.conf`), zodat een lange PDF niet halverwege wordt afgebroken. (Melding: TAK-0639, TAK-0637)
