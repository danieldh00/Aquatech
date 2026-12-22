---
titel: Menu weer zichtbaar na een teruggezette kopie
---

## Nieuws
- [beheer] Het menu en de klantpagina in de mobiele app werken weer op een omgeving waar eerder een kopie van de gegevens is teruggezet.

## Changelog
- Migratie 0654 geeft de databaserol `app` opnieuw rechten op alle tabellen en op tabellen van latere migraties. Servertaak 0017 verwijderde die standaardrechten samen met het schema, waardoor `/api/me` een 500 gaf op `customer_notes` (Melding: TAK-0349).
- Servertaak 0017 zet de standaardrechten zelf terug en houdt het auditlogboek alleen-toevoegen.
