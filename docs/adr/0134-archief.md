# 0134 Archief in de nieuwe stack

Status: aangenomen (2026-12-13)

## Besluit
Beheer > Systeem > Archief bestaat weer, zoals in de oude app (`archive.js`), zonder migratie: de tabellen plannen, offertes, werkorders en klanten hebben al `archived_at`. Een register `ArchiveKind` kent per soort het model, wat gearchiveerd mag worden en hoe een regel in de lijst staat.

- Archiveren op filter (soorten, laatst gewijzigd vóór een dag in Amsterdamse tijd, zoektekst): eerst een voorbeeld met het aantal, dan archiveren. Wat mag: een plan altijd, een offerte met status akkoord of afgewezen, een werkorder gereed of geannuleerd, een klant zonder inlog en zonder anonimisering.
- Het archief bekijken per soort met zoeken en pagina's van 50, en terughalen. Een geanonimiseerde klant blijft gearchiveerd.
- Definitief verwijderen (`POST /api/admin/archive/purge`, 5 per minuut, hoogstens 200 per keer) vraagt het woord VERWIJDEREN, het wachtwoord en de code van de authenticator-app; zonder bevestigde 2FA wordt niets verwijderd (422). Elke regel gaat in een eigen transactie: staat er nog een verwijzing naar (bijvoorbeeld een factuur bij een offerte), dan weigert de database dat (alleen SQLSTATE 23503 telt als geblokkeerd, andere fouten vallen door). Omdat veel verwijzingen `SET NULL` zijn of geen foreign key hebben, controleert `ArchiveKind::REFERENCES` vooraf per soort of iets ernaar verwijst (klant: plannen, offertes, werkorders, facturen, bestellingen, meldingen, debiteur; offerte: bestelling, factuur, werkorder; werkorder: melding, factuur, voorraadboeking en -reservering; plan: offerte, werkorder). Zo gaat een koppeling nooit stil verloren. Audit `archief_gearchiveerd`, `archief_teruggezet`, `archief_verwijderd`.

## Bewust niet
Facturen en webshopbestellingen: die hebben in het nieuwe schema geen archiefkolom, en het archiveren raakt de lijsten van twee andere domeinen (en de bewaarplicht van facturen van zeven jaar). Dat komt als apart besluit. Het leerarchief van de planner wordt nooit aangeraakt.
