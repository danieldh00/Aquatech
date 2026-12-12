---
titel: Artikelen in en uit Excel, afbeelding en PDF's per artikel
---

## Nieuws
- [voorraad] Nieuwe pagina Import en export onder Artikelen: alle artikelen naar Excel, een importsjabloon en artikelen inlezen met eerst een controle.
- [voorraad] Op een artikel kun je een afbeelding en PDF's zetten; een PDF kun je tonen op de productpagina.

## Changelog
Nieuwe stack: `Articles/Transfer` (export, sjabloon en import via `App\Support\Spreadsheet`), `Articles/Media` (afbeelding en PDF's, migratie 0163, ADR 0041), pagina `/app/artikelen/import-export`, tenant-testen per routegroep en het Artisan-commando `artikelen:import-oud` (ADR 0042).
