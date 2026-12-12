# ADR 0040: Excel lezen en schrijven zonder bibliotheek

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-12 · **Vult aan:** ADR 0010 en 0023

## Besluit
- Exports en importsjablonen zijn altijd `.xlsx`, nooit CSV (wens eigenaar). De gedeelde hulp staat in `backend/app/Support/Excel/`: `XlsxWriter::write()` en `XlsxReader::rows()`.
- **Geen dependency en geen PHP-extensie.** Het app-image (`php:8.5-fpm-alpine`) heeft geen `ext-zip`; PhpSpreadsheet en OpenSpout vragen die. De hulp bouwt het zip-bestand zelf (`gzdeflate`/`gzinflate`, crc32) en leest de XML met `XMLReader`. Het is een paar honderd regels en dekt wat nodig is: één of meer bladen, kopregel, getallen, tekst.
- **Schrijver:** vette kopregel die in beeld blijft, autofilter, kolombreedtes, kolommen met twee decimalen. Tekst staat als tekst (`inlineStr`): een cel die met `=` begint is nooit een formule.
- **Lezer (uploads, dus wantrouwig):** bestand hoogstens 5 MB, hoogstens 200 onderdelen, per onderdeel hoogstens 30 MB uitgepakt (`gzinflate` met grens), standaard hoogstens 10.000 rijen en 100 kolommen, XML met een DOCTYPE wordt geweigerd en `LIBXML_NONET` staat aan. Alleen het eerste blad; formules leveren hun laatst bewaarde waarde; een overgeslagen rij is een lege lijst.
- Fouten zijn een `XlsxException` met een Nederlandse melding voor de gebruiker.

## Reden
Eén bibliotheek zou ook ext-zip en een Dockerfile-wijziging vragen en is voor kolommen en rijen te groot. Eigen code is klein en testbaar; voorraadtelling, prijslijsten en artikelimport delen hem.

## Gevolg
- Niet ondersteund: formules uitrekenen, datumcellen als datum (je krijgt het getal), meerdere bladen lezen, versleutelde of `.xls`-bestanden. Wie dat nodig heeft, neemt een nieuw besluit.
- Elke nieuwe export of import gebruikt `App\Support\Excel`, geen eigen schrijver.
