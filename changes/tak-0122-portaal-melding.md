---
titel: Melding met foto in Mijn portaal werkt weer
---

## Nieuws
- [portaal] Een melding met foto's in Mijn portaal wordt weer zonder foutmelding verstuurd, en opnieuw proberen maakt geen tweede melding meer. Mijn portaal en Artikelen samenvoegen passen weer op een telefoonscherm.

## Changelog
- Melding: TAK-0122. `POST /api/portal/requests` geeft de melding opnieuw gelezen terug (`reply`/`handled_by_name` waren `null` en braken het schema in de SPA, waarna de foto's niet volgden). `PortalMeldingForm` onthoudt de gemaakte melding en het aantal verstuurde foto's: opnieuw proberen maakt geen tweede melding.
- `.pt-page` één kolom `minmax(0, 1fr)`: een brede tabel scrolt in zijn eigen vak; vinkje en link "Alle plannen" 24 px (WCAG doelgrootte). Samenvoegen: tabel in een eigen scrollvak.
- e2e-mock: de klant heeft tweestapsverificatie aan, zodat de schermcontrole echt Mijn portaal meet (daarvoor kwam de test op de 2FA-pagina uit).
