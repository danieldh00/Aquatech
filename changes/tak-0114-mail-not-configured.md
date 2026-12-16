---
titel: Offerte of factuur versturen zonder mailserver
---

## Nieuws
- [offertes, facturen] Een offerte of factuur versturen zonder ingestelde mailserver geeft nu een duidelijke melding en de status blijft ongewijzigd.

## Changelog
Quote and invoice send return 409 `mail_not_configured` when no mail server is set up; auto-send of invoices skips silently. Melding: TAK-0114.
