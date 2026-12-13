---
titel: Mail bij akkoord of afwijzing van een offerte
---

## Nieuws
- [offertes] Zodra een klant een offerte accepteert, krijgt de klant een bevestiging (in de taal van de offerte) en krijgt het bedrijf een melding. Bij een afwijzing krijgt het bedrijf een melding met de reden.
- [voorraad] Op Artikelen > Prijsfactor blijft het overzicht laden ook als de instellingen een fout geven, en het ververst na opslaan.

## Changelog
Offertes: `QuoteAccepted` (zonder medewerker) en het nieuwe `QuoteDeclined` sturen via queue-listeners `QuoteDecisionMail` (klant: bevestiging nl/en; bedrijf: akkoord of afwijzing met reden, adres uit het offerteprofiel). Antwoorden door een medewerker sturen niets. Prijsfactor-overzicht laadt apart en ververst na opslaan.
