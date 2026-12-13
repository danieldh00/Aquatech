---
titel: Nieuwe app: klanten verwijderen vanuit de lijst
---

## Nieuws
- Klanten: knop Verwijderen… bij een selectie (alleen beheerders, met uw wachtwoord). Klanten met stukken of een inlog blijven bewaard en komen terug met de reden.

## Changelog
- API: `POST /api/customers/bulk` kent de actie `delete` (wachtwoord verplicht, alleen recht beheer). Wat aan een klant hangt wordt uit de databasecatalogus gehaald (`CustomerReferences`), zodat nieuwe domeinen vanzelf meetellen.
