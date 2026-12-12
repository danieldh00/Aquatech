# Meldingen, installatiedossier en seizoensherinneringen in het portaal (2026-12-12)

## Wat
- ADR 0100 meldingen (migraties 0390, 0391), ADR 0101 installatiedossier per locatie (geen migratie), ADR 0102 seizoensherinneringen (migratie 0392).
- Mijn portaal: knop *Betaal* bij open facturen (ADR 0053), meldingen met foto's, installatiedossier per adres, kaart Seizoensonderhoud met schakelaar voor de mails.
- Medewerkers: Werk > Meldingen (lijst, behandelen, werkorder maken) en Meldingen > Seizoensherinneringen (recht beheer).
- Overname: `meldingen:import-oud --auto` (meldingen, foto's, seizoensherinneringen) in de eerste-start-keten.
- Test dat een werkorder van een andere organisatie in het portaal 404 geeft.

## Volgt
- Scherm *Per locatie* in het klantdossier voor medewerkers (API `/api/locations` staat klaar).

## Handwerk voor de eigenaar
Geen.
