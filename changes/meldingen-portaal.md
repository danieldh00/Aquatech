---
titel: Meldingen, installatiedossier en seizoensherinneringen in de nieuwe versie
---

## Nieuws
- [portaal] In de nieuwe versie betaalt een klant een open factuur direct online vanuit Mijn portaal.
- [portaal] Klanten melden een storing, vragen onderhoud aan of stellen een vraag in Mijn portaal, met foto's. Ze zien per adres hun installatiedossier.
- [werkorders] Onder Werk > Meldingen behandel je de meldingen: status, antwoord aan de klant, interne notitie en met één knop een werkorder met de foto's.
- [beheer] Seizoensherinneringen (voorjaar en najaar) stel je in onder Meldingen > Seizoensherinneringen; klanten kunnen de mails in Mijn portaal uitzetten.

## Changelog
Nieuwe stack: meldingen (ADR 0100, migraties 0390/0391, `/api/portal/requests`, `/api/service-requests`), installatiedossier per locatie (ADR 0101, `/api/locations`, `/api/portal/locations/{key}`), seizoensherinneringen (ADR 0102, migratie 0392, `/api/admin/season-reminders`, `/api/portal/season`, uurronde). Overname via `meldingen:import-oud --auto`. SPA: betaalknop, meldingen, installatiedossier en seizoensonderhoud in Mijn portaal; schermen Meldingen en Seizoensherinneringen.
