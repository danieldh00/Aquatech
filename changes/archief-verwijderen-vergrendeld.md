---
titel: Archief definitief verwijderen is race-vrij
---

## Nieuws
- [beheer] Definitief verwijderen uit het archief kan niet meer gelijktijdig met het koppelen van een nieuw record aan hetzelfde archiefrecord.

## Changelog
ArchiveController::purge: verwijzingscontrole en delete in één transactie met lockForUpdate op de ouderrij.
