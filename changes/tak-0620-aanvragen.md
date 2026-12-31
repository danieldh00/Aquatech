---
titel: Aanvragen van klanten in de Hub
bump: minor
---

## Nieuws
- [klanten.inzien] Nieuw kopje Aanvragen in het menu, met een lijst per website: Aquatechshop en Aquatechservice. Vragen via het contactformulier van de webshop komen nu ook hier binnen, met nummer, status en behandelaar.
- [klanten.inzien] Een vraag van een bekende klant staat meteen bij die klant. Een afgehandelde aanvraag wordt na 12 maanden verwijderd.

## Changelog
Aanvragen (Melding: TAK-0620, ADR 0191): new domain `Inquiries` with table `inquiries` (migration 0684), `GET /api/inquiries`, `GET|PUT /api/inquiries/{id}` and counts per site in `/api/me`. The contact form of the webshop keeps the message before the mail goes out, so it is no longer refused when mail is not set up. Export, erasing and the archive cover aanvragen.
