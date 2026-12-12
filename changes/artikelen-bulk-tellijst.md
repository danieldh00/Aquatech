---
titel: Artikelen in bulk bewerken en tellijst downloaden
---

## Nieuws
- [voorraad] In de artikellijst kies je meerdere artikelen en archiveer je ze, haalt ze uit het archief of wijzigt categorie, eenheid en voorraadbeheer in één keer.
- [voorraad] Bij Telling importeren download je een Excel-tellijst per categorie met de kolommen om in te vullen.

## Changelog
Nieuwe stack: `POST /api/articles/bulk` (archiveren, terugzetten, categorie/eenheid/voorraadbeheer; subartikelen volgen hun groep) en `GET /api/stock/count-sheet` (Excel-tellijst). Melding: TAK-0009, TAK-0014, TAK-0029.
