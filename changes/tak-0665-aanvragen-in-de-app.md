---
titel: Aanvragen en websitecijfers in de mobiele app
bump: minor
---

## Nieuws
- [mobiel.klanten] In de mobiele app staat nu Aanvragen: de aanvragen van beide sites in één lijst, met het hele gesprek, foto's en bestanden. Je antwoordt de klant direct vanaf je telefoon en zet de aanvraag op afgehandeld.
- [klanten.bewerken] Bij een nieuwe aanvraag krijg je een melding op je telefoon als meldingen aanstaan. Uitzetten kan in de app onder Meldingen.
- [mobiel.rapportages] De cijfers van de website (bezoek, Google en Clarity) staan nu ook in de mobiele app, onder Cijfers website.

## Changelog
Mobile app: aanvragen of both sites with conversation, reply, status and handler, push notification for a new aanvraag, and the website figures with the new right `mobiel.rapportages`. A reply carries an idempotency key, so a retry never mails twice (Melding: TAK-0665).
