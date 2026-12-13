# Stand 2026-12-13: Beheer > Archief

- Backend: `backend/app/Domains/Archive/` (register, `ArchiveController`, routes), tests `tests/Feature/Domains/Archive/ArchiveTest.php`.
- Frontend: `ArchiefView.vue`, `api/archief.ts`, route `/beheer/systeem/archief`, menu Beheer > Systeem.
- Gelijk aan oud: overzicht actief/in archief, archiveren met voorbeeld, archieflijst met zoeken en terughalen, definitief verwijderen met VERWIJDEREN + wachtwoord + code.
- Bewust anders (ADR 0134): alleen plannen, offertes, werkorders en klanten; facturen en bestellingen nog niet.
